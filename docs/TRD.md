# ClinicConnect — Technical Requirements Document (TRD)

> **Documentation Index:** [Product Requirements](PRD.md) · [Architecture](Architecture.md) · [Technical Requirements](TRD.md) · [Claude Instructions](Claude.md) · [Project Tasks](Tasks.md)

| Field | Value |
|---|---|
| Purpose | Developer reference for setting up, running, testing, deploying and troubleshooting ClinicConnect. |
| Scope | Commands and configuration verified against `composer.json`, `package.json`, `phpunit.xml.dist`, `.env.example`, `config/`, `routes/` and `README.md`. Design rationale is in [Architecture](Architecture.md). |
| Last updated | 2026-12-06 |
| Audit method | Dependencies were installed in a **scratch copy** (not the project folder). In that copy: `composer install` succeeded, `php artisan route:list` returned 344 routes and `phpunit --list-tests` listed 1,075 tests for the base project; after overlaying the supplied terms-consent change set (migration 135) the same commands gave **346 routes** and **1,105 tests**, `npm ci` + `npm run test:js` passed 60/60 and `npm run build` succeeded. **PHPUnit was not executed** (no MySQL server in the audit environment). |

## 1. Technical Overview

Laravel 13 monolith (PHP ≥ 8.3) with Blade views, Bootstrap 5.3, Vite 8 and MySQL 8. Authentication is session-based; there is no public API. Background work uses the Laravel database queue and scheduler.

## 2. Technology Stack and Versions

| Component | Declared | Locked / observed |
|---|---|---|
| PHP | `^8.3` (+ `ext-pdo_mysql`) — the only version requirement in `composer.json`; `composer.lock` `platform` repeats `^8.3` | **8.3.6** was the CLI version in the audit sandbox (observed again on 2026-12-06). This is an environment fact, not a project requirement. Developer's local Laragon PHP version: Not verified |
| Laravel framework | `^13.0` | `v13.38.0` (`composer.lock`) |
| PHPUnit | `^12.0` | 12.5.40 |
| Mockery / Faker | `^1.6` / `^1.23` | 1.6.15 / 1.24.1 |
| Runtime Composer packages | — | 74 |
| Node.js | `^20.19.0 \|\| ^22.13.0 \|\| >=24.0.0` (`engines`) | 22.x used in the audit |
| Vite | `^8.0.0` | 8.3.4 |
| `laravel-vite-plugin` | `^3.1` | 3.2.0 |
| Bootstrap | `^5.3.3` | 5.3.8 |
| Bootstrap Icons / Popper | `^1.11.3` / `^2.11.8` | — |
| Fonts | `@fontsource-variable/inter`, `@fontsource-variable/montserrat` | — |
| jsdom (JS tests) | `^29.1.1` | 29.1.1 |
| MySQL | 8.0, InnoDB, utf8mb4 (README: tested on 8.0.46) | not reproducible in the audit |
| Optional PHP ext | `ffi` (legacy Werkzeug scrypt hashes only) | — |

`composer.json` name `clinicconnect/clinicconnect`, license `proprietary`. `.npmrc` sets `ignore-scripts=true` and `audit=true`.

## 3. System Requirements

- PHP `^8.3` (any 8.3 or newer release) with `mbstring`, `xml`, `curl`, `zip`, `pdo_mysql`, `openssl`, `intl` (README); optionally `ffi` (with `ffi.enable=true`).
- Composer 2.x, Node.js per `engines`, npm.
- MySQL 8.0 with a user that has the **`TRIGGER`** privilege (see §9).
- For production: web server with PHP-FPM, HTTPS, a process supervisor for `queue:work`, cron for the scheduler.

## 4. Local Development Environment

The owner's stated environment is Windows with Laragon (`C:\laragon\www\ClinicConnect`); the repository itself is OS-neutral (this is context from the project brief, not something the code requires). Any stack meeting §3 works. A PowerShell helper, `cleanup-removed-features.ps1`, exists at the repository root for deleting leftover files of removed features from an older working copy (`-WhatIf` supported); it never touches the database.

## 5. Project Directory Structure

