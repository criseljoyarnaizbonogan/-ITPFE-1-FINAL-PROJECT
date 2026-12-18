# IsdaDiretso

**A Fisherfolk-to-Consumer Seafood Pre-Ordering and Delivery Management System**

IsdaDiretso ("isda" = fish, "diretso" = direct) is a responsive web system that connects local fisherfolk and seafood sellers directly with consumers. Sellers post the catch they expect, with price, quantity, availability date and pre-order deadline. Customers reserve seafood ahead of time and choose delivery or pickup. Sellers, delivery riders and administrators manage each order until it is completed.

Built with **HTML5, CSS3, JavaScript, PHP 8 and MySQL**, following the project proposal and the *Step-by-Step Code and Database Implementation Guide*.

---

## Features

| Area | What works |
|---|---|
| Accounts | Customer registration, seller application ("Become a Seller"), login by email **or** mobile number, remember-me cookie, profile editing, password change, role-based access (customer, seller, delivery, admin) |
| Catalog | Product cards with image, price/unit, availability date, remaining supply and seller; search; filters for category, price range, availability date, seller, availability status and delivery/pickup option; sorting |
| Product details | Large image, description, seller info, every availability date with remaining quantity and pre-order deadline, min/max order, quantity selector, add to cart, customer feedback |
| Cart & checkout | Quantity edits, removal, delivery or pickup, preferred date and time slot, address with map pin (Leaflet + OpenStreetMap), live estimate of subtotal and delivery fee, payment method, special instructions. A cart with several sellers becomes one pre-order per seller |
| Orders | Transactional checkout that locks stock rows (`SELECT … FOR UPDATE`) so two customers cannot buy the same limited quantity; status state machine; status timeline; customer cancellation while pending; reservations released automatically on reject/cancel |
| Seller dashboard | Sales summary and 14-day chart, best sellers, low-supply alerts, incoming orders with confirm / reject (with reason) / prepare / ready / picked-up actions, product CRUD with image upload, archive/restore, supply and pre-order-deadline management per date |
| Delivery dashboard | Assigned deliveries, customer name and phone (tap to call/text), address and map, pickup location, schedule, cash to collect, picked up → out for delivery → delivered / failed attempt (with remarks), rider availability |
| Admin dashboard | Totals (users, active sellers, pending/completed orders, sales), sales chart, orders by status, needs-attention list, order monitoring, rider assignment and re-assignment, user management (create riders, block/activate, verify/reject sellers), listing approval, category CRUD, six reports with CSV export, support desk, announcements, audit log, weather advisory |
| Notifications & support | In-app notifications for every order event with read/unread state, mark all read, delete, filters; FAQ; support form that returns a **reference number**; customer-service contact details |
| Payments | Simulated gateway by default: payment reference, a "Pay now (test)" flow and an HMAC-signed webhook. No real money is processed. PayMongo adapter available in test mode only |

### The ten screens (proposal section 9.1)

| # | Screen | URL | Roles |
|---|---|---|---|
| 1 | Landing page | `/` | everyone |
| 2 | Registration & login | `/register`, `/login` | guests |
| 3 | Product catalog | `/catalog` | everyone |
| 4 | Product details | `/products/{id}` | everyone |
| 5 | Shopping cart & checkout | `/cart` | customer |
| 6 | Order tracking | `/orders`, `/orders/{id}` | customer (staff see their own orders) |
| 7 | Seller dashboard | `/seller` | seller |
| 8 | Delivery personnel dashboard | `/delivery` | delivery |
| 9 | Administrator dashboard | `/admin` | admin |
| 10 | Notifications & support center | `/notifications` (also `/support`) | logged-in users; FAQ/contact visible to guests |

Extra pages: a 404/error page and an "access denied" page.

---

## Requirements

- PHP **8.1+** with the `pdo_mysql`, `curl`, `fileinfo`, `mbstring` and `json` extensions (all enabled by default in WampServer/XAMPP)
- MySQL **8.0+** (MariaDB 10.6+ also works)
- Apache with `mod_rewrite` (WampServer/XAMPP), or the PHP built-in server for quick testing
- No Composer or npm packages are required. Leaflet and the Google Fonts are loaded from a CDN, so you need an internet connection for the map and fonts.

## Installation (WampServer / XAMPP on Windows)

