<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use App\Config\Env;
use App\Core\HttpException;
use App\Core\Validator;
use App\Integrations\Maps\MapsProviderFactory;
use App\Patterns\Behavioral\DeliveryFeeCalculator;
use App\Patterns\Behavioral\OrderEventDispatcher;
use App\Patterns\Behavioral\OrderStateMachine;
use App\Patterns\Behavioral\OrderStatusChanged;
use App\Patterns\Creational\OrderBuilder;
use PDO;

final class OrderService
{
    public const TIME_SLOTS = ['06:00-08:00', '08:00-10:00', '10:00-12:00', '13:00-15:00', '15:00-17:00', '17:00-19:00'];

    private PDO $db;

    public function __construct(private readonly OrderEventDispatcher $events = new OrderEventDispatcher())
    {
        $this->db = Database::connection();
    }

    public static function make(): self
    {
        return new self(OrderEventDispatcher::default());
    }

    // ---------------------------------------------------------------- checkout

    private function validateCheckout(array $input): array
    {
        $data = Validator::validate($input, [
            'fulfillment_type' => 'required|in:delivery,pickup',
            'preferred_date' => 'required|date',
            'time_slot' => 'required|in:' . implode(',', self::TIME_SLOTS),
            'address' => 'string|max:500',
            'latitude' => 'numeric|min:-90|max:90',
            'longitude' => 'numeric|min:-180|max:180',
            'contact_phone' => 'required|phone',
            'payment_method' => 'required|in:cash_on_delivery,cash_pickup,simulated_gateway',
            'special_instructions' => 'string|max:1000',
        ]);
        $errors = [];
        if ($data['preferred_date'] < date('Y-m-d')) {
            $errors['preferred_date'] = 'Preferred date cannot be in the past';
        }
        if ($data['fulfillment_type'] === 'delivery' && empty($data['address'])) {
            $errors['address'] = 'Delivery address is required for delivery orders';
        }
        if ($data['fulfillment_type'] === 'delivery' && $data['payment_method'] === 'cash_pickup') {
            $errors['payment_method'] = 'Cash on pickup is only for pickup orders';
        }
        if ($data['fulfillment_type'] === 'pickup' && $data['payment_method'] === 'cash_on_delivery') {
            $errors['payment_method'] = 'Cash on delivery is only for delivery orders';
        }
        if ($errors) {
            throw HttpException::validation($errors);
        }
        [$data['time_start'], $data['time_end']] = explode('-', $data['time_slot']);
        return $data;
    }

    /** Resolve delivery coordinates: browser map pin first, then server-side geocoding, else null (flat fee). */
    private function coordinates(array $data): array
    {
        if (isset($data['latitude'], $data['longitude'])) {
            return [(float) $data['latitude'], (float) $data['longitude']];
        }
        if ($data['fulfillment_type'] === 'delivery' && !empty($data['address']) && Env::bool('GEOCODE_ON_CHECKOUT', true)) {
            try {
                $hit = MapsProviderFactory::make()->geocode($data['address']);
                if ($hit) {
                    return [$hit['lat'], $hit['lng']];
                }
            } catch (\Throwable $e) {
                error_log('Geocoding failed: ' . $e->getMessage());
            }
        }
        return [null, null];
    }

