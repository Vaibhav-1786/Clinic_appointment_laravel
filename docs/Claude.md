# ClinicConnect — Claude Development Instructions

> **Documentation Index:** [Product Requirements](PRD.md) · [Architecture](Architecture.md) · [Technical Requirements](TRD.md) · [Claude Instructions](Claude.md) · [Project Tasks](Tasks.md)

| Field | Value |
|---|---|
| Purpose | Permanent, strict instruction set for every future AI (Claude) session that changes ClinicConnect. |
| Scope | Rules, workflow and reporting format. Facts about the system live in [Architecture](Architecture.md) and [Technical Requirements](TRD.md); product intent in [Product Requirements](PRD.md); open work in [Project Tasks](Tasks.md). |
| Last updated | 2026-12-06 |
| Precedence | An explicit instruction from the project owner in the current session overrides this file. Where this file and the source code disagree about *what exists*, the source code wins — then update the docs. |

Read this file completely before touching the repository. The words MUST, MUST NOT and SHOULD are used deliberately.

## 1. Project Identity

- **Name:** ClinicConnect — a multi-role clinic platform (patients, doctors, receptionists, administrators).
- **Repository:** <https://github.com/Vaibhav-1786/Clinic_appointment_laravel.git>. Owner's local path (Windows/Laragon): `C:\laragon\www\ClinicConnect`.
- **Nature:** the Laravel migration of an earlier Flask + React application. Many table and column names and rules intentionally mirror that original (for example `users.password_hash`, `appointments` status values). Do not "clean up" legacy names.
- **Status of truth:** `README.md` contains historical and stale figures. Do not copy its counts; verify against code (see [Tasks](Tasks.md) DOC-01).

## 2. Technology Stack

