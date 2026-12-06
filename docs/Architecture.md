# ClinicConnect — System Architecture

> **Documentation Index:** [Product Requirements](PRD.md) · [Architecture](Architecture.md) · [Technical Requirements](TRD.md) · [Claude Instructions](Claude.md) · [Project Tasks](Tasks.md)

| Field | Value |
|---|---|
| Purpose | Describes the architecture of ClinicConnect as it exists in the source code. |
| Scope | Structure, flows, data model, security and deployment. Setup commands are in [Technical Requirements](TRD.md); product behaviour is in [Product Requirements](PRD.md). |
| Last updated | 2026-12-06 |
| Verification | Derived from source inspection. Route totals come from `php artisan route:list` (Laravel 13.38.0, run in a scratch copy of the project with the terms-consent change set overlaid); table and relationship data come from migrations and Eloquent models. |

## 1. Architecture Overview

ClinicConnect is a **server-rendered monolith**: one Laravel 13 application (PHP ≥ 8.3) that renders Blade views, serves Bootstrap 5 assets built by Vite, and stores everything in MySQL 8. There is no separate API tier and no SPA; the few JSON endpoints (slot lookups, queue polling, video signalling, location dropdowns) are ordinary session-authenticated routes in `routes/web.php`.

Verified inventory:

| Item | Count / value | Source |
|---|---|---|
| Registered routes | **346** (116 `doctor/*`, 59 `patient/*`, 57 `receptionist/*`, 49 `admin/*`, 65 shared/public/auth) | `php artisan route:list` |
| Eloquent model classes | 90 (89 table-backed + `DoctorDeskActor`, an in-memory helper) | `app/Models` |
| Migrations | 135 (six are documented no-ops for retired features) | `database/migrations` |
| Policies | 19 | `app/Policies` |
| Service-layer classes | 83 PHP files under `app/Services` (including `Interactions/`) | `app/Services` |
| Scheduled commands | 10 scheduled entries (12 custom Artisan commands in total) | `routes/console.php`, `app/Console/Commands` |
| Blade views | 166 | `resources/views` |
| Tests | 1,105 PHPUnit tests listed + 60 Node tests | `phpunit --list-tests`, `tests/js` |

## 2. Architecture Style

- **Layered MVC with a service layer.** Controllers are thin; business rules live in `app/Services/*`; validation in `app/Http/Requests/*`; authorization in `app/Policies/*` and middleware.
- **Role-segregated URL space.** `/patient/…`, `/doctor/…`, `/receptionist/…`, `/admin/…` plus shared pages reachable under `/{role}/_/…`.
- **Database as an integrity layer.** Triggers, unique/guard rows and foreign keys back up application rules (slots, financial immutability, consent history).
- **Progressive enhancement.** Plain forms plus small per-feature JS modules (`resources/js`), no framework.
- **Conservative by default.** Fail-closed interaction checks, deny-by-default routes, catch-all 404/405 handler.

## 3. System Context

```mermaid
flowchart LR
    P[Patient]
    D[Doctor]
    R[Receptionist]
    A[Administrator]
    Q[Public visitor / QR scan]

    subgraph CC[ClinicConnect - Laravel 13 monolith]
        W[Web app: Blade + Bootstrap 5]
        S[Scheduler and queue worker]
    end

    DB[(MySQL 8)]
    SMTP[SMTP server]
    G[Google Identity Services]
    STUN[STUN / optional TURN]

    P --> W
    D --> W
    R --> W
    A --> W
    Q --> W
    W --> DB
    S --> DB
    S --> SMTP
    W --> SMTP
    W -. patient sign-in only .-> G
    P -. WebRTC media p2p .- D
    W -. ICE config .-> STUN
```

External dependencies are limited to MySQL, an SMTP transport, optional Google Sign-In and STUN/TURN. Nothing else (no SMS, payment gateway, AI, or licensing API) is integrated.

## 4. Application Layers

```mermaid
flowchart TB
    subgraph Presentation
        V[Blade views and components]
        J[resources/js modules + Vite assets]
    end
    subgraph HTTP
        MW[Middleware pipeline]
        C[Controllers]
        FR[Form Requests]
    end
    subgraph Domain
        SV[Services]
        PO[Policies and PermissionService]
        EV[Events and Listeners]
        MA[Mail / Notifications / Jobs]
    end
    subgraph Data
        M[Eloquent models]
        DB[(MySQL 8: tables, triggers, guard rows)]
    end
    V --> C
    J --> C
    MW --> C
    C --> FR
    C --> PO
    C --> SV
    SV --> M
    SV --> EV
    EV --> MA
    M --> DB
```

