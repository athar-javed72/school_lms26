| ID | Decision | Deliverable | First applied in step |
|---|---|---|---|
| DEC-01 | Runtime and framework policy: UG-1 done 6 Dec 2026. Laravel 13 with PHP 8.4 minimum; CI matrix PHP 8.4 and 8.5; Pest 4; Larastan phpVersion 80400. Runtime packages must support PHP 8.4 to 8.5 and Laravel 13. Property hooks and asymmetric visibility remain banned on Eloquent models; implicit nullable parameters stay forbidden. Staging deploy remains P00.5b (DEC-326); UG-1 met in CI and production image. | D01 | P01.7 |
| DEC-31 | PDF rendering through `Modules\Document\Contracts\PdfRenderer`; production adapter `GotenbergPdfRenderer` calls Gotenberg 8 Chromium HTML and pdfengines merge routes via `gotenberg/gotenberg-php` with inlined CSS/assets and no remote URLs; `FakePdfRenderer` bound in tests via `FakeAdapters`. | D03 | P00.4 |
| DEC-35 | Modules are plain PSR-4 folders under `modules/` with one service provider each, registered in `bootstrap/providers.php`. No third-party module-management package. | D03 | P00.2 |
| DEC-89 | Every table uses one of the standard column sets created through Core `BlueprintMacros` (`tenantColumns`, `tenantChildColumns`, `branchColumns`, `auditColumns`, `softDeletesWithUser`, `publicUlid`, `money`, `tenantForeign`, `activeMarker`, `keyColumn`, `datetimes`). | D07 | P00.2 |
| DEC-90 | Date-times are `DATETIME` (not `TIMESTAMP`) stored in UTC to avoid the 2038 limit. | D07 | P00.2 |
| DEC-91 | Status and type columns are `VARCHAR(32)` mapped to PHP backed string enums; MySQL `ENUM` is not used. `CHECK` constraints are reserved for invariants. | D07 | P00.2 |
| DEC-92 | Nullable columns never sit inside a unique index directly; a stored generated column (`*_key = IFNULL(col, 0)` or `active_marker`) is used instead. | D07 | P00.2 |
| DEC-93 | Index and constraint names are explicit and at most 64 characters using prefixes `pk_`, `uq_`, `ix_`, `fk_`, `ck_` plus the table alias. | D07 | P00.2 |
| DEC-127 | Module manifest: `config/modules.php` is the single source of truth for module metadata (`folder`, `code`, `tier`, `release`, `provider`, `depends_on`). | D08 | P00.2 |
| DEC-128 | URL segments are kebab-case; route names, parameters, and permission keys are snake_case. `Route::portalResource()` produces both with `uuid` (ULID) binding. | D08 | P00.2 |
| DEC-129 | Class folders inside a module are StudlyCase (`Database/Migrations`, `Database/Factories`, `Database/Seeders`); non-class folders stay lowercase (`resources/`, `lang/`, `routes/`, `config/`). | D08 | P00.2 |
| DEC-130 | Shared UI primitives live in `resources/views/components/ui/`; module composites live in `modules/{Name}/resources/views/components/{module-kebab}/` registered as an anonymous component path without a prefix. | D08 | P00.2 |
| DEC-131 | Module views are grouped by portal (`{module}::{portal}.{resource}.{view}`) and PDFs under `{module}::pdf.{document}`. | D08 | P00.2 |
| DEC-132 | Every module provider extends `Modules\Core\Support\ModuleServiceProvider`; event auto-discovery is disabled (`withEvents(discover: false)`); policy and factory names resolve via convention callbacks in `CoreServiceProvider`. | D08 | P00.2 |
| DEC-137 | Navigation is a registry: each module contributes menu items to Core's `NavigationRegistry`, rendered dynamically in layouts without hardcoded menus. | D08 | P00.3 |
| DEC-138 | Three token layers (primitive scales, role tokens, navigation component tokens); Blade views and components use role tokens only. | D09 | P00.3 |
| DEC-139 | Tailwind's default palette is switched off (`--color-*: initial` in `tokens.css`) so views can only compile D09 role tokens. | D09 | P00.3 |
| DEC-140 | Colour usage rule: fills use step 600 with white text, text uses step 700, tints use step 50 with step 800 text, encoded in role tokens. | D09 | P00.3 |
| DEC-142 | Screen text uses system font stack; Urdu uses self-hosted Noto Nastaliq Urdu (or Noto Naskh Arabic via `data-urdu-font="naskh"`) loaded via `unicode-range`. | D09 | P00.3 |
| DEC-143 | Numbers, codes, phone numbers, CNIC, money, and dates are LTR-isolated (`<bdi dir="ltr">`) with Western digits and tabular figures via `x-ui.money`, `x-ui.date`, and `@number`. | D09 | P00.3 |
| DEC-144 | Dark theme role tokens are defined and contrast-verified in `tokens.css`; theme ships in R2 while print and PDF remain light. | D09 | P00.3 |
| DEC-145 | Icons use a fixed local Lucide SVG subset (ISC licence) rendered inline by `x-ui.icon`; directional icons mirror in RTL. | D09 | P00.3 |
| DEC-147 | Hide or disable: unauthorized actions are hidden; state-blocked permitted actions are disabled with a visible reason. | D09 | P00.3 |
| DEC-148 | Status is never shown by colour alone; `x-ui.status-pill` carries text and an icon mapped through `StatusTone`. | D09 | P00.3 |
| DEC-150 | Platform portal uses the distinct `#16191C` (`platform-bar`) top bar with a "Platform" badge and supports persistent impersonation banners. | D09 | P00.3 |
| DEC-226 | Blueprint copies D01 to D15 live in `docs/blueprint/`; step prompts override blueprint on conflicts, which are recorded in step reports. | D14 | P00.1 |
| DEC-232 | M00 trimming: `awarding_bodies`, `ibcc_conversion_rules`, and `payroll_tax_slabs` are created in their owning module steps (P07.3 and P13.2) rather than M00. | D14 | P00.2 |
| DEC-233 | Starter plans: `PlanSeeder` seeds `essential` (core tier), `professional` (core and standard), and `enterprise` (all modules) with NULL limits and NULL display prices in PKR. | D14 | P00.2 |
| DEC-325 | RISK-06 criterion (b) amended: Gotenberg/Chromium emits Nastaliq glyph clusters as separate positioned runs, so raw `pdftotext` contains bidi controls and synthetic spaces; the PDF text layer passes when normalized (Unicode NFC, strip `U+200E`, `U+200F`, `U+202A`–`U+202E`, `U+2066`–`U+2069`, `U+FEFF`, and all whitespace) it contains every expected Urdu string with all codepoints in logical order. Visual correctness (criterion a) remains the primary gate. | D14 | P00.4 |
| DEC-30 | Alpine.js CSP build (`@alpinejs/csp`) with a strict Content Security Policy (no `unsafe-eval`, nonce-tagged scripts and styles via `SecurityHeaders` + `CspNonce`). | D03 | P00.5a |
| DEC-38 | Redis for cache, queues, and locks in staging and production; Laravel Horizon manages workers (`config/horizon.php`, `config/queue.php`); database session driver (`sessions` added in P01.3). | D03 | P00.5a |
| DEC-186 | Security baseline: OWASP ASVS Level 2 for every portal and API (Level 3 controls for auth, money authorization, audit integrity, and key management), starting with `SecurityHeaders`, CSP, and log redaction. | D12 | P00.5a |
| DEC-190 | Database privilege separation: `deploy/mysql/grants.sql` separates app user (DML only; `SELECT` and `INSERT` only on `audit_logs` and `login_events` once they exist), migration user (DDL), and read-only user. | D12 | P00.5a |
| DEC-197 | Structured JSON logging and security alerting (partial: logging — JSON formatter on `app`, `security`, and `integrations` channels with context processors, `RedactionProcessor`, and optional Sentry scrubbing). | D12 | P00.5a |
| DEC-198 | Production runtime policy: PHP 8.4 runtime (`RT-1`), never PHP 8.2 in production; production image reports `php_version` `8.4.x` on `internal.health.ready`. | D12 | P00.5a |
| DEC-206 | Deployment process baseline: immutable multi-stage production container image built once in CI, scanned with Trivy, and verified with `smoke.sh` (staging push, signing, and deploy deferred to P00.5b per DEC-326). | D12 | P00.5a |
| DEC-231 | Internal endpoints: `/up` is the public liveness check; `/internal/health/ready` (`internal.health.ready`) answers only requests from `config('security.internal_cidrs')`, enforced by `Modules\Core\Http\Middleware\EnsureInternalNetwork` (404 outside). | D14 | P00.5a |
| DEC-234 | Two Redis hosts in every environment: `REDIS_CACHE_HOST` serves the `cache` connection, and `REDIS_QUEUE_HOST` serves the `default`, `queue`, and `locks` connections. | D14 | P00.5a |
| DEC-326 | P00.5 split. P00.5a (security base, logging, health, Horizon, production image, Trivy scan, image smoke test in CI, nightly gotenberg run) is done now. P00.5b (staging compose and Caddyfile with DNS-challenge TLS, registry push and cosign signing, SSH deploy with deploy.sh, grants applied on staging, smoke.sh and OWASP ZAP on staging, staging spike timings, deploy and rollback runbooks, RT-1 staging evidence) is deferred until the owner provisions a staging VM and domain. P00.5b must be complete before the first QA environment deployment and before P09.4. Phase 1 proceeds; PH-00 exit is passed with this exception. | D14 | P00.5a |
| DEC-03 | Shared MySQL database with row-level tenancy (`organization_id`, `branch_id`), enforced by global scopes, policies, and generated isolation tests; dedicated database possible later. | D01 | P01.1 |
| DEC-27 | Records outside the user's tenant (or outside allowed scope/entitlement) return HTTP 404 (not 403), so record existence is never disclosed. | D02 | P01.1 |
| DEC-43 | Every reference between tenant-owned tables uses a composite foreign key `(organization_id, {parent}_id)` referencing the parent's unique key `(organization_id, id)` with `ON DELETE RESTRICT`. | D04 | P01.1 |
| DEC-44 | Session and CSRF cookies are host-only (`SESSION_DOMAIN=null`); the long-lived device token cookie is HttpOnly, Secure, SameSite=Lax with no domain set. | D04 | P01.4 |
| DEC-45 | Tenancy fails closed: querying a tenant-owned model without `TenantContext` throws `MissingTenantContext`. Cross-tenant access requires an explicit, audited `Tenancy::bypass()` block. | D04 | P01.1 |
| DEC-46 | Two global scopes: `OrganizationScope` (always on tenant models) and `AllowedBranchesScope` (on branch-owned models, limiting rows to `TenantContext::$allowedBranchIds`). | D04 | P01.1 |
| DEC-48 | High-volume append-only log tables omit database foreign keys so they can be range-partitioned by date later; every index starts with `organization_id` (M01 applies index-prefix discipline; log tables arrive in P01.2). | D04 | P01.1 |
| DEC-50 | Tenant hostnames live in `organization_domains` (Platform module): platform subdomains in R1, verified custom domains in R2, with `redirect_until` 301 windows for old slugs. | D04 | P01.1 |
| DEC-236 | Cross-cutting contracts (`AuditRecorder`, `PermissionChecker`, `TenantResolver`, `EntitlementChecker`) and shared tenancy/validation primitives (`TenantExists`, `BranchExists`) live in Core and are implemented by higher modules. | D14 | P01.1 |
| DEC-237 | Dependency correction: `organization` depends on `core` only; `platform` depends on `core`, `organization`, `identity`, and `settings`; `identity` depends on `core` and `organization`. | D14 | P01.1 |
| DEC-41 | After-commit side-effect preparation: `BulkOperationCompleted` implements `ShouldDispatchAfterCommit`, and Core infrastructure is ready for after-commit listeners and jobs. | D03 | P01.2 |
| DEC-167 | Approval handlers validate on submit and again inside the apply transaction; second-validation failure ends the request as `apply_failed`. | D11 | P02.1 |
| DEC-168 | Approval requests store payload snapshots (target versions); apply fails when a target changed unless the handler lists it as harmless. | D11 | P02.1 |
| DEC-169 | R1 sends a daily digest of pending approvals and marks items older than 24 hours as high in Needs attention; SLA escalation stays R2. | D11 | P02.1 |
| DEC-242 | Approval statuses, actions, and resolver types follow D11 11.3 (`pending`/`returned`/`approved`/`rejected`/`withdrawn`/`apply_failed`/`expired`; `withdrawn_at`; DEC-242 action and resolver keys). | D07 | P02.1 |
| DEC-95 | Restricted field masking preparation: `Modules\Audit\Masking\ValueMasker` masks `*_encrypted`, `*_lookup_hash`, CNIC, B-Form, bank account/IBAN, salary, health, counseling, custody, and secret fields across all audit payloads (`***`). | D07 | P01.2 |
| DEC-191 | No user-uploaded SVG anywhere: `FileStorageService` rejects `.svg`/`.svgz` extensions, SVG MIME types, and SVG markup signatures on upload. | D12 | P01.2 |
| DEC-192 | Uploaded images (`jpg`, `png`, `webp`) are oriented, resized to purpose limits, and re-encoded via `ImageProcessor` (`intervention/image`), stripping EXIF/GPS metadata. | D12 | P01.2 |
| DEC-230 | Canonical file storage path `org/{organization_uuid}/{module}/{yyyy}/{mm}/{file_ulid}.{ext}` on the `private` disk, served only via user-bound signed URLs (`core.files.show`) after re-checking attachable policy. | D14 | P01.2 |
| DEC-238 | PH-01 step order adjusted for table dependencies: P01.2 creates `users`, `sessions`, `audit_logs`, and `login_events` together with the Core service tables (`numbering_sequences`, `stored_files`, `file_attachments`, `period_locks`, `idempotency_keys`, `webhook_receipts`, `bulk_operations`). | D14 | P01.2 |
| DEC-21 | Data visibility levels attached to role assignments and permissions: `own`, `assigned`, `branch`, `institution`, `organization`. | D02 | P01.3 |
| DEC-34 | Custom RBAC and custom audit log; no third-party permission or activity-log package. | D03 | P01.3 |
| DEC-53 | Permission actions use the standard vocabulary plus registered module verbs; unknown verbs fail PermissionRegistry registration. | D05 | P01.3 |
| DEC-15 | One generic approval engine used by every module (`Modules\Approval`). | D11 | P02.1 |
| DEC-54 | Approval decisions require both workflow resolution and the matching `approve`/`reject` permission for the request type in the request branch. | D05 | P02.1 |
| DEC-55 | No privilege escalation: assigners may only grant roles/overrides within their own effective permissions and scope; `org_owner` exempt. | D05 | P01.3 |
| DEC-56 | Separation of duties (SOD-01 to SOD-10) enforced in Actions via `SeparationOfDuties`; SOD-07 (Identity) and SOD-10 (Approval period unlock) registered. | D05 | P02.1 |
| DEC-57 | Baseline self-service abilities are not permissions; `{portal}.identity.profile`, password, two-factor, sessions, and `context.switch` are baseline-exempt. | D05 | P01.4 |
| DEC-58 | Effective visibility is capped by assignment scope (`VisibilityLevel::capByScope`). | D05 | P01.3 |
| DEC-59 | Org-scope-only (†) permissions require an organization-scope grant. | D05 | P01.3 |
| DEC-60 | System roles are versioned template copies; `identity:sync-permissions` auto-grants uncustomized roles and suggests for customized ones. | D05 | P01.3 |
| DEC-61 | Platform roles live with `organization_id = NULL` and never mix with tenant permissions. | D05 | P01.3 |
| DEC-62 | CNIC/B-Form masked unless `core.pii.view_full`; `PiiMasker` and `x-ui.masked` apply. | D05 | P01.3 |
| DEC-64 | `approve` and `reject` are separate permission keys; templates grant them together where listed. | D05 | P01.3 |
| DEC-235 | Platform role assignments live in `platform_user_roles` (not `user_role_assignments`). | D14 | P01.3 |
| DEC-241 | Screen coverage fixture `tests/Fixtures/screens.php` with `ScreenCoverageTest`; this step lists SCR-IAM-012..016 and 018..026. | D14 | P01.3 |
| DEC-09 | One guardian account per organization; cross-organization access requires separate user records. | D04 | P01.4 |
| DEC-10 | Authentication is host-scoped: tenant users sign in only on tenant hosts, platform users only on the platform host. | D04 | P01.4 |
| DEC-33 | Laravel Fortify supplies 2FA primitives and password features; routes and views are custom in the Identity module (`Fortify::ignoreRoutes()`). | D03 | P01.4 |
| DEC-47 | Portal switcher preparation: one user may hold staff and guardian roles later; baseline self-service and `ContextSwitchController` regenerate session on branch switch. | D04 | P01.4 |
| DEC-63 | `identity.require_two_factor_for_sensitive` (default true) requires TOTP for platform users always and tenant users with any sensitive effective permission (`RequireTwoFactor` middleware). | D05 | P01.4 |
| DEC-96 | Organization-aware `password_reset_tokens` with SHA-256 hashed tokens via `OrganizationPasswordBroker` (not Laravel's email-keyed broker). | D07 | P01.4 |
| DEC-188 | `PasswordPolicy` minimum lengths (8 guardian/student, 10 staff, 12 platform/sensitive) with `uncompromised()` failing open to the security log when HIBP is unreachable. | D12 | P01.4 |
| DEC-189 | `IdleTimeout` enforces per-class idle and absolute session lifetimes from `config/security.php` with `auth.authenticated_at` / `auth.last_activity_at` session keys. | D04 | P01.4 |
| DEC-239 | `OtpDelivery` contract bound to `LogOtpDelivery` in local/staging and `EmailOtpDelivery` elsewhere; OTP mail uses `identity::mail.otp`. | D14 | P01.4 |
| DEC-240 | `identity:create-platform-admin` interactively creates the first (or `--additional`) platform super admin with `must_change_password`. | D14 | P01.4 |
| DEC-04 | Hierarchy is platform, organization (tenant), institution, and branch. An academic session is a time dimension owned by the institution, not a container under the branch. | D01 | P01.5 |
| DEC-49 | Preparation only: `students.current_branch_id` will be a denormalized pointer to the branch of the active enrollment, written only by Student enrollment actions. `CurrentBranchPointer` records the rule; the students table does not exist yet. | D04 | P01.5 |
| DEC-51 | Preparation only: tenant deletion will run through `TenantDataPurgerRegistry`, module by module in reverse dependency order, and only after export and the contractual retention period. The registry accepts registrations; no purge runs in this step. | D04 | P01.5 |
| DEC-11 | English and Urdu from day one, with RTL through logical CSS properties and Noto Nastaliq Urdu. `SetLocale` sets the locale, direction, and Urdu font preference. | D01 | P01.6 |
| DEC-141 | Tenant brand colour changes the accent scale only. `BrandingService` generates the OKLCH scale and stores it only when gates G1 to G4 pass. Primary and status colours stay fixed. | D09 | P01.6 |
| DEC-151 | Screen IDs `SCR-{CODE}-NNN` are listed in `tests/Fixtures/screens.php` and checked by `ScreenCoverageTest`. | D10 | P01.6 |
| DEC-152 | Portal homes are `/{portal}` named `{portal}.home`, owned by Reporting through `routes/home.php` and mounted by `ModuleRouteLoader` without a module segment. | D10 | P01.6 |
| DEC-153 | One dashboard per active role. The view-as switcher uses the published role precedence and remembers the choice per user. | D10 | P01.6 |
| DEC-154 | Each dashboard widget declares its data permission. The widget endpoint returns data only when the user holds that permission. | D10 | P01.6 |
| DEC-155 | `AttentionItemRegistry` lives in Core and the runtime is in Reporting. The needs-attention widget shows an empty all-clear state until modules contribute items. | D10 | P01.6 |
| DEC-156 | Snapshot widgets include an as-of stamp. Live widgets do not. | D10 | P01.6 |
| DEC-157 | Dashboard layouts are fixed for R1. Widget hide and reorder is deferred. | D10 | P01.6 |
| DEC-158 | Navigation is the union of entitled modules and held view permissions. Baseline My work and Home items stay visible. | D10 | P01.6 |
| DEC-159 | The home frame renders skeletons. Each widget loads from `GET /{portal}/reporting/widgets/{key}`. | D10 | P01.6 |
| DEC-160 | Record history is the shared `app.audit.record_history.show` screen. It requires `audit.record_history.view` and the record's own view permission. `x-audit.history-button` opens it. | D10 | P01.6 |
| DEC-199 | UG-1 deadline and post-gate stack: Laravel 13, PHP `^8.4`, CI 8.4/8.5, Larastan 80400, Pest 4; DEC-01 forbidden list retired except Eloquent property hooks / asymmetric visibility. Applied in P01.7 on 6 Dec 2026 (MS-03). Staging evidence pending P00.5b. | D12 | P01.7 |
| DEC-220 | UG-1 is step P01.7. Completed 6 Dec 2026 in CI and image; staging watch deferred with P00.5b. | D13 | P01.7 |
| MS-03 | UG-1: Laravel 13 with PHP 8.4 minimum. Recorded 6 Dec 2026. Evidence: `composer show laravel/framework` 13.x; CI matrix 8.4 and 8.5; production image `/internal/health/ready` reports `laravel_version` 13.x and `php_version` 8.4.x. Staging deploy pending P00.5b. | D13 | P01.7 |
| DEC-183 | Notification pipeline: domain events fire after commit (`DispatchNotificationsForEvent`), resolve rules, recipients, preferences, locale, quiet hours (`held_quiet_hours`), 10-minute dedupe, and monthly SMS credit caps (warnings at 80% and 100%, block non-urgent at 100%) before snapshotting to `notification_dispatches` and sending via `SendDispatch` with 1/5/15m retries, provider fallback, and `sms_dlr` delivery receipts. | D11 | P02.2 |
| DEC-243 | Platform fallback SMS provider: `notification.platform_sms_provider` (encrypted in `platform_settings`, configured on SCR-PLT-016 by platform super admin) is used only for `identity_critical` events when an organization has no active SMS provider of its own. | D14 | P02.2 |
| DEC-244 | Notification templates and rules default in code (`NotificationEventRegistry` from modules' `Definitions/NotificationEvents.php`). `notification_templates` and `notification_rules` rows exist only where an organization customizes them; resetting deletes the override rows so code defaults apply again. | D14 | P02.2 |
