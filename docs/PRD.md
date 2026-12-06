# ClinicConnect — Product Requirements Document (PRD)

> **Documentation Index:** [Product Requirements](PRD.md) · [Architecture](Architecture.md) · [Technical Requirements](TRD.md) · [Claude Instructions](Claude.md) · [Project Tasks](Tasks.md)

## 1. Document Information

| Field | Value |
|---|---|
| Project | ClinicConnect |
| Repository | <https://github.com/Vaibhav-1786/Clinic_appointment_laravel.git> |
| Document purpose | Defines what ClinicConnect is, who it serves and which behaviour is implemented, partial, blocked, removed or planned. |
| Scope | Product-level requirements. Technical design is in [Architecture](Architecture.md) and [Technical Requirements](TRD.md); work items are in [Project Tasks](Tasks.md). |
| Last updated | 2026-12-06 |
| Evidence base | Source audit of `app/`, `routes/`, `database/`, `config/`, `resources/`, `lang/`, `tests/`, `composer.json`, `package.json`, `.env.example`, `phpunit.xml.dist` and `README.md`. |

### 1.1 Status legend

| Label | Meaning |
|---|---|
| **Implemented** | Routes, controller/service code, persistence and automated tests exist in the repository. PHP tests were **not executed** during this audit (no MySQL server available), so "Implemented" means *source-verified*, not *test-run-verified*. |
| **Partial** | Some of the capability exists; the gap is stated. |
| **Blocked** | Cannot proceed without an external decision or approval. |
| **Removed** | Deliberately removed from the product (see §18). |
| **Planned** | Not implemented. |
| **Needs Verification** | Cannot be confirmed from source alone. |

## 2. Project Overview

ClinicConnect is a multi-role clinic management web application built with Laravel 13, Blade and Bootstrap 5. It covers the full outpatient journey: public clinic discovery, appointment requests and approval, front-desk operations, OPD queueing, clinical records, billing, notifications and clinic/doctor onboarding.

The repository is the **in-progress migration** of an earlier Flask + React + Vite application to Laravel (`composer.json` description and `README.md`). The README states that the build should not yet be treated as a full replacement of the original system.

## 3. Product Vision

A single, role-aware platform where patients find and book care, clinic staff run the day efficiently, doctors record care safely, and administrators govern onboarding, quality and finances — with audit trails, conservative security defaults and honest labelling of anything unverified.

## 4. Problem Statement

Small and mid-sized clinics often run appointments, queues, records and billing on disconnected tools (paper, phone, spreadsheets). This causes double-booked slots, long unmanaged waits, lost records, unauditable payments and no consistent way to verify the doctors and clinics listed to patients.

## 5. Product Objectives

1. Prevent double booking through database-backed, concurrency-tested slot control.
2. Give each of the four roles only the screens and data they need (server-enforced).
3. Keep clinical and financial records tamper-resistant and auditable.
4. Reduce no-shows and idle time via reminders, waitlists and a live OPD queue.
5. Support English, Hindi and Gujarati (partially — see §14).
6. Remain simple to deploy: Laravel + MySQL + a queue worker and scheduler, no mandatory third-party SaaS.

## 6. Target Users

| User | Context |
|---|---|
| Patients and their family members | Search clinics, request appointments, view records and invoices. |
| Doctors | Work in one or more clinics; run consultations and schedules. |
| Receptionists | Operate a clinic's front desk. |
| Clinic/platform administrators | Review onboarding applications, verify documents, manage staff, billing oversight and analytics. |

## 7. User Roles and Responsibilities

The four roles are defined in `App\Models\User` (`ROLE_PATIENT`, `ROLE_RECEPTIONIST`, `ROLE_DOCTOR`, `ROLE_ADMIN`) and enforced by `EnsureRole` middleware plus model policies.