    /** Groups the cart by seller: one pre-order per seller so each seller confirms only their own items. */
    private function groups(array $cart, array $data, ?float $lat, ?float $lng): array
    {
        $errors = [];
        $groups = [];
        foreach ($cart['items'] as $item) {
            if ($item['issues']) {
                $errors['cart'] = "{$item['name']}: " . implode(', ', $item['issues']);
            }
            if ($item['fulfillment_options'] !== 'both' && $item['fulfillment_options'] !== $data['fulfillment_type']) {
                $errors['fulfillment_type'] = "{$item['name']} is available for {$item['fulfillment_options']} only";
            }
            if ($item['available_date'] > $data['preferred_date']) {
                $errors['preferred_date'] = "{$item['name']} is only available from {$item['available_date']}";
            }
            if ((strtotime($data['preferred_date']) - strtotime($item['available_date'])) > 2 * 86400) {
                $errors['preferred_date'] = "For freshness, {$item['name']} must be received within 2 days of its catch date ({$item['available_date']})";
            }
            $groups[$item['seller_id']]['items'][] = $item;
            $groups[$item['seller_id']]['seller_name'] = $item['seller_name'];
        }
        if (!$cart['items']) {
            $errors['cart'] = 'Your cart is empty';
        }
        if ($errors) {
            throw HttpException::validation($errors);
        }

        $maps = MapsProviderFactory::make();
        foreach ($groups as $sellerId => &$g) {
            $g['seller_id'] = $sellerId;
            $g['subtotal'] = round(array_sum(array_column($g['items'], 'subtotal')), 2);
            $distance = null;
            if ($data['fulfillment_type'] === 'delivery' && $lat !== null) {
                $seller = $this->db->prepare('SELECT latitude, longitude FROM users WHERE id = ?');
                $seller->execute([$sellerId]);
                $s = $seller->fetch();
                if ($s && $s['latitude'] !== null) {
                    $distance = $maps->distanceInKm((float) $s['latitude'], (float) $s['longitude'], $lat, $lng);
                }
            }
            $strategy = DeliveryFeeCalculator::strategyFor($data['fulfillment_type'], $distance);
            $g['distance_km'] = $distance;
            $g['delivery_fee'] = $strategy->calculate($g['subtotal'], $distance);
            $g['fee_rule'] = $strategy->describe();
            $g['total'] = round($g['subtotal'] + $g['delivery_fee'], 2);
        }
        return array_values($groups);
    }

    public function quote(int $customerId, array $input): array
    {
        $data = $this->validateCheckout($input + ['contact_phone' => '0000000', 'payment_method' => ($input['fulfillment_type'] ?? '') === 'pickup' ? 'cash_pickup' : 'cash_on_delivery', 'time_slot' => self::TIME_SLOTS[1]]);
        [$lat, $lng] = $this->coordinates($data);
        $groups = $this->groups((new CartService())->get($customerId), $data, $lat, $lng);
        return [
            'orders' => array_map(fn ($g) => array_diff_key($g, ['items' => 1]) + ['item_count' => count($g['items'])], $groups),
            'subtotal' => round(array_sum(array_column($groups, 'subtotal')), 2),
            'delivery_fee' => round(array_sum(array_column($groups, 'delivery_fee')), 2),
            'total' => round(array_sum(array_column($groups, 'total')), 2),
            'coordinates' => $lat !== null ? ['lat' => $lat, 'lng' => $lng] : null,
        ];
    }

