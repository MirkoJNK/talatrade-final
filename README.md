# Phase 7 — Automated CI and quality assurance

Use [PHASE7_SETUP.md](PHASE7_SETUP.md) for the current QA and GitHub publishing instructions. The workflow runs PHP/JavaScript syntax validation, Composer dependency checks and all six database-free smoke suites. Application behavior and the database schema are unchanged from Phase 6 (Frankfurter). Do not rerun any migrations on an existing Phase 6 installation. Actual hosted CI verification requires publishing to GitHub and observing a successful Actions run. Earlier sections below are historical.

---

# Phase 6 — External currency API

Use [PHASE6_SETUP.md](PHASE6_SETUP.md) for the current upgrade and acceptance instructions. This release adds Frankfurter reporting metadata to new MongoDB events via the existing RabbitMQ worker; no application UI, checkout, SQL schema, or payment changes. No Stripe or PayMongo account is needed. Keep the local Phase 5 Composer installation. Earlier instructions below are historical.

---

# Phase 5 — RabbitMQ asynchronous middleware (historical)

Use [PHASE5_SETUP.md](PHASE5_SETUP.md) for the historical Phase 5 installation and verification instructions. The remaining README contains historical phase descriptions, not the current upgrade path. Do not re-run older migrations against an upgraded database.

Phase 5 removes synchronous MongoDB writes from web checkout and status updates. SQL order and outbox commit together. A CLI worker polls pending SQL events, publishes persistent ID envelopes to a durable RabbitMQ queue with publisher confirms, then fetches messages and reads the authoritative event from SQL. MongoDB is updated idempotently before marking delivery in SQL and acknowledging the AMQP message. Rejected malformed/unknown IDs are dead-lettered; transient errors are requeued and retried. This is at-least-once delivery, not exactly-once transport. Run the worker continuously during the demo. The `retry_events.php` compatibility command now performs one worker cycle, not a direct MongoDB write.

**Existing Phase 4 installation:** only import `migrations/phase5.sql`. Fresh install: the seed already includes all Phase 5 columns. Keep your JWT key outside the project, install Composer dependencies, initialize MongoDB and RabbitMQ, then start the worker. Do not reimport the seed into your existing database.

Status: source implementation and database-free smoke tests completed; live RabbitMQ, SQL, MongoDB and browser tests require your local setup. Local demo only.

---

# Phase 4 historical notes (superseded by Phase 5)

For an existing verified Phase 3 installation:

1. Back up the project outside htdocs and export your `talatrade_final` SQL database. Log out, stop Apache, merge this ZIP's `talatrade-final` contents into your current directory. Keep the JWT key outside htdocs.
2. Install MongoDB Community Server 8.0 (Windows x64 MSI, service, localhost only), optionally Compass. Install official MongoDB PHP extension matching your PHP version/build/thread safety/architecture. For XAMPP PHP 8.4, confirm with `C:\xampp\php\php.exe -i | findstr /I "Thread Architecture Compiler"`. Copy `php_mongodb.dll` to `C:\xampp\php\ext`, add `extension=php_mongodb.dll` to `C:\xampp\php\php.ini`, restart Apache. Verify `C:\xampp\php\php.exe --ri mongodb`.
3. In phpMyAdmin, select `talatrade_final`, import `migrations/phase4.sql` only. Never reimport the seed into an existing database. Fresh installs only: the SQL seed already contains the outbox table.
4. In CMD: `cd /d C:\xampp\htdocs\talatrade-final`, then `C:\xampp\php\php.exe scripts\setup_mongo.php` and `C:\xampp\php\php.exe tests\events_smoke.php`.
5. Create two new customer orders with COD; complete one and cancel the other as admin. Check admin Transaction History and expand event documents. Run `C:\xampp\php\php.exe tests\events_live.php` and existing Phase 3 regression tests. Demo admin ID 1 / `TalaTrade-Admin-Local!`; customer ID 2 / `TalaTrade-Customer-Local!`.
6. Outage test: stop only MongoDB service, create a new COD order, verify SQL order/stock and pending outbox row. Restart MongoDB, run `C:\xampp\php\php.exe scripts\retry_events.php` until pending count is zero, then run it again; no duplicate events. Check Transaction History.

