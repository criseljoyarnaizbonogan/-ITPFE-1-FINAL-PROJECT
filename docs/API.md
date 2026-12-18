# IsdaDiretso: API, design patterns and security

## Response format

```json
{ "success": true, "data": {}, "message": "Product retrieved" }
{ "success": false, "message": "Validation failed", "errors": { "price": "Price must be at least 0" } }
```

Status codes: `200` OK, `201` created, `401` not logged in / bad token, `403` wrong role, `404` not found (also used for records owned by someone else, so IDs are not disclosed), `405` wrong method, `409` invalid state transition or stock conflict, `419` CSRF token invalid, `422` validation failed, `429` too many login attempts, `502` external provider unavailable.

## Authentication

| Client | How |
|---|---|
| Browser | `POST /auth/login` starts a PHP session (`ISDASESSID`, HttpOnly, SameSite=Lax). State-changing requests send the `X-CSRF-Token` header from `<meta name="csrf-token">`. `remember: true` sets the `isdadiretso_remember` cookie (selector:validator; only the SHA-256 hash is stored, and the token rotates on each use). |
| API client / Postman | `POST /auth/login` with `"issue_token": true`, then `Authorization: Bearer <token>`. Tokens are stored as SHA-256 hashes in `api_tokens`, expire after 30 days, and are revoked on logout or when the account is blocked. |

Session code: `app/Core/Auth.php` (`startSession`, `establishSession`, `issueRememberCookie`, `logout`). CSRF: `app/Core/Csrf.php`.

## Endpoint catalog

| Method | Path | Access | Handler |
|---|---|---|---|
| `POST` | `/api/v1/auth/register` | public | `Auth::register` |
| `POST` | `/api/v1/auth/login` | public | `Auth::login` |
| `POST` | `/api/v1/auth/logout` | public | `Auth::logout` |
| `GET` | `/api/v1/auth/me` | any logged-in user | `Auth::me` |
| `PATCH` | `/api/v1/auth/me` | any logged-in user | `Auth::updateProfile` |
| `POST` | `/api/v1/auth/api-tokens` | any logged-in user | `Auth::createApiToken` |
| `GET` | `/api/v1/categories` | public | `Category::index` |
| `POST` | `/api/v1/categories` | admin | `Category::store` |
| `PATCH` | `/api/v1/categories/{id}` | admin | `Category::update` |
| `DELETE` | `/api/v1/categories/{id}` | admin | `Category::destroy` |
| `GET` | `/api/v1/products` | public | `Product::index` |
| `GET` | `/api/v1/products/{id}` | public | `Product::show` |
| `POST` | `/api/v1/products` | seller, admin | `Product::store` |
| `PATCH` | `/api/v1/products/{id}` | seller, admin | `Product::update` |
| `DELETE` | `/api/v1/products/{id}` | seller, admin | `Product::destroy` |
| `GET` | `/api/v1/products/{id}/availability` | public | `Product::availability` |
| `POST` | `/api/v1/products/{id}/availability` | seller, admin | `Product::storeAvailability` |
| `PATCH` | `/api/v1/availability/{id}` | seller, admin | `Product::updateAvailability` |
| `DELETE` | `/api/v1/availability/{id}` | seller, admin | `Product::destroyAvailability` |
| `GET` | `/api/v1/cart` | customer | `Cart::show` |
| `POST` | `/api/v1/cart/items` | customer | `Cart::add` |
| `PATCH` | `/api/v1/cart/items/{id}` | customer | `Cart::update` |
| `DELETE` | `/api/v1/cart/items/{id}` | customer | `Cart::remove` |
| `POST` | `/api/v1/checkout/quote` | customer | `Order::quote` |
| `GET` | `/api/v1/orders` | any logged-in user | `Order::index` |
| `POST` | `/api/v1/orders` | customer | `Order::store` |
| `GET` | `/api/v1/orders/{id}` | any logged-in user | `Order::show` |
| `PATCH` | `/api/v1/orders/{id}/status` | seller, admin, customer | `Order::updateStatus` |
| `DELETE` | `/api/v1/orders/{id}` | customer, admin | `Order::cancel` |
| `POST` | `/api/v1/orders/{id}/delivery` | admin | `Delivery::assign` |
| `GET` | `/api/v1/deliveries` | delivery, admin | `Delivery::index` |
| `PATCH` | `/api/v1/deliveries/{id}` | delivery, admin | `Delivery::update` |
| `DELETE` | `/api/v1/deliveries/{id}` | admin | `Delivery::destroy` |
| `GET` | `/api/v1/delivery-personnel` | admin | `Delivery::personnel` |
| `GET` | `/api/v1/notifications` | any logged-in user | `Notification::index` |
| `POST` | `/api/v1/notifications` | admin | `Notification::store` |
| `PATCH` | `/api/v1/notifications/read-all` | any logged-in user | `Notification::markAllRead` |
| `PATCH` | `/api/v1/notifications/{id}/read` | any logged-in user | `Notification::markRead` |
| `DELETE` | `/api/v1/notifications/{id}` | any logged-in user | `Notification::destroy` |
| `GET` | `/api/v1/support-requests` | any logged-in user | `Support::index` |
| `POST` | `/api/v1/support-requests` | any logged-in user | `Support::store` |
| `PATCH` | `/api/v1/support-requests/{id}` | admin | `Support::update` |
| `POST` | `/api/v1/payments/webhook` | public (signed webhook) | `Payment::webhook` |
| `POST` | `/api/v1/payments/{orderId}/intent` | customer | `Payment::intent` |
| `POST` | `/api/v1/payments/{orderId}/simulate` | customer | `Payment::simulate` |
| `GET` | `/api/v1/seller/summary` | seller | `Seller::summary` |
| `GET` | `/api/v1/admin/dashboard` | admin | `Admin::dashboard` |
| `GET` | `/api/v1/admin/users` | admin | `Admin::users` |
| `POST` | `/api/v1/admin/users` | admin | `Admin::storeUser` |
| `PATCH` | `/api/v1/admin/users/{id}` | admin | `Admin::updateUser` |
| `DELETE` | `/api/v1/admin/users/{id}` | admin | `Admin::destroyUser` |
| `GET` | `/api/v1/admin/reports/{type}` | admin | `Admin::report` |
| `GET` | `/api/v1/admin/audit-logs` | admin | `Admin::auditLogs` |
| `GET` | `/api/v1/config` | public | `Integration::config` |
| `GET` | `/api/v1/integrations/weather` | any logged-in user | `Integration::weather` |
| `GET` | `/api/v1/integrations/geocode` | any logged-in user | `Integration::geocode` |

