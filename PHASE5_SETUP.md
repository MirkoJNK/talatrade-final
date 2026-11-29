# TalaTrade — Phase 5 installation and acceptance (Windows/XAMPP)

## Before updating

- Phase 4 verified: keep Apache, MariaDB, MongoDB and your existing JWT key. Do not delete existing data.
- Export `talatrade_final` in phpMyAdmin and copy the current project outside htdocs. Log out and stop Apache during file replacement.
- Use a single local TalaTrade database and RabbitMQ instance. Never expose demo credentials, AMQP, SQL or MongoDB to another network. No production TLS or HA in this classroom release.

## Install dependencies

1. Install Erlang/OTP 28 for Windows x64: https://www.erlang.org/downloads/28 (choose a current 28.x Windows x64 installer). Install as administrator using default options.
2. Install RabbitMQ 4.4.x Windows installer: https://www.rabbitmq.com/docs/install-windows. Compatibility matrix: https://www.rabbitmq.com/docs/which-erlang. Keep the Windows service enabled. In admin CMD run `sc query RabbitMQ`; it should report RUNNING. Do not install a second instance if you have RabbitMQ already.
3. For the management dashboard, open **RabbitMQ Command Prompt (sbin dir)** as administrator from Start and run `rabbitmq-plugins.bat enable rabbitmq_management`. Visit http://localhost:15672 (local default user/password `guest`/`guest`). If CLI authentication fails, consult the Windows cookie synchronization instructions in the official guide. Never enable remote guest access. If Windows Firewall prompts, don't grant public network access.
4. Install Composer: https://getcomposer.org/download/ (Windows Composer-Setup.exe); select `C:\xampp\php\php.exe`. Open a NEW CMD and check `composer --version`. Check PHP modules: `C:\xampp\php\php.exe -m | findstr /I "sockets mbstring mongodb mysqli"`. If sockets is missing, enable `extension=sockets` in `C:\xampp\php\php.ini` (uncomment existing line, do not duplicate); restart Apache. If another extension is missing, enable/install the matching extension first. Do not use `--ignore-platform-reqs`.

## Update project and initialize

1. Extract the Phase 5 ZIP, merge `talatrade-final` contents into `C:\xampp\htdocs\talatrade-final`, replacing files. Preserve additional local product images and your JWT key. Start Apache. Keep database services running.
2. Open phpMyAdmin, select existing `talatrade_final`, import `migrations/phase5.sql` only. It adds `broker_published_at` and `broker_publish_count` without dropping records; MariaDB 10.11 supports IF NOT EXISTS. Fresh install only: use the seed instead, generate JWT key and run setup_mongo.php as described in README.
3. In ordinary CMD:

```bat
cd /d C:\xampp\htdocs\talatrade-final
set "PATH=C:\xampp\php;%PATH%"
composer install --no-interaction
C:\xampp\php\php.exe scripts\setup_broker.php
C:\xampp\php\php.exe tests\broker_smoke.php
```

Composer installs php-amqplib and its dependencies inside `includes/vendor` (Apache-protected); the ZIP contains composer.json but does not bundle vendor or a lockfile, because the build environment lacks network access. Composer will generate a lockfile; retain it for the final release. `setup_broker.php` verifies the SQL columns, AMQP connection and queues.

4. In a dedicated CMD window:

```bat
cd /d C:\xampp\htdocs\talatrade-final
C:\xampp\php\php.exe scripts\event_worker.php
```

Leave the window open while using TalaTrade. Ctrl+C stops it. The loop retries failed connections every 5 seconds and polls normally every 2 seconds; it is not automatically installed as a Windows service. Restart it manually when you restart your computer. `--once`, `--publish-only`, and `--consume-only` are optional diagnostic flags. Normal operation uses no flags. Do not run multiple workers during acceptance tests. One SQL database is paired with one RabbitMQ vhost. Local default connection is 127.0.0.1:5672, `guest`/`guest`, `/`; optional CLI variables `RABBITMQ_PORT`, `RABBITMQ_USER`, `RABBITMQ_PASSWORD`, `RABBITMQ_VHOST`. The worker and Apache must use the same SQL/MongoDB database settings.