```text
ClinicConnect/
├── app/
│   ├── Casts/                 LegacySafeEncrypted
│   ├── Console/Commands/      12 Artisan commands
│   ├── Events/ Listeners/     status/slot events and listeners
│   ├── Exceptions/
│   ├── Http/
│   │   ├── Controllers/       Admin, Auth, Billing, Clinical, Doctor, Patient, PatientExtras,
│   │   │                      Receptionist, Shared, Staff, Video, Concerns + root controllers
│   │   ├── Middleware/        11 middleware classes
│   │   └── Requests/          Form Requests by domain
│   ├── Jobs/                  ProcessIdRecoveryRequest
│   ├── Mail/ Notifications/   AppointmentMail, OtpCodeMail, IdRecoveryMail; onboarding/reset notifications
│   ├── Models/                90 classes
│   ├── Policies/              19 policies
│   ├── Providers/             AppServiceProvider (rate limiters, bindings, safety check)
│   ├── Services/              business logic by domain
│   └── Support/               RoleContext, ActorContext, Money, QrCode, ProductionSafetyCheck, helpers.php
├── bootstrap/app.php          routing, middleware, exceptions
├── config/                    app, auth, cache, clinicconnect, database, filesystems, logging, mail, queue, services, session
├── database/
│   ├── migrations/            135 files (001 … 135)
│   ├── optional-cleanup/      opt-in drop of retired tables (NOT run by migrate)
│   └── seeders/               DatabaseSeeder, LocationSeeder, DemoDataSeeder, ClinicalReferenceDemoSeeder
├── docs/                      the five maintained documents + RETIRED_FEATURE_TABLES.md
├── lang/{en,hi,gu}/           translations
├── public/                    index.php, manifest.webmanifest, sw.js, offline.html, icons, images
├── resources/{css,js,views}/  assets and 166 Blade views
├── routes/                    web.php, billing.php, clinical_enhancements.php, patient_services.php, doctor_desk.php, console.php
├── storage/
├── tests/                     Feature, Unit, Support, js, browser
├── composer.json  package.json  vite.config.js  phpunit.xml.dist  .env.example
└── README.md
```

## 6. Installation Instructions

```bash
git clone https://github.com/Vaibhav-1786/Clinic_appointment_laravel.git ClinicConnect
cd ClinicConnect

composer install
cp .env.example .env          # Windows cmd: copy .env.example .env
php artisan key:generate

# Create the database and user (adjust the placeholder password)
mysql -u root -p -e "CREATE DATABASE clinicconnect CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'clinicconnect'@'localhost' IDENTIFIED BY '<choose-a-password>';
  GRANT ALL ON clinicconnect.* TO 'clinicconnect'@'localhost';"
# Set DB_PASSWORD (and CLINIC_TIMEZONE) in .env, then:
php artisan migrate
php artisan db:seed           # LOCAL/TESTING ONLY: also creates fictional demo accounts (see warning below)

npm install                   # or: npm ci
npm run build                 # or: npm run dev (hot reload)
php artisan serve             # http://localhost:8000
```

In a second terminal (needed for queued e-mail and reminders):

```bash
php artisan queue:work
php artisan schedule:work     # production: cron  * * * * * php artisan schedule:run
```

If `storage/framework/{cache,sessions,views}` or `storage/logs` do not exist after cloning, create them (see §23).

> **Warning — development/testing only.** `DemoDataSeeder` and `ClinicalReferenceDemoSeeder` create fictional demo accounts and demonstration data. `DatabaseSeeder` runs them only when `APP_ENV` is `local` or `testing`, and both seeders throw a `RuntimeException` in production. Never run them against a production database, never publish demo credentials or a `SEED_DEMO_PASSWORD`, and never point a local `.env` at a production database. Back up production data before any database operation.

Demo logins after seeding (`DemoDataSeeder`, fictional): patient `patient@example.test`; admin `admin@example.test`; doctor `DOC-000001` + clinic `CLN-000001`; receptionist `REC-000001` + clinic `CLN-000001`. If `SEED_DEMO_PASSWORD` is empty a random password is printed once.

## 7. Environment Configuration

Copy `.env.example`; never commit `.env`. Real values must come from the deployment environment.