Useful query parameters:
- `GET /products`: `search, category_id, min_price, max_price, available_on (YYYY-MM-DD), seller_id, availability (available|upcoming|sold_out), fulfillment (delivery|pickup), sort (availability|price_asc|price_desc|newest|name), mine=1 (seller), status (admin)`
- `GET /orders`: `status (comma list), search, from, to, limit`. Results are scoped by role: customer = own orders, seller = orders containing their products, delivery = assigned orders, admin = all.
- `GET /admin/reports/{type}`: `type` is one of `sales, popular-products, orders, cancelled, deliveries, inventory`; also `from, to, format=csv`.

### Main request bodies

`POST /orders`
```json
{
  "fulfillment_type": "delivery",
  "preferred_date": "2026-12-15",
  "time_slot": "08:00-10:00",
  "address": "Purok 3, Barangay Matiao, Mati City",
  "latitude": 6.9515, "longitude": 126.24,
  "contact_phone": "09171234567",
  "payment_method": "cash_on_delivery",
  "special_instructions": "Please clean the fish"
}
```

Rules:
- `payment_method` is `cash_on_delivery` (delivery only), `cash_pickup` (pickup only) or `simulated_gateway`.
- `time_slot` is one of `06:00-08:00, 08:00-10:00, 10:00-12:00, 13:00-15:00, 15:00-17:00, 17:00-19:00`.
- The preferred date must be on or after each item's catch date and within 2 days of it (freshness).
- A cart with several sellers creates one order per seller.

`PATCH /orders/{id}/status`: `{ "status": "seller_confirmed", "note": "…" }`. A note is required for `seller_rejected`.

`PATCH /deliveries/{id}`: `{ "status": "picked_up|out_for_delivery|delivered|failed", "remarks": "…" }`. Remarks are required for `failed`.

## Order and delivery lifecycle

```
pending ──► seller_confirmed ──► preparing ──► ready_for_pickup ──► out_for_delivery ──► completed   (delivery)
   │                │                 │               └──────────────────────────────► completed   (pickup)
   ├──► seller_rejected (seller, reason required)
   └──► cancelled  (customer while pending; seller/admin until preparing)

delivery_details: unassigned ─(admin assigns)─► assigned ─► picked_up ─► out_for_delivery ─► delivered
                                                                              └─► failed ─► out_for_delivery (retry)
```