## 5. Laravel MVC Structure

| Directory | Responsibility |
|---|---|
| `app/Http/Controllers` | Role folders `Admin`, `Auth`, `Doctor`, `Patient`, `PatientExtras`, `Receptionist`, `Billing`, `Clinical`, `Shared`, `Staff`, `Video`, plus root controllers (home, dashboards, clinics, appointments, locale, theme, public doctor profile, prescription view). Shared traits in `Concerns/`. |
| `app/Http/Requests` | 49 Form Request classes grouped by domain (Appointments, Auth, Billing, Clinical, Queue, …). |
| `app/Http/Middleware` | 11 classes (see §6). |
| `app/Models` | 90 classes; `User` uses table `users` with `password_hash`. |
| `app/Services` | Business logic (see §11). |
| `app/Policies` | 19 policies (Appointment, Clinic, Doctor, Patient, Prescription, Invoice, Medicine, …). `Payment` is mapped to `InvoicePolicy` in `AppServiceProvider`. |
| `app/Support` | `RoleContext`, `ActorContext`, `Money`, `QrCode` (dependency-free encoder), `ProductionSafetyCheck`, `OnboardingFlash`, `helpers.php`. |
| `app/Console/Commands` | Scheduled and maintenance commands. |
| `app/Events`, `app/Listeners` | `AppointmentStatusChanged`, `AppointmentSlotFreed`; listeners sync the OPD queue, notify the waitlist and mark deliveries sent. |
| `resources/views` | 166 Blade templates: layouts, `components/`, role folders, `mail/`, `errors/`. |
| `routes` | `web.php` (requires `billing.php`, `clinical_enhancements.php`, `patient_services.php`, `doctor_desk.php`) and `console.php`. Only `web` routing, console and `/up` health are registered in `bootstrap/app.php`; there is **no `routes/api.php`**. |

## 6. Request Lifecycle

```mermaid
sequenceDiagram
    participant B as Browser
    participant SR as ScopeRoleContext
    participant SS as RoleAwareStartSession
    participant RT as Router
    participant MW as Route middleware
    participant C as Controller
    participant FR as FormRequest / Policy
    participant SV as Service
    participant DB as MySQL

    B->>SR: HTTP request (/doctor/..., /doctor/_/shared/...)
    SR->>SR: resolve role from URL, strip /_ marker
    SR->>SS: role selects the session cookie
    SS->>RT: session loaded (database driver)
    RT->>MW: throttle, auth, auth.session, account.active, role, clinic.workflow
    MW->>C: authorized request
    C->>FR: validate + authorize
    FR-->>C: validated data
    C->>SV: business operation
    SV->>DB: transaction (locks, guard rows)
    DB-->>SV: result
    SV-->>C: outcome / domain exception
    C-->>B: Blade view or redirect (EnsureSessionMatchesRole, SetLocale, SecurityHeaders on the way out)
```

Global middleware (prepended): `ScopeRoleContext`. Web group changes: `StartSession` is replaced by `RoleAwareStartSession`; appended are `EnsureSessionMatchesRole`, `SetLocale`, `SecurityHeaders` and, last, `EnsurePatientTermsAccepted` (patient consent gate; a no-op for guests, staff and patients who owe nothing; it is last so its own redirects still receive the security headers). CSRF uses `RoleAwareForgeryProtection` (role-specific `XSRF-TOKEN-{role}` cookie). Aliases: `role`, `account.active`, `clinic.workflow`, `auth.session`, `patient.city`. `EnsureClinicWorkflow` is promoted before `SubstituteBindings` so a forbidden doctor receives a uniform 403 rather than a 404 that would reveal record existence.

URL generation is rewritten by `URL::formatPathUsing` so that, inside a role context, shared URLs become `/{role}/_/…` and stay in that role's session.

## 7. Authentication Flow

```mermaid
flowchart TD
    A[GET /login/role] --> B[POST /login/role - throttle:login 5/min per id+IP]
    B --> C{Role}
    C -->|patient / admin| D[E-mail + password]
    C -->|doctor| E[Doctor ID + Clinic ID + password]
    C -->|receptionist| F[Receptionist ID + Clinic ID + password]
    D --> G[LoginService: password check - PBKDF2 / Laravel hash / legacy scrypt via FFI]
    E --> G
    F --> G
    G -->|fail| X[Generic error + audit]
    G --> H{2FA enabled?}
    H -->|yes| I[OTP e-mail - 6 digits, 5 min, 5 attempts, hashed] --> J[POST /two-factor]
    H -->|no| K[Complete login]
    J --> K
    K --> L[Session bound to role: auth.role, auth.clinic_id]
    L --> M[Every request: account.active re-check]
    M --> N{New patient who has not accepted Terms and Privacy?}
    N -->|yes| O[EnsurePatientTermsAccepted redirects to patient/terms - accept or log out]
    N -->|no| P[Normal access]
    O -->|accepted| P
```

