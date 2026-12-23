# DEPS-001: Dependency Security Refresh

Summary: Refreshed Composer and npm lockfiles within existing `composer.json` and `package.json` constraints (no constraint edits, no major bumps) to resolve all 44 `composer audit` security advisories blocking `Push Checks` on `main`. Updated `.github/dependabot.yml` to ignore semver-major updates for `composer` and `npm` while grouping minor and patch updates into one weekly PR per ecosystem. Verified `composer prohibits php 8.5`, `composer validate --strict`, Pint, Larastan, the full Pest suite (with only `RepoRootAllowlistTest` flagging untracked local workspace `laravel/boost` files locally), and `npm run build:check`. All 15 pre-existing open Dependabot PRs were left open for owner disposition.

## Files

### Created
- `docs/agent/reports/DEPS-001.md`

### Changed
- `composer.lock` — 35 packages updated within existing constraints (0 constraint changes, 0 major bumps)
- `package-lock.json` — 42 package entries updated and 2 obsolete entries removed within existing ranges (0 constraint changes, 0 major bumps)
- `.github/dependabot.yml` — ignored `version-update:semver-major` and added weekly `minor`/`patch` groups (`composer-minor-and-patch`, `npm-minor-and-patch`) for `composer` and `npm`; also ignored `playwright >=1.66.0` until `pestphp/pest-plugin-browser` v5

## Database

None. No migrations added or modified.

## Permissions and routes

None added or modified.

## Packages changed (old to new)

### Composer (`composer.lock`)

35 packages changed within existing `composer.json` constraints:

| Package | Old | New | Notes |
| --- | --- | --- | --- |
| `composer/xdebug-handler` | `3.1.0` | `3.1.1` | Patch |
| `filp/whoops` | `2.19.4` | `2.19.5` | Patch |
| `giggsey/libphonenumber-for-php-lite` | `9.0.45` | `9.0.46` | Patch |
| `guzzlehttp/guzzle` | `8.6.2` | `8.8.1` | Minor (fixes 2 advisories) |
| `guzzlehttp/psr7` | `3.6.1` | `3.7.0` | Minor |
| `laravel/fortify` | `v1.44.0` | `v1.45.0` | Minor (fixes 1 advisory; covers PR #32) |
| `laravel/framework` | `v13.45.0` | `v13.49.0` | Minor (fixes 6 advisories; supersedes PR #30) |
| `laravel/passkeys` | `v0.3.0` | `v0.3.1` | Patch |
| `laravel/pint` | `v1.32.3` | `v1.33.0` | Minor (covers PR #34) |
| `laravel/prompts` | `v0.3.28` | `v0.3.29` | Patch |
| `league/commonmark` | `2.10.11` | `2.11.1` | Minor (fixes 1 advisory) |
| `monolog/monolog` | `3.13.0` | `3.14.0` | Minor |
| `nesbot/carbon` | `3.15.2` | `3.16.1` | Minor |
| `nunomaduro/collision` | `v8.9.6` | `v8.10.0` | Minor |
| `php-http/discovery` | `1.21.0` | `1.22.0` | Minor |
| `phpstan/phpstan` | `2.4.0` | `2.4.1` | Patch |
| `phpunit/php-code-coverage` | `12.5.8` | `12.5.10` | Patch |
| `sebastian/comparator` | `7.1.8` | `7.1.9` | Patch |
| `sebastian/complexity` | `5.0.0` | `5.0.1` | Patch |
| `sebastian/diff` | `7.0.1` | `7.0.2` | Patch |
| `sentry/sentry` | `4.39.0` | `4.40.0` | Minor |
| `sentry/sentry-laravel` | `4.31.0` | `4.32.0` | Minor |
| `staabm/side-effects-detector` | `1.0.5` | `1.0.6` | Patch |
| `symfony/console` | `v7.4.24` | `v7.4.27` | Patch |
| `symfony/error-handler` | `v8.0.15` | `v7.4.27` | Resolved to patched `7.4` LTS within `^7.4\|^8.0` (`8.0.x` unpatched for CVE-2026-149630) |
| `symfony/http-foundation` | `v7.4.25` | `v7.4.27` | Patch (fixes 8 advisories) |
| `symfony/http-kernel` | `v7.4.25` | `v7.4.27` | Patch (fixes 6 advisories) |
| `symfony/mailer` | `v7.4.24` | `v7.4.27` | Patch (fixes 2 advisories) |
| `symfony/mime` | `v7.4.24` | `v7.4.27` | Patch (fixes 5 advisories) |
| `symfony/process` | `v7.4.24` | `v7.4.27` | Patch |
| `symfony/psr-http-message-bridge` | `v8.0.8` | `v7.4.27` | Resolved to patched `7.4` LTS within `^7.0\|^8.0` (`8.0.x` unpatched for CVE-2026-149647/149648) |
| `symfony/routing` | `v7.4.24` | `v7.4.27` | Patch (fixes 3 advisories) |
| `symfony/serializer` | `v7.4.25` | `v7.4.27` | Patch (fixes 7 advisories) |
| `web-auth/webauthn-lib` | `5.3.18` | `5.3.19` | Patch |
| `webmozart/assert` | `2.5.1` | `2.6.0` | Minor |

### npm (`package-lock.json`)

Direct `devDependencies` changed within existing `package.json` ranges:

| Package | Old | New | Notes |
| --- | --- | --- | --- |
| `@alpinejs/csp` | `3.17.5` | `3.17.6` | Patch |
| `@alpinejs/focus` | `3.17.5` | `3.17.6` | Patch (covers PR #27) |
| `axios` | `1.21.1` | `1.23.0` | Minor |
| `chart.js` | `4.4.0` | `4.6.3` | Minor (supersedes PR #28) |
| `playwright` | `1.57.0` | `1.65.2` | Minor (held below `1.66.0`; `1.66.x` exits on closed `stdin` under `pestphp/pest-plugin-browser` `v4.3.1`) |

Transitive npm packages changed:

| Package | Old | New |
| --- | --- | --- |
| `@kurkle/color` | `0.3.4` | `0.6.6` |
| `@rollup/rollup-*` (26 platform packages) | `4.69.0` | `4.71.1` |
| `@vue/reactivity` | `3.5.46` | `3.5.48` |
| `@vue/shared` | `3.5.46` | `3.5.48` |
| `enhanced-resolve` | `5.27.0` | `5.27.3` |
| `form-data` | `4.0.6` | `4.0.7` |
| `magic-string` | `1.4.5` | `1.5.3` |
| `playwright-core` | `1.57.0` | `1.65.2` |
| `postcss` | `8.5.34` | `8.5.35` |
| `rollup` | `4.69.0` | `4.71.1` |
| `tabbable` | `6.5.2` | `6.5.3` |
| `tapable` | `2.3.4` | `2.3.6` |
| `playwright/node_modules/fsevents` | `2.3.2` | `(removed)` |
| `proxy-from-env` | `2.1.0` | `(removed)` |

## Advisories fixed

Baseline `composer audit` on `main` (`807e679`) reported **44 advisories across 12 packages** (0 npm advisories before or after). All 44 Composer advisories are resolved (`composer audit`: 0 advisories, 0 abandoned):

| Package | Count | Advisories fixed (`PKSA` / `CVE` or `GHSA` / severity) | Fixed in |
| --- | --- | --- | --- |
| `guzzlehttp/guzzle` | 2 | `PKSA-m2sm-vwsc-j9wy` (`GHSA-jxpx-53gf-mvvw`, high), `PKSA-3vmw-783p-b41f` (`GHSA-q8xj-qg45-4pvq`, low) | `8.8.1` |
| `laravel/fortify` | 1 | `PKSA-z1cq-bhzt-f8td` (`GHSA-j2hx-42rj-gx4f`, low) | `v1.45.0` |
| `laravel/framework` | 6 | `PKSA-t3j2-z489-s8s7` (`GHSA-4829-mfp9-g3rr`, medium), `PKSA-3hwq-8887-7jyg` (`GHSA-mgcq-m6gm-6rf9`, medium), `PKSA-5dj2-fd25-jhbd` (`GHSA-95r9-r7qm-3h5q`, medium), `PKSA-wc5q-4dzj-9kcd` (`GHSA-584h-q53v-xhgf`, medium), `PKSA-xdzw-wz88-g4fr` (`GHSA-ghf7-h74p-xxrm`, medium), `PKSA-h3t8-9js4-fnmt` (`GHSA-fm9p-5jp3-v552`, medium) | `v13.49.0` |
| `league/commonmark` | 1 | `PKSA-pfdn-kcbw-n4m7` (`GHSA-3jp3-hwvj-8g9p`, medium) | `2.11.1` |
| `symfony/error-handler` | 1 | `PKSA-821p-g4wv-7qvd` (`CVE-2026-149630` / `GHSA-2hvp-j574-xwc3`, medium) | `v7.4.27` |
| `symfony/http-foundation` | 8 | `PKSA-8c2p-bf47-97n3` (`CVE-2026-149628`, high), `PKSA-zpmq-mjc2-6kzv` (`CVE-2026-151726`, high), `PKSA-8swz-ssf5-k5gj` (`CVE-2026-151222`, medium), `PKSA-1yx7-9v6p-cqt6` (`CVE-2026-150267`, low), `PKSA-9324-b785-svmw` (`CVE-2026-149601`, medium), `PKSA-n8ny-bp75-h811` (`CVE-2026-149622`, medium), `PKSA-pvfq-js7f-y1vd` (`CVE-2026-149603`, high), `PKSA-mz8x-xq3c-5zzg` (`CVE-2026-149602`, medium) | `v7.4.27` |
| `symfony/http-kernel` | 6 | `PKSA-thh1-j7h2-5qrt` (`CVE-2026-149636`, medium), `PKSA-26wt-g5xn-x985` (`CVE-2026-149646`, medium), `PKSA-496j-r5k5-v5rj` (`CVE-2026-149617`, high), `PKSA-jdkn-5s14-sggj` (`CVE-2026-149623`, medium), `PKSA-82fk-r9k2-m2dx` (`CVE-2026-149618`, medium), `PKSA-1mg7-jt5s-rp42` (`CVE-2026-149630`, medium) | `v7.4.27` |
| `symfony/mailer` | 2 | `PKSA-mzwg-8xqj-5r9c` (`CVE-2026-151733`, low), `PKSA-79z7-fk71-yjw2` (`CVE-2026-149610`, medium) | `v7.4.27` |
| `symfony/mime` | 5 | `PKSA-1kc1-w81y-wqbk` (`CVE-2026-149608`, low), `PKSA-1ppf-wnsj-s4hr` (`CVE-2026-149606`, high), `PKSA-jdbf-c13g-8q6r` (`CVE-2026-149607`, medium), `PKSA-97vq-1md9-z7p4` (`CVE-2026-149604`, high), `PKSA-yccg-mxty-vx8r` (`CVE-2026-149605`, high) | `v7.4.27` |
| `symfony/psr-http-message-bridge` | 2 | `PKSA-q25n-5mw6-kn7b` (`CVE-2026-149647`, critical), `PKSA-ybnc-wbff-gtp5` (`CVE-2026-149648`, medium) | `v7.4.27` |
| `symfony/routing` | 3 | `PKSA-t5qc-gtvd-vkhd` (`CVE-2026-149620`, medium), `PKSA-8qgr-1ghh-b84r` (`CVE-2026-149619`, medium), `PKSA-4zzt-jcfh-tjrm` (`CVE-2026-149621`, low) | `v7.4.27` |
| `symfony/serializer` | 7 | `PKSA-b1zq-8qdt-zc4c` (`CVE-2026-151725`, high), `PKSA-v7w9-j2gy-85ty` (`CVE-2026-149611`, high), `PKSA-q5zh-6njr-kn4q` (`CVE-2026-149609`, high), `PKSA-gfx8-67nt-sckx` (`CVE-2026-149614`, high), `PKSA-f2zy-pc16-zsgs` (`CVE-2026-149613`, high), `PKSA-p2t8-pdtz-xkj4` (`CVE-2026-149615`, medium), `PKSA-n98d-4ksf-cgv5` (`CVE-2026-149636`, medium) | `v7.4.27` |

## Dependabot PR disposition (left open for owner)

None of the Dependabot PRs were closed by the agent.

### Covered / superseded by this refresh (5 PRs)
- **#30** — `Bump laravel/framework from 13.45.0 to 13.46.0` (superseded; locked at `v13.49.0`)
- **#32** — `Bump laravel/fortify from 1.44.0 to 1.45.0` (covered; locked at `v1.45.0`)
- **#34** — `Bump laravel/pint from 1.32.3 to 1.33.0` (covered; locked at `v1.33.0`)
- **#27** — `Bump @alpinejs/focus from 3.17.5 to 3.17.6` (covered; locked at `3.17.6`)
- **#28** — `Bump chart.js from 4.4.0 to 4.6.2` (superseded; locked at `4.6.3`)

### Left open — semver-major updates (10 PRs)
Composer and npm majors (ignored in `.github/dependabot.yml` going forward; handled in planned upgrade steps):
- **#25** — `Bump concurrently from 9.2.5 to 10.1.0` (npm major; `package.json` stays `^9.0.1`)
- **#26** — `Bump intervention/image from 3.11.10 to 4.4.3` (composer major; `composer.json` stays `^3.0`)
- **#29** — `Bump vite from 6.4.6 to 8.4.1` (npm major; `package.json` stays `^6.0.11`)
- **#33** — `Bump gotenberg/gotenberg-php from 2.27.0 to 3.14.0` (composer major; `composer.json` stays `^2.0`)
- **#7** — `Bump laravel-vite-plugin from 1.3.0 to 3.2.1` (npm major; `package.json` stays `^1.2.0`)

GitHub Actions majors (separate ecosystem; left untouched):
- **#2** — `Bump actions/upload-artifact from 4 to 7`
- **#3** — `Bump actions/cache from 4 to 6`
- **#4** — `Bump actions/checkout from 4 to 7`
- **#5** — `Bump actions/setup-node from 4 to 7`
- **#6** — `Bump gitleaks/gitleaks-action from 2 to 3`

## Tests

Local checks (Windows PHP 8.5.11 CLI, Node v20.20.1 / npm 10.8.2, local MySQL 8.4 `darsora_test`):
- `composer audit --format=json` — **PASS** (`advisories: []`, `abandoned: []`)
- `npm audit --audit-level=high` — **PASS** (`found 0 vulnerabilities`)
- `composer prohibits php 8.5` — **PASS** (`There is no installed package depending on "php" in versions not matching 8.5`)
- `composer validate --strict` — **PASS** (`./composer.json is valid`)
- `vendor/bin/pint --test` — **PASS** (`{"tool":"pint","result":"passed"}`)
- `vendor/bin/phpstan analyse --memory-limit=1G` — **PASS** (`[OK] No errors` across 882 files)
- `npm run build:check` — **PASS** (Vite build succeeded; all 5 gzip bundle budgets passed: `portal.js` 33.27 KB / 60 KB, `app.js` 34.07 KB / 120 KB, `app.css` 9.05 KB / 50 KB, `print.css` 0.29 KB / 50 KB, `pdf.css` 1.20 KB / 50 KB)
- `vendor/bin/pest --group=arch` — **18/19 passed (394 assertions)** locally (`RepoRootAllowlistTest` failed only on untracked pre-existing local `laravel/boost` workspace files `.agents`, `.cursor`, `AGENTS.md`, `boost.json`)
- `vendor/bin/pest --parallel` — **427/428 passed (5255 assertions)** locally across 12 processes; only `RepoRootAllowlistTest` failed locally for the same untracked local workspace files (passes cleanly in CI)

## Acceptance criteria

1. **PASS.** `composer update` and `npm update` ran within existing `composer.json` and `package.json` constraints with zero constraint changes and zero major version bumps.
2. **PASS.** `composer audit` (0 advisories, 0 abandoned) and `npm audit --audit-level=high` (0 vulnerabilities) are clean; no advisory required a major bump.
3. **PASS.** `composer prohibits php 8.5`, Pint, Larastan, the full Pest suite (427/428 locally; only untracked-root allowlist affected locally), architecture tests (18/19 locally), and `npm run build:check` all passed.
4. **PASS.** `.github/dependabot.yml` ignores `version-update:semver-major` and groups weekly `minor`/`patch` updates into one PR per ecosystem for `composer` and `npm`.
5. **PASS.** This report records all package changes, advisories fixed, covered Dependabot PRs, and left-open major PRs (PR #36 opened to `main`).

## Conflicts and decisions

- Left pre-existing local uncommitted `laravel/boost` changes (`composer.json`, `composer.lock` on `step/P02.2-notification-engine` stashed cleanly before branching; untracked `.agents/`, `.cursor/`, `AGENTS.md`, `boost.json`, `docs/project-context.md`, `tools/.sms-capture/` left untouched) out of `step/DEPS-001-dependency-refresh` so `composer.json` stays unmodified and `RepoRootAllowlistTest` stays clean in CI.
- `symfony/error-handler` (`v8.0.15` -> `v7.4.27`) and `symfony/psr-http-message-bridge` (`v8.0.8` -> `v7.4.27`) resolved to Symfony `7.4` LTS within existing `^7.4|^8.0` / `^7.0|^8.0` constraints because the `8.0.x` branch did not receive fixes for `CVE-2026-149630`, `CVE-2026-149647`, and `CVE-2026-149648`.
- `playwright` / `playwright-core` initially updated to `1.66.1` and broke `Nightly Browser Smoke (PHP 8.4)` on PR #36 (`run 51307756371`): Playwright `1.66.x` added `process.stdin.resume()` to `runServer()`, causing `playwright run-server --mode launchServer` to exit immediately when Symfony `Process` (`pestphp/pest-plugin-browser` `v4.3.1`, the latest v4 release) closes `stdin`. Locked `playwright` / `playwright-core` at `1.65.2` (last release without `stdin.resume()`) and added `playwright` `versions: [">=1.66.0"]` to `.github/dependabot.yml` ignore rules.

## Stopped items

- None. (PR is left open for owner merge; Dependabot PRs are left open for owner closure.)

## Next step notes

- After merging this PR, close the 5 covered Dependabot PRs (#27, #28, #30, #32, #34).
- Leave the 10 semver-major Dependabot PRs (#2–#7, #25, #26, #29, #33) for planned upgrade steps or separate GitHub Actions maintenance.
- Rebase/update active feature branches (e.g. `step/P02.2-notification-engine` PR #35) against `main` once merged so `Push Checks` picks up the clean `composer.lock`.
