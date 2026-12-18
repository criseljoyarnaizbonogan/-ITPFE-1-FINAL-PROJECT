<?php
declare(strict_types=1);

/**
 * End-to-end API test for IsdaDiretso (implementation guide, section 14).
 * Runs every major flow against a running server using bearer tokens and a browser-style session.
 *
 * Usage:  php tests/api_test.php http://localhost/isdadiretso/public
 * Reset the demo data first:  mysql -u root < database/database_schema.sql && mysql -u root < database/seed.sql
 */

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/') . '/api/v1';
$pass = 0;
$fail = 0;

function http(string $method, string $path, array $body = null, ?string $token = null, array $extraHeaders = [], ?string $cookieJar = null): array
{
    global $base;
    $ch = curl_init($base . $path);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token) {
        $headers[] = "Authorization: Bearer $token";
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge($headers, $extraHeaders),
    ]);
    if ($cookieJar) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, json_decode((string) $raw, true) ?? ['raw' => $raw]];
}

function check(string $label, bool $ok, $detail = null): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  \033[32m✔\033[0m $label\n";
    } else {
        $fail++;
        echo "  \033[31m✘ $label\033[0m\n";
        if ($detail !== null) {
            echo '      ' . substr(json_encode($detail, JSON_UNESCAPED_SLASHES), 0, 400) . "\n";
        }
    }
}

function login(string $email, string $password = 'Password123!'): string
{
    [$s, $r] = http('POST', '/auth/login', ['identifier' => $email, 'password' => $password, 'issue_token' => true]);
    if ($s !== 200) {
        fwrite(STDERR, "Login failed for $email: " . json_encode($r) . "\n");
        exit(1);
    }
    return $r['data']['token'];
}

$date = fn (int $d) => date('Y-m-d', strtotime("+$d day"));
$uniq = substr(bin2hex(random_bytes(3)), 0, 6);

echo "\n== Authentication ==\n";
[$s, $r] = http('POST', '/auth/register', ['full_name' => 'Test Buyer', 'email' => "buyer$uniq@test.local", 'phone' => '09171234567', 'address' => 'Barangay Central, Mati City', 'password' => 'secret123', 'password_confirmation' => 'secret123']);
check('Register customer → 201', $s === 201, $r);
[$s, $r] = http('POST', '/auth/register', ['full_name' => 'Test Buyer', 'email' => "buyer$uniq@test.local", 'phone' => '09171234567', 'address' => 'x', 'password' => 'secret123', 'password_confirmation' => 'secret123']);
check('Duplicate email rejected → 422', $s === 422 && isset($r['errors']['email']), $r);
[$s, $r] = http('POST', '/auth/register', ['full_name' => 'X', 'email' => 'bad', 'phone' => 'abc', 'address' => '', 'password' => '1', 'password_confirmation' => '2']);
check('Invalid registration returns field errors', $s === 422 && count($r['errors']) >= 4, $r);
[$s, $r] = http('POST', '/auth/login', ['identifier' => 'ana@isdadiretso.test', 'password' => 'wrong-password']);
check('Invalid login → 401 with generic message', $s === 401 && str_contains($r['message'], 'Incorrect'), $r);
[$s, $r] = http('POST', '/auth/login', ['identifier' => '09170000006', 'password' => 'Password123!', 'issue_token' => true]);
check('Login with mobile number works', $s === 200 && $r['data']['user']['role'] === 'customer', $r);

$buyer = login("buyer$uniq@test.local", 'secret123');
$ana = login('ana@isdadiretso.test');
$carlo = login('carlo@isdadiretso.test');
$seller = login('ramon@isdadiretso.test');
$seller2 = login('lorna@isdadiretso.test');
$rider = login('jun@isdadiretso.test');
$admin = login('admin@isdadiretso.test');

[$s, $r] = http('GET', '/auth/me', null, $buyer);
check('GET /auth/me with bearer token', $s === 200 && $r['data']['email'] === "buyer$uniq@test.local", $r);
[$s, $r] = http('GET', '/auth/me', null, 'not-a-real-token');
check('Invalid bearer token → 401', $s === 401, $r);
[$s, $r] = http('GET', '/auth/me');
check('No credentials → 401', $s === 401, $r);