| Role | Sign-in identifier | Core responsibilities |
|---|---|---|
| **Patient** | E-mail + password (optional city on the form); Google Sign-In (patients only, if `GOOGLE_CLIENT_ID` is set) | First-time Terms of Service & Privacy Notice acceptance (new accounts only), profile, family members, booking/cancel/reschedule, waitlist, queue status, health records, visit notes, invoices/payments, insurance profiles and documents, consents, second opinions, assistance requests (SOS, in-app only), voice messages, health timeline. |
| **Doctor** | Doctor ID (`DOC-…`) + Clinic ID (`CLN-…`) + password | Own appointments and status workflow, schedule (working windows, breaks, leave, slot length), consultation (vitals, diagnoses, prescriptions, notes, patient-visible notes, care checklist), OPD queue, QR profile, receptionist management, consultation fee, second-opinion responses, consent-gated cross-clinic history, read-only billing. In a **doctor-managed clinic** (`clinics.requires_receptionist = false`) the doctor also uses the mirrored **front desk** pages (`/doctor/desk/...`). |
| **Receptionist** | Receptionist ID (`REC-…`) + Clinic ID + password | Request queue (approve/reject/reschedule/cancel), today's appointments and check-in, phone/in-person booking, walk-in registration, OPD board, waitlist, holidays, vitals capture, billing desk (invoices, payments, refunds request), reminder follow-ups, assistance-request handling. Scoped to the signed-in clinic and the receptionist's doctor-access scope. |
| **Administrator** | E-mail + password | Clinic/doctor onboarding and application review, document verification, doctor verification badges, staff activation and permission overrides, audit log viewer, analytics, billing overview/approvals, alert centre, medicine catalogue. |

## 8. Functional Requirements

Requirement IDs are stable references for [Tasks](Tasks.md).

### 8.1 Authentication and accounts
| ID | Requirement | Status |
|---|---|---|
| FR-AUTH-01 | Role-specific login pages `/login/{patient\|doctor\|receptionist\|admin}`; `/login` forwards to patient login. | Implemented |
| FR-AUTH-02 | Patient self-registration; the role is never taken from user input. | Implemented |
| FR-AUTH-03 | Password reset by e-mail link; password change for signed-in users. | Implemented |
| FR-AUTH-04 | Optional e-mail one-time-code two-factor authentication (6-digit, 5-minute, 5 attempts). | Implemented |
| FR-AUTH-05 | Google Sign-In for patients, disabled when `GOOGLE_CLIENT_ID` is empty. | Implemented (live Google flow: Needs Verification) |
| FR-AUTH-06 | Legacy password-hash bridge (PBKDF2 natively; scrypt needs PHP FFI). | Implemented |
| FR-AUTH-07 | Independent per-role sessions: all four roles can be signed in at once in one browser. | Implemented |
| FR-AUTH-08 | Doctor/receptionist/clinic ID recovery by e-mail (single-use, expiring link). | Implemented |
| FR-AUTH-09 | Onboarding e-mails carry a one-time password-setup link (no password is ever shown or sent). | Implemented |
| FR-AUTH-10 | Deactivated accounts are signed out on their next request. | Implemented |
| FR-AUTH-11 | **First-time patient Terms of Service & Privacy Notice consent.** A brand-new patient account (e-mail registration or first-time Google sign-up) must accept a five-section notice in a non-dismissible modal at `/patient/terms` before using any patient page; the server blocks every other patient URL until acceptance (JSON callers get a 403 with the target). Only logout, language and theme switches remain available. Acceptance is validated and recorded server-side (timestamp, terms and privacy versions, IP address, user agent) and audit-logged as `CONSENT_TERMS_ACCEPTED`. Existing accounts and all staff roles are never asked. A version bump re-asks only patients who have a recorded acceptance of an older version. | Implemented (PHP tests not executed). **Wording is an owner-supplied DRAFT and needs legal review**; English only (see §14) |