Also: Google Sign-In (`POST /auth/google`, patients only, token verified by `GoogleAuthService`), patient registration (`/register`, role forced server-side), password reset (`password.*` routes, 60-minute broker) and staff onboarding (`onboarding` password broker, 72 h default via `AUTH_ONBOARDING_EXPIRE_MINUTES`).

Staff additionally require: doctor — `doctors.verification_status = APPROVED`, active, linked to the chosen active clinic via `clinic_doctors`; receptionist — belongs to the clinic, and the clinic must not be doctor-managed.

## 8. Role-Based Access Control

Authorization is layered; each layer only narrows access.

| Layer | Mechanism | Where |
|---|---|---|
| 1. Authentication | `auth`, `auth.session` (`AuthenticateSession`) | route groups in `web.php` |
| 2. Account validity | `EnsureAccountActive` (active user; doctor still linked to clinic; receptionist still active and clinic still not doctor-managed) | alias `account.active` |
| 3. Role | `EnsureRole` (`role:admin`, `role:doctor`, `role:admin,doctor`, …) | alias `role` |
| 4. Clinic workflow | `EnsureClinicWorkflow` (`clinic.workflow:doctor` for desk pages, `clinic.workflow:receptionist` for receptionist-management pages) | alias `clinic.workflow` |
| 5. Session/role match | `EnsureSessionMatchesRole` destroys a session used under another role's URL | web group |
| 6. Patient consent gate | `EnsurePatientTermsAccepted` (global `web` middleware, patients only): while `User::requiresTermsConsent()` is true only `patient.terms.*`, `logout`, `locale.*` and `account.theme` are reachable; other requests are redirected (or get a JSON 403) | `bootstrap/app.php` |
| 7. Object level | 19 Policies (`authorize`/`Gate`), e.g. `AppointmentPolicy`, `PatientPolicy`, `InvoicePolicy`, `ConsultationNotePolicy` | controllers |
| 8. Data scope | `ReceptionistScope` (clinic + doctor-access scope), `FrontDesk`/`DoctorDeskActor` (a doctor at a doctor-managed clinic is scoped to **only that doctor**) | services |
| 9. Granular permissions | `PermissionService`: user override (grant/deny) wins, else `role_permissions`. Seeded keys (migration 113): `staff.manage`, `staff.permissions.manage`, `documents.verify`, `applications.review`, `audit.view`, `analytics.view`, `alerts.manage` | admin screens |

Clinic identity always comes from the **server-side session** (`auth.clinic_id`), never from request input.

## 9. Database Architecture

- Engine: MySQL 8.0, InnoDB, `utf8mb4` (README and `.env.example`; the test configuration forces the `mysql` connection and database `clinicconnect_test`).
- Schema origin: migrations 001–083 reproduce the original application's schema; 084+ are additive (engine columns, billing, queue, admin, consents, video, etc.).
- Sessions, cache and queue default to the database (`SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` = `database` in `.env.example`).
- **Triggers** (need the MySQL `TRIGGER` privilege):
  - `trg_appt_slot_key_insert/update` (migration 084) — last-resort unique-slot rule.
  - Financial immutability (migration 104): `trg_invoice_key_*`, `trg_invoice_no_delete`, `trg_payment_no_delete`, `trg_payment_immutable`, `trg_event_no_delete/update`, `trg_item_*_guard`.
  - `trg_consent_events_no_update/no_delete` (migration 116) — append-only consent history.