| Variable(s) | Purpose | Notes |
|---|---|---|
| `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` | Core | Production: `APP_ENV=production`, `APP_DEBUG=false`, public https `APP_URL` |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE` | Language | `en` default; supported `en`, `hi`, `gu` |
| `BCRYPT_ROUNDS` | Hashing cost | 12 in example |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL` | Logging | `stack` / `single` / `debug` |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | MySQL | `DB_PASSWORD` is a secret |
| `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_SECURE_COOKIE`, `SESSION_SAME_SITE` | Sessions | Production must set `SESSION_SECURE_COOKIE=true` |
| `SESSION_COOKIE_PATIENT/DOCTOR/RECEPTIONIST/ADMIN` | Per-role cookie names | Optional overrides |
| `CACHE_STORE`, `QUEUE_CONNECTION`, `FILESYSTEM_DISK` | Infrastructure | `database`, `database`, `local` |
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Mail | `log` for local only; secrets in environment |
| `AUTH_ONBOARDING_EXPIRE_MINUTES` | Setup-link lifetime | default 4320 (72 h) |
| `CLINIC_TIMEZONE` | Clinic wall-clock zone | default `Asia/Kolkata` (assumption) |
| `GOOGLE_CLIENT_ID` | Google Sign-In | empty disables it |
| `INTERACTION_PROVIDER`, `INTERACTION_ADAPTER`, `INTERACTION_API_URL`, `INTERACTION_API_KEY`, `INTERACTION_API_TIMEOUT` | Drug interactions | `local` default; `external` has no approved adapter |
| `SEED_DEMO_PASSWORD` | Demo seeding | local only |
| `VIDEO_JOIN_EARLY_MINUTES`, `VIDEO_JOIN_LATE_MINUTES`, `VIDEO_POLL_INTERVAL_MS`, `VIDEO_STUN_URLS`, `VIDEO_TURN_URLS`, `VIDEO_TURN_SECRET`, `VIDEO_TURN_TTL_SECONDS`, `VIDEO_SIGNAL_RETENTION_HOURS` | Video | TURN secret is a secret |
| `PUBLIC_BASE_URL` | Base for doctor QR codes | falls back to `APP_URL`; the request Host header is never used; invalid value disables QR display |

Documentation status: the variables below are documented here; adding them to `.env.example` is still pending (Tasks KI-06). Read in `config/clinicconnect.php` but **absent from `.env.example`** (optional): `VOICE_RETENTION_DAYS` (365), `ID_RECOVERY_TTL_MINUTES` (30), `ID_RECOVERY_FORCE_HTTPS`, `PHONE_BOOKING_DEFAULT` (`confirm`). Also optional: `AUTH_ONBOARDING_TOKEN_TABLE`, `AUTH_PASSWORD_RESET_TOKEN_TABLE`, `AUTH_MODEL`, `AUTH_GUARD`.

Note: the comment above `public_base_url` in `config/clinicconnect.php` says an empty value uses the request host; the code in `DoctorQrService` uses `APP_URL` and explicitly never the Host header. The code behaviour is authoritative (tracked as DOC-04 in [Tasks](Tasks.md)).

`ProductionSafetyCheck` stops HTTP boot in `production` when `APP_DEBUG=true` or `SESSION_SECURE_COOKIE` is not true. It is skipped in console runs so `composer install` works before `.env` exists.

## 8. Database Configuration

- `DB_CONNECTION=mysql`, database `clinicconnect`, user with full rights on that schema **and the `TRIGGER` privilege**.
- PHPUnit uses a separate schema `clinicconnect_test` (forced in `phpunit.xml.dist`); `tests/TestCase.php` refuses to run if the database name does not end in `_test`.
  ```bash
  mysql -u root -p -e "CREATE DATABASE clinicconnect_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    GRANT ALL ON clinicconnect_test.* TO 'clinicconnect'@'localhost';"
  ```
- Sessions, cache and queue tables come from migrations 001–003.

## 9. Migration and Seeding Instructions