Laravel 13 (locked 13.38.0) · PHP ≥ 8.3 · MySQL 8 (InnoDB, utf8mb4) · Blade · Bootstrap 5.3 + Bootstrap Icons · Vite 8 · vanilla JS modules · PHPUnit 12 · Node test runner + jsdom. Full list: [TRD §2](TRD.md#2-technology-stack-and-versions).

Do **not** introduce Next.js, React, Vue, Livewire, Inertia, Tailwind, a REST/SPA front end or any other framework.

## 3. Application Architecture

- Server-rendered Laravel monolith: **routes → middleware → controller → Form Request / Policy → Service → Eloquent → MySQL**.
- Four roles on `users.role`: `patient`, `doctor`, `receptionist`, `admin` — all four MUST keep working and keep their permissions.
- Independent per-role sessions (`RoleContext`, `ScopeRoleContext`, `RoleAwareStartSession`): never replace with a single shared session or a role switcher.
- Doctor-managed clinics (`clinics.requires_receptionist = false`): doctors use mirrored `doctor/desk/*` routes via `DoctorDeskActor`. Do not fork receptionist business logic.
- Diagrams and details: [Architecture](Architecture.md).

## 4. Coding Standards

- PSR-12, `.editorconfig` (read it), typed signatures and return types, `final`/`readonly` where the surrounding code uses them, small single-purpose methods.
- Match the style of the neighbouring files (the codebase uses docblocks to explain *why*; keep that habit for non-obvious rules).
- No dead code, no debug output (`dd`, `dump`, `var_dump`, `console.log`), no commented-out blocks.
- Money is handled through `App\Support\Money` (integer paise/basis points). Never use floats for money.
- Time: clinic wall-clock via `ClinicTime` and `config('clinicconnect.timezone')`; do not use `now()` for appointment logic.
- Prefer existing helpers (`app/Support/helpers.php`, `AuditLogger`, `PermissionService`) over new ones.
- Do not add Composer or npm packages without explicit approval (the codebase deliberately avoids dependencies, e.g. a hand-written QR encoder). `.npmrc` sets `ignore-scripts=true`; keep it.

## 5. Laravel MVC Rules

1. **Controllers stay thin:** read input from a Form Request, authorize, call one service, return a view/redirect. No business rules or raw SQL in controllers.
2. **Business logic lives in `app/Services/<Domain>`.** Use existing domain exceptions (`BookingException`, `BillingException`, `ClinicalException`, `VideoCallException`).
3. **Validation lives in `app/Http/Requests/<Domain>`**; never trust `role`, `clinic_id`, `patient_id`, `user_id` or status values from input unless the existing code explicitly does.
4. **Mass assignment:** keep `$fillable` allow-lists tight; privileged columns are deliberately excluded.
5. Use Eloquent relationships already declared in `app/Models`; do not invent relationships or tables in code or docs.
6. Wrap multi-row writes in transactions; use `lockForUpdate`/the existing guard-row and counter patterns for anything concurrent (slots, IDs, tokens, money).
7. Dispatch notifications through `NotificationDispatcher`; send onboarding mails through `OnboardingMailer` (after commit, never queued).
8. Never call a service from a Blade view.

## 6. Blade and Bootstrap Rules

- Extend `layouts.app`; reuse `resources/views/components/*` (`ui`, `form`, `nav`, `dash`, status/verification badges, breadcrumbs, disclaimer) before creating markup.
- Bootstrap 5.3 utility classes and the existing CSS in `resources/css/{base,shell,guest}.css`; no inline styles except where the code already does; no new CSS framework.
- Escape output with `{{ }}`. `{!! !!}` only for content that is provably safe, with a comment.
- Inline `<script>` tags MUST carry `nonce="{{ $cspNonce }}"` (CSP is nonce-based); never add external script/style/font hosts. The only allowed external origin is Google Identity Services.
- Keep every form's `action`, `method`, field names, element IDs, button labels' behaviour and route names unless the task authorizes a change. Always include `@csrf` and `@method` where needed.
- Use `route('name')`, never hard-coded URLs, so role-scoped URL rewriting (`/{role}/_/…`) keeps working.
- Dark mode: use Bootstrap theme-aware classes; verify both themes.
- JS goes in `resources/js/<feature>.js`, imported by `app.js`; no jQuery; add/extend a `tests/js/*.test.mjs` test for behaviour logic.

## 7. Database and Migration Rules

1. **Never** delete, rename, edit or re-order an existing migration. Add a new, additive, reversible migration with the next number (`136_…`; 135 is the latest, following the existing numeric naming). Several tests hard-code how many migrations to roll back (`STEPS` / `--step` in `LegacyBillingMigrationTest`, `Milestone8MigrationTest`, `Milestone6MigrationTest`, `Milestone6CompletionMigrationTest`): bump them in the same change.
2. The six no-op migrations (004, 012, 025, 036, 109, 122) MUST stay as they are.
3. **Never run** `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `DROP`, `TRUNCATE` or bulk `DELETE` against any database that is not the disposable `*_test` database, and never without explicit owner permission. Do not run the `database/optional-cleanup` migration.
4. Do not drop tables or columns, or change column types destructively, without explicit approval **and** a written safety plan (backup, rehearsal on a copy, rollback).
5. Triggers (084, 104, 116) and the guard/counter tables protect integrity — do not bypass or disable them; never write SQL that circumvents financial immutability.
6. Preserve legacy data: add nullable/defaulted columns, backfill in separate steps, keep `down()` honest.
7. Every new table needs an Eloquent model, foreign keys with deliberate `ON DELETE`, indexes for the query paths, and coverage in `ModelRelationshipsTest` style checks where applicable.
8. Seeders: demo data stays fictional (`@example.test`) and local/testing only; production data never comes from seeders. Never run `DemoDataSeeder`/`ClinicalReferenceDemoSeeder` against production, never expose demo credentials, and back up before any database operation. Do not edit seeders to loosen the production guards.
9. Location: Area is **free text** (`area_name`, `clinic_area_name`, migration 134). Do not reintroduce an Area dropdown, accept `area_id` from forms, or drop `areas` / `*.area_id` without the approvals in rule 4. State and City remain selects.
10. Patient consent columns on `users` (migration 135: `terms_consent_pending`, `terms_accepted_at`, `terms_version`, `privacy_version`, `consent_ip`, `consent_user_agent`) are append-only history: never backfill, reset or bulk-update them, and never set `terms_consent_pending` for existing accounts or staff.
11. Never modify production data. Never read or print real patient data.

## 8. Authentication and RBAC Rules

- Preserve the **patient Terms & Privacy consent gate**: `EnsurePatientTermsAccepted`, `User::requiresTermsConsent()`, `RegisterController::terms/acceptTerms`, routes `patient.terms.show|accept`, the `patient/terms.blade.php` modal and `lang/en/consent.php`. Every code path that creates a **new patient user** MUST set `terms_consent_pending = true` (today: `RegisterController::store` and the new-account branch of `GoogleLoginController`); staff and existing accounts are never gated. A route an outstanding patient must still reach (logout, language/theme switches, the consent routes) belongs in `EnsurePatientTermsAccepted::ALLOWED`; everything else must stay blocked. Bump `User::TERMS_VERSION` / `PRIVACY_VERSION` only when the owner confirms the text materially changed. Do not edit the legal wording without the owner's approval (it is an unreviewed draft). Tests that register a brand-new patient and then use patient pages must first `post(route('patient.terms.accept'), ['accept_terms' => 1])`.
- Preserve the four roles, their login identifiers (patient/admin e-mail; doctor/receptionist staff code + clinic code), 2FA, Google Sign-In (patients only), the legacy-hash bridge and ID-recovery flows.
- Every new route MUST sit inside the appropriate group: `auth` + `auth.session` + `account.active`, then `role:<role>`, and `clinic.workflow:` where the clinic mode matters. Public routes need a named rate limiter.
- Authorize objects with a Policy or explicit scope (`ReceptionistScope`, clinic from `session('auth.clinic_id')`); never from request input. A cross-clinic or cross-patient access attempt must fail (403/404 as per existing convention).
- Granular permissions go through `PermissionService`; users MUST NOT be able to change their own permissions.
- Never log, display or e-mail passwords; onboarding uses one-time setup links only.
- When adding a role-gated feature, add a test proving the other three roles are refused.

## 9. Route and Controller Rules

- Do not rename, remove or re-method existing routes or route names; views, tests, notifications and stored links depend on them. Adding routes is allowed in the matching `routes/*.php` file **before** the `{unmatched}` catch-all.
- Follow the naming scheme `<role>.<area>.<action>` and the prefix structure (`patient/`, `doctor/`, `receptionist/`, `admin/`, `doctor/desk/` mirrors receptionist routes).
- Shared pages reachable from several roles use the shared (unprefixed) routes; URL generation scopes them automatically.
- Use `whereNumber`/`where` constraints, explicit HTTP verbs, and the existing throttle names from `AppServiceProvider`.
- State-changing actions are POST/PUT/DELETE with CSRF — never GET.
- After route changes run `php artisan route:list` and record the new total in documentation if counts are cited.

## 10. Validation and Security Rules

- Validate everything in Form Requests; reuse `Password::defaults()` (≥ 10 chars, mixed case, number) for new passwords.
- Uploads: private disk only, allow-listed extension + sniffed MIME + size limit, random file name, per-file authorization on download, `document-uploads` limiter.
- Keep `SecurityHeaders`, the CSP, `ProductionSafetyCheck` and rate limiters intact. Do not widen CSP or the service-worker cache policy (`public/sw.js`) without a security review.
- Never expose secrets, `.env` values, tokens, patient data or stack traces. Mask personal data in lists and logs.
- Never use the request Host header to build trusted URLs.
- Clinical safety: interaction checks fail closed; finalized prescriptions and signed notes stay immutable; assistance requests never claim to contact emergency services.
- Billing: no payment gateway exists — do not imply provider-verified payments; keep append-only history; refunds and over-limit discounts require admin approval.
- Make no regulatory-compliance claims (HIPAA/GDPR/DPDP).
- Do not add or enable AI features, third-party tracking or analytics scripts.

## 11. Translation Rules

- Supported languages: `en`, `hi`, `gu` (`config/clinicconnect.php`). **Every new or changed user-visible string MUST be added to all three** `lang/en`, `lang/hi`, `lang/gu` files.
- Use `__('file.key')` with descriptive keys; no hard-coded UI text in new Blade/PHP/JS.
- Translation coverage is currently partial (38 of 166 views; `lang/hi` and `lang/gu` lack `onboarding.php`, `consent.php` and 104 `validation.php` keys). The Terms & Privacy text (`lang/en/consent.php`) is legal wording: Hindi/Gujarati versions must come from reviewed translations, never from machine translation, and until they exist English is the fallback. Do not claim full coverage, and do not remove existing keys. Closing these gaps is welcome work (Tasks I18N-01…03 and I18N-05) but is a separate, approved task.
- Hindi/Gujarati wording must be natural and flagged for native-speaker review (record it in the report); never machine-translate silently.
- Locale affects display only — never authorization, validation rules or stored data.

## 12. Testing Rules

- Test database: `clinicconnect_test` on MySQL 8; the suite refuses any database not ending in `_test`. Never point tests at a real database.
- Commands: `vendor/bin/phpunit --exclude-group concurrency` (fast), `vendor/bin/phpunit --group concurrency` (races, slow), `vendor/bin/phpunit --filter <Name>`, `composer test`, `npm run test:js`, `npm run build`.
- Every behaviour change needs a PHPUnit feature test (and a `tests/js` test for JS logic). Security-relevant changes need a negative test (wrong role / wrong clinic / wrong patient).
- Concurrency-sensitive changes (slots, IDs, tokens, money) need a concurrency-group test, following `tests/Support/*_worker.php`.
- Run the **relevant** tests after implementing; run the full suite for cross-cutting changes.
- **Never claim a test passed unless it was actually executed in the session and you saw the result.** If a MySQL test database is unavailable, say "not executed" and why.
- Do not weaken, skip or delete existing tests to make a change pass.

## 13. UI/UX Standards

- Role-appropriate dashboards with real data; consistent card, table, badge and form patterns from `components/`.
- Responsive (Bootstrap grid), keyboard-accessible, labelled controls, visible focus, adequate contrast in light and dark themes, `aria-*` where the existing components use them.
- Empty states and error messages must be explicit and honest (queued / sent / failed; "unavailable" rather than guessed data).
- Printable pages (slips, invoices, receipts, prescriptions) keep their print layouts.
- Keep the clinical disclaimer component where it is used.
- No new fonts or icon sets; use Inter/Montserrat and Bootstrap Icons already bundled.

## 14. Git and Commit Guidelines

- Work on a feature branch; never commit directly to the default branch and never force-push or rewrite shared history.
- Commit only when the owner asks. One logical change per commit; imperative subject ≤ 72 characters, body explaining *why*, plus migration/test notes.
- Never commit `.env`, secrets, `vendor/`, `node_modules/`, `public/build/`, logs or database dumps (see `.gitignore`).
- Include test results in the PR description only if they were actually run.
- Append the commit/PR attribution lines required by the current session's instructions.

## 15. Documentation Maintenance Rules

- The five files in `docs/` (`PRD.md`, `Architecture.md`, `TRD.md`, `Claude.md`, `Tasks.md`) are the maintained documentation set, plus the existing `docs/RETIRED_FEATURE_TABLES.md`. Do not create additional documentation files or sub-folders without approval.
- Update them **in the same change** when you alter: routes or counts, tables/migrations, roles/permissions, environment variables, scheduled commands, integrations, commands or versions, or feature status.
- Keep the Documentation Index at the top of each file, the *Last updated* date, relative links, and the Mermaid diagrams valid.
- Mark anything unverified as `Needs Verification`; separate Implemented / Partial / Blocked / Removed / Planned.
- Update [Tasks](Tasks.md): tick an item only with evidence (executed test result, verified implementation); add newly discovered issues with IDs.
- Do not modify `README.md` unless the owner explicitly asks (it has known stale content — DOC-01…DOC-03).

## 16. Forbidden Actions

1. Deleting or altering existing migrations, tables, routes, route names, form actions, element IDs or workflows without explicit authorization.
2. Destructive database commands (see §7.3); touching production data or production credentials; running demo seeders against production or publishing demo credentials.
3. Exposing secrets, `.env` values, tokens or patient information anywhere (code, logs, docs, tests, commit messages).
4. Replacing real functionality with mocks, stubs, placeholders or hard-coded demo data.
5. Migrating to another framework or adding unnecessary dependencies; upgrading/downgrading packages without approval.
6. Removing a role, merging roles, or weakening any authorization, CSRF, CSP, rate limit, trigger or immutability rule.
7. Adding payment gateways, SMS, AI, analytics/tracking or external services without explicit approval.
8. Re-introducing removed features (Notification Campaigns, Performance & Productivity, Healthcare Map, Billing Settings screen, AI assistants, Feedback, Medicine Reminders, No-show Risk, Recurring Appointments, Lab, Vaccination, Triage, Forecasting).
9. Claiming tests passed, features complete, or compliance achieved without evidence (including legal/privacy compliance of the Terms & Privacy wording).
   - Removing, weakening or bypassing the patient consent gate, or exempting a patient route from it without approval.
10. Dropping English/Hindi/Gujarati support or hard-coding user-visible text.
11. Running `rm -rf`, `git reset --hard`, `git clean -fd` or similar on the working tree without approval.
12. Starting Milestone 12 (hardening / data-import rehearsal) — it is **paused** pending the owner's explicit approval.

## 17. Mandatory Workflow Before Implementing Changes

For **every** coding task, in this order:

1. **Understand** the request; restate the goal and scope. Ask the owner when a decision is irreversible or ambiguous.
2. **Inspect** the related existing code: routes, controller, service, policy, request, model, views, translations, tests and the relevant docs.
3. **Identify** affected files, route names, DB tables, roles, translations and dependencies (what else calls this?).
4. **Plan** a minimal, safe implementation that follows the existing patterns.
5. **Explain risks and database impact** (new migrations? data backfill? locks? triggers?) and wait for approval where required (see §16).
6. **Implement only the approved scope.** No drive-by refactors or unrelated fixes (list them as suggestions instead).
7. **Run relevant tests** (§12) and `npm run build` if assets changed. Record exactly what ran.
8. **Review** for regressions and security: role isolation, clinic scoping, CSRF, validation, rate limiting, secret/PII exposure, translations in all three languages, route-name stability.
9. **Update** the affected documentation and [Tasks](Tasks.md).
10. **Report** using §18.

## 18. Final Reporting Format

End every task with this structure (omit nothing; write "None" where empty):

```markdown
## Summary
One or two sentences: what changed and why.

## Changed files
- path/to/file — what changed (new / modified / deleted)

## Database impact
- Migrations added: … | Data backfill: … | Destructive operations: None (or explain + approval)

## Tests
- Command: `…` → result as observed (e.g. "58 passed") — or "Not executed: <reason>"
- New/updated tests: …

## Security and regression review
- Roles/clinic scoping: … | Validation/CSRF/rate limits: … | Secrets/PII: … | Translations (en/hi/gu): …

## Documentation updated
- docs/…: section(s)

## Needs Verification / follow-ups
- …
```

Never state that something works, passes or is complete unless the evidence appears in the report.