SQL remains authoritative. `integration_outbox` is inserted in the same transaction as orders and inventory. After SQL commit, delivery is attempted to MongoDB (`talatrade_events.order_events`) via idempotent upsert by `_id`. Failed deliveries remain pending for manual retry (100 events per run); no RabbitMQ or autonomous background process yet. MongoDB events are not retroactively fabricated; only actions performed after Phase 4 are logged. Existing orders can produce new status events, subject to Phase 2 legacy cancellation rules. The API `GET /api/v1/events?order_id=...&limit=25&offset=0` is JWT-protected and admin-only. Amounts are exact decimal strings, times BSON UTCDateTime, IDs and quantities integers, products nested with inventory deltas. History displays UTC. No payment secrets, passwords or addresses are included. Local defaults are `mongodb://127.0.0.1:27017` and `talatrade_events`; override via server/CLI environment `MONGO_URI` and `MONGO_DB`. Use matching settings for both. Local-only demo; production requires database credentials/TLS, least privilege and retention/monitoring policies. Do not expose MongoDB to other networks.

Verification status: PHP/JS syntax and database-free tests can be run without MongoDB; actual MariaDB/MongoDB/API/outage checks require the local installation. Older phase instructions below are historical.

---

# TalaTrade

An Inventory and Online Shopping System for General Merchandise Stores.

The original PHP/MySQL customer and admin interfaces have been retained. This is the Phase 5 development baseline for the Integrative Programming final project, not a production-ready release.

## Upgrade from verified Phase 2 (Windows / XAMPP)

1. Log out. Back up the current project and export `talatrade_final` to a location outside `htdocs`.
2. Stop Apache, leave MySQL running, and merge the contents of the release's `talatrade-final` folder into `C:\xampp\htdocs\talatrade-final`, replacing files. Keep additional local product images.
3. **Do not import any SQL file.** Phase 3 has no schema changes. Your corrected Phase 2 foreign keys and existing accounts, orders and stock remain in place.
4. Open Command Prompt and run `cd /d C:\xampp\htdocs\talatrade-final`, then `C:\xampp\php\php.exe scripts\setup_jwt.php`. This creates a random 256-bit signing key at `C:\xampp\talatrade-jwt.key`, outside the web root; it does not overwrite an existing key. Do not share or commit it. For another installation, configure `TALATRADE_JWT_SECRET` as 64 random hex characters in the PHP server environment and keep it private.
5. Start Apache, then log in as usual. The customer catalog now loads using the protected API; admin order status changes use PATCH.
6. Run `C:\xampp\php\php.exe tests\jwt_smoke.php` and `C:\xampp\php\php.exe tests\api_live.php` in that same folder. The live test expects the original local demo credentials and is read-only (its PATCH requests are deliberately forbidden). If you changed the passwords, update the local test inputs without committing credentials.

## Upgrade from Phase 1 (Windows / XAMPP)

1. Log out of TalaTrade. Stop Apache in XAMPP while updating files. Keep MariaDB running.
2. In phpMyAdmin select `talatrade_final` and Export (Quick, SQL) to a backup outside the web root. Back up the current project folder outside `htdocs`.
3. Extract this release and copy the contents of `talatrade-final` into your existing `C:\xampp\htdocs\talatrade-final` folder, replacing files when prompted. Preserve any additional local product images.
4. Select the existing `talatrade_final` database in phpMyAdmin, click Import and import `migrations/phase2.sql` once. Do NOT import `im2_talatrade.sql` again. Stop if migration reports an error.
5. Start Apache again, then sign in with your existing accounts.

Fresh install only: use the instructions below; the seed already includes the corrected Phase 2 schema. Phase 3 still requires JWT key setup.

## Run locally (Windows / XAMPP)