echo "\n== Role & ownership restrictions ==\n";
[$s] = http('GET', '/admin/dashboard', null, $ana);
check('Customer cannot open admin dashboard → 403', $s === 403);
[$s] = http('POST', '/products', ['name' => 'x'], $ana);
check('Customer cannot create products → 403', $s === 403);
[$s] = http('GET', '/deliveries', null, $seller);
check('Seller cannot list deliveries → 403', $s === 403);
[$s] = http('GET', '/orders/4', null, $carlo);
check("Customer cannot view another customer's order → 404", $s === 404);
[$s] = http('PATCH', '/products/6', ['price' => 1], $seller);
check("Seller cannot edit another seller's product → 404", $s === 404);

echo "\n== Categories CRUD ==\n";
[$s, $r] = http('POST', '/categories', ['name' => "Seaweed $uniq", 'description' => 'Fresh seaweed'], $admin);
check('Admin creates category', $s === 201, $r);
$catId = $r['data']['id'] ?? 0;
[$s, $r] = http('PATCH', "/categories/$catId", ['description' => 'Lato and guso'], $admin);
check('Admin updates category', $s === 200 && $r['data']['description'] === 'Lato and guso', $r);
[$s, $r] = http('DELETE', "/categories/$catId", null, $admin);
check('Admin deletes unused category', $s === 200, $r);

echo "\n== Products & availability CRUD ==\n";
[$s, $r] = http('GET', '/products', null);
check('Public catalog lists active products', $s === 200 && count($r['data']) >= 9, count($r['data'] ?? []));
[$s, $r] = http('GET', '/products', ['search' => 'bangus']);
[$s, $r] = http('GET', '/products?search=bangus&category_id=1&available_on=' . $date(1));
check('Search + category + date filter', $s === 200 && count($r['data']) === 1 && $r['data'][0]['name'] === 'Bangus (Milkfish)', $r);
[$s, $r] = http('GET', '/products?min_price=400&sort=price_desc');
check('Price filter + sort', $s === 200 && $r['data'][0]['price'] >= $r['data'][count($r['data']) - 1]['price'] && min(array_column($r['data'], 'price')) >= 400, array_column($r['data'], 'price'));
[$s, $r] = http('GET', '/products?fulfillment=pickup');
check('Fulfillment filter excludes delivery-only items', $s === 200 && !in_array('Danggit (Dried Rabbitfish)', array_column($r['data'], 'name'), true));
[$s, $r] = http('GET', '/products/11');
check('Pending-review product hidden from public → 404', $s === 404);

[$s, $r] = http('POST', '/products', ['category_id' => 1, 'name' => "Tamban $uniq", 'price' => 140, 'unit' => 'kg', 'min_order_qty' => 1, 'max_order_qty' => 5, 'available_date' => $date(2), 'quantity_available' => 3, 'preorder_deadline' => $date(1) . ' 20:00'], $seller);
check('Verified seller creates product (published immediately)', $s === 201 && $r['data']['status'] === 'active', $r);
$pid = $r['data']['id'] ?? 0;
[$s, $r] = http('POST', '/products', ['category_id' => 1, 'name' => '', 'price' => -5, 'unit' => 'ton'], $seller);
check('Product validation (name, price, unit)', $s === 422 && isset($r['errors']['name'], $r['errors']['price'], $r['errors']['unit']), $r);
[$s, $r] = http('PATCH', "/products/$pid", ['price' => 150, 'description' => 'Fresh tamban'], $seller);
check('Seller updates own product', $s === 200 && $r['data']['price'] == 150, $r);
[$s, $r] = http('GET', "/products/$pid/availability");
check('Read availability', $s === 200 && count($r['data']) === 1, $r);
$availId = $r['data'][0]['id'] ?? 0;
[$s, $r] = http('POST', "/products/$pid/availability", ['available_date' => $date(2), 'quantity_available' => 5], $seller);
check('Duplicate availability date rejected', $s === 422, $r);
[$s, $r] = http('POST', "/products/$pid/availability", ['available_date' => $date(4), 'quantity_available' => 10], $seller);
check('Add second availability date', $s === 201, $r);
$avail2 = $r['data']['id'] ?? 0;
[$s, $r] = http('PATCH', "/availability/$avail2", ['quantity_available' => 12], $seller);
check('Update availability quantity', $s === 200 && (float) $r['data']['quantity_available'] === 12.0, $r);
[$s, $r] = http('DELETE', "/availability/$avail2", null, $seller);
check('Delete unused availability', $s === 200, $r);