- **Concurrency primitives:** `doctor_day_locks` guard rows (migration 086), `id_counters` and `opd_token_counters` locked with `SELECT … FOR UPDATE`, `lockForUpdate` on patient/request rows in `BookingService`.
- **Area handling (migration 134):** State and City are selects backed by `states`/`cities`; Area is free text stored in `patients.area_name`, `doctors.area_name`, `clinics.area_name`, `doctor_applications.area_name` and `doctor_applications.clinic_area_name`. The legacy `area_id` columns, their foreign keys and the `areas` table are kept (`clinics.area_id` became nullable). `area_id` is still read for old data (clinic display and discovery filtering, copied unchanged when an application is approved) and is cleared when a patient's city or state changes, but it is never accepted from forms. `GET /locations/areas` (`LocationController::areas`) is registered and returns legacy `areas` rows, but no Blade view or JS module calls it.
- **Patient consent columns (migration 135, on `users`):** `terms_consent_pending` (boolean, default false), `terms_accepted_at`, `terms_version`, `privacy_version`, `consent_ip` (45 chars, IPv6-safe), `consent_user_agent` (255 chars). Additive; every existing row defaults to "not pending", so legacy accounts are never asked. The flag is set to true only when a brand-new patient user is created (`RegisterController::store`, first-time Google sign-up in `GoogleLoginController`) and cleared on acceptance. Versions are constants `User::TERMS_VERSION` / `User::PRIVACY_VERSION` (both `1.0`). `consent_ip` and `consent_user_agent` are in `User::$hidden`. These columns are deliberately separate from the medical-consent tables `patient_consents` / `consent_documents`.
- **Retired tables:** six migrations are no-ops (004, 012, 025, 036, 109, 122) so fresh installs never create their tables; twelve further tables of removed features (e.g. `lab_*`, `feedback`, `vaccinations`, `patient_triage`, `recurring_appointment_*`, `appointment_forecasts`, `no_show_risk_snapshots`, `medicine_reminder_*`) are still created by their original migrations but have **no Eloquent model**. An opt-in clean-up migration lives in `database/optional-cleanup/` (not run by `migrate`). See [Retired Feature Tables](RETIRED_FEATURE_TABLES.md).

### 9.1 Table groups (tables created by migrations, with models unless noted)

| Group | Tables |
|---|---|
| Identity & access | `users`, `patients`, `doctors`, `receptionists`, `staff_members`, `staff_leaves`, `receptionist_doctor_access`, `receptionist_department_access`, `two_factor_settings`, `otp_codes`, `account_recovery_tokens`, `password_setup_tokens`*, `permissions`, `role_permissions`, `user_permission_overrides`, `dashboard_widget_prefs` |
| Geography & clinics | `states`, `cities`, `areas`, `clinics`, `clinic_doctors`, `clinic_holidays`, `clinic_capacity_snapshots` |
| Scheduling | `doctor_availability`, `doctor_breaks`, `doctor_leaves`, `doctor_day_locks`, `appointment_requests`, `appointments`, `appointment_status_history`, `appointment_waitlist`, `appointment_reminders`, `reminder_escalation_tasks`, `followups` |
| OPD | `opd_queue`, `opd_queue_history`, `opd_token_counters`* |
| Clinical | `vitals`, `diagnoses`, `prescriptions`, `prescription_items`, `medicines`, `drug_interactions`, `consultation_notes`, `consultation_note_addenda`, `doctor_note_templates`, `soap_notes`, `care_checklist_items`, `care_checklist_events`, `patient_visible_notes`, `patient_visible_note_events`, `cross_clinic_access_logs` |
| Billing | `invoices`, `invoice_items`, `invoice_events`, `payments`, `payment_transactions`, `billing_approvals`, `billing_settings`, `tax_categories`, `insurance_profiles` |
| Patient services | `family_members`, `documents`, `consent_documents`, `patient_consents`, `patient_consent_events`, `patient_messages`, `second_opinion_requests`, `second_opinion_records`, `sos_alerts`, `sos_alert_events`, `video_sessions`, `video_signals` |
| Onboarding & admin | `doctor_applications`, `doctor_documents`, `application_timeline_events`, `application_risk_scores`, `duplicate_detection_results`, `organization_recommendations`, `match_weight_profiles`, `doctor_qr_profiles`, `doctor_verification_badges`, `admin_alerts`, `admin_comments`, `audit_logs`, `id_counters` |
| Notifications | `notifications`, `notification_preferences`, `notification_user_settings`, `notification_deliveries`, `notification_delivery_attempts` |
| Legacy, no models (removed features) | `appointment_forecasts`, `feedback`, `lab_orders`, `lab_reports`, `lab_tests`, `medicine_reminder_logs`, `medicine_reminder_schedules`, `no_show_risk_snapshots`, `patient_triage`, `recurring_appointment_occurrences`, `recurring_appointment_plans`, `vaccinations` |
| Framework | `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens` (no models) |

\* created by a migration but without an Eloquent model.

### 9.2 Entity-relationship diagram

Only relationships declared in Eloquent models (`hasOne`/`hasMany`/`belongsTo`) are drawn. Columns are omitted; see migrations for full definitions.

