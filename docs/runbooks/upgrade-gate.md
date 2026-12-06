# Upgrade Gate Runbook

Applies to RT-1, UG-1, UG-2, UG-3 and UG-4 (D12 12.35, D13 13.8).
Follow this checklist for every runtime or framework upgrade. Do not combine with feature work.

## 0. Preconditions

- Working tree clean on `main` (or the step branch cut from current `main`).
- Step branch named `step/{id}-{slug}` (example: `step/P01.7-ug1-laravel-13`).
- Read the official framework upgrade guide for the target major before changing code.
- Record the gate ID, target versions and deadline in the step report.

## 1. Branch

1. `git fetch origin && git checkout main && git pull origin main`
2. Create `step/{id}-{slug}` from `main`.
3. Open the PR to `main` only after local checks pass; the owner merges.

## 2. Package compatibility (stop rule)

Before changing `composer.json`, verify every **installed** runtime package supports the post-gate PHP and Laravel window.

For UG-1 (post-gate window: PHP 8.4–8.5, Laravel 13):

| Package | Required check |
|---|---|
| `laravel/fortify` | Laravel 13 |
| `laravel/horizon` | Laravel 13, PHP 8.5 |
| `gotenberg/gotenberg-php` | PHP 8.4 and 8.5 |
| `maatwebsite/excel` | Laravel 13, PHP 8.4 and 8.5 (when installed) |
| `intervention/image` | PHP 8.4 and 8.5 |
| `giggsey/libphonenumber-for-php-lite` | PHP 8.4 and 8.5 |
| `symfony/html-sanitizer` | PHP 8.4 and 8.5 (when installed) |
| `sentry/sentry-laravel` | Laravel 13 (when installed) |

If any package lacks support: **stop**, report, do not downgrade or fork.

After dependency changes, run the package rule for the current window:

```bash
# After UG-1:
composer prohibits php 8.5
```

If Composer reports anything, remove the package and stop.

## 3. Update

1. Apply `composer.json` constraint changes for the gate (PHP, framework, first-party majors, Pest, Larastan).
2. Apply every item from the official upgrade guide that affects this codebase, **one commit per guide item**.
3. Keep `config.platform.php` at the production runtime (8.4.0 for UG-1) so the lockfile stays production-compatible on developer machines that run a newer CLI.
4. Keep `ext-pcntl` / `ext-posix` platform entries when Windows developers lack those extensions.
5. No behaviour change outside mechanical framework API updates. Do not weaken test assertions.

## 4. Full CI and nightly

1. Update the CI matrix to the post-gate PHP versions (UG-1: 8.4 and 8.5).
2. Replace any retired CI image (UG-1: remove PHP 8.2 `Dockerfile.ci`, add 8.5).
3. Production and staging images stay on the production PHP runtime (UG-1: 8.4).
4. Push the PR and wait for:
   - Push checks (lint, Larastan, architecture, audits, frontend budgets)
   - Test matrix on every PHP version
   - Production image build, Trivy, and image smoke
   - Nightly stages required by the gate (Gotenberg group; browser smoke from UG-1)
5. Confirm CI is green on the **latest PR head commit**, including the report commit.

## 5. Staging load check

When staging exists (P00.5b and later):

1. Deploy the candidate build through the normal merge pipeline.
2. Run the phase’s smoke and load scripts against staging.
3. Capture `php artisan about` (framework and PHP versions).
4. Watch error rates and queue depth for 24 hours.

**Until P00.5b (DEC-326):** replace staging steps with CI image evidence:

1. Production image built in CI reports the target framework and PHP in `/internal/health/ready` JSON.
2. Capture `php artisan about` inside the image.
3. Image smoke job passes.
4. Migrations run on a fresh database and on a mysqldump copy of the local `darsora` database (import into a scratch DB, migrate, compare row counts, drop scratch).
5. Record the gate as “met in CI and image, staging pending P00.5b”. Keep the staging steps in this runbook for P00.5b.

## 6. Deploy

1. Merge only after CI is green (owner merges).
2. Staging deploy uses the signed production image from the merge pipeline (P00.5b).
3. Production deploy follows the production cutover runbook; never deploy an upgrade gate directly to production without the staging watch.

## 7. 24-hour watch

After staging (or production) deploy:

1. Monitor Horizon failed jobs, `security` log channel, Sentry (if configured), and `/internal/health/ready`.
2. Re-run smoke after 24 hours.
3. If a regression appears, roll back per the rollback runbook and open a fix step.

## 8. Close the gate

1. Write `docs/agent/reports/{step-id}.md` with the package table, guide items, CI links and about/health output.
2. Record the milestone (for UG-1: MS-03) in `docs/decisions/decisions.md` with the date.
3. Update architecture tests and Master Context notes required by the step prompt.
4. Owner signs the D15 row; the agent never ticks `Done`.
