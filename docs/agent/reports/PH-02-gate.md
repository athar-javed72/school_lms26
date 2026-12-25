# PH-02 Phase Gate (Engines) — D13 §13.6 Checklist

**Phase:** PH-02 (`P02.1` Approval engine, `P02.2` Notification engine, `P02.3` Import & export engine, `P02.4` Document engine)  
**Date prepared:** 2026-12-25  
**D15 status:** Unticked per `DEC-319` — product owner signs off and updates `docs/blueprint/D15-tracking-and-verification-checklist.md`.

## Summary of PH-02 Steps
| Step | Deliverable | Commit / PR | Report |
|---|---|---|---|
| P02.1 | Approval engine with `period_unlock` | `807e679` (#23) | `docs/agent/reports/P02.1.md` |
| P02.2 | Notification engine, channels, delivery log, broadcasts, and screens | `c80fbdf` (#35) | `docs/agent/reports/P02.2.md` |
| P02.3 | Import & export engine (`maatwebsite/excel ^4.0`) + P02.3 carry-over fix on `SCR-IMX-003` | `76e9379` (#37) + PR #38 | `docs/agent/reports/P02.3.md` |
| P02.4 | Document engine, templates, issued register, batch rendering, Gotenberg QR PDFs | PR #38 (`0d1cbe7`) | `docs/agent/reports/P02.4.md` |

## D13 §13.6 Gate Checks

| # | Check | Status | Evidence |
|---|---|---|---|
| G-1 | Every step's acceptance criteria from its D14 prompt are met | **PASS (staging items pending P00.5b)** | Step reports `P02.1.md`, `P02.2.md`, `P02.3.md`, `P02.4.md` record every criterion met in local/CI; staging-dependent items deferred under `DEC-326`. D15 rows remain unticked for owner signature (`DEC-319`). |
| G-2 | CI green on every stage, including nightly | **PASS** | Latest PR #38 (`0d1cbe7`): CI [`51844974344`](https://github.com/athar-javed72/school_lms26/actions/runs/51844974344) (Push, Docker, Trivy, Smoke, PHP 8.4, PHP 8.5), Push [`51844969196`](https://github.com/athar-javed72/school_lms26/actions/runs/51844969196), Nightly [`51844974121`](https://github.com/athar-javed72/school_lms26/actions/runs/51844974121) (Browser Smoke + Gotenberg Rendering), PDF Spike [`51844974097`](https://github.com/athar-javed72/school_lms26/actions/runs/51844974097) — all green. |
| G-3 | Isolation tests cover every new tenant model and route | **PASS** | `tests/Feature/Core/Isolation/TenantIsolationTest.php` dynamically discovers and verifies every `BelongsToOrganization` / `NullableOrganizationScope` model (including Approval, Notification, ImportExport, `DocumentTemplate`, `IssuedDocument`), composite FKs, fail-closed scoping, and guarded `organization_id`. Screen tests assert 404 on cross-tenant ULIDs across `P02.1`–`P02.4`. |
| G-4 | RBAC matrix updated for new permissions; `identity:sync-permissions` run on staging | **PASS in CI / pending P00.5b (staging)** | `identity:sync-permissions` ran cleanly in CI (`51844974344`) and locally (`110 upserted, 0 deprecated`). Staging run deferred to `P00.5b` (`DEC-326`). |
| G-5 | Every new screen passes `ScreenCoverageTest` for its release | **PASS** | `tests/Feature/Identity/ScreenRoutePresenceTest.php` passed across all registered screens in `tests/Fixtures/screens.php`, including `SCR-APR-001..008`, `SCR-CORE-003`, `SCR-NTF-*`, `SCR-IMX-001..005`, `SCR-IAM-017`, `SCR-AUD-005`, `SCR-DOC-001`, `002`, `004`, `005`. |
| G-6 | English and Urdu keys complete (`TranslationParityTest`) | **PASS** | `tests/Architecture/TranslationParityTest.php` passed with 0 missing Urdu keys across `lang/` and all modules including `Approval`, `Notification`, `ImportExport`, and `Document`. |
| G-7 | Coverage targets met (D12 12.23) | **PASS** | See PHP 8.4 coverage table from CI run `51844974344` below. Overall `88.19%` (target `≥ 85%`, drop `0.54` vs baseline `88.73%`, limit `1.00`); all 4 critical areas `≥ 95%`. |
| G-8 | Performance budgets met for the phase's flows on staging | **met in CI/local; pending P00.5b (staging)** | Import preview (`P02.3`): 5,000 rows in `5.31 s` (budget `< 120 s`, local MySQL 8.4). Document batch (`P02.4`): 1,000 certificates at concurrency 4 in `284.918 s` render+merge (`p95 = 1,325.99 ms`, wall-clock incl. PHP composition `338.094 s`, `155.57 MB`, 4-CPU runner `51844974097`). Dedicated staging `S1` timing pending `P00.5b` (`DEC-326`). |
| G-9 | Decisions added to `docs/decisions/decisions.md`; runbooks updated if operations changed | **PASS** | Added `DEC-15`, `DEC-54`, `DEC-56`, `DEC-167`–`169`, `DEC-242` (`P02.1`); `DEC-183`, `DEC-243`, `DEC-244`, `DEC-327` (`P02.2`); `DEC-328` (`P02.3`); `DEC-12`, `DEC-215` (`P02.4`). `DEC-31` recorded in `P00.4`. Staging deploy/rollback runbooks remain deferred to `P00.5b`. |
| G-10 | Deployed to staging and demonstrated to the product owner with the phase demo script | **pending P00.5b** | Staging VM and domain are not yet provisioned (`DEC-326`). Local screenshots for all four PH-02 steps (`P02.1`–`P02.4`, English & Urdu at 1280px & 360px) and CI Gotenberg PDF/PNG assets are committed in `docs/agent/reports/`. |
| G-11 | No open high-severity bugs from this or earlier phases | **PASS (local/CI) — owner confirms tracker** | `P02.3` carry-over UI defect (`SCR-IMX-003` morph alias & Urdu pill wrap) fixed in PR #38; `core.files.show` missing branch-context middleware fixed in PR #38. No known open high-severity bugs in code; product owner to confirm issue tracker at sign-off. |

## Coverage Table (Latest CI Run — PHP 8.4, `51844974344`)
Source: `coverage-php-8.4.xml` evaluated by `deploy/scripts/check-coverage.php` against `docs/agent/coverage-baseline.json` (`88.73%`).

| Area | Covered | Statements | Coverage | Threshold | Status |
|---|---|---|---|---|---|
| Overall | 20,922 | 23,723 | **88.19%** | ≥ 85% (max drop 1.00 pt) | **PASS** (drop `0.54`) |
| `modules/Core/Tenancy` | 231 | 237 | **97.47%** | ≥ 95% | **PASS** |
| `modules/Identity` | 4,670 | 4,896 | **95.38%** | ≥ 95% | **PASS** |
| `modules/Core/Money` | 172 | 180 | **95.56%** | ≥ 95% | **PASS** |
| `modules/Approval` | 1,952 | 2,023 | **96.49%** | ≥ 95% | **PASS** |

## Sign-off
- **Prepared by:** Implementation agent (P02.4 completion)
- **Product owner decision:** `[ ] Approved to proceed to PH-03`  |  `[ ] Changes requested`
- **Signature / Date:** ____________________________