```mermaid
erDiagram
    USERS ||--o| PATIENTS : has
    USERS ||--o| DOCTORS : has
    USERS ||--o| RECEPTIONISTS : has
    USERS ||--o{ USER_PERMISSION_OVERRIDES : has
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o| TWO_FACTOR_SETTINGS : has

    STATES ||--o{ CITIES : contains
    CITIES ||--o{ AREAS : contains
    STATES ||--o{ CLINICS : locates
    CITIES ||--o{ CLINICS : locates
    CITIES ||--o{ PATIENTS : locates

    CLINICS ||--o{ CLINIC_DOCTORS : links
    DOCTORS ||--o{ CLINIC_DOCTORS : links
    DOCTORS ||--o{ DOCTOR_AVAILABILITY : schedules
    DOCTORS ||--o{ DOCTOR_BREAKS : has
    DOCTORS ||--o{ DOCTOR_LEAVES : has
    DOCTORS ||--o| DOCTOR_QR_PROFILES : has
    DOCTORS ||--o{ DOCTOR_VERIFICATION_BADGES : earns
    CLINICS ||--o{ CLINIC_HOLIDAYS : has
    RECEPTIONISTS ||--o{ RECEPTIONIST_DOCTOR_ACCESS : scoped_by
    DOCTORS ||--o{ RECEPTIONIST_DOCTOR_ACCESS : grants

    PATIENTS ||--o{ FAMILY_MEMBERS : has
    PATIENTS ||--o{ APPOINTMENT_REQUESTS : submits
    APPOINTMENT_REQUESTS ||--o{ APPOINTMENTS : becomes
    PATIENTS ||--o{ APPOINTMENTS : books
    DOCTORS ||--o{ APPOINTMENTS : attends
    CLINICS ||--o{ APPOINTMENTS : hosts
    FAMILY_MEMBERS ||--o{ APPOINTMENTS : receives
    APPOINTMENTS ||--o{ APPOINTMENT_STATUS_HISTORY : logs
    APPOINTMENTS ||--o| OPD_QUEUE : queued_as
    OPD_QUEUE ||--o{ OPD_QUEUE_HISTORY : logs
    PATIENTS ||--o{ APPOINTMENT_WAITLIST : joins
    APPOINTMENTS ||--o| VIDEO_SESSIONS : may_have
    VIDEO_SESSIONS ||--o{ VIDEO_SIGNALS : exchanges

    APPOINTMENTS ||--o{ VITALS : records
    APPOINTMENTS ||--o{ DIAGNOSES : records
    APPOINTMENTS ||--o{ PRESCRIPTIONS : issues
    PRESCRIPTIONS ||--o{ PRESCRIPTION_ITEMS : lists
    MEDICINES ||--o{ PRESCRIPTION_ITEMS : referenced_by
    APPOINTMENTS ||--o| CONSULTATION_NOTES : documents
    CONSULTATION_NOTES ||--o{ CONSULTATION_NOTE_ADDENDA : amended_by
    APPOINTMENTS ||--o{ CARE_CHECKLIST_ITEMS : tracks
    APPOINTMENTS ||--o{ PATIENT_VISIBLE_NOTES : shares

    APPOINTMENTS ||--o{ INVOICES : billed_by
    INVOICES ||--o{ INVOICE_ITEMS : contains
    INVOICES ||--o{ PAYMENTS : settled_by
    INVOICES ||--o{ INVOICE_EVENTS : logs
    INVOICES ||--o{ BILLING_APPROVALS : needs
    PATIENTS ||--o{ INSURANCE_PROFILES : holds

    PATIENTS ||--o{ PATIENT_CONSENTS : grants
    PATIENT_CONSENTS ||--o{ PATIENT_CONSENT_EVENTS : logs
    PATIENTS ||--o{ SOS_ALERTS : raises
    SOS_ALERTS ||--o{ SOS_ALERT_EVENTS : logs

    DOCTOR_APPLICATIONS ||--o{ DOCTOR_DOCUMENTS : includes
    DOCTOR_APPLICATIONS ||--o{ APPLICATION_TIMELINE_EVENTS : logs
```

## 10. Model Relationships

Verified key relationships (declared in `app/Models`):

- `User` has one `Patient` / `Doctor` / `Receptionist`; has many notification preferences, OTP codes and permission overrides.
- `Appointment` belongs to `Patient`, `Doctor`, `Clinic`, optional `FamilyMember` and originating `AppointmentRequest`; has many vitals, diagnoses, prescriptions, invoices, status history, follow-ups, patient messages and SOAP notes; has one consultation note, one OPD queue entry and one video session (`hasOne` in code).
- `Invoice` has many items, payments, events and approvals; `Payment` can reference a parent payment (`refundOf`).
- `DoctorDeskActor extends Receptionist` and is never persisted (save/delete refused).
- `Clinic.requires_receptionist` (migration 131) decides whether a clinic is doctor-managed.

