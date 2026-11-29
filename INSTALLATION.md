# Installation and operation

TalaTrade final release | Windows / XAMPP | Local demonstration only

## A. Already running Phase 7? (project owner)

1. Wait until Transaction History reports zero events awaiting delivery. Stop the worker (Ctrl+C), log out, export `talatrade_final` in phpMyAdmin and copy the current project outside `htdocs`. Do not share this working database export. Stop Apache; leave MariaDB running.
2. Merge the supplied `talatrade-final` directory into `C:\xampp\htdocs\talatrade-final`. Preserve `composer.lock`, `includes/vendor`, local product images and the external JWT key. Do not replace the live SQL database, import the seed or run any migration. No application or schema change is included in Phase 8.
3. Restart Apache. If Composer dependencies are absent, run `composer install --no-interaction` in the project directory. Then follow section C and FINAL_ACCEPTANCE.md. If an update fails, restore the backed-up project. No data reset is needed.

## B. Fresh installation (groupmates)

Each computer needs its own local services and demo database. The ZIP contains source and SQL seed, not installed software. Use Windows 64-bit. The verified environment used XAMPP PHP 8.4.28 / MariaDB 10.11, MongoDB PHP extension 2.1.15, RabbitMQ 4.4.1 with Erlang 28.5.0.9, Composer 2.11.3. Compatible patch releases may be used; do not assume arbitrary major versions are compatible.