### 8.2 Clinic discovery and patient profile
| ID | Requirement | Status |
|---|---|---|
| FR-DISC-01 | Public clinic discovery: State and City selects, a **free-text Area filter** (partial match), search and specialty filter; clinic detail with bookable doctors. | Implemented |
| FR-DISC-02 | Public doctor profile page reached from a QR code (`/d/{token}`), disable/regenerate by the doctor. | Implemented |
| FR-PAT-01 | Patient registration and profile: State and City selects plus an optional **free-text Area** (max 150 characters); a saved city is required before booking. | Implemented |
| FR-LOC-01 | Area is free text (`area_name`, `clinic_area_name`) in the patient, doctor and clinic forms. Legacy `area_id` columns and the `areas` table are retained for old data and are never accepted from the browser (migration `134_convert_area_fields_to_text.php`). `GET /locations/areas` still exists and returns legacy Area rows for a city, but no current form calls it. | Implemented |
| FR-PAT-02 | Family members (soft delete) with correct attribution of bookings and clinical records. | Implemented |

### 8.3 Appointments
| ID | Requirement | Status |
|---|---|---|
| FR-APPT-01 | Patient sends a booking **request** for a live slot; reception approves, rejects, reschedules or cancels it. | Implemented |
| FR-APPT-02 | Overlap-proof booking (per-doctor/day guard rows, interval-overlap check in a transaction, slot-key triggers as backstop). | Implemented |
| FR-APPT-03 | Status workflow `CONFIRMED → CHECKED_IN → IN_CONSULTATION → COMPLETED`, with `CANCELLED` / `NO_SHOW` exits (`BookingService::TRANSITIONS`). | Implemented |
| FR-APPT-04 | Patient cancel, reschedule, printable slip, attendance confirmation. | Implemented |
| FR-APPT-05 | Waitlist: join, claim a freed slot, leave; staff can notify. | Implemented |
| FR-APPT-06 | Doctor schedule: weekly windows, breaks, leave, slot length (5–60 min choices); clinic holidays. | Implemented |
| FR-APPT-07 | Phone / in-person booking by reception with masked patient search and walk-in registration. | Implemented |
| FR-APPT-08 | Booking horizon limited to 365 days; default slot 15 minutes. | Implemented (`config/clinicconnect.php`) |

### 8.4 OPD queue and reminders
| ID | Requirement | Status |
|---|---|---|
| FR-OPD-01 | Daily per-doctor tokens for check-in and walk-in; priorities; call-next/start/complete/skip/no-show. | Implemented |
| FR-OPD-02 | Live queue screens for receptionist, doctor and patient (browser polling, default 15 s). | Implemented |
| FR-OPD-03 | Long-wait alerts (default 60 min) and late-arrival marker (default 15 min grace). | Implemented |
| FR-REM-01 | Appointment reminders (default 24 h before; patient lead times 2/6/12/24/48 h), confirmation, retry back-off and escalation to reception follow-up tasks. | Implemented (needs scheduler + queue worker; real SMTP delivery: Needs Verification) |

### 8.5 Clinical records
| ID | Requirement | Status |
|---|---|---|
| FR-CLIN-01 | Vitals (patient, doctor, receptionist), diagnoses. | Implemented |
| FR-CLIN-02 | Prescriptions: draft → finalize → cancel; immutable once finalized; printable. | Implemented |
| FR-CLIN-03 | Medication-interaction and allergy screening that **fails closed**; warnings need a reasoned acknowledgement. | Partial — only the local demonstration catalogue exists |
| FR-CLIN-04 | Doctor-only consultation notes: draft, sign, addenda, templates. | Implemented |
| FR-CLIN-05 | Patient-visible notes (separately published/withdrawn by the doctor). | Implemented |
| FR-CLIN-06 | Care checklist (pending/completed/skipped with history). | Implemented |
| FR-CLIN-07 | Browser-based voice dictation for notes (no audio stored). | Implemented (real-browser/microphone testing: Needs Verification) |
| FR-CLIN-08 | Consent-gated, audited cross-clinic patient history. | Implemented (`clinics.cross_clinic_sharing` has no admin screen per README) |
| FR-CLIN-09 | Licensed drug-interaction provider. | **Blocked** — awaiting licensed provider approval; `INTERACTION_PROVIDER=external` requires an adapter that does not exist |
| FR-CLIN-10 | Administrator medicine catalogue (create/edit/deactivate/reactivate). | Implemented |

