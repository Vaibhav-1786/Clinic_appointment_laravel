# ClinicConnect — Project Task Register

> **Documentation Index:** [Product Requirements](PRD.md) · [Architecture](Architecture.md) · [Technical Requirements](TRD.md) · [Claude Instructions](Claude.md) · [Project Tasks](Tasks.md)

| Field | Value |
|---|---|
| Purpose | Single register of completed, pending and at-risk work, grounded in evidence. |
| Scope | Development, security, testing, documentation, deployment and enhancement tasks. Requirement IDs (`FR-…`) refer to the [Product Requirements](PRD.md). |
| Last updated | 2026-12-06 |
| Rule | No task is ticked merely because a related file exists. Bugs, progress and results are not invented. |

### Evidence levels

| Tag | Meaning |
|---|---|
| **E1 — Executed** | Observed in the 2026-12-05 audit: `composer install`, `php artisan route:list` (344 routes; **346** after overlaying the terms-consent change set), `phpunit --list-tests` (1,075 tests; **1,105** with the overlay), `npm ci`, `npm run test:js` (60/60 pass), `npm run build` (succeeded), `npm audit` (0 vulnerabilities) — all run in a scratch copy. |
| **E2 — Source-verified** | Registered routes, controller/service code, persistence and matching PHPUnit tests exist. The PHP tests were **not executed** (no MySQL available), so passing status is unconfirmed here. |
| **E3 — Reported** | Stated only in `README.md`; not reproduced in this audit. |
| **NV — Needs Verification** | Cannot be confirmed from source. |

Checkbox legend: `[x]` verified completed (at the stated evidence level) · `[ ]` pending · `[ ]` + status "Needs Verification" = unverified.

## 1. Project Status Overview

| Area | Status | Evidence |
|---|---|---|
| Foundation, database layer, auth, role sessions | Implemented | E2 |
| Appointment engine, waitlist, schedule | Implemented | E2 |
| Patient profile, discovery, family, phone booking | Implemented | E2 |
| Clinical core (vitals, diagnoses, prescriptions, notes) | Implemented; interaction data demo-only | E2 |
| Billing (no gateway) | Implemented | E2 |
| OPD queue, reminders, notification centre | Implemented | E2 |
| Admin management (onboarding, documents, staff, audit, analytics, alerts) | Implemented | E2 |
| Patient extras, video, PWA, i18n | Implemented; i18n partial | E2 |
| Licensed drug-interaction provider | **Blocked** (awaiting approval) | README E3 + code (`UnconfiguredProvider`) |
| Milestone 12 — hardening, data-import rehearsal | **Paused / Not Started** (owner approval needed) | README E3 |
| JS tests | 60 / 60 passed | E1 |
| Patient Terms & Privacy consent gate (migration 135) | Implemented; **wording is an unreviewed DRAFT**, English only, no standalone Terms/Privacy pages | E2 |
| PHP tests | 1,105 exist (default 1,052, concurrency 45, migration 8; 30 in `PatientTermsConsentTest`); **results not confirmed** in this audit | E1 (listing) |
| Asset build | Succeeds | E1 |
| `npm audit` | 0 vulnerabilities | E1 |
| `composer audit` | **Not run** (Packagist unreachable from audit environment) | — |

Verified inventory: 346 routes · 90 models · 135 migrations · 11 middleware · 19 policies · 4 roles · 10 scheduled commands · 166 Blade views · 3 locales. (Counts include the supplied terms-consent change set, checked in a scratch copy; the earlier base audit gave 344 routes / 134 migrations / 165 views.)

## 2. Completed Tasks

Each entry: **ID — Name** · Description · Priority · Status · Related · Acceptance criteria.

