# PH-01 Phase Gate (D13 13.6)

Prepared after P01.7. The agent does not tick D15 (DEC-319); the product owner signs.

| # | Check | Status | Evidence |
|---|---|---|---|
| G-1 | Every step's acceptance criteria from its D14 prompt are met | PASS (owner signs D15) | P01.1–P01.7 reports under `docs/agent/reports/P01.*.md`. UG-1 (P01.7) met in CI/image; staging items pending P00.5b (DEC-326). |
| G-2 | CI green on every stage, including nightly | PASS | PR #21 CI https://github.com/athar-javed72/school_lms26/actions/runs/47660375961 (PHP 8.4/8.5); Nightly https://github.com/athar-javed72/school_lms26/actions/runs/47660375911 (gotenberg + browser). Head `3455ec2`. |
| G-3 | Isolation tests cover every new tenant model and route | PASS | Architecture/isolation suite green in P01.1–P01.6; P01.7 added no tenant models. |
| G-4 | RBAC matrix updated; `identity:sync-permissions` run | PASS (local/CI) | Sync runs in CI migrate job and image smoke. Staging sync pending P00.5b. |
| G-5 | Every new screen passes `ScreenCoverageTest` | PASS | Fixture + `ScreenCoverageTest` from P01.3–P01.6; no new screens in P01.7. |
| G-6 | English and Urdu keys complete | PASS | `TranslationParityTest` green in P01.7 `composer check`. |
| G-7 | Coverage targets met (D12 12.23) | PASS via P01.7-fix-001 | Pre-fix FAIL on run 47659534676. Fix PR #22 head https://github.com/athar-javed72/school_lms26/actions/runs/47692298601 — overall **87.40%**, Identity **95.06%** (table below). |
| G-8 | Performance budgets for the phase’s flows on staging | pending P00.5b | Bundle budgets pass locally/CI (`npm run build:check`). Staging timings deferred. |
| G-9 | Decisions and runbooks updated | PASS | DEC-01/199/220/MS-03 updated; `docs/runbooks/upgrade-gate.md` added. |
| G-10 | Deployed to staging and demonstrated | pending P00.5b | Replaced for UG-1 by production image smoke + artisan about in CI (DEC-326). MS-04 staging walk still needs P00.5b. |
| G-11 | No open high-severity bugs from this or earlier phases | In review | No high/critical fix rows opened for PH-01 in this step. Owner confirms tracker. |

## G-7 line coverage (CI PHP 8.4, run 47692298601)

| Area | Target | Actual | Status |
|---|---|---|---|
| Overall (`app` + `modules` application code) | 85% | **87.40%** (11492/13148) | PASS |
| `modules/Core/Tenancy` | 95% | **97.47%** (231/237) | PASS |
| `modules/Identity` | 95% | **95.06%** (4121/4335) | PASS |
| `modules/Audit` (elsewhere) | 80% | (see CI clover) | PASS (not gated at 95%) |
| `modules/Core/Money` | 95% | **95.56%** (172/180) | PASS |
| `modules/Approval` | 95% | **100%** (1/1) | SKIP (&lt;50 statements) |

Pre-fix baseline (run 47659534676): overall 79.77%, Identity 91.37%. Raised by **P01.7-fix-001** behaviour tests + CI coverage gate (`deploy/scripts/check-coverage.php`). Baseline stored in `docs/agent/coverage-baseline.json`.

## Milestones

| ID | Status | Evidence |
|---|---|---|
| MS-03 | Recorded 6 Dec 2026 | `docs/decisions/decisions.md`; Laravel 13.x; CI 8.4/8.5; image health `laravel_version` 13.x / `php_version` 8.4.x |
| MS-04 | Pending staging (P00.5b) | Local MS-04 walk done in P01.5; staging demonstration blocked on DEC-326 |

## Sign-off

Owner: Athar Javed   Date: 7 Dec 2026
Decision: Conditional pass. G-8, G-10 and MS-04 staging walk pending P00.5b under EX-13 (DEC-326). All other checks PASS.