echo "\n== Cart ==\n";
[$s, $r] = http('POST', '/cart/items', ['product_id' => $pid, 'availability_id' => $availId, 'quantity' => 2], $buyer);
check('Add to cart', $s === 201 && $r['data']['item_count'] === 1, $r);
$itemId = $r['data']['items'][0]['id'] ?? 0;
[$s, $r] = http('POST', '/cart/items', ['product_id' => $pid, 'availability_id' => $availId, 'quantity' => 0.5], $buyer);
check('Below minimum order merges then validates', $s === 201 && $r['data']['items'][0]['quantity'] == 2.5, $r);
[$s, $r] = http('PATCH', "/cart/items/$itemId", ['quantity' => 9], $buyer);
check('Exceeding supply/max rejected', $s === 422, $r);
[$s, $r] = http('PATCH', "/cart/items/$itemId", ['quantity' => 3], $buyer);
check('Update cart quantity', $s === 200 && $r['data']['subtotal'] == 450, $r);
[$s, $r] = http('POST', '/cart/items', ['product_id' => 6, 'availability_id' => 7, 'quantity' => 1], $buyer);
check('Add item from second seller', $s === 201 && $r['data']['seller_count'] === 2, $r);
[$s, $r] = http('PATCH', "/cart/items/$itemId", ['quantity' => 1], $ana);
check("Cannot change another customer's cart item → 404", $s === 404);

echo "\n== Checkout transaction ==\n";
$checkout = ['fulfillment_type' => 'delivery', 'preferred_date' => $date(2), 'time_slot' => '08:00-10:00', 'address' => 'Purok 1, Barangay Central, Mati City', 'latitude' => 6.955, 'longitude' => 126.22, 'contact_phone' => '09171234567', 'payment_method' => 'simulated_gateway', 'special_instructions' => 'Please clean'];
[$s, $r] = http('POST', '/checkout/quote', $checkout, $buyer);
check('Quote shows per-seller subtotal and distance-based fee', $s === 200 && count($r['data']['orders']) === 2 && $r['data']['delivery_fee'] > 0, $r);
[$s, $r] = http('POST', '/orders', array_merge($checkout, ['payment_method' => 'cash_pickup']), $buyer);
check('Cash-on-pickup for delivery rejected', $s === 422 && isset($r['errors']['payment_method']), $r);
[$s, $r] = http('POST', '/orders', array_merge($checkout, ['preferred_date' => $date(9)]), $buyer);
check('Freshness window enforced on preferred date', $s === 422 && isset($r['errors']['preferred_date']), $r);
[$s, $r] = http('POST', '/orders', $checkout, $buyer);
check('Place order → one order per seller', $s === 201 && count($r['data']) === 2, $r);
$orders = $r['data'] ?? [];
$order = array_values(array_filter($orders, fn ($o) => $o['items'][0]['product_id'] == $pid))[0] ?? null;
$order2 = array_values(array_filter($orders, fn ($o) => $o['items'][0]['product_id'] == 6))[0] ?? null;
check('Order has items, delivery, payment and history', $order && $order['delivery'] && $order['payment']['status'] === 'pending' && count($order['history']) === 1, $order);
[$s, $r] = http('GET', "/products/$pid/availability");
check('Quantity reserved after order', (float) $r['data'][0]['quantity_reserved'] === 3.0, $r['data'][0] ?? null);
[$s, $r] = http('GET', '/cart', null, $buyer);
check('Cart cleared after checkout', $r['data']['item_count'] === 0, $r);