- [x] **DONE-01 — Laravel foundation and role-segregated routing** · Laravel 13 app, four role URL spaces, health check, catch-all 404/405. · *Critical* · Implemented (E2) · `bootstrap/app.php`, `routes/web.php` · *Acceptance:* all four role route groups registered; unknown URLs return 404, wrong-method URLs return 405.
- [x] **DONE-02 — Database layer** · Original schema reproduced and extended additively (135 migrations, 90 models). · *Critical* · Implemented (E2) · `database/migrations`, `app/Models` · *Acceptance:* `migrate` applies cleanly on MySQL 8 (not re-run in this audit); every table has a model or is documented as framework/retired.
- [x] **DONE-03 — Authentication** · Four role logins, registration, password reset/change, optional e-mail 2FA, Google Sign-In (patients), legacy hash bridge, rate limits. · *Critical* · Implemented (E2) · `Http/Controllers/Auth`, `Services/Auth` · *Acceptance:* FR-AUTH-01…10.
- [x] **DONE-04 — Independent multi-role sessions** · Per-role cookies, URL-derived role context, session/role mismatch defence. · *High* · Implemented (E2) · `Support/RoleContext`, `Middleware/ScopeRoleContext`, `RoleAwareStartSession`, `EnsureSessionMatchesRole`, `tests/browser/independent_sessions_e2e.cjs` · *Acceptance:* four roles signed in concurrently without crossover.
- [x] **DONE-05 — Appointment engine** · Requests, approval, overlap-proof booking, status workflow, reschedule/cancel, slips, audit history. · *Critical* · Implemented (E2) · `Services/Appointments`, migrations 084–090, `tests/Feature/Appointments`, concurrency tests · *Acceptance:* FR-APPT-01…04.
- [x] **DONE-06 — Waitlist, doctor schedule, holidays** · FR-APPT-05, 06 · *High* · Implemented (E2) · `WaitlistService`, `Doctor/ScheduleController`, `Receptionist/HolidayController`.
- [x] **DONE-07 — Patient profile, clinic discovery, family members, phone booking** · FR-DISC-01, FR-PAT-01/02, FR-APPT-07 · *High* · Implemented (E2) · `Services/Patients`, `Clinics/ClinicDiscoveryService`, `PhoneBookingService`.
- [x] **DONE-08 — Clinical core** · Vitals, diagnoses, prescriptions (draft→finalize→cancel), notes, addenda, templates, patient health records. · *Critical* · Implemented (E2) · `Services/Clinical`, `tests/Feature/ClinicalRecords` · *Acceptance:* FR-CLIN-01/02/04.
- [x] **DONE-09 — Clinical enhancements** · Voice dictation, cross-clinic history, care checklist, patient-visible notes, family attribution, medicine-catalogue screens. · *High* · Implemented (E2) · `routes/clinical_enhancements.php`, `tests/Feature/ClinicalEnhancements`, `tests/js/dictation.test.mjs` (E1: passes) · *Acceptance:* FR-CLIN-05…08, 10.
- [x] **DONE-10 — Billing** · Invoices, discounts with approvals, optional GST engine, manual payments, refunds, receipts, insurance profiles, financial triggers. · *Critical* · Implemented (E2) · `Services/Billing`, `routes/billing.php`, migrations 097–104 · *Acceptance:* FR-BILL-01…07.
- [x] **DONE-11 — OPD queue, reminders, notification centre** · Tokens, walk-ins, priorities, escalation, delivery tracking, quiet hours. · *High* · Implemented (E2) · `Services/Queue`, `Services/Reminders`, `Services/Notifications`, `tests/Feature/OpdQueue` · *Acceptance:* FR-OPD-01…03, FR-REM-01.
- [x] **DONE-12 — Admin management** · Applications, documents, doctor onboarding, verification badges, staff/permissions, audit log, analytics, alerts. · *High* · Implemented (E2) · `Http/Controllers/Admin`, `Services/Admin` · *Acceptance:* FR-ADM-01…08.
- [x] **DONE-13 — Patient extras** · Timeline, consents, second opinions, assistance requests, voice messages, insurance documents. · *Medium* · Implemented (E2) · `Services/PatientExtras`, `routes/patient_services.php`.
- [x] **DONE-14 — Video consultations (WebRTC) and read-only PWA** · FR-EXT-07/08 · *Medium* · Implemented (E2); `tests/js/video-call.test.mjs`, `sw.test.mjs` pass (E1) · real TURN/browser behaviour: see TEST-05.
- [x] **DONE-15 — Doctor-managed clinic workflow** · `requires_receptionist` setting, mirrored `doctor/desk/*` routes (53), `DoctorDeskActor`. · *High* · Implemented (E2) · `routes/doctor_desk.php`, `Services/Clinics/FrontDesk`, `tests/Feature/ClinicWorkflow`.
- [x] **DONE-16 — QR doctor profile and verification badge** · `/d/{token}`, QR encoder without dependency, admin-granted badge. · *Medium* · Implemented (E2) · `Support/QrCode`, `Doctor/QrProfileController`, `tests/Unit/QrCodeTest.php`.
- [x] **DONE-17 — Removal of retired features** · Code, routes, views, navigation, translations and tests removed; migrations kept as no-ops; opt-in cleanup provided. · *High* · Implemented (E2) · `tests/Feature/Cleanup`, `docs/RETIRED_FEATURE_TABLES.md`, `database/optional-cleanup/` · *Acceptance:* no route/view references removed features (route list inspected: no campaign, lab, vaccination, triage, feedback, forecast, recurring, healthmap or AI routes).
- [x] **DONE-18 — Internationalisation scaffold** · Locale switcher, `SetLocale`, three language directories. · *Medium* · Implemented (E2) · `Http/Controllers/LocaleController`, `lang/` · (coverage is incomplete — see I18N-01…03).
- [x] **DONE-19 — Production safety guard and security headers** · `ProductionSafetyCheck`, CSP, rate limiters. · *High* · Implemented (E2) · `tests/Unit/ProductionSafetyCheckTest.php`, `tests/Feature/Authorization/SecurityBaselineTest.php`.
- [x] **DONE-20 — Frontend toolchain verification** · `npm ci`, `npm run test:js` (60/60), `npm run build` succeed, `npm audit` 0 vulnerabilities. · *High* · Verified (**E1**, 2026-12-05).
- [x] **DONE-22 — Area as free text** · Patient registration/profile, admin doctor onboarding (doctor and clinic) and clinic discovery use `area_name` / `clinic_area_name` (≤ 150 chars); legacy `area_id` and `areas` retained read-only; `GET /locations/areas` still registered. · *Medium* · Implemented (E2) · migration `134_convert_area_fields_to_text.php`, `tests/Feature/Location/AreaTextFieldTest.php`, `tests/Feature/Database/Migration134Test.php` (PHP tests not executed) · *Acceptance:* register form has a text Area and no Area select; legacy clinics still display/filter by their old area.
- [x] **DONE-23 — Patient Terms & Privacy first-time consent** · New patients (e-mail or Google sign-up) must accept a five-section notice in a non-dismissible modal before any patient page; server-side gate, one-time recording of versions/timestamp/IP/user agent, audit entry `CONSENT_TERMS_ACCEPTED`; existing accounts and staff unaffected. · *High* · Implemented (E2) · migration `135_add_terms_consent_to_users_table.php`, `EnsurePatientTermsAccepted`, `RegisterController::terms/acceptTerms`, `GoogleLoginController`, `User::requiresTermsConsent()`, `patient/terms.blade.php`, `lang/en/consent.php`, `tests/Feature/Auth/PatientTermsConsentTest.php` (30 tests, **not executed**) · *Acceptance:* FR-AUTH-11; wording legally reviewed (LEGAL-01) before launch.
- [x] **DONE-21 — Project documentation set** · `docs/PRD.md`, `Architecture.md`, `TRD.md`, `Claude.md`, `Tasks.md` created from the audit. · *High* · Complete (E1: files present; links and diagrams validated at creation).