## 11. Controller and Service Responsibilities

| Service namespace | Responsibility |
|---|---|
| `Appointments` | `BookingService` (requests, approval, transitions, guard rows), `SlotService`, `PhoneBookingService`, `WaitlistService`, `ReceptionistScope`, `AppointmentNotifier`, `AppointmentCodeGenerator`, `ClinicTime` |
| `Auth` | `LoginService`, `OtpService`, `PasswordService`, `GoogleAuthService`, `IdRecoveryService` |
| `Billing` | `InvoiceService`, `InvoiceCalculator`, `PaymentService`, `ApprovalService`, `ReceiptService`, `InsuranceService`, `BillingNumbers`, `FinancialLog` |
| `Clinical` | `PrescriptionService`, `DiagnosisService`, `VitalsService`, `ConsultationNoteService`, `PatientVisibleNoteService`, `CareChecklistService`, `CrossClinicHistoryService`, `MedicineCatalogueService`, `ClinicalRules`; `Interactions/` holds the provider abstraction (`InteractionProvider`, `LocalCatalogueProvider`, `UnconfiguredProvider`, `ExternalHttpProvider`, `InteractionAdapter`) |
| `Clinics` | `ClinicDiscoveryService`, `ClinicWorkflow`, `FrontDesk`, `DoctorFeeService` |
| `Doctor` | `DoctorQrService`, `DoctorVerificationService`, `ReceptionistProvisioningService` |
| `Admin` | `ApplicationReviewService`, `DoctorOnboardingService`, `DocumentVerificationService`, `StaffManagementService`, `AnalyticsService`, `AlertService` |
| `Queue` | `OpdQueueService` (registered as a singleton), `OpdTokenService` |
| `Notifications` / `Reminders` | `NotificationDispatcher` (channels `in_app`, `email`; de-duplicates by subject+channel; daily cap), `NotificationCentreService`, `QuietHours`, `StaffNotifier`, `ReminderService` |
| `Onboarding` / `Identity` | `AccountSetupLinkService`, `OnboardingMailer` (mail sent after commit); `CredentialGenerator` (`DOC-`, `REC-`, `CLN-` IDs) |
| `PatientExtras` / `Patients` / `Video` | consents, timeline, second opinions, SOS, voice messages, insurance documents; profile, family, location scope; `VideoCallService` |

Cross-cutting: `AuditLogger` (writes `audit_logs`), `PermissionService`.

Patient Terms & Privacy consent is handled in `RegisterController::terms()/acceptTerms()` (routes `patient.terms.show` / `patient.terms.accept`, throttled with `appointment-actions`); the accept action locks the user row in a transaction, records acceptance once and writes an audit entry.

Controllers validate through Form Requests, authorize through policies, call a service and return a view/redirect. Domain failures use dedicated exceptions (`BookingException`, `BillingException`, `ClinicalException`, `VideoCallException`, `LoginException`).

## 12. Frontend Architecture

- **Rendering:** Blade layouts in `resources/views/layouts` (`app.blade.php`, partials), reusable components in `resources/views/components` (`ui`, `form`, `nav`, `dash`, breadcrumbs, status badges, verification badge, disclaimer).
- **Assets:** Vite 8 with `laravel-vite-plugin`; inputs `resources/css/shell.css`, `resources/css/guest.css`, `resources/js/app.js` (`vite.config.js`). Bootstrap 5.3, Bootstrap Icons, Popper, Inter and Montserrat fonts via npm.
- **JS modules** (`resources/js`): `appointments`, `billing`, `clinical`, `dictation`, `opd`, `phone-booking`, `pwa`, `sidebar`, `theme`, `video-call`, `voice`. Covered by Node tests in `tests/js` using jsdom.
- **PWA:** `public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`. The service worker caches only the offline page and hashed `/build/assets` and `/icons` files, never HTML or authenticated data, and never touches non-GET requests.
- **Theme:** light / dark / system, preference stored per user and toggled via `POST /account/theme`.
- **Pagination:** Bootstrap 5 (`Paginator::useBootstrapFive()`); custom `@money` Blade directive for currency formatting.

## 13. Email and Notification Architecture

```mermaid
flowchart LR
    E[Domain event or scheduled command] --> N[NotificationDispatcher]
    N --> IA[in_app: notifications row]
    N --> EM[email: notification_deliveries row]
    EM --> Q[Queued AppointmentMail]
    Q --> W[queue:work]
    W --> T[Mail transport - smtp or log]
    T --> MS[MarkDeliverySent listener / failure handler]
    CMD[notifications:process every 5 min] --> EM
```

