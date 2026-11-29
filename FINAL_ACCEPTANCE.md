# Final acceptance and presentation handover

Release candidate | 29 November 2026

## Verified so far

| Check | Evidence / status |
|---|---|
| Phase 1–2 authentication and order baseline | User reported manual checklists passed. |
| Phase 3 REST/JWT | User's live test output: 15 checks passed and manual API status verification. |
| Phase 4 MongoDB mapping and recovery | Live checks passed; order #63 recovered after MongoDB restart; no duplicates. |
| Phase 5 async middleware | Real AMQP connection, durable queue; order #65 queued then delivered; created/completed/cancelled events and duplicate replay passed. Both RabbitMQ and MongoDB outages recovered in the running worker with ACK. |
| Phase 6 external API | HTTP 200, FX smoke passed and real order #69 stored `fx_reporting` in MongoDB. Live external outage not tested; simulated failure passed. |
| Phase 7 CI | User screenshot: 44/44 PHP syntax checks and 6/6 smoke suites locally; GitHub Actions green initial commit 65fdaee in 23 seconds, one deprecated runtime warning. |
| Phase 8 build-side checks | PHP 44/44, JS 4/4, smoke suites 6/6 passed in the final extracted source; PHP/JS/CSS/SQL/image files identical to Phase 7. |
| Phase 8 owner acceptance | Pending: rerun final live tests, check stock and final GitHub workflow. |

These are observed or reported earlier test outcomes, not a claim that a fresh install or final cloud job has already been executed. The final ZIP does not include a lockfile generated on the owner's PC. Include the existing tested lockfile for reproducibility.

## Final verification (owner's current installation)

Use existing working SQL and MongoDB data. No migrations. Open CMD in `C:\xampp\htdocs\talatrade-final`. Start the worker as described in INSTALLATION.md. Check the services first. Do not use real customer/payment information.

1. Record the stock of an in-stock demo product in admin Products. Log in as customer ID 2, add one unit to cart and place a COD order. Verify SQL stock drops by exactly one, a new order is Pending, and Transaction History shows `order.created`, available Frankfurter rates, original PHP amount and zero pending events. Record the new order ID. Check the customer cannot open the admin history.
2. Create a second demo order with one unit. Cancel it as admin or owning customer and verify the exact one-unit restoration. Complete the first order as admin; verify no additional stock deduction or restoration. A repeated status change must not change inventory. Check `order.completed` and `order.cancelled` in Transaction History and zero pending events. Verify catalog/checkout, account and admin product/order screens still work.
3. While all services are running and the queue is drained, stop the worker (Ctrl+C). Run each command separately. Keep Apache running. Stop on any failure and save output; do not reset data.

```bat
cd /d C:\xampp\htdocs\talatrade-final
C:\xampp\php\php.exe scripts\run_ci.php php-only
C:\xampp\php\php.exe scripts\setup_fx.php
C:\xampp\php\php.exe tests\fx_live.php
C:\xampp\php\php.exe tests\events_live.php
C:\xampp\php\php.exe tests\api_live.php
C:\xampp\php\php.exe tests\broker_live.php
```

`fx_live.php` checks the latest delivered creation event with successful FX metadata. `events_live.php` compares SQL and MongoDB snapshots and replays a delivered event; `api_live.php` checks read-only/negative mutation paths; successful status PATCH is verified through the browser; `broker_live.php` sends two genuine duplicate messages and checks one stored document. All require the supplied demo credentials and prior order creation/completion/cancellation. No other worker should be running during broker replay.

4. Restart the normal worker even if tests fail; check history and RabbitMQ queues after recovery. Confirm zero undelivered events with the following read-only query in phpMyAdmin:

```sql
SELECT COUNT(*) AS pending_events
FROM integration_outbox WHERE delivered_at IS NULL;
```

If pending count is nonzero, investigate rather than deleting anything. Earlier outage evidence can be reused; repeat outage tests only on a disposable local demo system if needed (see PHASE5_SETUP.md). Always restart stopped services. External API failure coverage is simulated, not a real provider outage.

5. Commit and push the Phase 8 update to the existing private repository (INSTALLATION.md section D). Confirm all steps of the latest GitHub Actions run pass. Expand PHP syntax, JS syntax and smoke suites; save screenshots. Verify `composer.lock` is tracked and the action-runtime warning addressed. The original run is already green, but the updated workflow remains unverified until this step passes.

## Release checklist

- [ ] Existing installation retains data and demo features.
- [ ] New COD order and FX event verified.
- [ ] Stock restored on cancellation and not restored on completion.
- [ ] All requested local CI and four live suites pass; setup_fx HTTP 200.
- [ ] Zero pending events, worker running, all local services restored.
- [ ] Latest GitHub workflow green and tested composer.lock preserved.
- [ ] Groupmate follows fresh-install guide on a separate machine or notes it has not been tested.
- [ ] Actual roles/contributions, final presentation and demo rehearsal complete.

## Presentation and demo plan

Use the existing Canva working draft; update external API slides to Frankfurter and CI slides to the actual GitHub run. The evidence folder beside the project contains selected original screenshots, not mock results. Keep evidence separate from the runnable project and private repo. Do not present a live payment integration or a claim of production readiness. Current draft: https://www.canva.com/d/lYRCM8WW4UN5JoL (access depends on sharing permissions).

Suggested presentation flow: project problem and objectives; integration architecture; SQL business transaction; JWT REST API; MongoDB nested mapping; RabbitMQ queue before/after processing and recovery; Frankfurter reporting; GitHub Actions; requirements summary and limitations. Use five core demonstration stations as appropriate to group size: customer/SQL, REST/JWT, RabbitMQ, MongoDB/Frankfurter, CI/testing. Assign actual presenters and contributions rather than inventing names or claiming equal work.

Live demonstration: start all services and worker beforehand. Log in as customer, create a COD order, inspect admin Transaction History and expand FX data; show RabbitMQ queue/ACK and MongoDB document; use a prepared unauthorized API request to show 401/403; open successful GitHub Actions job. For a queue demonstration, stop worker, create a demo order, run `scripts/event_worker.php --once --publish-only`, show Ready message in RabbitMQ, then resume worker and refresh history. Avoid intentionally taking services down during a short presentation unless rehearsed. Use saved recovery evidence if live network or time is limited. Keep all secrets off screen.