## 3. Pending Tasks

- [ ] **P-01 — Execute the full PHP test suite on MySQL 8** · Run `vendor/bin/phpunit --exclude-group concurrency`, then `--group concurrency` and `--group migration`, record exact counts. · *Critical* · Pending · `phpunit.xml.dist`, `tests/` · *Acceptance:* all 1,105 listed tests executed; failures triaged; results recorded here and in the PR.
- [ ] **P-02 — Obtain a licensed drug-interaction provider** · Select, approve and implement an `InteractionAdapter`; keep fail-closed behaviour. · *High* · **Blocked** — awaiting owner/provider approval · `Services/Clinical/Interactions`, `AppServiceProvider`, `.env.example` · *Acceptance:* approved vendor adapter, credentials supplied via environment, tests with a faked HTTP provider, clinical sign-off.
- [ ] **P-03 — Milestone 12: hardening and data-import rehearsal** · Rehearse migration of the original database (password hashes, backfills). · *High* · **Paused / Not Started** — owner approval required · migrations 090, 133, 134 · *Acceptance:* rehearsal report on a copy of real data with rollback verified.
- [ ] **P-04 — Admin screen for `clinics.cross_clinic_sharing`** · Currently no UI (README). · *Low* · Pending · `Admin/ClinicManagementController`, `CrossClinicHistoryService` · *Acceptance:* admin can view/change the flag with audit entry and test.
- [ ] **P-05 — Receptionist/doctor invite flow after admin application approval** · README Milestone 9 limit says an account created on approval "has no invite/password-reset e-mail flow yet"; source now contains `AccountSetupLinkService` and `DoctorApprovedNotification`. · *Medium* · Needs Verification · `Services/Onboarding`, `tests/Feature/Onboarding` · *Acceptance:* confirm the flow end to end with a real mailbox; update README statement.
- [ ] **LOC-01 — Decide the future of `GET /locations/areas`, the `areas` table and legacy `area_id` columns** · Still present and functional but unused by current forms; also `LocationSeeder` states Areas are added per city by admins/import (no current UI creates them, Not verified). · *Low* · Pending owner decision · `LocationController`, `ClinicDiscoveryService::areas()` (no callers found), migration 134 · *Acceptance:* decision recorded; any removal follows a backed-up, approved plan.
- [ ] **LEGAL-01 — Legal review of the Terms of Service & Privacy Notice wording** · `lang/en/consent.php` states it is initial DRAFT wording supplied by the owner and needs legal review before launch. · *Critical* · Pending (owner/legal) · `lang/en/consent.php` · *Acceptance:* approved text; version constants bumped if the text changes after release.
- [ ] **P-07 — Publish standalone Terms of Service and Privacy Policy pages and link them from the consent view** · The view's comment says no such pages exist yet, so there is deliberately no link. · *Medium* · Pending · `resources/views/patient/terms.blade.php` · *Acceptance:* public pages exist, are linked from the modal and the registration form, and are covered by tests.
- [ ] **P-08 — Define retention for consent IP address and user agent** · `users.consent_ip` / `consent_user_agent` are stored with no retention rule in the supplied code. · *Medium* · Needs decision · migration 135 · *Acceptance:* documented rule and, if required, a scheduled prune.
- [ ] **P-06 — Embedded healthcare map tiles** · Removed together with the Healthcare Map feature. · *Low* · Planned only if the owner requests it (needs CSP/privacy decision).