- `AppointmentMail` implements `ShouldQueue`. `DoctorApprovedNotification` and `ReceptionistWelcomeNotification` are deliberately **not** queued and are sent synchronously after the database commit so a one-time link never sits in a job payload. `OtpCodeMail`, `ResetPasswordLink` and `IdRecoveryMail` cover login and recovery; `ProcessIdRecoveryRequest` is a queued job that always runs for every recovery request so response time does not reveal whether an account exists.
- Delivery states: queued / sent (accepted by the mail transport) / failed; an attempt log is kept per delivery.
- Preferences: per-user settings, quiet hours, patient-selectable reminder lead times, a cap of 4 reminder/escalation in-app messages per user per day.
- `MAIL_MAILER=log` writes full messages, including setup links, to `storage/logs` and is for local development only.

## 14. External Integrations

| Integration | Where | Notes |
|---|---|---|
| MySQL 8 | all | triggers require privileges |
| SMTP | `config/mail.php` | real delivery unverified |
| Google Identity Services | `GoogleAuthService`, CSP allows only `accounts.google.com` | optional |
| STUN/TURN | `config/clinicconnect.php` `video.*` | TURN credentials derived from a coturn static secret, short-lived |
| Drug-interaction provider | `AppServiceProvider` binding | `local` / `none` / `external` (no adapter exists) |

## 15. Background Jobs and Scheduling

Declared in `routes/console.php` (requires `* * * * * php artisan schedule:run`, or `schedule:work` locally, plus `queue:work`):

| Command | Schedule |
|---|---|
| `appointments:send-reminders` | every 10 min, no overlap |
| `appointments:prune-locks` | daily 03:30 |
| `notifications:process` | every 5 min, no overlap |
| `reminders:escalate` | every 10 min, no overlap |
| `opd:check-waits` | every 15 min, no overlap |
| `admin:generate-alerts` | every 15 min, no overlap |
| `voice:prune` | daily 03:45 |
| `insurance-docs:notify-expiry` | daily 07:30 |
| `recovery:prune` | daily 04:00 |
| `video:prune` | hourly |

Manual commands: `doctors:ensure-qr`, `billing:encrypt-insurance [--dry-run]`.

Queued work: `AppointmentMail`, `ProcessIdRecoveryRequest` (queue connection `database` by default).

## 16. Testing Architecture

- **PHPUnit 12** (`phpunit.xml.dist`): suites `Unit` and `Feature`; forced MySQL connection to database `clinicconnect_test`; `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=array`, `CACHE_STORE=array`. `tests/TestCase.php` refuses to run unless the configured database name ends in `_test`.
- Groups reported by `phpunit --list-groups`: `default` (1,052), `concurrency` (45), `migration` (8). Concurrency tests spawn separate PHP processes (`tests/Support/*_worker.php`).
- Feature test folders: AdminManagement, Appointments, Auth, Authorization, Billing, Cleanup, ClinicWorkflow, ClinicalEnhancements, ClinicalRecords, Database, DoctorProfile, Integrations, Location, Onboarding, OpdQueue, PatientManagement, PatientServices, UiChanges. Fixtures live in `tests/Support`.
- `tests/Feature/Auth/PatientTermsConsentTest.php` (30 tests) covers the consent gate: new e-mail and Google registrations, no duplicate on Google retry, blocked patient pages and services, redirect to the originally requested page, no redirect loop, unaffected existing patients and staff, server-side checkbox validation, single recording of IP/user agent, version-bump behaviour, 2FA interplay and migration defaults. Brand-new-patient tests elsewhere (`FeeSynchronisationTest`, `PatientCityScopeTest`) now post to `patient.terms.accept` first.
- **Node:** `node --test tests/js/*.test.mjs` (9 files, 60 tests — all passed when executed during this audit).
- `tests/browser/independent_sessions_e2e.cjs` is a scripted browser check of the independent-session behaviour (not wired into a package script; Needs Verification of its prerequisites).

## 17. Deployment Architecture

```mermaid
flowchart LR
    U[Users] --> LB[HTTPS reverse proxy / web server]
    LB --> FPM[PHP-FPM 8.3 - Laravel public/index.php]
    FPM --> DB[(MySQL 8 InnoDB)]
    subgraph Host
        FPM
        QW[queue:work - supervised]
        CR[cron: schedule:run every minute]
        FS[(storage/app/private - uploads)]
    end
    QW --> DB
    CR --> FPM
    FPM --> FS
    QW --> SMTP[SMTP provider]
    FPM -. optional .-> TURN[coturn TURN]
    BK[Encrypted mysqldump backups] --> DB
```