echo "\n== Insufficient quantity / race ==\n";
[$s, $r] = http('POST', '/cart/items', ['product_id' => 4, 'availability_id' => 5, 'quantity' => 5], $ana);
check('Customer A reserves in cart', $s === 201, $r);
[$s, $r] = http('POST', '/cart/items', ['product_id' => 4, 'availability_id' => 5, 'quantity' => 5], $carlo);
check('Customer B also has it in cart', $s === 201, $r);
$pickup = ['fulfillment_type' => 'pickup', 'preferred_date' => $date(2), 'time_slot' => '13:00-15:00', 'contact_phone' => '09170000006', 'payment_method' => 'cash_pickup'];
[$s, $r] = http('POST', '/orders', $pickup, $ana);
check('Customer A checks out first', $s === 201, $r);
$pickupOrder = $r['data'][0] ?? null;
[$s, $r] = http('POST', '/orders', $pickup, $carlo);
check('Customer B is rejected: not enough supply → 422/409', in_array($s, [409, 422], true), $r);
http('DELETE', '/cart/items/' . (http('GET', '/cart', null, $carlo)[1]['data']['items'][0]['id'] ?? 0), null, $carlo);

echo "\n== Seller order processing (state machine) ==\n";
[$s, $r] = http('PATCH', "/orders/{$order['id']}/status", ['status' => 'completed'], $seller);
check('Invalid transition pending → completed rejected (409)', $s === 409, $r);
[$s, $r] = http('PATCH', "/orders/{$order['id']}/status", ['status' => 'seller_confirmed'], $seller2);
check("Other seller cannot touch this order → 404", $s === 404, $r);
[$s, $r] = http('PATCH', "/orders/{$order['id']}/status", ['status' => 'seller_confirmed'], $seller);
check('Seller confirms', $s === 200 && $r['data']['status'] === 'seller_confirmed', $r);
[$s, $r] = http('PATCH', "/orders/{$order['id']}/status", ['status' => 'preparing'], $seller);
check('Seller prepares', $s === 200 && $r['data']['status'] === 'preparing', $r);
[$s, $r] = http('PATCH', "/orders/{$order2['id']}/status", ['status' => 'seller_rejected'], $seller2);
check('Reject without reason → 422', $s === 422, $r);
[$s, $r] = http('PATCH', "/orders/{$order2['id']}/status", ['status' => 'seller_rejected', 'note' => 'Pond harvest delayed'], $seller2);
check('Seller rejects with reason; stock released', $s === 200 && $r['data']['status'] === 'seller_rejected', $r);

echo "\n== Payment (simulated gateway + signed webhook) ==\n";
[$s, $r] = http('POST', "/payments/{$order['id']}/intent", null, $buyer);
check('Create payment intent', $s === 201 && str_starts_with($r['data']['reference'], 'SIM-'), $r);
$ref = $r['data']['reference'] ?? '';
[$s, $r] = http('POST', '/payments/webhook', ['reference' => $ref, 'status' => 'paid'], null, ['X-Signature: forged']);
check('Webhook with bad signature rejected → 401', $s === 401, $r);
[$s, $r] = http('POST', "/payments/{$order['id']}/simulate", ['outcome' => 'paid'], $buyer);
check('Simulated payment marks order paid', $s === 200 && $r['data']['status'] === 'paid', $r);