```bash
php artisan migrate --pretend      # preview SQL
php artisan migrate                # apply
php artisan migrate:status
php artisan db:seed                # LocationSeeder always (idempotent reference data); demo + clinical demo data only when APP_ENV is local/testing
php artisan db:seed --class=ClinicalReferenceDemoSeeder   # demonstration data, non-production only (throws in production)
```

- **Triggers (migrations 084, 104, 116):** with binary logging (MySQL 8 default) a non-SUPER user gets error 1419. Run migrations as a privileged DB user or set `log_bin_trust_function_creators=1`.
- **Seeding in production:** do not run `db:seed` for demo data. `DatabaseSeeder` calls only the idempotent `LocationSeeder` there, but still take a backup first; production data comes from the migrated database, not from seeders.
- **Never run `migrate:fresh` or `db:wipe` on a database that contains data.** Back up, rehearse on a staging copy, then migrate production.
- Migrations 004, 012, 025, 036, 109 and 122 are intentional no-ops; do not delete or rename them (history on installed databases).
- `database/optional-cleanup/2026_12_01_000001_drop_removed_feature_tables.php` is outside `database/migrations` so `migrate` never runs it. Use only after a backup and explicit approval (copy into `database/migrations`, `migrate --pretend`, then `migrate`; it refuses to drop tables with rows unless `CLEANUP_ALLOW_DATA_LOSS=true`). Manual SQL for the other retired tables is in [Retired Feature Tables](RETIRED_FEATURE_TABLES.md).
- Migration 090 backfills legacy appointment `end_time` and booking codes; migration 133 seeds staff ID counters; **135** adds the patient Terms & Privacy consent columns on `users` (`terms_consent_pending` default 0, `terms_accepted_at`, `terms_version`, `privacy_version`, `consent_ip`, `consent_user_agent`); additive, existing accounts are not asked, `down()` drops the six columns. 134 adds free-text Area columns (`area_name`, `clinic_area_name`), backfills them from `areas.name` where a legacy id exists, and makes `clinics.area_id` nullable (`areas` and every legacy `area_id` stay). `down()` refuses if it would lose data. Back up before applying to a database that holds migrated data.
- Existing Flask-era users keep their password hashes (see §10).

## 10. Authentication Implementation

- Guard `web` (session) + Eloquent provider `User` (`users`, `password_hash` column); no remember-me.
- `LoginService` implements per-role rules (patient/admin by e-mail; doctor/receptionist by staff code + clinic code).
- `PasswordService` verifies Laravel hashes, PBKDF2 and legacy Werkzeug scrypt (needs `ext-ffi`; otherwise those users use *Forgot password*) and rehashes on login.
- `OtpService`: 6-digit e-mail code, 5-minute TTL, 5 attempts, stored hashed.
- Password broker `users` (60 min) and `onboarding` (72 h default) in `config/auth.php`.
- Independent role sessions: `ScopeRoleContext` → `RoleContext::parse()`; cookie names from `config('session.role_cookies')`.
- Patient Terms & Privacy consent (FR-AUTH-11): `EnsurePatientTermsAccepted` is appended to the `web` group in `bootstrap/app.php`; the decision is `User::requiresTermsConsent()` (patients only; `terms_consent_pending`, or a recorded acceptance of an older `TERMS_VERSION`/`PRIVACY_VERSION`). New patient users get `terms_consent_pending = true` in `RegisterController::store` and in the first-time branch of `GoogleLoginController`. Text lives in `lang/en/consent.php` and `resources/views/patient/terms.blade.php` (draft wording, English only). To re-ask existing patients after a material text change, bump the version constants in `app/Models/User.php`.
- Rate limiters are defined in `AppServiceProvider::boot()` (names such as `login`, `otp`, `password-reset`, `id-recovery`, `register`, `appointment-actions`, `patient-search`, `billing-actions`, `clinical-actions`, `opd-actions`, `sos-actions`, `voice-upload`, `document-uploads`).

## 11. Role and Permission Implementation