1. Keep the original project and database as backups. Extract the `talatrade-final` folder to `C:\xampp\htdocs\talatrade-final`.
2. Start Apache and MySQL in XAMPP. Open `http://localhost/phpmyadmin/`.
3. Create a **new, empty database** named `talatrade_final`. Select it, choose Import, and import `im2_talatrade.sql` from this project. Do not import into your existing database.
4. Open `http://localhost/talatrade-final/login.php`.
5. Generate the JWT key using step 4 of the Phase 3 upgrade instructions before using the catalog.
6. If your MySQL host, port or credentials differ from XAMPP defaults, configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` in the server environment (or adjust the local connection in `db.php` without committing secrets).

Local demo logins only:

| Role | User ID | Password |
|---|---|---|
| Admin | 1 | `TalaTrade-Admin-Local!` |
| Customer | 2 | `TalaTrade-Customer-Local!` |

The seed is for a fresh demo database only. Historical account names, addresses and phone numbers were replaced or removed, and their old passwords were replaced with random inaccessible passwords. IDs and roles were kept to preserve existing order references. Never deploy the demo credentials or root database configuration. Do not use real payment data or make real payments using the legacy QR image.

## Phase 1 changes

- Password hashing for registration and verification for login; seed uses hashes and the password column allows 255 characters.
- Customer-only public registration; no role selection or automatic authentication on account creation.
- Shared session/role guard on all 12 admin and customer pages; database role checked on each request.
- Login regenerates the session ID, and logout clears it. Login and registration forms have CSRF tokens.
- Environment-aware MySQL connection, UTF-8 and generic connection error.

## Verification

Run `C:\xampp\php\php.exe tests\auth_smoke.php` from the project directory (or `php tests/auth_smoke.php` when PHP is on PATH). This tests session helpers, fixture passwords and static presence of role guards, not actual database requests.

Phase 1 manual browser checks (reported passed by the user):

1. Admin ID 1 logs in and opens all admin pages.
2. Customer ID 2 logs in and opens the catalog, cart and account pages.
3. While logged in as customer, open `admin_product.php`, `admin_order.php`, `admin_discount.php`, `admin_orderline.php` and `admin_home.php` directly; expect HTTP 403.
4. While logged in as admin, open `user_cart.php`; expect HTTP 403.
5. Log out and visit an admin page; expect redirect to login.
6. Register a new customer, receive a user ID, then sign in. Confirm `roleID = 2` and a hashed password in phpMyAdmin. Wrong password must fail.
7. Confirm a missing or invalid form token is rejected on login and registration.
8. Confirm the original catalog and product images still appear.

## Final project roadmap

- [x] Phase 1: local baseline and authentication hardening (user reported all acceptance checks passed).
- [x] Phase 2: transactional checkout, order ownership, stock management, input and upload validation, broader CSRF protection (user reported verification passed after correcting foreign key names).
- [ ] Phase 3: custom RESTful API, token-based API authentication and frontend integration (implementation and local Apache negative-path tests passed; XAMPP database/browser acceptance pending).
- [ ] Phase 4: MongoDB read/write and structured SQL-to-NoSQL event mapping.
- [ ] Phase 5: RabbitMQ message broker, background worker, retries and idempotency.
- [ ] Phase 6: Frankfurter external REST API reporting enrichment (implemented; live verification pending).
- [ ] Phase 7: GitHub Actions CI and quality assurance.
- [ ] Phase 8: final verification, documentation and presentation evidence.

The original README described payment webhooks, geocoding, email notifications and dynamic QR codes; these were not found as working integrations in the supplied PHP source. None are claimed as complete here. Phase 2 addresses the checkout, cancellation, stock and product upload issues. No public deployment or live payment is recommended at this stage.

## Phase 2 changes and acceptance tests

Cart and checkout use current server-side prices and stock. Checkout creates the order, its own order lines and stock deductions in one transaction; failures roll back. Monetary arithmetic uses integer cents. Cart operations do not reserve inventory. Pending orders created in Phase 2 restore stock once on cancellation, and cancelled or completed orders cannot transition again. Legacy orders are kept, but their stock cannot safely be inferred; legacy cancellation is blocked until manual reconciliation. Historical orphan lines, if any, are not attached to new orders. Admin order and order-line deletion is disabled; product and discount deletion is restricted by foreign keys. Reorder adds products to the cart at current prices rather than duplicating a historical transaction. Admin stock updates detect stale quantities. Product uploads accept JPG/PNG/WebP only, with randomized names and a 5 MB limit. Mutating cart, checkout, account, order, product and discount forms require CSRF tokens.

The old static QR image and unverified proof/ID upload controls are not exposed in checkout. QR is a labeled demo option only; no money is processed or verified. Senior/PWD eligibility is not automatically granted; discount ID 1 is blocked until verified eligibility is implemented. Existing shipping form was not part of the active checkout and now redirects to cart. No external API or JWT is claimed in Phase 2.

Manual verification (use demo data only):

1. Log in as customer; choose a product with at least 5 units. Record its product ID, quantity and price in phpMyAdmin. Add 2 to cart, visit payment, return to cart: stock must stay unchanged.
2. Submit COD order. Check one new Pending order, two units on its own order line, and stock reduced by exactly 2. Refresh confirmation: no duplicate order.
3. Cancel this new order from Account. Confirm status Cancelled, total retained and exact stock restoration. A second cancellation must not restore more stock.
4. Try a quantity above available stock; it must fail. Use two independent sessions to attempt competing orders for the last unit; only one should succeed.
5. Create a second order and complete it in admin Orders. It must remain completed; no stock restoration. Reorder from customer Account and confirm products return to cart, without creating an order.
6. Verify a valid numeric demo discount (e.g. 2 = 10%), invalid code rejection, and QR demo labeling. No real payment or ID upload.
7. In admin Products, verify zero-stock products remain editable; negative stock and executable uploads must be rejected. Verify a referenced product or discount cannot be removed.
8. Repeat login, role access and logout checks from Phase 1.

CLI checks: `C:\xampp\php\php.exe tests\auth_smoke.php` and `C:\xampp\php\php.exe tests\order_smoke.php` from the project folder. These are helper/source smoke tests, not live database integration tests. Phase 2 live verification was subsequently reported passed by the user.


## Phase 3: Custom RESTful API and JWT

Base URL: `http://localhost/talatrade-final/api/v1/`. JSON request bodies require `Content-Type: application/json`. All resource endpoints require `Authorization: Bearer <access_token>`. No cross-origin access is enabled. The two token issuance endpoints necessarily operate without a pre-existing bearer token: one verifies credentials; the other verifies an existing PHP session and its CSRF token.

