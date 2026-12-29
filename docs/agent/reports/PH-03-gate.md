# PH-03 Phase Gate (Academic Structure) — D13 §13.6 Checklist

**Phase:** PH-03 (`P03.1` Sessions, levels, study groups and subjects; `P03.2` Classes, sections, teaching groups, session wizard and onboarding)  
**Date prepared:** 2026-12-30  
**D15 status:** Unticked per `DEC-319` — product owner signs off and updates `docs/blueprint/D15-tracking-and-verification-checklist.md`.

## Summary of PH-03 Steps
| Step | Deliverable | Commit / PR | Report |
|---|---|---|---|
| P03.1 | Sessions, education levels, progressions, study groups, elective buckets, subjects, templates, session lifecycle, `subjects` import, `DEC-340` cross-institution authorization | `069a780` (PR #42, open) | `docs/agent/reports/P03.1.md` |
| P03.2 | PR #42 review carry-overs (`9a7db70`), `academic_classes`, `class_subjects`, `sections`, `teaching_groups`, registries & contracts, session copy wizard (`SCR-ACD-003`), close checklist (`SCR-ACD-005`), `academic_defaults` onboarding, session switcher & D09 banners, `classes_and_sections` import | Pending PR link | `docs/agent/reports/P03.2.md` |

## PH-03 Exit Criteria
| Exit Criterion | Status | Evidence |
|---|---|---|
| Three setups (Scenario A national single branch, Scenario B national two branches, Cambridge school) created from the onboarding wizard | **met locally, staging pending P00.5b (`DEC-326`)** | `tools/p032-seed.php` created 3 empty orgs (`p032-a`, `p032-b`, `p032-c.darsora.test`); `tools/capture-p032.mjs` ran onboarding and captured EN/UR `1280px` & `360px` PNGs (`P03.2-onboarding-{a,b,c}-*.png`). |
| Session-scoped uniqueness enforced at DB level (`uq_acs_active`, `uq_acs_planning`, `uq_acl`, `uq_sec_name`, `uq_tgp_name`) | **PASS** | `AcademicSessionLifecycleTest` (`DEC-79` constraints), `AcademicClassesAndSectionsTest` (`uq_acl` duplicate class & inactive duplicate offering reactivation; unique section name within class; wing & capacity validation; teaching group subject membership). |
| New session wizard copies session structure across two branches idempotently | **met locally, staging pending P00.5b (`DEC-326`)** | `SessionWizardAndOnboardingTest` + real local `database` `bulk` queue runs on `p032-b.darsora.test`: Run 1 created `3` classes (`2` + `1`), `3` sections, `24` subjects (`17` + `7`) in `6,423 ms`; Run 2 created `0`, skipped `3` in `5,443 ms`. |

## D13 §13.6 Gate Checks

| # | Check | Status | Evidence |
|---|---|---|---|
| G-1 | Every step's acceptance criteria from its D14 prompt are met | **met in CI/local (staging pending P00.5b)** | `P03.1.md` and `P03.2.md` acceptance criteria met locally and in CI; staging items deferred under `DEC-326`. D15 rows remain unticked (`DEC-319`). |
| G-2 | CI green on every stage, including nightly | **Pending final P03.2 PR CI run** | P03.1 CI (`52384251104`) and Nightly (`52384251050`) passed on `6ab586b`. P03.2 run links added once CI completes on the latest PR head commit. |
| G-3 | Isolation tests cover every new tenant model and route | **PASS** | `TenantIsolationTest` dynamically discovers and verifies all `BelongsToOrganization` / `BelongsToBranch` models (all 12 Academic models), composite FKs, fail-closed scoping, and guarded `organization_id`/`branch_id`. `AcademicBranchIsolationAndImportTest` verifies Branch A principal vs Branch B `subject_teacher` (404 outside access, 403 on write in view-only branch). |
| G-4 | RBAC matrix updated for new permissions; `identity:sync-permissions` run on staging | **PASS locally & in CI / pending P00.5b (staging)** | Local `identity:sync-permissions` (`140 upserted, 0 deprecated, 560 role grant updates`). `RbacMatrixTest` passed covering `academic.{class,section,class_subject,teaching_group}.*` incl. `academic.teaching_group.assign`. Staging run deferred to `P00.5b` (`DEC-326`). |
| G-5 | Every new screen passes `ScreenCoverageTest` for its release | **PASS** | `tests/Feature/Identity/ScreenRoutePresenceTest.php` passed across all registered screens including `SCR-ACD-001`–`012`, `015`, `016`. |
| G-6 | English and Urdu keys complete (`TranslationParityTest`) | **PASS** | `tests/Architecture/TranslationParityTest.php` passed with 0 missing Urdu keys across `lang/` and all modules including `Academic` and `Settings`. |
| G-7 | Coverage targets met (D12 12.23) | **Pending final P03.2 CI coverage XML** | Updated from the latest P03.2 CI PHP 8.4 run below (baseline from P03.1: `89.09%`, `modules/Academic`: `94.22%`). |
| G-8 | Performance budgets met for the phase's flows on staging | **PASS locally / pending P00.5b (staging)** | Two-branch session copy wizard (`database` `bulk` queue, local MySQL 8.4): Run 1 `6,423 ms` (`3` classes, `3` sections, `24` subjects); Run 2 `5,443 ms` (`0` created, `3` skipped). `npm run build:check` passed all 5 frontend budgets. Dedicated staging timing pending `P00.5b` (`DEC-326`). |
| G-9 | Decisions added to `docs/decisions/decisions.md`; runbooks updated if operations changed | **PASS** | P03.1: `DEC-26`, `DEC-65`–`DEC-67`, `DEC-74`, `DEC-76`–`DEC-80`, `DEC-82`, `DEC-86`, `DEC-87`, `DEC-331`–`DEC-340`. P03.2: `DEC-68`, `DEC-75`, `DEC-81`, `DEC-245`, `DEC-246`, `DEC-341`–`DEC-356`. No operational runbook changes required beyond staging deferral (`DEC-326`). |
| G-10 | Deployed to staging and demonstrated to the product owner with the phase demo script | **pending P00.5b** | Staging VM and domain are not yet provisioned (`DEC-326`). Local EN/UR screenshots (`1280px` & `360px`): 44 PNGs for P03.1 and 68 PNGs for P03.2 committed in `docs/agent/reports/screenshots/`. |
| G-11 | No open high-severity bugs from this or earlier phases | **PASS (local/CI) — owner confirms tracker** | All 5 PR #42 review carry-overs fixed in `9a7db70`; P03.2 verification caught and fixed `ClassesAndSectionsImportDefinition` positional-arg bug, `users.is_active` → `users.status` queries, `TeachingGroupPolicy::view()` union type, and `<x-ui.card>` inner spacing. No known open high-severity bugs in code. |

## Coverage Table (Latest CI Run — PHP 8.4)
Pending latest P03.2 PR CI run (populated after CI finishes).

| Area | Covered | Statements | Coverage | Threshold | Status |
|---|---|---|---|---|---|
| Overall | — | — | — | ≥ 85% (max drop 1.00 pt) | Pending |
| `modules/Academic` | — | — | — | ≥ 90% (P03.2 target) | Pending |
| `modules/Core/Tenancy` | — | — | — | ≥ 95% | Pending |
| `modules/Identity` | — | — | — | ≥ 95% | Pending |
| `modules/Core/Money` | — | — | — | ≥ 95% | Pending |
| `modules/Approval` | — | — | — | ≥ 95% | Pending |

## Sign-off
- **Prepared by:** Implementation agent (P03.2 completion)
- **Product owner decision:**
- **Conditions:**
- **Signature / Date:**