## Acceptance tests

### A. Prove true asynchronous delivery

Stop the worker with Ctrl+C. Log in as customer at http://localhost/talatrade-final/login.php (ID `2`, password `TalaTrade-Customer-Local!`). Create two new COD orders. In phpMyAdmin run:

```sql
SELECT event_id, order_id, event_type, broker_publish_count, broker_published_at, delivered_at
FROM integration_outbox WHERE delivered_at IS NULL ORDER BY created_at;
```

Both orders must exist with the correct stock reduction, while their events are pending in SQL with no publication yet. Then run:

```bat
C:\xampp\php\php.exe scripts\event_worker.php --once --publish-only
```

Expect `PUBLISHED <id>`; in RabbitMQ management dashboard > Queues and Streams > `talatrade.order_events.v1`, confirm two Ready messages (assuming no older pending work). SQL publication timestamps/counts are updated, but `delivered_at` remains NULL. Then run the normal worker. Expect `ACK <id>` and an empty queue, and both events visible in admin Transaction History. Admin ID `1`, password `TalaTrade-Admin-Local!`. Complete one and cancel the other; confirm their events appear and stock is restored only on cancellation. Wait for zero pending events.

### B. Verify live broker and earlier regression tests

Stop worker with Ctrl+C after it drains. From the project folder run:

```bat
C:\xampp\php\php.exe tests\broker_live.php
C:\xampp\php\php.exe tests\events_live.php
C:\xampp\php\php.exe tests\api_live.php
```

The new broker test checks real published/consumed order events, sends a genuine duplicate replay via RabbitMQ twice, and confirms only one MongoDB document. The Phase 4 test compares complete SQL/Mongo payloads and tests authorization. The Phase 3 API test checks protected requests. Start the normal worker again after tests. If a test fails, do not reset the database; save output and investigate.

### C. Broker outage and automatic recovery

Only on your isolated local demo installation. Leave normal worker running. Open administrator CMD and `net stop RabbitMQ`. Create one new COD order; it must succeed and leave a SQL event pending. Restart with `net start RabbitMQ` (verify `sc query RabbitMQ`). The worker should reconnect without a manual retry and publish/ACK the pending event. If a service takes a while to start, check state again. Verify pending count is zero and exactly one new event appears. Verify inventory and order state.

### D. MongoDB outage with broker available

Leave worker running; in admin CMD `net stop MongoDB`. Create a new COD order. The worker must publish, fail MongoDB delivery, requeue and back off; SQL `delivered_at` stays NULL. Restart with `net start MongoDB` (verify `sc query MongoDB`). The running worker should automatically deliver and ACK. Confirm a single event in history, zero pending SQL rows and queue drained. Always restart the stopped services, even on a failed test.

## Architecture and boundaries

- The SQL outbox records the event atomically with order/inventory changes. The HTTP request no longer opens MongoDB or RabbitMQ connections for delivery.
- Durable classic queue, persistent messages, mandatory routing and publisher confirmation; the publisher records its confirmation in SQL. Pending confirmed events are eligible for republishing after 120 seconds if still undelivered, so a lost queue message can be recovered from SQL. Multiple deliveries may occur; stable IDs and MongoDB upsert protect against duplicate documents. Do not claim exactly-once message delivery.
- Consumer acknowledges only after the MongoDB write and SQL delivery update. A failure requeues the message; automatic loop retries. Bad envelopes/unknown IDs are rejected into the separate durable `talatrade.order_events.invalid.v1` queue. Permanent application/data errors require investigation; no automated dead-letter replay or maximum transient retries. An invalid event at the head of the queue can delay later work if the underlying SQL/Mongo data is corrupt.
- The queue carries only event ID and envelope version. Actual nested event data is retrieved from SQL, not trusted from broker payloads. Existing Phase 4 historical events are unchanged, and their publication count stays zero.
- Worker is separate from Apache; background processing happens while its terminal is open. No automatic Windows startup, distributed deployment, TLS, or high availability. Full live broker validation remains pending until these acceptance steps pass.