| Method | Path | Purpose |
|---|---|---|
| POST | `/auth/login` | Exchange `user_id` and `password` for a 15-minute access token |
| POST | `/auth/session` | Exchange existing authenticated PHP session and `form_token` for a session-bound JWT |
| GET | `/me` | Current authenticated user ID and role |
| GET | `/products` | Product list; optional `category`, `search`, `limit`, `offset` |
| GET | `/products/{id}` | Product details |
| GET | `/orders` | Customer's own orders, or all orders for admin; `limit`, `offset` |
| GET | `/orders/{id}` | Authorized order and its lines |
| PATCH | `/orders/{id}/status` | `{"status":"Completed"}` or `{"status":"Cancelled"}`; only admins can complete, customers can cancel only their own eligible pending orders |

The API maps SQL fields into JSON resource objects. IDs and quantities are integers; currency amounts from SQL are decimal strings (currency PHP). Products are paginated at up to 100 per response. The API returns JSON errors with `error.code` and `error.message`, and appropriate HTTP status codes (400, 401, 403, 404, 405, 409, 413, 415, 500, 503).

The JWT implementation is a small dependency-free fixed HS256 profile: cryptographically random signing key, HMAC signature checked in constant time, issuer/audience, issue/expiration timestamps, account ID and role checks, and an HMAC account stamp invalidating access if the password hash or role changes. The browser uses a CSRF-protected session exchange; the resulting token is stored only in JS memory and is invalid after logout/session rotation. Standalone credential-issued API tokens are not session-bound and expire after 15 minutes; they do not have a logout revocation list. No refresh tokens. Do not expose this local development service to the public internet: production requires HTTPS, login throttling, a reviewed JWT library/security assessment, secret management and a least-privilege SQL account. The demo uses the existing XAMPP database settings.

The existing PHP login, checkout, cart, customer order cancellation and other management pages remain unchanged in architecture. The catalog uses actual HTTP GET requests, and admin order updates use PATCH through the shared Phase 2 transaction service. Admin HTML forms still support non-JS fallback, which is session/CSRF protected. The API is not a complete replacement for all PHP pages. NoSQL, message broker, external API and CI are later phases.

### Phase 3 local acceptance

- Run the JWT smoke test and read-only live API test above. Both must print PASS, and the cross-account checks should not be skipped when demo historical orders exist.
- In Chrome, sign in as customer, open F12 > Network > Fetch/XHR and reload the home page. Expect POST `auth/session` 200, GET `products` 200. Open the product response to see mapped JSON; do not share the Authorization header or access token. Test search and category filters, add-to-cart and product detail navigation.
- Place a new demo COD order. Log out, sign in as admin, open Orders, filter Pending, find the new order and update to Completed. The Network panel should show PATCH `orders/{id}/status` with HTTP 200. Confirm customer sees Completed and the stock remains correctly deducted. Create and cancel a separate new order to verify stock restoration through admin PATCH. Repeat Phase 2 checks if anything regresses.
- Open `http://localhost/talatrade-final/api/v1/products` directly in the browser address bar. Even with a PHP login cookie, the resource must return HTTP 401 JSON because no Bearer header is supplied.

Local build evidence: PHP syntax checks, JavaScript syntax checks, auth/order/JWT smoke tests, Apache routing and negative-path HTTP tests passed in the development container. There is no MariaDB server or mysqli PHP extension in that container; authenticated database-backed requests and the complete browser workflow still need XAMPP testing.
