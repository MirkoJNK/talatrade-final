# Phase 6 — Frankfurter external API (Windows/XAMPP)

This release supersedes the uninstalled Stripe proposal. Use it on the verified Phase 5 installation. No changes to customer/admin pages, checkout, payment options, order prices, inventory, SQL schema, JWT, RabbitMQ topology or Composer requirements. No registration, API key or additional service. The existing PHP cURL extension is required for HTTPS rate requests.

## Upgrade

1. Ensure the Phase 5 worker has drained pending events, then stop it using Ctrl+C. Log out, export the SQL database and back up the project outside `htdocs`.
2. Stop Apache. Extract this ZIP and merge the contents of `talatrade-final` into `C:\xampp\htdocs\talatrade-final`, replacing files when prompted. Preserve `includes/vendor`, `composer.lock`, local product images and the JWT key outside htdocs. Start Apache. Keep MariaDB, MongoDB and RabbitMQ running.
3. **No SQL import or migration. Do not use the old Stripe Phase 6 ZIP.** If you already installed the Stripe build, restore the verified Phase 5 backup before following this guide.
4. In CMD:

```bat
cd /d C:\xampp\htdocs\talatrade-final
C:\xampp\php\php.exe --ri curl
C:\xampp\php\php.exe scripts\setup_fx.php
C:\xampp\php\php.exe tests\fx_smoke.php
```

The setup command makes a genuine HTTPS GET request. Expect `PASS Frankfurter HTTPS request, HTTP 200, validated PHP currency pairs` and the dated rates. If cURL is missing, uncomment the existing `extension=curl` line in php.ini, save and restart Apache. If HTTPS fails, inspect the exact error (check CA configuration for a certificate error); never disable certificate verification. Do not use a browser URL with `utm_source` appended.

5. Start the worker and keep its CMD open:

```bat
C:\xampp\php\php.exe scripts\event_worker.php
```

## Verify live integration

- Login http://localhost/talatrade-final/login.php as customer ID `2`, password `TalaTrade-Customer-Local!`. Create a new COD order. Existing prices and order flow must remain unchanged. The worker should print `PUBLISHED`, `FX <event ID> available`, then `ACK`.
- Login as admin ID `1`, password `TalaTrade-Admin-Local!`. Open http://localhost/talatrade-final/admin_events.php. Filter by the new order ID and expand **View event document**. The new top-level `fx_reporting` object contains provider, base currency, status, rate basis, fetch timestamp and USD/EUR quotes (rate, observation date and estimated amount). Original PHP total must match the order. Confirm zero pending events. Existing historical events have no FX metadata and are not backfilled.
- Open a second CMD in the project directory and run `C:\xampp\php\php.exe tests\fx_live.php`. This read-only check validates the latest delivered creation event, broker publication, original SQL/MongoDB mapping and stored conversion. Run `tests/events_live.php` and `tests/api_live.php` to verify the prior integrations. Stop the worker before running `tests/broker_live.php`, then restart it afterwards.
- `tests/fx_smoke.php` includes deterministic malformed JSON and simulated API-outage checks. An optional live outage test on your isolated development PC: stop the worker, disconnect Internet (keep local network/services usable), restart worker, create a new COD order. The worker must still ACK and history must show `fx_reporting.status: unavailable`. Reconnect Internet, restart worker to clear its short failure cache and create another order; expect available. Do not disable TLS or alter Windows firewall. If local networking is affected, reconnect and use the simulated failure test instead.

## Architecture and limitations

The worker requests `https://api.frankfurter.dev/v2/rates?base=PHP&quotes=USD,EUR` using cURL with TLS peer/host validation, no redirects, 2s connect/4s total timeout and bounded response. Only currency codes are sent; no customer, order, or payment information leaves the system. Validated JSON observations are cached in the worker for five minutes; failures are briefly cached for 15 seconds. The original SQL event remains authoritative and unchanged. MongoDB's existing idempotent insert stores the optional reporting enrichment before SQL delivery marking and AMQP acknowledgment. Replay cannot overwrite a stored snapshot. Phase 4 regression tests now compare the original SQL snapshot separately from the optional FX metadata and verify replay preserves that metadata. No new tables or UI are needed.

The amounts are **indicative reporting estimates**, calculated from the latest published rates at processing time, not live bank quotes, historic transaction-date rates, settlement amounts or actual foreign currency payments. They are rounded to two decimal places. The rate dates can differ across currencies. If the service fails, the event is delivered with explicit unavailable status, no invented rates and no retroactive enrichment. Subsequent orders can receive rates once the provider recovers. Existing COD and demo payment behavior is untouched. The public API has no key and may be rate limited or unavailable. Documentation: https://frankfurter.dev/.

Build verification: PHP and JS syntax, all six database-free smoke tests passed. The development environment lacks PHP cURL, mysqli, MongoDB and a running RabbitMQ, so the real HTTPS request, local delivery and database integration must still be verified by the user. Not production payment software.
