# 🏥 Clinic Appointment

[![Laravel](https://img.shields.io/badge/Backend-Laravel%2013-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![Blade](https://img.shields.io/badge/Frontend-Blade-FF2D20)
![Bootstrap](https://img.shields.io/badge/UI-Bootstrap%205.3-7952B3?logo=bootstrap&logoColor=white)
![MySQL](https://img.shields.io/badge/Database-MySQL%208-4479A1?logo=mysql&logoColor=white)
![Vite](https://img.shields.io/badge/Build-Vite%208-646CFF?logo=vite&logoColor=white)

A multi-role clinic management platform for patients, doctors,
receptionists and administrators. ClinicConnect brings appointment
booking, clinic discovery, clinical records, prescriptions, OPD queues,
billing, doctor onboarding, patient services and video consultations
into one Laravel application.

Built with **Laravel 13**, **PHP 8.3+**, **Blade**, **Bootstrap 5.3**,
**JavaScript**, **Vite 8** and **MySQL 8**. The application follows
Laravel's MVC architecture and uses role-aware access controls, policies
and service classes to keep clinic and patient data appropriately
scoped.

------------------------------------------------------------------------

## Table of Contents

-   [Features](#features)
-   [Tech Stack](#tech-stack)
-   [Architecture](#architecture)
-   [Project Structure](#project-structure)
-   [Getting Started](#getting-started)
    -   [Prerequisites](#prerequisites)
    -   [1. Clone the repository](#1-clone-the-repository)
    -   [2. Install dependencies](#2-install-dependencies)
    -   [3. Environment configuration](#3-environment-configuration)
    -   [4. Database setup](#4-database-setup)
    -   [5. Build frontend assets](#5-build-frontend-assets)
    -   [6. Run the application](#6-run-the-application)
-   [Roles and Access](#roles-and-access)
-   [Route Overview](#route-overview)
-   [Integrations](#integrations)
-   [Testing](#testing)
-   [Building for Production](#building-for-production)
-   [Security Notes](#security-notes)
-   [Known Limitations](#known-limitations)
-   [Troubleshooting](#troubleshooting)
-   [Contributing](#contributing)
-   [License](#license)

------------------------------------------------------------------------

## Features

### Patient services

-   **Patient accounts** --- registration, login, profile management,
    password changes and account security.
-   **Clinic discovery** --- browse clinics by location, search and
    specialty, and view clinic and doctor details.
-   **Appointment booking** --- view available slots, request
    appointments, review appointment history, cancel or reschedule
    bookings, and print appointment slips.
-   **Waitlist** --- join, claim or leave a waitlist when suitable
    appointment slots are unavailable.
-   **Family members** --- manage family profiles and book appointments
    for a family member while preserving the correct patient
    relationship.
-   **Health records** --- access permitted vitals, diagnoses,
    prescriptions and patient-visible visit notes.
-   **Patient extras** --- health timeline, consent records,
    second-opinion requests, in-app assistance requests, voice messages
    and insurance documents.
-   **Record access visibility** --- view available record-access
    information and consent-controlled cross-clinic sharing.

### Doctor workspace

-   **Doctor dashboard** --- appointments, patient workflow and
    clinic-related operational information.
-   **Schedule management** --- working hours, shifts, breaks, leave and
    appointment slot duration.
-   **Consultations** --- record vitals, diagnoses, prescriptions and
    consultation notes.
-   **Prescription workflow** --- draft, finalize, cancel and print
    prescriptions; finalized prescriptions are protected from ordinary
    editing.
-   **Care checklist** --- track pending, completed and skipped care
    tasks.
-   **Patient-visible notes** --- prepare, publish and withdraw notes
    intended for the patient.
-   **Cross-clinic history** --- access eligible patient history only
    through the configured consent and authorization flow.
-   **Doctor QR profile** --- public doctor profile access through a
    token-based QR URL.
-   **Doctor verification** --- view verification status and related
    onboarding/verification information.
-   **Doctor-managed front desk** --- doctors at clinics configured
    without a receptionist can use the doctor desk workflow for
    supported front-desk operations.
-   **Video consultations** --- WebRTC-based video consultation flow
    with application-managed signalling.

### Receptionist workspace

-   **Appointment operations** --- review booking requests, approve,
    reject, reschedule and update appointments.
-   **OPD queue** --- check in patients, manage daily tokens, call next,
    start or complete visits, and handle skipped or no-show states.
-   **Walk-in and phone booking** --- register walk-ins and create or
    manage phone/in-person appointment requests.
-   **Clinic operations** --- manage supported holidays, waitlists,
    reminders and patient follow-up tasks.
-   **Billing desk** --- create and issue invoices, add invoice items,
    apply permitted discounts, record payments and manage supported
    refund workflows.
-   **Patient support** --- view permitted insurance information and
    handle in-app assistance requests.

### Administration

-   **Doctor and clinic onboarding** --- review applications and manage
    approval or rejection workflows.
-   **Doctor verification** --- review submitted verification
    information and documents.
-   **Private document handling** --- protected document storage,
    authorization checks and expiry-related alerts.
-   **Staff management** --- activate staff accounts and manage
    supported permission overrides.
-   **Audit log** --- review recorded administrative activity with
    filtering and secret masking.
-   **Analytics** --- view operational summaries for appointments,
    patients, clinics, billing and queues.
-   **Medicine catalogue** --- manage the application's medicine
    catalogue.
-   **Alert centre** --- review supported administrative alerts.
-   **Billing oversight** --- review billing information, approvals and
    audit history.

### Platform capabilities

-   **Four roles** --- Patient, Doctor, Receptionist and Administrator.
-   **Independent role sessions** --- separate role-specific session and
    CSRF cookies support multiple role sessions in one browser.
-   **Authentication and account security** --- password reset, optional
    email two-factor authentication, patient Google Sign-In, rate
    limiting and security headers.
-   **Localization** --- English, Gujarati and Hindi language resources.
-   **Responsive interface** --- Blade views styled with Bootstrap 5.3,
    theme selection and responsive layouts.
-   **Progressive Web App support** --- web app manifest, service worker
    and offline fallback assets.
-   **Scheduled operations** --- appointment reminders, notification
    processing, expiry notifications and cleanup commands.
-   **Database integrity** --- migrations, transaction-aware workflows,
    authorization policies and concurrency protection for appointment
    booking.

> **Important clinical limitation:** the bundled drug-interaction
> reference data is demonstration-only and is not a licensed or
> clinically validated drug database. A licensed external interaction
> provider has not been integrated. Do not use the demo catalogue as a
> clinical prescribing authority.

> **Important service limitation:** the in-app assistance/SOS workflow
> is not an emergency service and does not contact emergency responders.
> It only creates an in-application assistance request for an eligible
> clinic workflow.

------------------------------------------------------------------------

## Tech Stack

  -----------------------------------------------------------------------
  Layer                               Technology
  ----------------------------------- -----------------------------------
  Backend framework                   Laravel 13

  Language / runtime                  PHP 8.3+

  Application architecture            Laravel MVC

  Frontend templates                  Blade

  UI framework                        Bootstrap 5.3

  Icons                               Bootstrap Icons

  Frontend build                      Vite 8, Laravel Vite Plugin

  JavaScript                          Modern JavaScript (ES modules)

  Database                            MySQL 8 / InnoDB

  ORM                                 Laravel Eloquent

  Authentication / authorization      Laravel authentication, middleware,
                                      policies and application services

  Automated PHP tests                 PHPUnit 12

  JavaScript tests                    Node.js test runner, jsdom

  Email                               Laravel Mail (SMTP or configured
                                      mail transport)

  Video                               WebRTC peer-to-peer media with
                                      application signalling

  Localization                        English, Gujarati and Hindi
  -----------------------------------------------------------------------

------------------------------------------------------------------------

## Architecture

<img width="10169" height="5601" alt="diagram" src="https://github.com/user-attachments/assets/09670217-2780-4cf8-b093-c1915f3035d7" />

------------------------------------------------------------------------

## Project Structure

``` text
Clinic Appointment/
├── app/
│   ├── Casts/                  # Custom Eloquent casts
│   ├── Console/Commands/       # Artisan commands
│   ├── Events/                 # Application events
│   ├── Exceptions/             # Domain and application exceptions
│   ├── Http/
│   │   ├── Controllers/        # Role-based and shared controllers
│   │   ├── Middleware/         # Authentication, role and security middleware
│   │   └── Requests/           # Form request validation
│   ├── Jobs/                   # Queued jobs
│   ├── Listeners/              # Event listeners
│   ├── Mail/                   # Mail classes
│   ├── Models/                 # Eloquent models
│   ├── Notifications/          # Notifications
│   ├── Policies/               # Authorization policies
│   ├── Services/               # Business logic and workflows
│   └── Support/                # Shared helpers and support code
│
├── bootstrap/                  # Laravel bootstrap files
├── config/                     # Application configuration
├── database/
│   ├── migrations/             # Database schema migrations
│   ├── optional-cleanup/       # Optional, documented cleanup material
│   └── seeders/                # Database and demo seeders
├── docs/                       # Project documentation
├── lang/
│   ├── en/                     # English translations
│   ├── gu/                     # Gujarati translations
│   └── hi/                     # Hindi translations
├── public/
│   ├── icons/                  # PWA and application icons
│   ├── images/                 # Public images
│   ├── index.php               # Laravel front controller
│   ├── manifest.webmanifest    # PWA manifest
│   ├── offline.html            # Offline fallback page
│   └── sw.js                   # Service worker
├── resources/
│   ├── css/                    # Application stylesheets
│   ├── js/                     # Frontend JavaScript
│   └── views/                  # Blade templates
├── routes/
│   ├── web.php                 # Main web routes
│   ├── billing.php             # Billing routes
│   ├── clinical_enhancements.php
│   ├── doctor_desk.php         # Doctor-managed front-desk routes
│   ├── patient_services.php    # Patient extra-service routes
│   └── console.php             # Scheduled commands
├── storage/                    # Runtime storage (generated/user files)
├── tests/
│   ├── Feature/                # Feature and integration tests
│   ├── Support/                # Test support utilities
│   ├── Unit/                   # Unit tests
│   ├── browser/                # Browser-oriented tests
│   └── js/                     # JavaScript tests
├── .env.example                # Environment template (no real secrets)
├── artisan                     # Laravel CLI entry point
├── composer.json               # PHP dependencies and scripts
├── composer.lock               # Locked PHP dependency versions
├── package.json                # Node dependencies and scripts
├── package-lock.json           # Locked Node dependency versions
├── phpunit.xml.dist            # PHPUnit configuration
├── vite.config.js              # Vite configuration
└── README.md
```

------------------------------------------------------------------------

## Getting Started

### Prerequisites

Install the following tools before setting up the project:

-   **PHP 8.3 or newer** with `pdo_mysql`, `mbstring`, `xml`, `curl`,
    `zip`, `openssl` and `intl`.
-   **Composer 2.x**.
-   **MySQL 8.0 or newer** with InnoDB support.
-   **Node.js** `^20.19` or `^22.13` (or a compatible newer version
    supported by `package.json`).
-   **npm** (included with Node.js).
-   A local PHP/MySQL environment such as Laragon, XAMPP or a manually
    configured stack.

### 1. Clone the repository

``` bash
git clone https://github.com/YOUR_USERNAME/ClinicConnect.git
cd ClinicConnect
```

Replace `YOUR_USERNAME` with the GitHub account or organization that
owns the repository.

### 2. Install dependencies

``` bash
composer install
npm install
```

### 3. Environment configuration

Create your local environment file:

``` bash
# Windows Command Prompt
copy .env.example .env

# macOS / Linux
cp .env.example .env
```

Generate the Laravel application key:

``` bash
php artisan key:generate
```

Open `.env` and configure at least the following values:

  -----------------------------------------------------------------------
  Variable                            Purpose
  ----------------------------------- -----------------------------------
  `APP_NAME`                          Application name

  `APP_ENV`                           Use `local` for development and
                                      `production` for deployment

  `APP_DEBUG`                         Keep `true` only for local
                                      development; use `false` in
                                      production

  `APP_URL`                           Base URL of the application

  `DB_CONNECTION`                     Database driver (`mysql`)

  `DB_HOST` / `DB_PORT`               MySQL host and port

  `DB_DATABASE`                       Database name

  `DB_USERNAME` / `DB_PASSWORD`       Database credentials

  `CLINIC_TIMEZONE`                   Clinic wall-clock timezone; default
                                      in the example is `Asia/Kolkata`

  `MAIL_*`                            Mail transport settings

  `GOOGLE_CLIENT_ID`                  Optional Google Sign-In client ID
                                      for patient sign-in

  `PUBLIC_BASE_URL`                   Public HTTPS base URL used to
                                      generate doctor QR profile links

  `VIDEO_*`                           Optional WebRTC signalling and TURN
                                      configuration

  `INTERACTION_PROVIDER`              Drug-interaction source mode:
                                      `local`, `none` or `external`
  -----------------------------------------------------------------------

Never commit your real `.env` file, database passwords, SMTP
credentials, API keys or private certificates.

### 4. Database setup

Create an empty MySQL database. Example:

``` sql
CREATE DATABASE clinicconnect
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
```

Update the `DB_*` values in `.env`, then run the migrations:

``` bash
php artisan migrate
```

For local demonstration data only:

``` bash
php artisan db:seed
```

The default seeder loads the project's local/demo data. Use fictional
data only in development and never seed demo accounts into a production
database.

**MySQL trigger permission note:** the schema includes database-level
integrity logic. Depending on MySQL binary logging and account
privileges, migration of triggers may require a sufficiently privileged
database account or an administrator to configure
`log_bin_trust_function_creators` appropriately.

**Existing database warning:** do not run `php artisan migrate:fresh`,
`php artisan db:wipe` or destructive cleanup scripts against a database
containing real or valuable data. Back up first and rehearse migrations
on a separate staging copy.

### 5. Build frontend assets

For development:

``` bash
npm run dev
```

For a production build:

``` bash
npm run build
```

### 6. Run the application

Start the Laravel development server:

``` bash
php artisan serve
```

Open:

``` text
http://localhost:8000
```

For local features that depend on queued work or scheduled tasks, run
these in separate terminal windows:

``` bash
php artisan queue:work
```

``` bash
php artisan schedule:work
```

In production, configure a process supervisor for the queue worker and a
system cron entry that runs Laravel's scheduler every minute:

``` cron
* * * * * cd /path/to/ClinicConnect && php artisan schedule:run >> /dev/null 2>&1
```

------------------------------------------------------------------------

## Roles and Access

The application provides four main roles. Access is enforced through
Laravel middleware, policies and service-level ownership/scope checks.

  -----------------------------------------------------------------------
  Role                                Main capabilities
  ----------------------------------- -----------------------------------
  **Administrator**                   Clinic and doctor onboarding,
                                      verification review, staff and
                                      permissions, audit logs, analytics,
                                      alerts, medicine catalogue and
                                      billing oversight.

  **Doctor**                          Doctor dashboard, schedules,
                                      appointments, consultations,
                                      clinical records, prescriptions,
                                      patient notes, QR profile,
                                      verification status and supported
                                      clinic desk operations.

  **Receptionist**                    Appointment requests, check-in, OPD
                                      queue, walk-ins, phone booking,
                                      clinic operations, billing and
                                      patient follow-up workflows.

  **Patient**                         Profile, clinic discovery,
                                      appointment requests, waitlist,
                                      family members, health records,
                                      invoices, consent, second opinions,
                                      in-app assistance, voice messages
                                      and insurance documents.
  -----------------------------------------------------------------------

A clinic's workflow configuration determines whether front-desk
operations are handled by a receptionist or by the doctor through the
doctor-managed desk.

------------------------------------------------------------------------

## Route Overview

ClinicConnect is a server-rendered Laravel web application; it does not
use a separate public React or REST API frontend. Main route files are:

  ------------------------------------------------------------------------
  Route file                           Responsibilities
  ------------------------------------ -----------------------------------
  `routes/web.php`                     Main application, authentication,
                                       dashboards, clinics, appointments
                                       and role workflows

  `routes/billing.php`                 Invoices, payments, receipts,
                                       insurance and billing approvals

  `routes/clinical_enhancements.php`   Care checklists, cross-clinic
                                       history, patient-visible notes and
                                       medicine catalogue

  `routes/patient_services.php`        Timeline, consent, second opinions,
                                       in-app assistance, voice messages
                                       and insurance documents

  `routes/doctor_desk.php`             Doctor-managed equivalents of
                                       supported receptionist/front-desk
                                       routes

  `routes/console.php`                 Scheduled reminders, notification
                                       processing, expiry alerts and
                                       cleanup commands
  ------------------------------------------------------------------------

To inspect the registered routes locally:

``` bash
php artisan route:list
```

------------------------------------------------------------------------

## Integrations

**Google Sign-In.** Optional patient sign-in is controlled by
`GOOGLE_CLIENT_ID`. Configure the OAuth client and allowed web origin in
the Google Cloud project before enabling it.

**Email.** Laravel Mail handles supported account, onboarding and
notification emails. Configure `MAIL_*` in `.env`. The `log` mailer is
intended for local development and writes messages to application logs;
it is not a production delivery service.

**WebRTC video.** Video consultations use application signalling and
peer-to-peer WebRTC media. A STUN server may be configured; TURN relay
settings are optional but may be required for users behind restrictive
networks. The application does not record consultation media.

**Doctor QR profiles.** `PUBLIC_BASE_URL` should be set to the public
HTTPS origin without a path. It is used to generate QR profile URLs; do
not rely on an incoming request Host header for public QR URL
generation.

**Drug-interaction provider.** The project includes a
provider-independent integration layer and a local demonstration
catalogue. A licensed external provider adapter and credentials are not
included. Do not treat the demonstration catalogue as clinically
validated.

------------------------------------------------------------------------

## Testing

PHP tests use PHPUnit and the MySQL test database configured in
`phpunit.xml.dist`. The test database must be separate from the
development database.

Create a dedicated test database, for example:

``` sql
CREATE DATABASE clinicconnect_test
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
```

Run the PHP test suite:

``` bash
composer test
```

Or invoke PHPUnit directly:

``` bash
vendor/bin/phpunit
```

Run JavaScript tests:

``` bash
npm run test:js
```

Build assets to verify the production frontend bundle:

``` bash
npm run build
```

**Important:** inspect `phpunit.xml.dist` before running tests. It
forces the database name to `clinicconnect_test`. Never point the test
suite at a database containing production or valuable development data.
Some concurrency tests use multiple processes and may clear test data in
the dedicated test database.

------------------------------------------------------------------------

## Building for Production

Before deployment:

1.  Configure production environment values with `APP_ENV=production`
    and `APP_DEBUG=false`.

2.  Use HTTPS and set secure session cookies.

3.  Configure a production MySQL database and least-privilege database
    user.

4.  Configure a real SMTP/mail transport.

5.  Build frontend assets:

    ``` bash
    npm ci
    npm run build
    ```

6.  Install PHP dependencies for production:

    ``` bash
    composer install --no-dev --optimize-autoloader
    ```

7.  Run database migrations after taking and verifying a backup:

    ``` bash
    php artisan migrate --force
    ```

8.  Configure the web server document root to point to the Laravel
    `public/` directory, not the repository root.

9.  Configure a supervised queue worker and the Laravel scheduler.

10. Set `PUBLIC_BASE_URL` to the production HTTPS origin and configure
    WebRTC/TURN settings if video consultations are enabled.

11. Configure regular encrypted database and private-file backups, and
    test the restore process.

After deployment, use Laravel's supported cache commands where
appropriate:

``` bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Do not expose `.env`, source files, private storage or database backups
through the web server.

------------------------------------------------------------------------

## Security Notes

-   **Secrets:** `.env` must remain untracked. Use `.env.example` only
    as a template and keep real credentials in deployment environment
    settings.
-   **Patient information:** use fictional data in public
    demonstrations. Never commit real patient records, identity
    documents, prescriptions, insurance documents, voice messages or
    database exports.
-   **Authorization:** role checks alone are not a substitute for record
    ownership checks. Preserve the existing middleware, policies and
    service-level authorization when changing workflows.
-   **Private documents:** patient/doctor documents are intended to be
    served through authorized application routes, not exposed as public
    static files.
-   **Sessions:** use HTTPS and secure cookies in production. Configure
    session, cache and queue storage for the production environment.
-   **Database changes:** back up before migrations or cleanup. Do not
    run destructive reset commands on production data.
-   **Clinical data:** the project does not claim HIPAA, GDPR, DPDP Act
    or other regulatory certification. Obtain independent security,
    privacy, legal and clinical review before handling real patient
    data.
-   **Emergency support:** in-app assistance requests are not emergency
    response services.
-   **Third-party services:** protect Google OAuth, SMTP and TURN
    credentials; rotate any secret that has ever been committed to a
    repository.

------------------------------------------------------------------------

## Known Limitations

-   The licensed external drug-interaction provider is not integrated.
    The local interaction catalogue is demonstration-only and is not
    clinically validated.
-   Real SMTP delivery depends on the deployment's mail provider and
    must be tested in that environment.
-   WebRTC connectivity can require a properly configured TURN relay;
    STUN-only connectivity is not guaranteed on every network.
-   Google Sign-In remains optional and requires valid OAuth
    configuration.
-   Translation resources are provided for English, Gujarati and Hindi;
    translation coverage may vary by screen.
-   The project is not represented as certified for any healthcare
    privacy or regulatory framework.
-   In-app assistance requests do not contact emergency services.
-   Features that depend on queues, scheduled commands, SMTP or external
    network services require those services to be configured and
    running.

------------------------------------------------------------------------

## Troubleshooting

**The application shows a database connection error.**

-   Confirm that MySQL is running.

-   Verify `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and
    `DB_PASSWORD` in `.env`.

-   Clear cached configuration after changing environment values:

    ``` bash
    php artisan config:clear
    ```

**The page loads without CSS or JavaScript.**

-   Install Node dependencies and build assets:

    ``` bash
    npm install
    npm run build
    ```

-   Confirm the web server can serve files from `public/build`.

**Emails are not arriving.**

-   Verify `MAIL_*` values and the sender address.
-   Check the Laravel log when using `MAIL_MAILER=log`.
-   Confirm the queue worker is running if the relevant mail is queued.

**Scheduled reminders or expiry alerts are not running.**

-   Run `php artisan schedule:work` locally.
-   In production, configure the Laravel scheduler cron and verify the
    process logs.

**PHP tests fail with a database error.**

-   Confirm the dedicated `clinicconnect_test` database exists.
-   Verify the database user has the required test database permissions.
-   Never change the test database to a production database.

**Video calls do not connect for some users.**

-   Confirm browser camera/microphone permissions and HTTPS.
-   Verify the configured STUN/TURN settings.
-   Some networks require a TURN relay even when STUN is configured.

------------------------------------------------------------------------

## Contributing

Contributions, bug reports and improvement suggestions are welcome.

1.  Fork the repository.
2.  Create a feature branch.
3.  Keep changes focused and consistent with the existing Laravel MVC
    structure.
4.  Preserve existing routes, role permissions, validation, database
    integrity and unrelated features.
5.  Add or update tests for behavior changes.
6.  Run PHP tests, JavaScript tests and the production asset build.
7.  Open a pull request describing the change and its verification.

Do not include secrets, real patient data, private documents, database
dumps or generated dependency folders in commits.

------------------------------------------------------------------------

## License

The project metadata currently identifies ClinicConnect as
**proprietary**. No open-source license grant is included in this
repository. All rights are reserved by the project owner unless a
separate license is added.