This is a recommended topology derived from the README production notes; no container, CI/CD or infrastructure-as-code files exist in the repository (**Needs Verification** for any hosting the owner actually uses). Production requirements: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, HTTPS, trusted proxies if behind a load balancer, a real mail transport, a supervised queue worker, the scheduler, and `php artisan config:cache route:cache view:cache`.

## 18. Security Architecture

| Control | Implementation |
|---|---|
| Session isolation | Per-role cookie names (`{app}-{role}-session`), `EnsureSessionMatchesRole`, DB sessions, `SESSION_ENCRYPT=true`, `SameSite=lax` |
| CSRF | Stock Laravel protection via `RoleAwareForgeryProtection` (per-role XSRF cookie) |
| Passwords | PBKDF2/legacy scrypt verification, rehash on login, minimum 10 chars mixed case + number, dummy verification on unknown users |
| Brute force | Named rate limiters (login 5/min per id+IP, 30/min per IP, 30/h per id; OTP, reset, ID recovery, register, patient search, billing, clinical, SOS, uploads, …) |
| 2FA | Optional e-mail OTP, hashed, single use |
| Headers | Nonce CSP (skipped only while the Vite `hot` file exists), `X-Frame-Options: DENY`, `nosniff`, referrer policy, permissions policy (camera/microphone/geolocation self), HSTS on HTTPS, `no-store` for authenticated responses |
| Data protection | Insurance data encrypted (`LegacySafeEncrypted` cast), masked patient search, private upload disk, per-document authorization |
| Integrity | DB triggers, immutability rules, append-only histories, audit log with secret masking |
| Patient consent gate | Server-side, database-read on every request, so closing the modal, refreshing, a second tab or a client-supplied flag cannot bypass it; staff roles are never gated; consent IP and user agent are hidden from serialisation |
| Misconfiguration guard | `ProductionSafetyCheck` aborts HTTP boot in production if debug is on or the cookie is not secure |
| Enumeration resistance | Uniform 403 for workflow gates, constant-work ID recovery, generic login errors |
| Public endpoints | `/d/{token}` requires a 48-hex token and is throttled; QR base URL comes from `PUBLIC_BASE_URL` or `APP_URL`, never the Host header |

## 19. Important Design Decisions

1. **Keep the original database schema** (migrations 001–083) and extend additively, so existing data can move across.
2. **URL-derived role context** instead of a role switcher, enabling four simultaneous sessions in one browser.
3. **Booking uses requests + approval** rather than instant booking, with guard rows and triggers as concurrency backstops.
4. **Doctor-managed clinics** reuse receptionist code through an in-memory `DoctorDeskActor`, avoiding duplicated business logic.
5. **No payment gateway**: payments are recorded facts, protected by triggers.
6. **Fail-closed interaction checks** behind a provider interface that can be swapped without touching callers.
7. **Retired migrations kept as no-ops** so migration history on installed databases stays valid.
8. **Polling instead of WebSockets** for queue screens and WebRTC signalling.
9. **Consent gate as one global middleware** instead of route-group middleware, because patient pages are spread across several route files and shared routes; legacy accounts are excluded by a default-false flag, and re-consent after a version bump applies only to patients with a recorded acceptance.

## 20. Known Architectural Limitations

- No API tier, no WebSockets/broadcasting (`BROADCAST_CONNECTION` is `null` in tests); real-time features rely on polling.
- Database-backed queue, cache and sessions limit horizontal scaling headroom (no Redis configured by default).
- MySQL triggers add a deployment privilege requirement and complicate managed-database hosting.
- Application-level (not storage-level) immutability for clinical records.
- The legacy `areas` table and `*.area_id` columns are retained only for historical data; new data uses the `area_name` text columns.
- Twelve unused legacy tables remain in the schema of fresh installs (migrations 005, 008, 056, 060, 061, 064, 069, 072, 073, 080, 110 and 114 still create them) until the optional clean-up is applied.
- `clinics.cross_clinic_sharing` has no admin UI (README).
- The Terms & Privacy wording is an unreviewed owner draft, exists only in English (`lang/en/consent.php`), and there are no standalone Terms/Privacy pages to link to; no retention rule is defined for `consent_ip` / `consent_user_agent`.
- i18n coverage is partial (see [PRD §14](PRD.md#14-multilingual-requirements)).
- Slot-based concurrency has been proven only on the test machine described by the project (README); re-run the `concurrency` group on target infrastructure.
