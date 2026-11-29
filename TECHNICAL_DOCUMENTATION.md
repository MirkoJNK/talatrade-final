# TalaTrade — Technical documentation

IT 3206N Integrative Programming and Technologies | Group 8 | Final release candidate

## Purpose and scope

The project extends an existing general-merchandise shopping and inventory application to demonstrate communication between a frontend, backend, relational and document databases, middleware and an external service. Customer functions include catalog, cart, checkout, order history and cancellation; administrators manage products, discounts, orders and transaction history. The final integration is Frankfurter, not Stripe or PayMongo. Checkout retains PHP pricing and existing payment options; QR is a demo only.

## Architecture

```text
 Browser (customer / administrator)
       | PHP forms + JWT-protected JSON REST API
 Apache / PHP business logic
       | SQL transaction: order + lines + stock + outbox
 MariaDB (source of truth)
       | CLI worker publishes event ID with broker confirmation
 RabbitMQ durable queue
       | CLI worker polls, reads authoritative SQL snapshot
       +---- HTTPS GET to Frankfurter (PHP -> USD / EUR)
       |     validates and maps rate metadata (or unavailable)
       v
 MongoDB order_events (idempotent insert)
       | SQL delivered_at update, then AMQP ACK
       v
 Admin Transaction History via JWT-protected GET /events
```

PHP and JavaScript CI is separate: Git push / pull request -> GitHub Actions -> PHP 8.4 + Node.js 22 + Composer -> lint and six smoke suites -> pass or fail. No deployment is automated.

## Data and integration design

| Component | Responsibility |
|---|---|
| MariaDB `talatrade_final` | Users, roles, products, discounts, orders, orderlines and integration_outbox; transactional authoritative state. |
| MongoDB `talatrade_events.order_events` | Nested event snapshots, indexed by time and order; no fabricated history for pre-integration orders. |
| RabbitMQ `talatrade.order_events.v1` | Durable classic queue with persistent versioned event-ID envelopes. |
| RabbitMQ `talatrade.order_events.invalid.v1` | Dead-letter queue for malformed/unknown messages. |
| Frankfurter | Public REST endpoint for dated PHP-to-USD/EUR exchange rates; reporting only. |

Relationships: users reference roles; orders reference users and optionally discounts; orderlines reference orders and products. Product/discount deletion is restricted if referenced. Orders/lines and stock changes are written together with the outbox. `inventory_committed` identifies new orders for which cancellation can safely restore stock; legacy records require reconciliation. Cart quoting checks current prices and quantities; arithmetic uses integer cents. Cancel restores stock once, completion does not. Valid transitions are Pending to Completed or Cancelled. Reordering builds a cart, not a duplicate order.

### SQL-to-document mapping

The outbox stores `event_id`, `order_id`, `event_type`, JSON `payload`, `created_at`, `delivered_at`, `broker_published_at` and `broker_publish_count`. Each event has a stable 32-character ID. The broker carries only the ID and envelope version; the worker retrieves the canonical event from SQL.

| Relational data | MongoDB representation |
|---|---|
| event ID/type | `_id`, `event_type`, `schema_version`, `source` |
| timestamp | `occurred_at` BSON UTCDateTime (API serializes UTC) |
| actor | `actor.user_id`, `actor.role` |
| order/customer/status/payment | `order.id`, `customer_id`, `status_before`, `status_after`, `payment_method` |
| total | `order.total.amount` decimal string, `currency` PHP |
| orderlines joined to products | nested `order.items[]` with line/product ID, name, quantity, line total and inventory delta |
| external rates | `fx_reporting` with provider, base, purpose, rate basis, status, fetched_at and per-currency quotes/rate dates/estimates |

The three event types are `order.created`, `order.completed` and `order.cancelled`. In Phase 6 order #69, the user observed a PHP 5.00 COD order with USD 0.08 and EUR 0.07 indicative equivalents, provider Frankfurter, status available and `rate_basis: latest_at_processing`. The API-supplied rates in that snapshot were 0.015694 and 0.014307 dated 29 November 2026. These are recorded demonstration observations, not current rates or actual currency payments.

### Asynchronous reliability

The HTTP checkout does not contact RabbitMQ, MongoDB or Frankfurter for event delivery. SQL commits the outbox with the order and inventory. The worker confirms publication before marking it in SQL, polls the main queue with `basic_get`, writes MongoDB idempotently, sets `delivered_at`, then acknowledges. This explains why the management dashboard may show zero registered consumers even while the polling worker runs. Pending published rows can be republished after 120 seconds; transient failures requeue and retry after a short delay. Bad/unknown IDs are dead-lettered. At-least-once transport with idempotent document storage is not exactly-once delivery. Stable IDs protect the MongoDB snapshot on replay. No automated dead-letter replay or maximum transient retry count is provided.