- Roles are string values on `users.role`: `patient`, `doctor`, `receptionist`, `admin`.
- Route protection: `role:<roles>` (`EnsureRole`), `account.active`, `clinic.workflow:doctor|receptionist`, `patient.city`.
- Object authorization: policies in `app/Policies` (auto-discovered, plus `Payment → InvoicePolicy`).
- Granular permissions: `PermissionService::has/effective/setOverride` over `permissions`, `role_permissions`, `user_permission_overrides`; seeded admin keys in migration 113.
- Doctor-managed clinics: `ClinicWorkflow::isDoctorManaged()`, `FrontDesk`, `DoctorDeskActor`, routes in `routes/doctor_desk.php` mirroring receptionist routes under `doctor/desk/…`.

## 12. Route Organization

Total **346** routes (`php artisan route:list`).

| Prefix / file | Count | Notes |
|---|---|---|
| `routes/web.php` | — | public, guest auth, shared authenticated (`/dashboard`, `/account/*`, `/notifications/*`, `/appointments/*`, `/consultations/{appointment}/video/*`, invoices, prescriptions, payments, voice/insurance downloads), `patient/*`, `receptionist/*`, `admin/*`, `doctor/*`; requires the four files below; ends with the `{unmatched}` catch-all that returns 404 or a true 405 |
| `routes/billing.php`, `clinical_enhancements.php`, `patient_services.php`, `doctor_desk.php` | — | required from `web.php` before the catch-all |
| `doctor/*` | 116 | includes 53 `doctor/desk/*` routes |
| `patient/*` | 59 | includes `patient.terms.show` (`GET patient/terms`) and `patient.terms.accept` (`POST patient/terms`) |
| `receptionist/*` | 57 | |
| `admin/*` | 49 | |
| Other | 65 | shared, public, auth, `/up`, catch-all |