### 8.6 Billing
| ID | Requirement | Status |
|---|---|---|
| FR-BILL-01 | Invoices: draft → issue, line items, consultation fee, fixed/percentage discounts. | Implemented |
| FR-BILL-02 | Receptionist discount limit per clinic (defaults 10 % / INR 500); larger discounts need admin approval. | Implemented |
| FR-BILL-03 | Optional GST engine (off by default; no tax rates are shipped). | Implemented (tax correctness: Needs Verification, not tax-reviewed) |
| FR-BILL-04 | **Manually recorded** payments (partial/multiple, idempotent), refunds requiring admin approval, printable receipts/invoices. | Implemented — **no payment gateway exists** |
| FR-BILL-05 | Financial immutability: database triggers block deleting invoices/payments and editing issued data. | Implemented |
| FR-BILL-06 | Insurance profiles (encrypted at rest, masked) and manual claim references. | Implemented |
| FR-BILL-07 | Admin billing overview, approvals queue, invoice review and event history. | Implemented |

### 8.7 Administration
| ID | Requirement | Status |
|---|---|---|
| FR-ADM-01 | Clinic/doctor application review: `PENDING → UNDER_REVIEW → (MORE_INFORMATION_REQUIRED) → APPROVED/REJECTED`, transaction-safe. In the current code the only place an application is created is the admin onboarding form (`DoctorOnboardingService`); no public or doctor-facing application form was found (other entry points: Not verified). | Implemented — manual review only; **no external licensing-authority integration** |
| FR-ADM-02 | Secure private document storage with allow-listed types, size limits, per-document authorization, verify/reject with reason, expiry alerts. | Implemented |
| FR-ADM-03 | Admin-created doctors (existing or new clinic; free-text Area, required for a new clinic) with generated Doctor/Clinic IDs and a one-time setup e-mail. | Implemented |
| FR-ADM-04 | Doctor verification badge, granted only by an authorised admin. | Implemented |
| FR-ADM-05 | Staff activation/deactivation and per-user permission overrides (self-change blocked). | Implemented |
| FR-ADM-06 | Read-only audit-log viewer with filtering and secret masking. | Implemented |
| FR-ADM-07 | Analytics (appointments, patients, clinics, billing, queue) with gross charges, recorded payments, refunds and outstanding kept distinct. | Implemented |
| FR-ADM-08 | Alert centre with de-duplicated, scheduler-generated alerts. | Implemented |

### 8.8 Patient services
| ID | Requirement | Status |
|---|---|---|
| FR-EXT-01 | Health timeline. | Implemented |
| FR-EXT-02 | Consent vault (grant/withdraw; append-only event history). | Implemented |
| FR-EXT-03 | Second-opinion requests answered by another doctor. | Implemented |
| FR-EXT-04 | Assistance request (SOS) — **in-app only, never contacts emergency services**. | Implemented |
| FR-EXT-05 | Voice messages with retention pruning (default 365 days; 5 MB / 300 s limits). | Implemented |
| FR-EXT-06 | Insurance documents with expiry notifications. | Implemented |
| FR-EXT-07 | Video consultations: WebRTC peer-to-peer media, polling signalling, never recorded, optional TURN. | Implemented (real TURN relay: Needs Verification) |
| FR-EXT-08 | Read-only PWA (offline page, static asset caching only). | Implemented |

## 9. Non-Functional Requirements

