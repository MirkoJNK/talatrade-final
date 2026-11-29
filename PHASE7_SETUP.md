# Phase 7 — GitHub Actions CI and quality assurance

This release extends the verified Frankfurter Phase 6 baseline. It adds `.github/workflows/ci.yml`, `scripts/run_ci.php`, this guide, a README update and additional Git ignore rules. No application PHP/JS/CSS files, dependencies, SQL schema, payment flow or event processing have changed. No SQL import or service restart is necessary for these QA-only files.

## 1. Local validation (Windows)

Back up the current project outside `htdocs`. Merge the release's `talatrade-final` folder into `C:\xampp\htdocs\talatrade-final`, preserving your generated `composer.lock`, `includes/vendor`, local product images and existing database. Leave the JWT key outside the project. Do not import the seed again. The worker and Apache may remain running for this QA-only update; there are no runtime code changes.

In CMD:

```bat
cd /d C:\xampp\htdocs\talatrade-final
C:\xampp\php\php.exe scripts\run_ci.php php-only
```

Expected for a clean copy: `PHP syntax: 44/44 passed`, `Smoke suites: 6/6 passed`, `ALL REQUESTED CI CHECKS PASSED`. Extra local source files may change the count. Vendor code is excluded. If Node.js is already installed and on PATH, use `C:\xampp\php\php.exe scripts\run_ci.php all` for the JS checks as well (`JavaScript syntax: 4/4 passed`). Otherwise the hosted CI runs the JavaScript checks; no local Node installation is required. The `php-only` mode does not claim JS validation.

## 2. Publish a clean copy to GitHub

Use GitHub Desktop. Prefer a separate clean copy of this release outside XAMPP rather than publishing your active installation. Copy the `composer.lock` generated during Phase 5 from your existing local project into the clean copy. The release does not include that lock because it was created on your own PC. Keep `composer.json` and `composer.lock` together; commit the lock to reproduce the already-tested dependency versions. Do not copy `includes/vendor` or `node_modules` into Git. If you have lost the lock, run Composer install in the clean copy to generate it and commit it (this can resolve newer permitted versions).

1. Extract this ZIP outside `htdocs`, e.g. under Documents. Open GitHub Desktop and choose File > Add local repository. Select the extracted `talatrade-final` folder itself. If it is not already a repository, use the create-repository link and confirm the resulting local path is that folder, not an extra nested folder. Alternatively use the group's existing repository with permission, on a branch, and copy the Phase 7 files into the correct root. Do not overwrite unrelated group changes.
2. The repository root must contain `composer.json`, `composer.lock`, `login.php`, `tests/`, `scripts/` and `.github/workflows/ci.yml` directly. GitHub only recognizes workflows in `.github/workflows` at the repository root. Do not upload the ZIP as a single repository file. Preserve dot folders and `.gitignore`.
3. Review the Changes list. Do not commit the local JWT key, actual customer data, local SQL database exports, live configuration secrets, vendor packages or personal payment data. The supplied `im2_talatrade.sql` is the existing demo seed, not a new export of your working database. Demo account passwords are public within the project and must not be used in production. Keep the repository private for coursework unless your group has permission to publish it.
4. Commit the source with message `Phase 7 - Add automated CI quality checks`. Publish repository (keep private) or Push origin if using an existing repository. If using a branch in a shared repo, open a pull request only if your group wants one.
5. On GitHub open the repository > Actions > TalaTrade CI > latest run. If Actions is disabled, ask the repository owner to enable it. The job should show checkout, PHP and Node setup, Composer validation/install/platform checks, PHP lint, JS lint and all six smoke suites. Save screenshots of the green run and expanded smoke-test output for the presentation. Check the job log for any error; do not bypass a failing check. The `Run workflow` button is available once the workflow is present on the default branch and workflow dispatch is permitted.

## 3. CI scope and acceptance

The workflow runs on every push, pull request and manual dispatch. It uses an Ubuntu GitHub-hosted runner with PHP 8.4 and Node 22, and sets read-only repository permission. Composer installs declared dependencies and checks PHP extension requirements; a missing lock produces an explicit warning, so the run is not fully reproducible until the lock is committed. PHP and JS files are syntax-checked, excluding dependencies and Git metadata. Each smoke test runs in its own PHP process. A failed lint, failed suite, missing required suite or failed dependency setup causes the job to fail. No code deployment is configured. The runner does not require a real JWT secret, Stripe account, database or Internet connection to Frankfurter. It does require GitHub/Composer network access to provision tools and dependencies.

The six smoke suites cover authentication/session and CSRF guards, order validation/invariants, JWT, SQL-to-Mongo mapping, RabbitMQ acknowledgment/retry logic, and Frankfurter JSON mapping and simulated outage. These are database-free checks, not substitutes for live integration tests. They are not a full security audit. In Phase 8, repeat the live tests on your working local system (including `tests/fx_live.php`, `tests/events_live.php`, `tests/api_live.php` and `tests/broker_live.php`; stop the normal worker before the broker live test and restart it afterwards). Confirm normal checkout, stock restoration, and API requests as applicable.

Acceptance: local QA script green, repository published with workflow in root, actual GitHub Actions run green. Save the commit/run URL or screenshots. No claim of hosted CI success until the run is observed.

Build-side checks: PHP 8.4.24, Node 22.16.0; 44 PHP syntax checks, 4 JS syntax checks, 6 smoke suites passed. YAML parsed and required triggers verified. Deliberately failing temporary test and PHP syntax error each returned nonzero; temporary files were removed. GitHub-hosted execution and Composer installation were not run in the build environment. Windows execution must be verified locally. No production deployment or credentials are included.

References: https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-syntax ; https://github.com/shivammathur/setup-php ; https://github.com/actions/checkout ; https://github.com/actions/setup-node

**Phase 8 note:** The initial GitHub run succeeded. The final release uses setup-node@v5 (Node 22 lint target retained); see INSTALLATION.md and FINAL_ACCEPTANCE.md for final verification.