Riders can only pick up once the seller has marked the order *ready*.
- Delivery `out_for_delivery` moves the order to `out_for_delivery`.
- `delivered` moves the order to `completed`, and cash on delivery is recorded as paid.
- `failed` returns the order to `ready_for_pickup`.
- Rejecting or cancelling an order releases the reserved quantity, marks a paid payment as refunded (a pending one as failed), and notifies the customer and seller.

## Checkout transaction (`OrderService::checkout`)

1. Validate the input and the cart; group items by seller; compute fees with the delivery-fee strategy.
2. `BEGIN`.
3. `SELECT … FOR UPDATE` on every availability row, in ID order to avoid deadlocks.
4. Re-check the remaining quantity. If it is short, return `409` and roll back.
5. Insert the order header and the item snapshots (name, price) through `OrderBuilder`.
6. Increase `quantity_reserved`.
7. Insert `delivery_details` (delivery orders) and `payments`.
8. Clear the cart.
9. Publish `OrderStatusChanged`. Observers write `order_status_history`, notifications and `audit_logs`.
10. `COMMIT`. If any step throws, everything rolls back.

## Design patterns (all used by real features)

| Category | Pattern | Classes | Used by |
|---|---|---|---|
| Creational | Factory Method | `Patterns/Creational/PaymentGatewayFactory` | Payment intent, simulate and webhook (`PAYMENT_MODE` picks `SimulatedPaymentGateway` or `PayMongoGateway`) |
| Creational | Abstract Factory | `Patterns/Creational/NotificationFactory` | `NotificationService`: builds in-app, email and SMS channels based on `MAIL_MODE` / `SMS_MODE` |
| Creational | Builder | `Patterns/Creational/OrderBuilder` | Checkout builds each order header and item snapshots before saving |
| Structural | Adapter | `Integrations/Maps/*Adapter`, `Integrations/Payments/*`, `Integrations/Email/*`, `Integrations/Sms/*`, `Integrations/Weather/*` | The app calls `geocode()`, `distanceInKm()`, `createPaymentIntent()`, `send()` and `current()` without knowing the provider |
| Structural | Decorator | `Patterns/Structural/AuditLoggingProductRepository` wraps `Repositories/ProductRepository` | `ProductController` writes; adds audit logging without changing the repository |
| Behavioral | State | `Patterns/Behavioral/OrderStateMachine` | Every order status change; rejects invalid transitions and wrong roles |
| Behavioral | Strategy | `DeliveryFeeStrategy` → `PickupFeeStrategy`, `FlatDeliveryFeeStrategy`, `DistanceBasedDeliveryFeeStrategy`; chosen by `DeliveryFeeCalculator` | Checkout quote and order creation |
| Behavioral | Observer | `OrderEventDispatcher` + `Observers/StatusHistoryObserver`, `CustomerNotificationObserver`, `SellerNotificationObserver`, `AuditLogObserver` | Order creation and every status change |

## External integrations

| API | Adapter | Status in this build |
|---|---|---|
| Maps | `OpenStreetMapAdapter` (Nominatim geocoding) + Leaflet in the browser; `GoogleMapsAdapter` optional | **Enabled** (OpenStreetMap, no key) |
| Payment | `SimulatedPaymentGateway` (HMAC-signed webhook); `PayMongoGateway` (test keys only) | **Simulated**: no real funds |
| Email | `LogEmailSender` → `storage/logs/mail.log`; `SendGridEmailSender` | **Internal** (logged, plus in-app notification) |
| SMS | `LogSmsSender` → `storage/logs/sms.log`; `TwilioSmsSender` | **Internal** (logged) |
| Weather | `OpenWeatherAdapter`; `UnavailableWeatherProvider` when no key is set | **Disabled until `WEATHER_API_KEY` is set**. Advisory only |

Private keys are read from `.env` by the PHP adapters and are never sent to the browser.

## Database changes vs. the supplied schema

- Added `products.fulfillment_options ENUM('both','delivery','pickup')` for the delivery/pickup filter.
- Added index `audit_logs(action, ip_address, created_at)` for login throttling.

Everything else matches the *Database Design and MySQL Schema Documentation* exactly.