### External API

`GET https://api.frankfurter.dev/v2/rates?base=PHP&quotes=USD,EUR` via PHP cURL. HTTPS certificate/host verification enabled, redirects disabled, 2-second connection and 4-second total timeout, bounded response. Currency codes only are sent, never customer details or order data. Validated observations are cached in the worker for five minutes (failure cache 15 seconds). On failure the event is delivered with explicit unavailable metadata rather than invented rates. No old events are backfilled. Estimates use rates at processing, not transaction-date or live bank settlement rates. See `includes/exchange_rates.php`.

## Custom REST API

Base: `http://localhost/talatrade-final/api/v1/`. JSON bodies require `Content-Type: application/json`. Resource endpoints require `Authorization: Bearer <token>`; token issuance endpoints authenticate by credential or an authenticated session plus form token.

| Method and path | Access and behavior |
|---|---|
| POST /auth/login | user_id and password -> 15-minute JWT |
| POST /auth/session | authenticated PHP session + form_token -> session-bound JWT |
| GET /me | authenticated identity |
| GET /products | product list, category/search/limit/offset; customer sees in-stock products |
| GET /products/{id} | authorized product detail |
| GET /orders | customer owns orders; administrator sees all |
| GET /orders/{id} | authorized order and lines |
| PATCH /orders/{id}/status | body {"status":"Completed"} or {"status":"Cancelled"}; only admin completes, customer cancels own eligible pending orders |
| GET /events | admin-only transaction events, optional order_id/limit/offset and pending count |

Typical responses: 200 success, 400 malformed input, 401 missing/invalid token or credentials, 403 forbidden role/action, 404 unavailable resource, 405 unsupported method, 409 order conflict, 503 integration unavailable. Product catalog loads via API; admin status updates use PATCH; not every PHP page is migrated to REST.

## Security and boundaries

Password hashing, login session rotation, form/CSRF tokens, role and ownership checks, prepared statements for parameterized data, input validation, transactional inventory and restricted file uploads. JWT uses fixed HS256 profile, random local 256-bit key, issuer/audience/expiry and account-stamp checks; browser-issued tokens bind to session. Standalone API tokens expire after 15 minutes and have no logout revocation list. No refresh tokens. External rate API uses HTTPS. Local SQL/AMQP/MongoDB and browser HTTP are not production TLS deployments. Demo credentials, localhost binding, manual worker startup and no full security audit mean this should remain isolated. Production would require HTTPS everywhere, least-privilege credentials, TLS/service authentication, monitoring, secure key management and reviewed auth/deployment. No real payment provider is configured. Do not use the demo QR for real payments.

## Source map

| Location | Purpose |
|---|---|
| root admin_*.php / user_*.php, login.php, payment.php | Existing PHP frontend and forms |
| includes/auth.php, database.php, orders.php | Authentication, SQL connectivity, shared business rules |
| includes/api.php, jwt.php; api/v1/; js/ | REST routing, tokens and frontend API requests |
| includes/events.php, exchange_rates.php, broker.php | Mapping, MongoDB, FX, broker protocol |
| scripts/event_worker.php | CLI publisher + polling consumer |
| scripts/setup_*.php | Integration setup and connection probes |
| tests/*_smoke.php, tests/*_live.php | Offline checks and actual service integration checks |
| .github/workflows/ci.yml, scripts/run_ci.php | Automated quality gate |
| im2_talatrade.sql, migrations/ | Fresh sanitized demo seed and historical migrations |

## Requirements traceability

| Professor's requirement | Implementation | Evidence before Phase 8 |
|---|---|---|
| Fully integrated application | Existing frontend, PHP backend and services | Successful checkout and admin history |
| At least one custom RESTful API | /api/v1/ | 15 live API checks passed, prior PATCH demonstrated |
| Read/write SQL and NoSQL | MariaDB + MongoDB | Creation/completion/cancellation event tests passed |
| Complex data mapping | Nested order snapshot from SQL and FX JSON | Expanded order #69 document |
| Message broker for async tasks | RabbitMQ worker and outbox | Ready 1 -> 0, ACK, duplicate replay and outage tests |
| At least one external API | Frankfurter HTTPS REST | HTTP 200 setup and live order #69 |
| Token-based endpoint protection | JWT and role/ownership checks | Missing/invalid token 401; forbidden action 403 |
| Basic CI pipeline | GitHub Actions | Green initial run, 23 seconds, commit 65fdaee |
| Collaboration | Group demonstration and division of responsibilities | Actual contributions should be recorded by the group; not claimed automatically. |

The project overview also expects secure intersystem communication. JWT and external HTTPS were verified; local-only service transport is not a claim of full encrypted interservice communication. See FINAL_ACCEPTANCE.md for evidence and remaining release checks.