Inspect: `php artisan route:list --except-vendor`. Route names are part of the contract with Blade views and tests; do not rename them (see [Claude Instructions §9](Claude.md#9-route-and-controller-rules)).

## 13. API Documentation

There is **no REST/JSON API** (no `routes/api.php`; `bootstrap/app.php` registers only `web`, `commands` and `/up`). JSON-returning endpoints are session-authenticated web routes used by the UI:

| Endpoint | Purpose |
|---|---|
| `GET /appointments/clinics`, `/appointments/doctors`, `/appointments/slots` | Booking lookups |
| `GET /locations/cities` | State → City cascading select on registration and clinic filters (public, `throttle:locations`) |
| `GET /locations/areas` | Registered and functional (returns `[{id,name}]` of legacy `areas` rows for a `city_id`), but **not used** by any current Blade form or JS module, because Area is free text; kept for compatibility |
| `GET /notifications/counts` | Unread counts |
| `GET /patient/queue/status`, `GET /doctor/queue/board` | Queue polling |
| `POST/GET /consultations/{appointment}/video/{join,leave,end,signal,signals,status}` | Video signalling (polling) |
| `GET /doctor/medicines/search` | Prescription medicine search |
| `GET /doctor/qr/image` | QR image |
| `GET /up` | Health check |

Exceptions are rendered as JSON when `expectsJson()`. While a patient's Terms & Privacy consent is outstanding, any JSON request outside `patient.terms.*`, `logout`, `locale.*` and `account.theme` receives `403 {"message": …, "redirect": "<patient/terms URL>"}`.

## 14. Frontend Build Process

```bash
npm install        # or npm ci
npm run dev        # Vite dev server (CSP is not sent while public/hot exists)
npm run build      # production build -> public/build
npm run test:js    # node --test tests/js/*.test.mjs
```

Vite inputs: `resources/css/shell.css`, `resources/css/guest.css`, `resources/js/app.js` (`refresh: true`).

## 15. Asset Management

- Source: `resources/css`, `resources/js`; fonts and icons from npm packages.
- Output `public/build` is git-ignored and must be built on deploy.
- Static images in `public/images` (including `public/images/ref`) and PWA icons in `public/icons`.
- `public/sw.js` caches only `/offline.html` and same-origin hashed files under `/build/assets/` and `/icons/`; bump `VERSION` when changing its policy.
- Uploaded documents are stored on the private `local` disk (`storage/app/private`), never in `public/`.

## 16. Email Configuration

- Local: `MAIL_MAILER=log` (messages incl. setup links land in `storage/logs` — local only).
- Production: `MAIL_MAILER=smtp` with `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` supplied through the environment (never committed).
- Onboarding mails are sent synchronously after commit; appointment mails are queued, so a running `queue:work` is required. `notifications:process` (scheduled) retries pending/failed e-mail deliveries.
- Real SMTP delivery has not been verified (README).

## 17. External Integrations

| Integration | Config | Verification |
|---|---|---|
| Google Sign-In | `GOOGLE_CLIENT_ID` (`config/services.php`) | Needs Verification |
| STUN/TURN | `VIDEO_*` | TURN Needs Verification |
| Drug-interaction provider | `INTERACTION_*` | external: Blocked |
| SMTP | `MAIL_*` | Needs Verification |

`config/services.php` also contains stock Postmark/Resend/SES/Slack entries; a search of `app/` found no code that uses them.

## 18. Testing Instructions

```bash
# one-time: create the test database (see §8)
composer test                                    # php artisan config:clear, then vendor/bin/phpunit
vendor/bin/phpunit                               # all PHP tests
vendor/bin/phpunit --exclude-group concurrency   # fast run
vendor/bin/phpunit --group concurrency           # multi-process race tests (slow; truncates the _test DB afterwards)
vendor/bin/phpunit --group migration
vendor/bin/phpunit --filter RoleAccessTest
npm run test:js                                  # 60 Node tests
```

Inventory from `phpunit --list-tests` / `--list-groups` in the audit: **1,105** tests (`default` 1,052, `concurrency` 45, `migration` 8). Executed results in the audit: JS 60/60 passed; PHP **not run**.

**README discrepancy:** the README quotes several different counts (644, 798, 862 PHP tests; 33/46/58 JS tests; 320 routes; 108 models; 128 migrations). They are historical or stale; this document's figures come from the current source (see [Tasks](Tasks.md) DOC-01).

Test conventions: fixtures in `tests/Support` (`ActsAsRoles`, `Fixtures`, `BillingFixtures`, `ClinicalFixtures`, `QueueFixtures`, `M10Fixtures`, `CapturesOnboardingMail`); `tests/TestCase.php` disables Vite and enforces the `_test` database name. Never point PHPUnit at a real database.

## 19. Build and Deployment Instructions

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force --pretend      # review
php artisan migrate --force                # privileged DB user (triggers)
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
```

Checklist: HTTPS; `APP_ENV=production`; `APP_DEBUG=false`; `SESSION_SECURE_COOKIE=true`; strong `DB_PASSWORD`; real `MAIL_*`; `PUBLIC_BASE_URL` set (then `php artisan doctors:ensure-qr` once to create QR profiles for existing doctors); supervised `php artisan queue:work`; cron `* * * * * cd /path && php artisan schedule:run`; trusted proxies if behind a load balancer; writable `storage/` and `bootstrap/cache/`; run the `concurrency` test group on the target database host before go-live (README). `composer.lock` provenance caveat: README states the lock was generated from GitHub tags in an offline sandbox — regenerate on a normal machine, run `composer audit` and the tests, then commit (Needs Verification; tracked as SEC-01).

## 20. Logging and Debugging

- Default channel `stack` → `single` file `storage/logs/laravel.log`, level from `LOG_LEVEL`.
- Domain audit trails: `AuditLogger` → `audit_logs` (viewer at `/admin/audit-log`); billing events → `invoice_events` / `FinancialLog`; queue history → `opd_queue_history`; consent, SOS, note and application timelines have their own append-only event tables.
- Debugging locally: `APP_DEBUG=true` (never in production), `php artisan route:list`, `php artisan migrate:status`, `php artisan schedule:list` (needs a DB connection), `php artisan queue:failed`.
- Failed e-mail deliveries are recorded in `notification_deliveries` with attempt logs; `AppointmentMail::failed()` handles terminal queue failures.

## 21. Security Guidelines

1. Never commit `.env`, keys, SMTP/TURN/Google/provider secrets or patient data; use fictional `@example.test` data in fixtures.
2. Keep `ProductionSafetyCheck` intact; do not weaken CSP or security headers without review.
3. Take the clinic from `session('auth.clinic_id')`, never from request input.
4. Every new route needs auth, role middleware, a policy/gate or explicit scoping, a Form Request and a suitable rate limiter.
5. Treat `users.consent_ip` and `users.consent_user_agent` as personal data: never log, export or display them without need; they are hidden from serialisation.
6. Store uploads on the private disk, validate extension + sniffed MIME + size, randomise file names, authorise each download.
7. Use `lockForUpdate`/transactions for counters and slot/finance logic; do not bypass triggers.
8. Mask personal data in search results and logs.
9. Treat Hindi/Gujarati, the Terms & Privacy wording and interaction data as unreviewed until the owner confirms.
10. Make no regulatory-compliance claims.

## 22. Backup and Recovery

- Database: encrypted `mysqldump --single-transaction` on a schedule, with periodic **restore tests** (README).
- Files: back up `storage/app/private` (uploaded documents, voice messages, insurance documents) together with the database dump, as rows reference file paths.
- Secrets: keep `.env` in a secrets manager, separate from code backups.
- Before any migration on real data: full backup, rehearsal on a staging copy, `migrate --pretend`.
- Rollback: Laravel rollbacks exist for most migrations; dropped retired tables cannot be restored without the backup. Financial tables are protected by triggers and cannot be rolled back by deleting rows.

## 23. Troubleshooting

| Symptom | Cause / fix |
|---|---|
| `SQLSTATE … 1419 You do not have the SUPER privilege and binary logging is enabled` during `migrate` | Trigger creation. Use a privileged DB user or set `log_bin_trust_function_creators=1`. |
| `Please provide a valid cache path` / `view path not found` on a fresh checkout | Create `storage/framework/{cache/data,sessions,views}` and `storage/logs`, and make `storage` and `bootstrap/cache` writable. Observed with the supplied zip, whose `storage/framework` contained only a `.gitignore`; Needs Verification against a real git clone. |
| `Vite manifest not found` | Run `npm run build` (or `npm run dev`). |
| Blank/unstyled page in production | `public/build` missing or stale: rebuild. |
| E-mails never arrive | `MAIL_MAILER=log`, no `queue:work`, or SMTP misconfigured; check `storage/logs`, `queue:failed` and `notification_deliveries`. |
| Reminders not firing | Scheduler not running (`schedule:work` / cron). |
| Legacy users cannot log in | Their hash is Werkzeug scrypt and `ext-ffi` is off: enable `ffi.enable=true` or have them use *Forgot password*. |
| `Refusing to boot in production with an unsafe configuration` | Set `APP_DEBUG=false` and `SESSION_SECURE_COOKIE=true`. |
| `Refusing to run tests against non-test database` | Database name must end in `_test`; check `phpunit.xml.dist`/environment. |
| QR codes missing | `PUBLIC_BASE_URL`/`APP_URL` empty or invalid (fails closed). |
| Video call connects only on some networks | Add a TURN relay (`VIDEO_TURN_URLS`, `VIDEO_TURN_SECRET`). |
| Doctor/receptionist gets 403 on a desk or receptionist page | Clinic workflow setting (`requires_receptionist`) gates those routes; see `/doctor/settings`. |
| Receptionist signed out unexpectedly | Clinic switched to "no receptionist" or the account/clinic link was deactivated (`EnsureAccountActive`). |
| A new patient is redirected to `/patient/terms` and cannot open anything else | Expected: first-time Terms & Privacy consent. Tick the box and press *I Agree & Continue* (needs JavaScript; without it the page shows a notice and the button stays disabled), or log out. Existing accounts are not affected. |
| Hindi/Gujarati user sees English in the Terms & Privacy window | `lang/hi/consent.php` and `lang/gu/consent.php` do not exist yet; English is the fallback. |
| Migration-rollback tests fail after adding a migration | Several tests hard-code the number of migrations to roll back (`LegacyBillingMigrationTest::STEPS`, `Milestone8MigrationTest::STEPS`, `--step` in `Milestone6MigrationTest` and `Milestone6CompletionMigrationTest`); they were bumped for migration 135 and must be bumped again for each new migration. |
| Concurrency tests wipe my data | They truncate the `_test` database only; never configure it to a real schema. |
