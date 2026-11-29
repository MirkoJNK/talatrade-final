# TalaTrade

Integrative Programming and Technologies (IT 3206N) — Group 8 final project, University of San Carlos.

TalaTrade is an existing inventory and online shopping system for general merchandise stores, extended to demonstrate integrated systems. The final implementation uses PHP, MariaDB, a custom JWT-protected REST API, RabbitMQ, MongoDB, Frankfurter and GitHub Actions. The original customer/admin interface and COD workflow are preserved. QR remains a simulation only; no real payments are processed.

## Start here

- [INSTALLATION.md](INSTALLATION.md) — fresh Windows/XAMPP installation, upgrade from Phase 7, daily startup, GitHub publication and troubleshooting.
- [TECHNICAL_DOCUMENTATION.md](TECHNICAL_DOCUMENTATION.md) — architecture, APIs, data mapping, security, requirements and limitations.
- [FINAL_ACCEPTANCE.md](FINAL_ACCEPTANCE.md) — verified evidence and final repeatable test checklist.
- PHASE1-4_HISTORY.md and PHASE5/6/7_SETUP.md are historical references only. Do not rerun old migrations or use older ZIPs on the current installation.

## Quick start for the existing verified installation

Back up the database and project; stop the worker and Apache; merge this release into `C:\xampp\htdocs\talatrade-final` preserving your local `composer.lock`, `includes/vendor` and additional product images. Start Apache and MySQL and ensure RabbitMQ and MongoDB are running. **No SQL import or migration is needed after Phase 7.** Run the following in CMD:

```bat
cd /d C:\xampp\htdocs\talatrade-final
C:\xampp\php\php.exe scripts\run_ci.php php-only
C:\xampp\php\php.exe scripts\event_worker.php
```

Keep the worker terminal open. Open http://localhost/talatrade-final/login.php.

| Role | User ID | Demo password |
|---|---|---|
| Administrator | 1 | `TalaTrade-Admin-Local!` |
| Customer | 2 | `TalaTrade-Customer-Local!` |

RabbitMQ local dashboard: http://localhost:15672 (`guest` / `guest`).

## Release scope

Phases 1–7 were verified on the user's local system and the Phase 7 GitHub Actions workflow succeeded in 23 seconds on commit `65fdaee` (29 November 2026). Phase 8 consolidates documentation and updates `actions/setup-node` from v4 to v5 to address the observed runtime deprecation warning; Node.js used for lint remains 22. PHP, JS, CSS, SQL and image assets are unchanged. The final cloud workflow rerun and end-to-end acceptance are pending. No live database exports, JWT key, vendor folder, Git metadata or private credentials are bundled. The actual tested Composer lockfile is on the user's computer/repository; preserve and share it with this release for reproducible installation. This is a localhost classroom demonstration, not production software.