1. **Get the code** into your web root:
   ```bash
   cd C:/wamp64/www          # XAMPP: C:/xampp/htdocs
   git clone https://github.com/jessapagutlan/IsdaDiretso.git isdadiretso
   ```
2. **Create the database.** Open phpMyAdmin (or MySQL Workbench) and import, in this order:
   1. `database/database_schema.sql` creates the `isdadiretso` database and all tables
   2. `database/seed.sql` adds the demo accounts, categories, products and sample orders

   Or from a terminal:
   ```bash
   mysql -u root -p < database/database_schema.sql
   mysql -u root -p < database/seed.sql
   ```
3. **Configure the environment.** Copy `.env.example` to `.env` and set your database login (WampServer/XAMPP default: user `root`, empty password):
   ```bash
   copy .env.example .env     # macOS/Linux: cp .env.example .env
   ```
4. **Open the site:** <http://localhost/isdadiretso/>. You can also use `http://localhost/isdadiretso/public/`. Both work: the root `.htaccess` forwards requests into `public/`.

   > If you get a 404 on every page except the home page, enable Apache's `rewrite_module` (WampServer: *Apache → Apache modules → rewrite_module*) and make sure `AllowOverride All` is set for your `www` folder.

### Quick start without Apache

```bash
php -S localhost:8080 -t public public/index.php
```
Then open <http://localhost:8080>.

## Demo accounts

All demo accounts use the password **`Password123!`**. The login page also has one-click demo buttons.

| Role | Email | Notes |
|---|---|---|
| Administrator | `admin@isdadiretso.test` | |
| Seller (verified) | `ramon@isdadiretso.test` | Mang Ramon's Catch: fish, squid, dried |
| Seller (verified) | `lorna@isdadiretso.test` | Lorna's Shellfish & Prawns |
| Seller (pending) | `pedro@isdadiretso.test` | Waiting for admin verification |
| Delivery rider | `jun@isdadiretso.test` | Has an assigned delivery |
| Delivery rider | `ella@isdadiretso.test` | |
| Customer | `ana@isdadiretso.test` | Has order history |
| Customer | `carlo@isdadiretso.test` | |

Seed dates are relative to the day you import `seed.sql`. Re-import it to refresh the demo availability dates.

## Try the full flow

1. **Customer:** log in as Ana → Browse Seafood → open a product → pick a date and quantity → Add to cart → Cart → choose delivery or pickup, a date and a time slot → Place pre-order → follow it on the tracking page. With *Online payment*, use "Pay now (test)".
2. **Seller:** log in as Ramon → Incoming orders → Confirm → Prepare → Ready.
3. **Admin:** log in as admin → Orders & delivery → Assign a rider.
4. **Rider:** log in as that rider → Picked up → Out for delivery → Delivered. The customer's timeline, notifications and payment status update at each step.

---

## Project structure

```
app/
  Config/            Env loader, PDO connection
  Core/              Router, Request, Response, Auth (session/cookie/bearer), Csrf, Validator, View
  Controllers/       API controllers (Auth, Category, Product, Cart, Order, Delivery, Notification, Support, Payment, Seller, Admin, Integration)
  Repositories/      ProductRepository (+ interface)
  Services/          OrderService (checkout transaction, status changes), CartService, DeliveryService, NotificationService, UploadService, AuditLogger
  Patterns/
    Creational/      PaymentGatewayFactory, NotificationFactory, OrderBuilder
    Structural/      AuditLoggingProductRepository (Decorator)
    Behavioral/      OrderStateMachine (State), delivery-fee strategies (Strategy), OrderEventDispatcher + observers (Observer)
  Integrations/      Adapters: Maps (OpenStreetMap/Google), Payments (Simulated/PayMongo), Email (log/SendGrid), Sms (log/Twilio), Weather (OpenWeather), Notifications channels
database/            database_schema.sql, seed.sql
public/              index.php (front controller), .htaccess, assets/ (css, js, img), uploads/
resources/views/     layouts/app.php, partials/, screens/ (the 10 screens + error pages)
routes/              api.php (REST endpoints), web.php (screens)
storage/logs/        php-error.log, mail.log, sms.log (git-ignored)
tests/api_test.php   End-to-end API test (95 checks)
docs/                API.md (endpoint catalog, patterns, security), Postman collection, screenshots/
```

Architecture: **presentation** (HTML/CSS/JS screens that call the API with `fetch`) → **application** (PHP controllers, services, patterns, adapters) → **data** (MySQL through PDO prepared statements).