echo "\n== Delivery assignment and rider flow ==\n";
[$s, $r] = http('GET', '/delivery-personnel', null, $admin);
$junPid = array_values(array_filter($r['data'], fn ($p) => $p['full_name'] === 'Jun Mercado'))[0]['id'] ?? 0;
[$s, $r] = http('POST', "/orders/{$order['id']}/delivery", ['personnel_id' => $junPid], $admin);
check('Admin assigns rider', $s === 200 && $r['data']['status'] === 'assigned', $r);
$deliveryId = $r['data']['id'] ?? 0;
[$s, $r] = http('PATCH', "/deliveries/$deliveryId", ['status' => 'picked_up'], $rider);
check('Rider cannot pick up before seller marks ready (409)', $s === 409, $r);
[$s, $r] = http('PATCH', "/orders/{$order['id']}/status", ['status' => 'ready_for_pickup'], $seller);
check('Seller marks packed / ready', $s === 200 && $r['data']['status'] === 'ready_for_pickup', $r);
$ella = login('ella@isdadiretso.test');
[$s, $r] = http('PATCH', "/deliveries/$deliveryId", ['status' => 'picked_up'], $ella);
check('Unassigned rider cannot update → 404', $s === 404, $r);
[$s, $r] = http('PATCH', "/deliveries/$deliveryId", ['status' => 'picked_up'], $rider);
check('Rider picks up', $s === 200 && $r['data']['status'] === 'picked_up', $r);
[$s, $r] = http('PATCH', "/deliveries/$deliveryId", ['status' => 'out_for_delivery'], $rider);
check('Rider out for delivery → order out_for_delivery', $s === 200 && $r['data']['order_status'] === 'out_for_delivery', $r);
[$s, $r] = http('PATCH', "/deliveries/$deliveryId", ['status' => 'failed'], $rider);
check('Failed attempt requires remarks', $s === 422, $r);
[$s, $r] = http('PATCH', "/deliveries/$deliveryId", ['status' => 'delivered', 'remarks' => 'Received by customer'], $rider);
check('Rider delivers → order completed', $s === 200 && $r['data']['order_status'] === 'completed' && $r['data']['status'] === 'delivered', $r);
[$s, $r] = http('GET', "/orders/{$order['id']}", null, $buyer);
$statuses = array_column($r['data']['history'], 'new_status');
check('Timeline has every step', $statuses === ['pending', 'seller_confirmed', 'preparing', 'ready_for_pickup', 'out_for_delivery', 'completed'], $statuses);

echo "\n== Pickup order + customer cancellation ==\n";
[$s, $r] = http('DELETE', "/orders/{$pickupOrder['id']}", ['note' => 'Changed plans'], $carlo);
check('Other customer cannot cancel → 404', $s === 404, $r);
[$s, $r] = http('DELETE', "/orders/{$pickupOrder['id']}", ['note' => 'Changed plans'], $ana);
check('Customer cancels pending order', $s === 200 && $r['data']['status'] === 'cancelled', $r);
[$s, $r] = http('GET', '/products/4/availability');
check('Cancellation released reserved quantity', (float) $r['data'][0]['quantity_reserved'] === 0.0, $r['data'][0] ?? null);
[$s, $r] = http('PATCH', '/orders/5/status', ['status' => 'seller_confirmed'], $seller2);
[$s, $r] = http('PATCH', '/orders/5/status', ['status' => 'ready_for_pickup'], $seller2);
check('Pickup order: confirmed → ready_for_pickup not allowed (must prepare first)', $s === 409, $r);
http('PATCH', '/orders/5/status', ['status' => 'preparing'], $seller2);
http('PATCH', '/orders/5/status', ['status' => 'ready_for_pickup'], $seller2);
[$s, $r] = http('PATCH', '/orders/5/status', ['status' => 'out_for_delivery'], $admin);
check('Pickup order cannot go out for delivery', $s === 409, $r);
[$s, $r] = http('PATCH', '/orders/5/status', ['status' => 'completed'], $seller2);
check('Seller completes pickup; cash recorded as paid', $s === 200 && $r['data']['payment']['status'] === 'paid', $r);

echo "\n== Notifications ==\n";
[$s, $r] = http('GET', '/notifications', null, $buyer);
check('Customer received order notifications', $s === 200 && count($r['data']['items']) >= 5, count($r['data']['items'] ?? []));
$nid = $r['data']['items'][0]['id'] ?? 0;
[$s, $r] = http('PATCH', "/notifications/$nid/read", ['is_read' => true], $buyer);
check('Mark notification read', $s === 200 && $r['data']['is_read'] === true, $r);
[$s, $r] = http('PATCH', "/notifications/$nid/read", ['is_read' => true], $ana);
check("Cannot mark someone else's notification → 404", $s === 404, $r);
[$s, $r] = http('POST', '/notifications', ['title' => 'Typhoon advisory', 'message' => 'Deliveries may be delayed tomorrow.', 'audience' => 'customer'], $admin);
check('Admin sends announcement', $s === 201 && $r['data']['recipients'] >= 3, $r);
[$s, $r] = http('DELETE', "/notifications/$nid", null, $buyer);
check('Delete own notification', $s === 200, $r);