| Area | Requirement | Evidence |
|---|---|---|
| Security | Server-side authorization on every request; CSRF; CSP with nonces; rate limiting; encrypted sessions. | `bootstrap/app.php`, `SecurityHeaders`, `AppServiceProvider` |
| Integrity | Concurrency-safe booking and ID generation; financial append-only triggers. | Migrations 084, 086, 104; `tests/Feature/*/Concurrent*` |
| Performance | Live queue polling every 15 s; video signalling poll 1 s (configurable). | `config/clinicconnect.php` |
| Availability | Health endpoint `GET /up`. | `bootstrap/app.php` |
| Maintainability | Laravel MVC + service layer + form requests + policies. | `app/` layout |
| Portability | MySQL 8 / InnoDB / utf8mb4; PHP ≥ 8.3. | `composer.json`, `.env.example` |
| Time handling | Appointments stored in clinic wall-clock time using `CLINIC_TIMEZONE` (default `Asia/Kolkata`, an **assumption**). | `config/clinicconnect.php` |
| Testability | PHPUnit suite (1,105 tests listed) and Node test runner (60 tests). | See [TRD §18](TRD.md#18-testing-instructions) |

## 10. Feature Modules

| Module | Primary roles | Status |
|---|---|---|
| Authentication and sessions | All | Implemented |
| Clinic discovery and QR doctor profile | Public, Doctor | Implemented |
| Appointments and waitlist | Patient, Receptionist, Doctor | Implemented |
| OPD queue | Receptionist, Doctor, Patient | Implemented |
| Reminders and notification centre | All | Implemented |
| Clinical core | Doctor, Patient, Receptionist | Implemented / Partial (interaction data) |
| Billing | Receptionist, Patient, Admin, Doctor (read) | Implemented (no gateway) |
| Admin management | Admin | Implemented |
| Patient extras | Patient, Doctor, Receptionist | Implemented |
| Video consultation | Patient, Doctor | Implemented |
| Internationalisation | All | Partial |

## 11. User Workflows

**Patient registration:** register by e-mail or Google → Terms & Privacy modal (accept, or log out) → the page originally requested, or the dashboard. Existing patients and staff go straight to their dashboards.

**Patient booking:** discover clinic → choose doctor and live slot → submit request → receptionist approves (appointment `CONFIRMED`, e-mail queued) → reminder → check-in → consultation → records and invoice visible.

**Doctor onboarding:** admin creates a doctor or reviews an application → approval generates Doctor ID/Clinic ID → one-time setup e-mail → doctor signs in with Doctor ID + Clinic ID.

**Walk-in:** receptionist registers/finds patient → walk-in token (real appointment when a slot exists, otherwise an explicit *unbooked walk-in*) → queue → consultation.

**Billing:** invoice drafted from visit → issued → payment recorded by staff → receipt; refunds and large discounts go to admin approval.

## 12. Authentication and Authorization Requirements

- Patient consent gate: `EnsurePatientTermsAccepted` (global `web` middleware) enforces FR-AUTH-11 for patients only; it reads the flag from the database on every request, so the modal cannot be bypassed by closing it, refreshing or typing a URL.
- Authentication guard: single `web` session guard, Eloquent provider on `users` (`config/auth.php`); password column is `password_hash`; remember-me is intentionally unsupported.
- Authorization layers: role middleware (`role:`), account/clinic validity (`account.active`), clinic-workflow gate (`clinic.workflow:`), 19 model policies, and granular permission keys (`permissions`, `role_permissions`, `user_permission_overrides`).
- Every authenticated request re-validates that the account is active and, for staff, still linked to the clinic chosen at login.
- Details: [Architecture §7–8](Architecture.md#7-authentication-flow).

## 13. UI/UX Requirements

- Blade templates with Bootstrap 5.3 and Bootstrap Icons; Inter and Montserrat fonts via Fontsource; Vite-built CSS/JS.
- Light / dark / system theme (stored per user in `users`).
- Accessible, responsive forms; role dashboards with real counts; printable slips, invoices, receipts and prescriptions.
- Dedicated error pages (`resources/views/errors`) rendered in the visitor's language.
- Browser or accessibility audits for most screens: Needs Verification (README: only the Milestone 6 clinical pages and Milestone 11 scripted checks were run in Chromium).

## 14. Multilingual Requirements

- Supported locales: `en`, `hi` (Hindi), `gu` (Gujarati) — `config/clinicconnect.php`.
- Locale precedence: signed-in user's saved language → session → default; unsupported values are rejected (`SetLocale`).
- **Current coverage is partial.** Verified: 38 of 166 Blade views use translation helpers; `lang/hi` and `lang/gu` have no `onboarding.php` (26 keys exist in English) and no `consent.php` (24 keys exist in English; the Terms & Privacy modal therefore shows English in Hindi/Gujarati), and are each missing 104 keys of `validation.php`. Missing keys fall back to English (`APP_FALLBACK_LOCALE=en`). Native-speaker review of Hindi/Gujarati: Needs Verification.
- Requirement for new work: every new user-visible string must exist in all three languages (see [Claude Instructions §11](Claude.md#11-translation-rules)).

## 15. Notifications and Integrations

| Item | Behaviour | Status |
|---|---|---|
| In-app notification centre | Per-user list, read/unread/archive, preferences, quiet hours, daily cap (4 reminder/escalation messages per user per day). | Implemented |
| E-mail | Queued appointment mails; synchronous onboarding mails sent after DB commit; OTP, reset and ID-recovery mails. SMTP via `MAIL_*`. | Implemented; real SMTP: Needs Verification |
| Delivery tracking | `notification_deliveries` and attempts: queued / sent (accepted by transport) / failed. | Implemented |
| Google Sign-In | ID-token verification for patients. | Implemented; live flow Needs Verification |
| STUN/TURN | Google public STUN by default; optional coturn TURN (`VIDEO_TURN_*`). | Implemented; TURN Needs Verification |
| Drug-interaction provider | `local` / `none` / `external`. | Local only; external **Blocked** |
| SMS, push, payment gateways, external licence verification, AI | — | **Not present** |

## 16. Business Rules

1. A patient needs a saved city before booking or joining a waitlist.
2. Appointments cannot overlap for the same doctor; a slot is freed when the appointment becomes `CANCELLED` or `NO_SHOW`.
3. Receptionists act only within their clinic and doctor-access scope; a doctor-managed clinic refuses receptionist sign-in and receptionist-only routes.
4. Finalized prescriptions are immutable; signed consultation notes change only by addenda.
5. Invoices and payments are never deleted; voiding and refunds leave history; refunds and over-limit discounts require admin approval.
6. A verification badge exists only after an authorised admin verifies the doctor.
7. Passwords for new accounts: ≥ 10 characters, mixed case, with a number (existing 8-character passwords still sign in).
8. Cross-clinic history is shown only with the patient's consent and every access is logged.
9. Reminders are never delivered twice for the same subject and channel.
10. A newly created patient account owes Terms & Privacy acceptance before any patient page is available; legacy accounts and staff never do. Acceptance is recorded once (a double submit or second tab cannot write a second acceptance).
11. Area is a free-text value of at most 150 characters; it is never required for patients, and is required only when an admin creates a **new** clinic.
12. Assistance requests require a non-cancelled appointment at an active clinic and a reachable front desk, otherwise the patient is told delivery failed.

## 17. Security and Privacy Requirements

- No secrets or patient data in the repository, logs for production, or documentation; `.env` is git-ignored.
- Production boot is refused when `APP_DEBUG=true` or `SESSION_SECURE_COOKIE` is not true (`ProductionSafetyCheck`).
- Uploaded documents live on the private disk and are served only through authorized controllers; the built-in `/storage` route is disabled for the private disk.
- Insurance numbers are encrypted at rest; patient search results are masked and throttled.
- Security headers: CSP (nonce-based), `X-Frame-Options: DENY`, `nosniff`, referrer policy, HSTS on HTTPS, `Cache-Control: no-store` for signed-in pages.
- Patient consent records (IP address, user agent, versions, timestamp) are stored on `users`, hidden from model serialisation and kept separate from the medical `patient_consents` vault. **No retention period for these fields is defined in the code** (Not verified / decision needed). No standalone Terms of Service or Privacy Policy page exists yet; the modal text is the only published wording.
- **Demo data is for local development/testing only.** Demo accounts (`@example.test`, `DOC-000001`, …) and demo seeders must never be run against, or their credentials exposed on, a production database; back up production data before any database operation (see [TRD §9](TRD.md#9-migration-and-seeding-instructions)).
- **No regulatory compliance claim** (HIPAA/GDPR/DPDP etc. would require independent review).
- See [Architecture §18](Architecture.md#18-security-architecture) and [TRD §21](TRD.md#21-security-guidelines).

## 18. Current Project Limitations

| Area | Limitation |
|---|---|
| Interaction data | Bundled data is demonstration-only and not clinically validated; allergy screening is name/tag based. |
| Payments | No gateway; payments are staff-recorded and never provider-verified. |
| Licensing | No external doctor-licence verification. |
| Verification | PHP tests were not executed in this audit; README reports MySQL 8.0.46 runs (not independently reproduced). `composer audit` not run. Real SMTP, TURN, queue worker and scheduler never run end-to-end per README. |
| i18n | Translation is partial (§14); the Terms & Privacy wording exists only in English. |
| Legal | Terms & Privacy wording is an unreviewed draft; no standalone Terms/Privacy pages; no consent-data retention rule. |
| Deployment | Requires a running queue worker and scheduler for reminders and e-mail. |
| Triggers | Migrations 084, 104 and 116 create MySQL triggers and need the `TRIGGER` privilege (and `log_bin_trust_function_creators=1` or a privileged user under binary logging). |
| Documentation drift | README contains stale counts and two broken references (see [Tasks](Tasks.md) DOC-01…DOC-03). |

**Removed features** (code, routes, views and navigation removed; legacy tables may remain in existing databases — see [Retired Feature Tables](RETIRED_FEATURE_TABLES.md)): Notification Campaigns, Admin Performance & Productivity, Admin Healthcare Map, Admin Billing Settings screen, all AI functionality, Feedback Management, Medicine Reminders, No-show Risk Prediction, Recurring Appointments, Lab Management, Vaccination Management, Patient Triage, Appointment Forecasting.

## 19. Future Enhancements

All items are **Planned** and unapproved unless stated; none is implemented.

- Licensed drug-interaction provider adapter (Blocked on approval).
- Payment gateway integration (would need a security and tax review).
- Complete Hindi/Gujarati coverage and native review.
- Browser/accessibility audit across all roles.
- Milestone 12 — hardening and data-import rehearsal (README: **Paused / Not Started**, awaiting owner approval).
- Admin screen for `clinics.cross_clinic_sharing`.
- Embedded map tiles (deferred pending a CSP/privacy decision).

## 20. Acceptance Criteria

A release is acceptable when:

1. A newly registered patient (e-mail or Google) cannot reach any patient page until Terms & Privacy are accepted; existing patients and staff are never prompted.
2. All four roles can sign in simultaneously in one browser without session crossover.
3. No role can reach another role's routes or another clinic's records (403/404 as designed).
4. Two simultaneous requests for the same doctor slot never produce two confirmed appointments.
5. Invoices and payments cannot be deleted or altered after issue, including through direct SQL attempts blocked by triggers.
6. Finalized prescriptions and signed notes are not editable in place.
7. `vendor/bin/phpunit` (including the `concurrency` group) passes against a `_test` MySQL 8 database and `npm run test:js` passes.
8. `npm run build` succeeds and the production CSP serves all pages without console violations (Needs Verification in a browser).
9. Production boots only with `APP_DEBUG=false` and secure cookies.
10. New user-visible text exists in `en`, `hi` and `gu`.
11. Affected documents in `docs/` are updated in the same change.