## API

All endpoints are under `/api/v1` and return `{ "success": true, "data": …, "message": "…" }`, or `{ "success": false, "message": "…", "errors": { field: message } }` with a proper HTTP status (401, 403, 404, 409, 419, 422, 429).

- The browser uses the PHP session plus an `X-CSRF-Token` header.
- API clients use `Authorization: Bearer <token>`. Get a token with `POST /api/v1/auth/login` and `"issue_token": true`, or with `POST /api/v1/auth/api-tokens`.

The full endpoint catalog is in **[docs/API.md](docs/API.md)**. Import **`docs/IsdaDiretso.postman_collection.json`** into Postman.

## Testing

```bash
# reset demo data first, then (with the site running):
php tests/api_test.php http://localhost/isdadiretso/public
```
The script runs 95 checks:
- registration, login and validation
- role and ownership rules (customers, sellers and riders cannot reach each other's data)
- every CRUD resource
- cart rules and the checkout transaction
- a two-customer race for the last stock
- the order state machine and the full delivery flow
- the payment webhook signature check
- notifications, support, admin reports, token revocation, CSRF and login throttling

The UI was also tested in Chrome at desktop (1366 px), tablet (820 px) and phone (390 px) widths, with no JavaScript errors and no horizontal overflow.

## Configuration (`.env`)

| Key | Default | Purpose |
|---|---|---|
| `DB_*` | local | MySQL connection |
| `SESSION_SECURE` | `false` | Set `true` behind HTTPS |
| `SERVICE_AREA_*` | Mati City, Davao Oriental | Map center and weather location |
| `DELIVERY_FEE_MODE` | `distance` | `distance` (base + per km, max km) or `flat` |
| `MAPS_PROVIDER` | `openstreetmap` | `google` with `GOOGLE_MAPS_KEY` (key stays server-side) |
| `PAYMENT_MODE` | `simulated` | `paymongo` with an `sk_test_` key only |
| `MAIL_MODE` / `SMS_MODE` | `internal` | `internal` writes to `storage/logs/mail.log` / `sms.log`; `sendgrid` / `twilio` call the provider |
| `WEATHER_API_KEY` | empty | OpenWeather key; empty shows "not configured" |

**External API status in this build:** Maps uses OpenStreetMap/Leaflet (enabled; no key needed). Payment, email and SMS run in **simulated/internal mode**; the adapters for PayMongo, SendGrid and Twilio exist but are not enabled. Weather is **disabled until a key is added**. Do not claim a live integration in the documentation unless you configure it.

## Security

- Passwords: `password_hash` / `password_verify`.
- Sessions: regenerated on login and destroyed on logout. Cookies are HttpOnly and SameSite=Lax.
- Remember-me: a selector:validator cookie, with only the hash stored and the token rotated on each use.
- API tokens: only SHA-256 hashes are stored; tokens are revoked on logout and when an account is blocked.
- CSRF tokens on all state-changing browser requests.
- PDO prepared statements everywhere.
- Server-side validation on every endpoint. Output is escaped in PHP views and JS templates.
- Image uploads are checked by MIME sniffing, a 3 MB size limit and random file names; script execution is disabled in `uploads/`.
- Role **and** record-ownership checks are enforced in the backend.
- Login throttling: 5 failed attempts per IP lock logins for 15 minutes. Login errors are generic.
- Audit log of logins, product, order, delivery, admin and payment events.
- Payment webhooks require a valid HMAC signature.
- Secrets stay in `.env`, which is git-ignored.

## Notes and known limitations

- **Visual design.** The Figma file could not be opened during development. The interface follows the proposal's visual spec (section 9.2): deep ocean blue primary, teal secondary, coral accent, light background, Inter/Poppins sans-serif, and card/table dashboards. Design tokens are CSS variables at the top of `public/assets/css/app.css`, so colors and type can be changed in one place to match the Figma file.
- **Schema addition.** `products.fulfillment_options` (`both` / `delivery` / `pickup`) was added to support the proposal's "delivery or pickup option" filter. Update the ERD to include it.
- **Group size.** The proposal mentions six members; the task-assignment document notes the group has five. Update the member list after instructor approval.
- Delivery tracking is status-based with a map pin, not live GPS (proposal 5.2).
- Seafood supply depends on the catch. Sellers can reject a pre-order with a reason, and the reservation is released.

## License

Academic capstone project.