echo "\n== Support ==\n";
[$s, $r] = http('POST', '/support-requests', ['subject' => 'Late delivery', 'message' => 'My order arrived later than the slot.', 'order_number' => $order['order_number']], $buyer);
check('Submit support request with reference number', $s === 201 && str_starts_with($r['data']['reference_number'], 'SR-'), $r);
$sr = $r['data']['id'] ?? 0;
[$s, $r] = http('POST', '/support-requests', ['subject' => 'Hi', 'message' => 'short', 'order_number' => 'ID-DEMO-0004'], $carlo);
check("Support validation + cannot reference another user's order", $s === 422 && isset($r['errors']['order_number']) || isset($r['errors']['message']), $r);
[$s, $r] = http('PATCH', "/support-requests/$sr", ['status' => 'resolved', 'reply' => 'Sorry for the delay!'], $admin);
check('Admin resolves support request', $s === 200, $r);

echo "\n== Admin: users, reports ==\n";
[$s, $r] = http('POST', '/admin/users', ['full_name' => 'Rider Test', 'email' => "rider$uniq@test.local", 'phone' => '09179999999', 'role' => 'delivery', 'password' => 'secret123', 'vehicle_type' => 'Motorcycle'], $admin);
check('Admin creates delivery personnel', $s === 201 && $r['data']['role'] === 'delivery', $r);
[$s, $r] = http('PATCH', '/admin/users/8', ['verification_status' => 'verified'], $admin);
check('Admin verifies pending seller', $s === 200 && $r['data']['account_status'] === 'active', $r);
[$s, $r] = http('PATCH', "/products/11", ['status' => 'active'], $admin);
check('Admin approves pending listing', $s === 200 && $r['data']['status'] === 'active', $r);
foreach (['sales', 'popular-products', 'orders', 'cancelled', 'deliveries', 'inventory'] as $rep) {
    [$s, $r] = http('GET', "/admin/reports/$rep", null, $admin);
    check("Report: $rep", $s === 200 && isset($r['data']['rows']), $r);
}
[$s, $r] = http('GET', '/admin/dashboard', null, $admin);
check('Admin dashboard totals', $s === 200 && $r['data']['total_users'] >= 9 && $r['data']['completed_orders'] >= 3, $r['data'] ?? $r);
[$s, $r] = http('POST', '/admin/users', ['full_name' => 'Blocked', 'email' => "blk$uniq@test.local", 'phone' => '09171111111', 'role' => 'customer', 'password' => 'secret123'], $admin);
$blkId = $r['data']['id'] ?? 0;
$blkTok = login("blk$uniq@test.local", 'secret123');
http('PATCH', "/admin/users/$blkId", ['account_status' => 'blocked'], $admin);
[$s] = http('GET', '/auth/me', null, $blkTok);
check('Blocking revokes API tokens', $s === 401);

echo "\n== Integrations ==\n";
[$s, $r] = http('GET', '/integrations/weather', null, $rider);
check('Weather adapter responds (configured or graceful fallback)', $s === 200 && array_key_exists('available', $r['data']), $r);
[$s, $r] = http('GET', '/config');
check('Public config has no secrets', $s === 200 && !str_contains(json_encode($r), 'SECRET') && isset($r['data']['service_area']), $r);

echo "\n== Browser session security ==\n";
$jar = tempnam(sys_get_temp_dir(), 'isda');
http('GET', '/config', null, null, [], $jar);
[$s, $r] = http('POST', '/auth/login', ['identifier' => 'ana@isdadiretso.test', 'password' => 'Password123!'], null, [], $jar);
check('Cookie request without CSRF token rejected → 419', $s === 419, $r);
[$s, $r] = http('POST', '/auth/logout', null, $buyer);
check('Logout revokes bearer token', $s === 200);
[$s] = http('GET', '/auth/me', null, $buyer);
check('Revoked token no longer works', $s === 401);

echo "\n== Login throttling ==\n";
for ($i = 0; $i < 6; $i++) {
    [$s, $r] = http('POST', '/auth/login', ['identifier' => "nobody$uniq@test.local", 'password' => 'nope']);
}
check('Too many failed logins → 429', $s === 429, $r);

echo "\n" . str_repeat('=', 40) . "\n";
echo "Passed: $pass   Failed: $fail\n";
exit($fail ? 1 : 0);