    /**
     * POST /orders — one database transaction:
     * validate → lock availability rows (FOR UPDATE) → check quantities → insert order + item snapshots →
     * reserve quantity → create delivery + payment records → clear cart → commit.
     * Status history, notifications and audit log are written by observers (OrderStatusChanged).
     */
    public function checkout(array $customer, array $input): array
    {
        $data = $this->validateCheckout($input);
        [$lat, $lng] = $this->coordinates($data);
        $cartService = new CartService();
        $cart = $cartService->get((int) $customer['id']);
        $groups = $this->groups($cart, $data, $lat, $lng);

        $created = [];
        $this->db->beginTransaction();
        try {
            // Lock every availability row in a stable order to avoid deadlocks.
            $availIds = array_unique(array_column($cart['items'], 'availability_id'));
            sort($availIds);
            $lock = $this->db->prepare('SELECT id, quantity_available, quantity_reserved FROM product_availability WHERE id = ? FOR UPDATE');
            $remaining = [];
            foreach ($availIds as $id) {
                $lock->execute([$id]);
                $r = $lock->fetch();
                $remaining[$id] = (float) $r['quantity_available'] - (float) $r['quantity_reserved'];
            }
            foreach ($cart['items'] as $item) {
                $remaining[$item['availability_id']] -= $item['quantity'];
                if ($remaining[$item['availability_id']] < -0.0001) {
                    throw new HttpException(409, "Sorry, {$item['name']} sold out while you were checking out. Please update your cart.", ['cart' => "Not enough {$item['name']} left"]);
                }
            }

            $reserve = $this->db->prepare('UPDATE product_availability SET quantity_reserved = quantity_reserved + ? WHERE id = ?');
            foreach ($groups as $g) {
                $builder = OrderBuilder::forCustomer((int) $customer['id'])
                    ->fulfillment($data['fulfillment_type'], $data['preferred_date'], $data['time_start'], $data['time_end'])
                    ->instructions($data['special_instructions'] ?? null)
                    ->deliveryFee($g['delivery_fee']);
                foreach ($g['items'] as $item) {
                    $builder->addItem(['id' => $item['product_id'], 'seller_id' => $item['seller_id'], 'name' => $item['name'], 'price' => $item['unit_price']], $item['availability_id'], $item['quantity']);
                }
                $order = $builder->build();
                $h = $order['header'];

                $this->db->prepare(
                    'INSERT INTO orders (order_number, customer_id, subtotal, delivery_fee, total_amount, fulfillment_type, preferred_date,
                                         preferred_time_start, preferred_time_end, special_instructions, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$h['order_number'], $h['customer_id'], $h['subtotal'], $h['delivery_fee'], $h['total_amount'], $h['fulfillment_type'],
                    $h['preferred_date'], $h['preferred_time_start'], $h['preferred_time_end'], $h['special_instructions'], $h['status']]);
                $orderId = (int) $this->db->lastInsertId();

                $insItem = $this->db->prepare(
                    'INSERT INTO order_items (order_id, product_id, availability_id, seller_id, product_name_snapshot, unit_price, quantity, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                foreach ($order['items'] as $it) {
                    $insItem->execute([$orderId, $it['product_id'], $it['availability_id'], $it['seller_id'], $it['product_name_snapshot'], $it['unit_price'], $it['quantity'], $it['subtotal']]);
                    $reserve->execute([$it['quantity'], $it['availability_id']]);
                }

                if ($h['fulfillment_type'] === 'delivery') {
                    $this->db->prepare(
                        'INSERT INTO delivery_details (order_id, address, latitude, longitude, delivery_fee, status, scheduled_date, scheduled_time_start, scheduled_time_end)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$orderId, $data['address'], $lat, $lng, $h['delivery_fee'], 'unassigned', $h['preferred_date'], $h['preferred_time_start'], $h['preferred_time_end']]);
                }

                $this->db->prepare('INSERT INTO payments (order_id, method, gateway, amount, status) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$orderId, $data['payment_method'], $data['payment_method'] === 'simulated_gateway' ? Env::get('PAYMENT_MODE', 'simulated') : null, $h['total_amount'], 'pending']);

                $created[] = $orderId + 0;
            }

            // Keep contact details up to date for riders.
            $this->db->prepare('UPDATE users SET phone = ?, address = COALESCE(?, address) WHERE id = ?')
                ->execute([$data['contact_phone'], $data['address'] ?? null, $customer['id']]);
            $cartService->clear($cart['cart_id']);
            $this->db->prepare("UPDATE carts SET status = 'converted' WHERE id = ?")->execute([$cart['cart_id']]);

            // Observers write history/notifications/audit inside the same transaction.
            foreach ($created as $orderId) {
                $this->events->publish(new OrderStatusChanged($this->row($orderId), null, 'pending', (int) $customer['id'], 'Order placed'));
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return array_map(fn ($id) => $this->detail($id), $created);
    }

    // ---------------------------------------------------------------- reads

    public function row(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM orders WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: throw HttpException::notFound('Order not found');
    }

    /** Ownership rules from the implementation guide (section 8). */
    public function assertCanView(array $order, array $user): void
    {
        $ok = match ($user['role']) {
            'admin' => true,
            'customer' => (int) $order['customer_id'] === $user['id'],
            'seller' => $this->sellerOwns((int) $order['id'], $user['id']),
            'delivery' => $this->assignedTo((int) $order['id'], $user['id']),
            default => false,
        };
        if (!$ok) {
            // 404 rather than 403 so order IDs of other users are not disclosed.
            throw HttpException::notFound('Order not found');
        }
    }

    public function sellerOwns(int $orderId, int $sellerId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM order_items WHERE order_id = ? AND seller_id = ? LIMIT 1');
        $stmt->execute([$orderId, $sellerId]);
        return (bool) $stmt->fetchColumn();
    }

    public function assignedTo(int $orderId, int $userId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM delivery_details d JOIN delivery_personnel dp ON dp.id = d.assigned_personnel_id WHERE d.order_id = ? AND dp.user_id = ?');
        $stmt->execute([$orderId, $userId]);
        return (bool) $stmt->fetchColumn();
    }

    public function detail(int $id, ?array $viewer = null): array
    {
        $stmt = $this->db->prepare(
            'SELECT o.*, u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone
               FROM orders o JOIN users u ON u.id = o.customer_id WHERE o.id = ?'
        );
        $stmt->execute([$id]);
        $o = $stmt->fetch() ?: throw HttpException::notFound('Order not found');

        $items = $this->db->prepare(
            'SELECT oi.*, p.unit, p.image_path, COALESCE(sp.business_name, u.full_name) AS seller_name, u.phone AS seller_phone, u.address AS seller_address
               FROM order_items oi JOIN products p ON p.id = oi.product_id JOIN users u ON u.id = oi.seller_id
          LEFT JOIN seller_profiles sp ON sp.user_id = oi.seller_id WHERE oi.order_id = ?'
        );
        $items->execute([$id]);
        $o['items'] = array_map(static function ($r) {
            foreach (['unit_price', 'quantity', 'subtotal'] as $k) {
                $r[$k] = (float) $r[$k];
            }
            return $r;
        }, $items->fetchAll());

        $hist = $this->db->prepare(
            'SELECT h.old_status, h.new_status, h.note, h.created_at, u.full_name AS changed_by_name, u.role AS changed_by_role
               FROM order_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.order_id = ? ORDER BY h.created_at, h.id'
        );
        $hist->execute([$id]);
        $o['history'] = $hist->fetchAll();

        $del = $this->db->prepare(
            'SELECT d.*, u.full_name AS rider_name, u.phone AS rider_phone, dp.vehicle_type
               FROM delivery_details d LEFT JOIN delivery_personnel dp ON dp.id = d.assigned_personnel_id LEFT JOIN users u ON u.id = dp.user_id
              WHERE d.order_id = ?'
        );
        $del->execute([$id]);
        $o['delivery'] = $del->fetch() ?: null;

        $pay = $this->db->prepare('SELECT id, method, gateway, reference_number, amount, status, paid_at FROM payments WHERE order_id = ?');
        $pay->execute([$id]);
        $o['payment'] = $pay->fetch() ?: null;

        foreach (['subtotal', 'delivery_fee', 'total_amount'] as $k) {
            $o[$k] = (float) $o[$k];
        }
        $o['id'] = (int) $o['id'];
        $o['status_label'] = OrderStateMachine::LABELS[$o['status']] ?? $o['status'];
        if ($viewer) {
            $o['allowed_next'] = $this->allowedNextFor($o, $viewer);
        }
        return $o;
    }

    private function allowedNextFor(array $o, array $viewer): array
    {
        $next = OrderStateMachine::allowedNext($o['status'], $viewer['role'], $o['fulfillment_type']);
        if ($viewer['role'] === 'delivery') {
            return []; // riders update through the delivery endpoint
        }
        return $next;
    }

    public function list(array $user, array $filters): array
    {
        $where = [];
        $args = [];
        switch ($user['role']) {
            case 'customer':
                $where[] = 'o.customer_id = ?';
                $args[] = $user['id'];
                break;
            case 'seller':
                $where[] = 'EXISTS (SELECT 1 FROM order_items x WHERE x.order_id = o.id AND x.seller_id = ?)';
                $args[] = $user['id'];
                break;
            case 'delivery':
                $where[] = 'EXISTS (SELECT 1 FROM delivery_details d JOIN delivery_personnel dp ON dp.id = d.assigned_personnel_id WHERE d.order_id = o.id AND dp.user_id = ?)';
                $args[] = $user['id'];
                break;
        }
        if (!empty($filters['status'])) {
            $statuses = array_intersect(explode(',', (string) $filters['status']), array_keys(OrderStateMachine::LABELS));
            if ($statuses) {
                $where[] = 'o.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
                array_push($args, ...array_values($statuses));
            }
        }
        if (!empty($filters['search'])) {
            $where[] = '(o.order_number LIKE ? OR u.full_name LIKE ?)';
            array_push($args, '%' . $filters['search'] . '%', '%' . $filters['search'] . '%');
        }
        if (!empty($filters['from'])) {
            $where[] = 'o.preferred_date >= ?';
            $args[] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where[] = 'o.preferred_date <= ?';
            $args[] = $filters['to'];
        }
        $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));
        $sql = "SELECT o.id, o.order_number, o.customer_id, u.full_name AS customer_name, u.phone AS customer_phone, o.subtotal, o.delivery_fee, o.total_amount,
                       o.fulfillment_type, o.preferred_date, o.preferred_time_start, o.preferred_time_end, o.status, o.special_instructions, o.created_at,
                       p.status AS payment_status, p.method AS payment_method,
                       d.status AS delivery_status, d.assigned_personnel_id, ru.full_name AS rider_name,
                       (SELECT GROUP_CONCAT(CONCAT(TRIM(TRAILING '.00' FROM oi.quantity), ' × ', oi.product_name_snapshot) SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS items_summary
                  FROM orders o
                  JOIN users u ON u.id = o.customer_id
             LEFT JOIN payments p ON p.order_id = o.id
             LEFT JOIN delivery_details d ON d.order_id = o.id
             LEFT JOIN delivery_personnel dp ON dp.id = d.assigned_personnel_id
             LEFT JOIN users ru ON ru.id = dp.user_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY o.created_at DESC LIMIT $limit";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($args);
        return array_map(static function ($r) use ($user) {
            foreach (['subtotal', 'delivery_fee', 'total_amount'] as $k) {
                $r[$k] = (float) $r[$k];
            }
            $r['id'] = (int) $r['id'];
            $r['status_label'] = OrderStateMachine::LABELS[$r['status']] ?? $r['status'];
            $r['allowed_next'] = $user['role'] === 'delivery' ? [] : OrderStateMachine::allowedNext($r['status'], $user['role'], $r['fulfillment_type']);
            return $r;
        }, $stmt->fetchAll());
    }

    // ---------------------------------------------------------------- status changes

    public function changeStatus(int $orderId, string $to, array $user, ?string $note = null, bool $alreadyInTransaction = false): array
    {
        $own = !$alreadyInTransaction;
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $stmt = $this->db->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$orderId]);
            $order = $stmt->fetch() ?: throw HttpException::notFound('Order not found');
            $this->assertCanView($order, $user);
            $from = $order['status'];

            OrderStateMachine::assertCanTransition($from, $to, $user['role'], $order['fulfillment_type']);
            if ($user['role'] === 'customer' && $to === 'cancelled' && $from !== 'pending') {
                throw new HttpException(409, 'Orders can only be cancelled by the customer while still pending');
            }
            if ($to === 'seller_rejected' && trim((string) $note) === '') {
                throw HttpException::validation(['note' => 'Please give a reason for rejecting the order']);
            }

            $this->db->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$to, $orderId]);

