# PH-01 Phase Gate (D13 13.6)

Prepared after P01.7. The agent does not tick D15 (DEC-319); the product owner signs.

| # | Check | Status | Evidence |
|---|---|---|---|
| G-1 | Every step's acceptance criteria from its D14 prompt are met | PASS (owner signs D15) | P01.1–P01.7 reports under `docs/agent/reports/P01.*.md`. UG-1 (P01.7) met in CI/image; staging items pending P00.5b (DEC-326). |
| G-2 | CI green on every stage, including nightly | PASS | PR #21 CI https://github.com/athar-javed72/school_lms26/actions/runs/47659534676 (PHP 8.4/8.5); Nightly https://github.com/athar-javed72/school_lms26/actions/runs/47659534678 (gotenberg + browser). Head `24b81c4`. |
| G-3 | Isolation tests cover every new tenant model and route | PASS | Architecture/isolation suite green in P01.1–P01.6; P01.7 added no tenant models. |
| G-4 | RBAC matrix updated; `identity:sync-permissions` run | PASS (local/CI) | Sync runs in CI migrate job and image smoke. Staging sync pending P00.5b. |
| G-5 | Every new screen passes `ScreenCoverageTest` | PASS | Fixture + `ScreenCoverageTest` from P01.3–P01.6; no new screens in P01.7. |
| G-6 | English and Urdu keys complete | PASS | `TranslationParityTest` green in P01.7 `composer check`. |
| G-7 | Coverage targets met (D12 12.23) | FAIL (see table) | PHP 8.4 clover from CI run 47659534676 (`pcov.directory=.`, non-parallel). Source excludes views/lang/migrations/routes/config. |
| G-8 | Performance budgets for the phase’s flows on staging | pending P00.5b | Bundle budgets pass locally/CI (`npm run build:check`). Staging timings deferred. |
| G-9 | Decisions and runbooks updated | PASS | DEC-01/199/220/MS-03 updated; `docs/runbooks/upgrade-gate.md` added. |
| G-10 | Deployed to staging and demonstrated | pending P00.5b | Replaced for UG-1 by production image smoke + artisan about in CI (DEC-326). MS-04 staging walk still needs P00.5b. |
| G-11 | No open high-severity bugs from this or earlier phases | In review | No high/critical fix rows opened for PH-01 in this step. Owner confirms tracker. |

## G-7 line coverage (CI PHP 8.4, run 47659534676)

| Area | Target | Actual | Status |
|---|---|---|---|
| Overall (`app` + `modules` application code) | 85% | **79.77%** (10490/13150) | FAIL |
| `modules/Core/Tenancy` | 95% | **97.47%** (231/237) | PASS |
| `modules/Identity` | 95% | **91.37%** (3961/4335) | FAIL |
| `modules/Audit` (elsewhere) | 80% | **91.94%** (308/335) | PASS |
| `modules/Core/Money` | 95% | **95.56%** (172/180) | PASS |
| `modules/Approval` | 95% | **100%** (1/1) | PASS |

### Identity least-covered files (largest remaining statement misses)

1. `modules/Identity/Services/PermissionResolver.php` — 79.19% (41 miss)
2. `modules/Identity/Queries/EffectivePermissionsQuery.php` — 66.67% (28 miss)
3. `modules/Identity/Services/SubsetRuleChecker.php` — 87.56% (24 miss)
4. `modules/Identity/Actions/ResetRoleToTemplate.php` — 73.26% (23 miss)
5. `modules/Identity/Services/Fortify/AuthenticateUser.php` — 81.25% (18 miss)
6. `modules/Identity/Actions/UpdateUser.php` — 85.06% (13 miss)

CoverageBoost Feature tests were added in this PR to raise Identity from ~64% (broken clover) / ~72% (code-only baseline) to **91.37%**. Tenancy and money targets are met. Closing the remaining Identity ~158 statements and overall ~85% is deferred to a follow-up (PermissionResolver / EffectivePermissionsQuery / AuthenticateUser branch coverage).

## Milestones

| ID | Status | Evidence |
|---|---|---|
| MS-03 | Recorded 6 Dec 2026 | `docs/decisions/decisions.md`; Laravel 13.x; CI 8.4/8.5; image health `laravel_version` 13.x / `php_version` 8.4.x |
| MS-04 | Pending staging (P00.5b) | Local MS-04 walk done in P01.5; staging demonstration blocked on DEC-326 |

## Sign-off

Owner: _________________ Date: _______