## 4. Known Bugs and Verified Issues

No functional bug was confirmed in this audit (PHP tests were not executed). The following **verified inconsistencies** were found by inspection:

- [ ] **KI-01 — README links to missing files** · `README.md` (lines 133 and 147) references `docs/ONBOARDING.md` and `REMOVED_FEATURES_REPORT.md`; neither exists in the repository (checked 2026-12-06). `docs/RETIRED_FEATURE_TABLES.md` **does** exist (repository `docs/`, not the root) and its README and migration-comment links are valid. · *Medium* · Open · *Acceptance:* files restored, or README links corrected (owner decision; README must not be edited without request).
- [ ] **KI-02 — README figures are stale and contradictory** · e.g. "862 PHP tests / 58 JS tests / 320 routes / 108 models / 128 migrations" and "644 tests" in the Tests section, versus current source: 1,105 PHP tests listed, 60 JS tests, 346 routes, 90 models, 135 migrations (including the terms-consent change set). · *Medium* · Open · See DOC-01.
- [ ] **KI-03 — Comment contradicts code for `PUBLIC_BASE_URL`** · `config/clinicconnect.php` says an empty value uses the request host; `DoctorQrService` uses `APP_URL` and never the Host header. · *Low* · Open · See DOC-04.
- [ ] **KI-04 — Hindi/Gujarati files incomplete** · `lang/hi` and `lang/gu` lack `onboarding.php` (26 keys used by onboarding mails) and `consent.php` (24 keys used by the Terms & Privacy modal) and each miss 104 keys of `validation.php`; English is used as fallback. · *Medium* · Open · See I18N-01/02.
- [ ] **KI-05 — `composer.json` description is stale** · Says "foundation, database layer, authentication and the appointment engine". · *Low* · Open · *Acceptance:* description updated (needs approval; metadata only).
- [ ] **KI-06 — Optional environment variables missing from `.env.example`** · `VOICE_RETENTION_DAYS`, `ID_RECOVERY_TTL_MINUTES`, `ID_RECOVERY_FORCE_HTTPS`, `PHONE_BOOKING_DEFAULT` are read by `config/clinicconnect.php` but absent from `.env.example` (verified 2026-12-06). · *Low* · **Partially resolved** — documentation done (listed in [TRD §7](TRD.md#7-environment-configuration)); the `.env.example` change is **pending** (configuration file; requires owner approval) · *Acceptance:* commented examples added to `.env.example` with the documented defaults.
- [ ] **KI-07 — Fresh checkout may lack `storage/framework` sub-directories** · In the supplied zip `storage/framework` contained only `.gitignore`; artisan failed with "Please provide a valid cache path" until the folders were created. · *Medium* · Needs Verification against a real git clone · *Acceptance:* confirmed or dismissed; if real, add the folders with `.gitignore` files.

## 5. Technical Debt

- [ ] **TD-01 — Twelve legacy tables still created on fresh installs** · `appointment_forecasts`, `feedback`, `lab_orders`, `lab_reports`, `lab_tests`, `medicine_reminder_logs`, `medicine_reminder_schedules`, `no_show_risk_snapshots`, `patient_triage`, `recurring_appointment_occurrences`, `recurring_appointment_plans`, `vaccinations` have no models. `medicine_reminder_*` cannot be dropped while `reminder_escalation_tasks` references `medicine_reminder_logs`. · *Medium* · Open · *Acceptance:* owner-approved, backed-up retirement plan; never an automatic drop.
- [ ] **TD-02 — No static analysis or code-style tooling** · README states none; no Pint/PHPStan/Larastan in `composer.json`. · *Medium* · Open · *Acceptance:* tool chosen with owner approval (new dev dependency), baseline established.
- [ ] **TD-03 — Database-backed sessions, cache and queue** · Simple but limits scale. · *Low* · Open · *Acceptance:* load assessment; Redis option evaluated only if needed.
- [ ] **TD-04 — `AppServiceProvider::boot()` holds all rate-limiter definitions** · Candidate for extraction into a dedicated provider/class. · *Low* · Open · *Acceptance:* behaviour-preserving refactor with unchanged limiter names.
- [ ] **TD-05 — Stock mail/service entries in `config/services.php` unused** · Postmark/Resend/SES/Slack. · *Low* · Open · *Acceptance:* confirmed unused and removed or documented.
- [ ] **TD-06 — `tests/browser/independent_sessions_e2e.cjs` not wired to a script** · No npm/composer script runs it. · *Low* · Open · *Acceptance:* documented prerequisites and a script entry (owner approval for any dependency).
- [ ] **TD-08 — Hard-coded migration counts in rollback tests** · `LegacyBillingMigrationTest::STEPS`, `Milestone8MigrationTest::STEPS` and `--step` values in `Milestone6MigrationTest` / `Milestone6CompletionMigrationTest` must be edited by hand for every new migration (they were bumped for 135). · *Low* · Open · *Acceptance:* counts derived from the migration list, or a documented checklist step.
- [ ] **TD-07 — Very long README banner history** · Historical milestone banners obscure the current state. · *Low* · Open · See DOC-01.

## 6. Security Review Tasks

- [ ] **SEC-01 — `composer audit` and lock-file provenance** · README states `composer.lock` was resolved from GitHub tags offline; `composer audit` could not reach Packagist in this audit. · *High* · Pending · `composer.lock` · *Acceptance:* on a normal machine regenerate/verify the lock, run `composer audit`, run tests, commit.
- [ ] **SEC-02 — Trusted proxy / host configuration** · README recommends trusted proxies behind a load balancer, but no `trustProxies`/`trustHosts` configuration exists in `bootstrap/` or `app/`. · *High* · Needs Verification · *Acceptance:* deployment topology confirmed; proxy trust configured if applicable; `request()->isSecure()`/HSTS verified behind the proxy.
- [ ] **SEC-03 — Allergy screening is name/tag-only** · README lists it as production-blocking. · *High* · Open · `Services/Clinical` · *Acceptance:* clinical owner decision; improved matching or explicit labelling.
- [ ] **SEC-04 — Application-level-only immutability for clinical records** · Prescriptions/notes are immutable in code; financial and consent tables also have triggers. · *Medium* · Open · *Acceptance:* decision recorded; triggers added via a new migration if required.
- [ ] **SEC-05 — Independent privacy/regulatory review** · No HIPAA/GDPR/DPDP claim exists. · *High* · Open · *Acceptance:* external review report; gaps filed as tasks.
- [ ] **SEC-06 — Verify CSP in a real browser across all roles** · Includes Google Sign-In, video and dictation pages. · *Medium* · Needs Verification · *Acceptance:* no CSP violations in the console for each role's pages.
- [ ] **SEC-07 — Penetration-style checks of role/clinic isolation** · Beyond automated tests (`RoleAccessTest`, `PatientRecordAccessTest`, `SecurityBaselineTest`). · *Medium* · Pending · *Acceptance:* checklist executed on staging.
- [ ] **SEC-08 — Rotate and manage secrets** · Ensure no `.env`, TURN secret, SMTP or provider key exists in git history. · *High* · Pending · *Acceptance:* history scan clean; secrets stored in a manager.

## 7. Testing Tasks

- [ ] **TEST-01 — Run PHP suite on MySQL 8** · See P-01. · *Critical* · Pending.
- [ ] **TEST-02 — Run the `concurrency` group on production-like hardware** · 45 tests listed. · *High* · Pending · *Acceptance:* all pass on the deployment host class.
- [ ] **TEST-03 — Verify the `migration` group (8 tests) incl. trigger privileges** · *High* · Pending.
- [ ] **TEST-04 — Browser and accessibility pass for all roles** · README: only Milestone 6 clinical pages and Milestone 11 scripted checks were run in Chromium. · *High* · Needs Verification · *Acceptance:* axe/manual keyboard review per role; Firefox/Safari smoke tests.
- [ ] **TEST-05 — Real TURN, microphone and WebRTC verification** · *Medium* · Needs Verification.
- [ ] **TEST-06 — Real SMTP, queue worker and scheduler end-to-end** · Never run against live services (README). · *High* · Needs Verification · *Acceptance:* reminder, OTP, reset, onboarding and ID-recovery mails received; scheduler runs for 24 h without error.
- [ ] **TEST-07 — Code coverage report** · `phpunit.xml.dist` includes `app/` as source, but no coverage run is recorded. · *Low* · Pending.
- [ ] **TEST-08 — Add `tests/js` coverage for JS modules without tests** · `phone-booking.js`, `pwa.js` and `sidebar.js` have no same-named test file (coverage elsewhere: Needs Verification). · *Low* · Pending · *Acceptance:* tests added and passing.

## 8. Documentation Tasks

- [ ] **DOC-01 — Reconcile README figures and banners** · Replace stale counts with verified ones (346 routes / 90 models / 135 migrations / 1,105 PHP tests / 60 JS tests, including the terms-consent change set) and condense history. Requires owner request to edit `README.md`. · *Medium* · Pending.
- [ ] **DOC-02 — Resolve missing `docs/ONBOARDING.md` and `REMOVED_FEATURES_REPORT.md`** · See KI-01. Note: new documentation files require approval (see [Claude Instructions §15](Claude.md#15-documentation-maintenance-rules)). · *Medium* · Pending.
- [ ] **DOC-03 — Update README "Known limitations" for the cleanup releases** · Some statements (e.g. Milestone 9 invite flow) may be outdated. · *Low* · Pending.
- [x] **DOC-07 — Demo seeding safety warnings** · Warnings added in [TRD §6 and §9](TRD.md#6-installation-instructions), [PRD §17](PRD.md#17-security-and-privacy-requirements) and [Claude Instructions §7/§16](Claude.md#7-database-and-migration-rules); verified against `DatabaseSeeder` (demo seeders only in `local`/`testing`) and the `RuntimeException` guards in both demo seeders (documentation change, 2026-12-06).
- [x] **DOC-08 — PHP version wording** · `composer.json` and `composer.lock` require only `^8.3`; 8.3.6 is recorded as the audit-sandbox version, not a requirement; the developer's local PHP version is not verified (TRD §2). No `8.3.36` reference exists in these documents.
- [ ] **DOC-04 — Fix the misleading comment on `public_base_url`** · See KI-03; comment-only change. · *Low* · Pending.
- [ ] **DOC-05 — Keep `docs/` current** · Update the five files whenever routes, tables, roles, env variables, commands or statuses change. · *High* · Ongoing.
- [ ] **DOC-06 — Re-verify Mermaid diagrams after schema changes** · *Low* · Ongoing.
- [ ] **I18N-01 — Add `lang/hi/onboarding.php` and `lang/gu/onboarding.php`** · 26 keys. · *Medium* · Pending · *Acceptance:* files exist with natural translations; native-speaker review recorded.
- [ ] **I18N-02 — Complete `validation.php` in `hi` and `gu`** · 104 missing keys each. · *Medium* · Pending.
- [ ] **I18N-05 — Add reviewed `lang/hi/consent.php` and `lang/gu/consent.php`** · 24 keys; currently English is shown. Legal wording: must come from reviewed translations, not machine translation. · *High* · Pending · *Acceptance:* files exist, legal/native review recorded.
- [ ] **I18N-03 — Extend translation coverage beyond Tier-1 screens** · 38 of 166 Blade views currently use translation helpers. · *Medium* · Pending · *Acceptance:* per-role screen list translated in all three languages.
- [ ] **I18N-04 — Translate hard-coded English service messages** · e.g. strings in `OtpService` (`LoginException` messages) are literal English. · *Low* · Pending.

## 9. Deployment Tasks

- [ ] **DEP-01 — Choose and document the hosting target** · No Docker/CI/CD files exist; deployment diagram in [Architecture §17](Architecture.md#17-deployment-architecture) is a recommendation. · *High* · Needs Verification.
- [ ] **DEP-02 — Provision MySQL 8 with `TRIGGER` privilege** · or `log_bin_trust_function_creators=1`. · *Critical* · Pending.
- [ ] **DEP-03 — Supervise `queue:work` and schedule `schedule:run`** · *Critical* · Pending.
- [ ] **DEP-04 — Production `.env` review** · `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, real `MAIL_*`, `PUBLIC_BASE_URL`, `CLINIC_TIMEZONE`. · *Critical* · Pending.
- [ ] **DEP-05 — Backups and tested restore** · Database dump plus `storage/app/private`. · *Critical* · Pending.
- [ ] **DEP-06 — Run `php artisan doctors:ensure-qr` after setting `PUBLIC_BASE_URL`** · *Low* · Pending.
- [ ] **DEP-07 — CI pipeline** · Run PHPUnit (MySQL service), `npm run test:js`, `npm run build`, `npm audit`, `composer audit`. · *Medium* · Pending (new tooling needs approval).

## 10. Future Enhancements

All are **Planned**, unapproved and unimplemented.

- [ ] **ENH-01 — Payment gateway integration** · *Medium* · Planned · Needs security, tax and legal review first.
- [ ] **ENH-02 — Licensed interaction data and richer allergy model** · See P-02, SEC-03. · *High* · Planned.
- [ ] **ENH-03 — SMS / push notification channels** · Dispatcher currently supports `in_app` and `email` only. · *Low* · Planned.
- [ ] **ENH-04 — External doctor-licence verification** · Admin approval is currently manual. · *Low* · Planned.
- [ ] **ENH-05 — Redis for cache/queue/sessions and broadcasting for live queues** · Replaces polling if load requires. · *Low* · Planned.
- [ ] **ENH-06 — Further languages** · *Low* · Planned.

## 11. Release Checklist

Complete every item (with evidence) before a production release:

- [ ] Working tree reviewed; no secrets, `.env`, dumps or `vendor/` committed.
- [ ] `composer install --no-dev` succeeds on the target; `composer audit` clean or accepted (SEC-01).
- [ ] `npm ci`, `npm run test:js`, `npm run build` pass; `npm audit` reviewed.
- [ ] `vendor/bin/phpunit` (all groups) passes on MySQL 8 — **counts recorded** (P-01, TEST-02, TEST-03).
- [ ] `php artisan migrate --pretend` reviewed; backup taken; privileged DB user for triggers.
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, HTTPS verified, proxy trust configured (SEC-02).
- [ ] Mail transport verified with real delivery (TEST-06); queue worker and scheduler running.
- [ ] `php artisan config:cache route:cache view:cache` run; health check `/up` returns 200.
- [ ] Role isolation smoke test: patient, doctor, receptionist, admin signed in simultaneously.
- [ ] Booking race test on target (TEST-02); billing triggers present (`SHOW TRIGGERS`).
- [ ] Hindi/Gujarati strings added for every new text; review status recorded.
- [ ] Terms of Service & Privacy Notice wording legally approved (LEGAL-01), Hindi/Gujarati versions provided or English fallback accepted (I18N-05), standalone pages decision made (P-07), consent-data retention decided (P-08).
- [ ] `docs/` updated and cross-checked; README discrepancies tracked (DOC-01…).
- [ ] Rollback plan and restore test completed (DEP-05).
- [ ] Owner sign-off recorded; Milestone 12 status acknowledged.