            if (OrderStateMachine::releasesStock($to)) {
                $this->db->prepare(
                    'UPDATE product_availability a JOIN order_items oi ON oi.availability_id = a.id
                        SET a.quantity_reserved = GREATEST(0, a.quantity_reserved - oi.quantity) WHERE oi.order_id = ?'
                )->execute([$orderId]);
                $this->db->prepare("UPDATE payments SET status = IF(status = 'paid', 'refunded', IF(status = 'pending', 'failed', status)) WHERE order_id = ?")
                    ->execute([$orderId]);
                $this->db->prepare("UPDATE delivery_details SET status = IF(status IN ('delivered'), status, 'failed'), remarks = CONCAT_WS(' ', remarks, ?) WHERE order_id = ? AND status NOT IN ('delivered')")
                    ->execute(['Order ' . OrderStateMachine::LABELS[$to] . '.', $orderId]);
            }
            if ($to === 'completed') {
                // Cash is collected on completion; online payments are already recorded.
                $this->db->prepare("UPDATE payments SET status = 'paid', paid_at = NOW() WHERE order_id = ? AND status = 'pending' AND method IN ('cash_on_delivery','cash_pickup')")
                    ->execute([$orderId]);
            }

            $order['status'] = $to;
            $this->events->publish(new OrderStatusChanged($order, $from, $to, $user['id'], $note ?: null));
            if ($own) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($own && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $this->detail($orderId, $user);
    }
}
