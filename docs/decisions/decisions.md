| ID | Decision | Deliverable | First applied in step |
|---|---|---|---|
| DEC-01 | Runtime and framework policy: Laravel 12 now, PHP 8.4 runtime before 31 Dec 2026, CI matrix PHP 8.2 and 8.4, Laravel 13 at gate UG-1; runtime packages must support PHP 8.2 to 8.4 and Laravel 12 and 13 until UG-1. | D01 | P00.1 |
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