1. Install [XAMPP](https://www.apachefriends.org/) with PHP 8.4. Install into `C:\xampp`. Start Apache and MySQL in XAMPP. If port 3306 is occupied, inspect `netstat -ano | findstr :3306` and `sc query MySQL80`. Only stop an existing MySQL80 service if it is yours, not needed for another workload, and is confirmed to be the conflicting service (`net stop MySQL80` in elevated CMD). Do not delete its data. If Apache conflicts, resolve the port before proceeding.
2. Install [MongoDB Community Server](https://www.mongodb.com/try/download/community) as a Windows service; use localhost. Compass is optional. In elevated CMD, `sc query MongoDB` should show RUNNING. Download the matching [PHP MongoDB extension](https://pecl.php.net/package/mongodb) for your installed PHP major/minor, architecture, compiler and thread-safety build (`C:\xampp\php\php.exe -i | findstr /I "Thread Architecture Compiler"`). Copy `php_mongodb.dll` into `C:\xampp\php\ext` and add `extension=php_mongodb.dll` to `C:\xampp\php\php.ini` if it is not already configured.
3. Install [Erlang](https://www.erlang.org/downloads/28) and then [RabbitMQ](https://www.rabbitmq.com/docs/install-windows). Check the [version compatibility matrix](https://www.rabbitmq.com/docs/which-erlang). In elevated CMD, `sc query RabbitMQ` should show RUNNING. Open RabbitMQ Command Prompt (sbin dir) as administrator and run `rabbitmq-plugins.bat enable rabbitmq_management`. If it reports an offline change, use `net stop RabbitMQ` then `net start RabbitMQ`. Open http://localhost:15672 with `guest` / `guest`. Keep all services local; do not expose public network ports.
4. Install [Composer](https://getcomposer.org/download/) using `C:\xampp\php\php.exe`. Enable existing extension lines for `mysqli`, `mbstring`, `sockets`, `curl`, `zip` in php.ini if missing; do not duplicate lines. Restart Apache after modifying php.ini. In a new CMD verify:

```bat
composer --version
C:\xampp\php\php.exe -m | findstr /I "mysqli mongodb mbstring sockets curl zip"
```

All six modules should appear. Never bypass platform requirements or certificate verification.

5. Extract the `talatrade-final` project folder into `C:\xampp\htdocs`. Confirm `C:\xampp\htdocs\talatrade-final\login.php` exists (not another nested folder). If the owner supplies the tested `composer.lock` from GitHub, copy it into the project root before Composer install. The archive does not contain the generated lock or dependencies. A fresh `composer install` without a lock resolves allowed versions, so run all tests again.
6. Open http://localhost/phpmyadmin. Create a **new empty** database named `talatrade_final`, collation `utf8mb4_general_ci`. Select it and import `im2_talatrade.sql` once. This sanitized demo seed already includes Phase 2, 4 and 5 schema changes. Do not import the separate migrations. Never import into a database containing existing orders. Old demo orders are included for continuity but have no historical MongoDB events and may be ineligible for stock restoration.
7. In ordinary CMD, execute each command separately. Stop on any FAIL or error.

```bat
cd /d C:\xampp\htdocs\talatrade-final
composer install --no-interaction
C:\xampp\php\php.exe scripts\setup_jwt.php
C:\xampp\php\php.exe scripts\setup_mongo.php
C:\xampp\php\php.exe scripts\setup_broker.php
C:\xampp\php\php.exe scripts\setup_fx.php
C:\xampp\php\php.exe scripts\run_ci.php php-only
```

JWT setup creates a private random key at `C:\xampp\talatrade-jwt.key` for this standard path, or validates the existing file. Never copy or commit the key. Mongo setup pings the database and creates indexes. Broker setup checks SQL schema and creates the two durable queues. FX setup performs the real external HTTPS request. No API account or key is required. If the external endpoint fails, see troubleshooting; core checkout still works, but successful live FX acceptance needs connectivity.

## C. Everyday startup

Start Apache and MySQL in XAMPP. Ensure MongoDB and RabbitMQ Windows services are RUNNING (`sc query MongoDB`, `sc query RabbitMQ`). Start stopped services with `net start MongoDB` / `net start RabbitMQ` in elevated CMD. Start the worker in a dedicated ordinary CMD window:

```bat
cd /d C:\xampp\htdocs\talatrade-final
C:\xampp\php\php.exe scripts\event_worker.php
```

Keep it open throughout the demo. Only one worker is needed. Ctrl+C stops it. No automated Windows startup is included. Open the application and use the demo accounts from README.md. Transaction History is admin-only: http://localhost/talatrade-final/admin_events.php.

## D. Publish the final update to the existing GitHub repository

Use the existing clean desktop repository (not the XAMPP working installation). Merge the files inside the archive's `talatrade-final` folder into the repository root; preserve `.git`, `.gitattributes` and the tested `composer.lock`. Do not copy database exports, keys, vendor folders or the separate `verification-evidence` folder into the repo. Review Changes in GitHub Desktop, commit `Phase 8 - Final documentation and CI maintenance`, and Push origin. On the private GitHub repository open Actions > TalaTrade CI > latest run. Check all green steps; the update changes setup-node to v5 to use its Node 24 action runtime while lint still targets Node 22. The new workflow must be verified on GitHub. If a warning persists, inspect its full annotation rather than suppressing it. Share the private repository with authorized groupmates via Settings > Collaborators. Download the source ZIP from GitHub after the final push to include the actual lockfile, or copy that lock into the supplied project package before sharing.

## Troubleshooting

| Symptom | Action |
|---|---|
| Composer ZIP extraction error | Enable `extension=zip` in php.ini; verify CLI loads it; retry Composer. |
| RabbitMQ dashboard refuses connection | Check service, enable management plugin, restart if offline change; check port 15672. |
| MongoDB startup reports failure | Check `sc query MongoDB` before retrying. If stopped, inspect service config and MongoDB logs. Never delete database files. |
| Pending events accumulate | Verify worker and all local services; review worker RETRY logs. Restart failed service and observe automatic recovery. Do not clear queues or SQL outbox. |
| Missing JWT key / API 401 | Run setup_jwt.php locally, sign in again; confirm key and environment used by Apache and CLI agree. |
| FX unavailable | Check Internet access, PHP cURL and CA certificates; run setup_fx.php. Do not disable TLS verification. An unavailable FX result is stored explicitly; make a new order after recovery. |
| Browser external API 422 unknown utm_source | Copy the exact endpoint into the address bar without tracking parameters. The worker uses the clean URL. |

Local defaults: MariaDB localhost:3306, root with blank password and database `talatrade_final`; MongoDB localhost:27017 database `talatrade_events`; RabbitMQ localhost:5672 vhost `/`. Override SQL settings through DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASSWORD and Mongo settings through MONGO_URI/MONGO_DB if needed; ensure Apache and CLI see matching configuration. AMQP uses local-only host with RABBITMQ_PORT, RABBITMQ_USER, RABBITMQ_PASSWORD, RABBITMQ_VHOST overrides. Never commit actual credentials. These are local demo defaults, not secure production settings.
