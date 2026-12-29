import { spawn, spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { setTimeout as sleep } from 'node:timers/promises';
import { chromium } from 'playwright';

const phpBin = process.env.PHP_BIN ?? 'C:\\php\\php-8.5.11-nts-Win32-vs17-x64\\php.exe';
const appPort = process.env.P032_APP_PORT ?? '8097';
const failPort = process.env.P032_FAIL_PORT ?? '8096';
const outDir = path.resolve('docs/agent/reports/screenshots');
const password = 'Password123!';
const chromePath = process.env.CHROME_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';

function hostUrl(host, pathname = '/', port = appPort) {
  return `http://${host}:${port}${pathname}`;
}

function phpSeed() {
  const result = spawnSync(phpBin, ['tools/p032-seed.php'], { encoding: 'utf8' });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || 'p032-seed failed');
  }
  const jsonLine = result.stdout.trim().split(/\r?\n/).reverse().find((l) => l.startsWith('{'));
  if (!jsonLine) {
    throw new Error('p032-seed produced no JSON');
  }
  return JSON.parse(jsonLine);
}

function runPhp(code) {
  const result = spawnSync(phpBin, ['-r', code], { encoding: 'utf8' });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || 'php snippet failed');
  }
  return result.stdout.trim();
}

function setLocale(email, locale) {
  runPhp(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); Modules\\Identity\\Models\\User::withoutGlobalScopes()->where('email', ${JSON.stringify(email)})->update(['locale' => ${JSON.stringify(locale)}]);`);
}

function runBulkQueue() {
  const started = Date.now();
  const res = spawnSync(phpBin, ['artisan', 'queue:work', 'database', '--queue=bulk', '--stop-when-empty', '--tries=1'], {
    encoding: 'utf8',
    env: { ...process.env, QUEUE_CONNECTION: 'database' },
  });
  const elapsedMs = Date.now() - started;
  if (res.status !== 0) {
    throw new Error(res.stderr || res.stdout || 'queue:work failed');
  }
  return elapsedMs;
}

async function assertPageOk(page, file, locale) {
  const info = await page.evaluate(() => {
    const doc = document.documentElement;
    const vw = window.innerWidth;
    const overflowingEls = [];
    for (const el of document.body.querySelectorAll('*')) {
      const style = window.getComputedStyle(el);
      if (style.display === 'none' || style.visibility === 'hidden') continue;
      if (el.closest('.overflow-x-auto')) continue;
      const r = el.getBoundingClientRect();
      if (r.width <= 0 || r.height <= 0) continue;
      if (r.right > vw + 1 || r.left < -1) {
        overflowingEls.push((el.className || el.tagName).toString().slice(0, 80));
        if (overflowingEls.length >= 5) break;
      }
    }
    const unlabeled = Array.from(document.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), textarea, select'))
      .filter((el) => {
        if (el.getAttribute('aria-label') || el.getAttribute('aria-labelledby')) return false;
        if (el.id && document.querySelector('label[for="' + CSS.escape(el.id) + '"]')) return false;
        if (el.closest('label')) return false;
        return true;
      })
      .map((el) => el.name || el.id || el.type);
    const bodyText = document.body?.innerText ?? '';
    return {
      lang: doc.lang,
      dir: doc.dir,
      overflow: doc.scrollWidth > doc.clientWidth + 1 || overflowingEls.length > 0,
      overflowingEls,
      unlabeled,
      href: location.href,
      rawKey: bodyText.includes('academic::') || bodyText.includes('organization::'),
      status: (bodyText.includes('Server Error') || bodyText.includes('429 Too Many')) ? 'error' : 'ok',
    };
  });

  console.log(JSON.stringify({ file: path.basename(file), lang: info.lang, dir: info.dir, overflow: info.overflow, unlabeled: info.unlabeled, rawKey: info.rawKey, status: info.status }));
  if (info.status === 'error') throw new Error(`Server error on ${file} (${info.href})`);
  if (info.rawKey) throw new Error(`Raw translation key on ${file}`);
  if (info.overflow) throw new Error(`Overflow on ${file}: ${info.overflowingEls.join(', ')}`);
  if (info.unlabeled.length > 0) throw new Error(`Unlabeled inputs on ${file}: ${info.unlabeled.join(', ')}`);
  if (locale === 'ur' && (info.lang !== 'ur' || info.dir !== 'rtl')) {
    throw new Error(`Urdu screen ${file} has lang=${info.lang} dir=${info.dir}`);
  }
}

async function signIn(page, host, email, recoveryCode, port = appPort) {
  await page.goto(hostUrl(host, '/login', port), { waitUntil: 'domcontentloaded' });
  await page.fill('input[name="identifier"]', email);
  await page.fill('input[name="password"]', password);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null),
    page.locator('form').first().evaluate((form) => form.submit()),
  ]);
  await sleep(400);

  if (page.url().includes('two-factor')) {
    await page.fill('input[name="recovery_code"]', recoveryCode);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null),
      page.locator('form').first().evaluate((form) => form.submit()),
    ]);
    await sleep(400);
  }
  if (page.url().includes('login') || page.url().includes('two-factor')) {
    throw new Error(`Sign-in failed for ${host}: ${page.url()}`);
  }
}

async function shootBoth(page, name, targetUrl, actorEmail) {
  for (const locale of ['en', 'ur']) {
    setLocale(actorEmail, locale);
    const url = new URL(targetUrl);
    url.searchParams.set('locale', locale);
    await page.goto(url.toString(), { waitUntil: 'networkidle' });
    await sleep(300);
    for (const width of [1280, 360]) {
      await page.setViewportSize({ width, height: 1100 });
      await sleep(180);
      const file = path.join(outDir, `P03.2-${name}-${locale}-${width}.png`);
      await assertPageOk(page, file, locale);
      await page.screenshot({ path: file, fullPage: false });
    }
  }
}

async function onboardSingleSchool(page, spec, schoolName, type, curriculum) {
  const { host, owner_email: email, recovery_code: code } = spec;
  await signIn(page, host, email, code);
  await page.goto(hostUrl(host, '/app/organization/onboarding'), { waitUntil: 'networkidle' });

  // Submit single-school setup form only if no institution exists yet.
  const instCount = Number(runPhp(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $d = Modules\\Platform\\Models\\OrganizationDomain::where('domain', ${JSON.stringify(host)})->firstOrFail(); Modules\\Core\\Tenancy\\Tenancy::actAs($d->organization_id); echo Modules\\Organization\\Models\\Institution::count();`));
  if (instCount === 0) {
    await page.fill('#school_name', schoolName);
    await page.selectOption('#type', type);
    await page.selectOption('#curriculum', curriculum);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('form[action$="/single-school"]').evaluate((f) => f.submit()),
    ]);
  }

  // Academic defaults onboarding page: apply template + create session, then tick starter classes.
  await page.goto(hostUrl(host, '/app/academic/onboarding/academic-defaults'), { waitUntil: 'networkidle' });
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.locator('form[action$="/onboarding/academic-defaults"]').evaluate((f) => f.submit()),
  ]);
  await sleep(250);
  // Save again so ticked auto-level classes + section A are created.
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.locator('form[action$="/onboarding/academic-defaults"]').evaluate((f) => f.submit()),
  ]);
}

async function main() {
  await mkdir(outDir, { recursive: true });
  const seed = phpSeed();
  const baseEnv = { ...process.env, QUEUE_CONNECTION: 'database', MAIL_MAILER: 'log', FILESYSTEM_DISK: 'private' };

  const server = spawn(phpBin, ['-S', `127.0.0.1:${appPort}`, '-t', 'public', 'tools/p032-capture-router.php'], {
    stdio: 'ignore',
    env: { ...baseEnv, P032_FAKE_FAILING_CLOSE_CHECK: '0' },
  });
  const failServer = spawn(phpBin, ['-S', `127.0.0.1:${failPort}`, '-t', 'public', 'tools/p032-capture-router.php'], {
    stdio: 'ignore',
    env: { ...baseEnv, P032_FAKE_FAILING_CLOSE_CHECK: '1' },
  });

  const browser = await chromium.launch({
    executablePath: chromePath,
    headless: true,
    args: ['--hide-scrollbars', '--host-resolver-rules=MAP *.darsora.test 127.0.0.1'],
  });

  try {
    await sleep(1600);
    const consoleErrors = [];

    // 1. Scenario A: single national school (p032-a)
    {
      const ctx = await browser.newContext({ ignoreHTTPSErrors: true });
      const page = await ctx.newPage();
      page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
      await onboardSingleSchool(page, seed.a, 'Al-Noor Public School', 'school', 'national');
      await shootBoth(page, 'onboarding-a', hostUrl(seed.a.host, '/app/academic/onboarding/academic-defaults'), seed.a.owner_email);
      await ctx.close();
    }

    // 2. Scenario C: Cambridge school (p032-c)
    {
      const ctx = await browser.newContext({ ignoreHTTPSErrors: true });
      const page = await ctx.newPage();
      page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
      await onboardSingleSchool(page, seed.c, 'Crescent Grammar Academy', 'school', 'cambridge');
      await shootBoth(page, 'onboarding-c', hostUrl(seed.c.host, '/app/academic/onboarding/academic-defaults'), seed.c.owner_email);
      await ctx.close();
    }

    // 3. Scenario B: national school with two branches (p032-b)
    const ctxB = await browser.newContext({ ignoreHTTPSErrors: true });
    const pageB = await ctxB.newPage();
    pageB.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
    await signIn(pageB, seed.b.host, seed.b.owner_email, seed.b.recovery_code);

    // Ensure 1 institution & 2 branches exist (via single-school UI + Branch create action if second missing).
    const bInfo = JSON.parse(runPhp(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $d = Modules\\Platform\\Models\\OrganizationDomain::where('domain', ${JSON.stringify(seed.b.host)})->firstOrFail(); Modules\\Core\\Tenancy\\Tenancy::actAs($d->organization_id); $inst = Modules\\Organization\\Models\\Institution::first(); echo json_encode(['inst' => $inst?->uuid, 'branches' => Modules\\Organization\\Models\\Branch::count()]);`));
    if (!bInfo.inst) {
      await pageB.goto(hostUrl(seed.b.host, '/app/organization/onboarding'), { waitUntil: 'networkidle' });
      await pageB.fill('#school_name', 'Horizon School Network');
      await pageB.selectOption('#type', 'school');
      await pageB.selectOption('#curriculum', 'national');
      await Promise.all([
        pageB.waitForNavigation({ waitUntil: 'networkidle' }),
        pageB.locator('form[action$="/single-school"]').evaluate((f) => f.submit()),
      ]);
    }
    runPhp(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $d = Modules\\Platform\\Models\\OrganizationDomain::where('domain', ${JSON.stringify(seed.b.host)})->firstOrFail(); $org = Modules\\Organization\\Models\\Organization::findOrFail($d->organization_id); Modules\\Core\\Tenancy\\Tenancy::actAs($org); $owner = Modules\\Identity\\Models\\User::where('email', ${JSON.stringify(seed.b.owner_email)})->firstOrFail(); Modules\\Core\\Tenancy\\Tenancy::current()->userId = $owner->id; $inst = Modules\\Organization\\Models\\Institution::firstOrFail(); if (Modules\\Organization\\Models\\Branch::count() < 2) { app(Modules\\Organization\\Actions\\CreateBranch::class)->execute($inst, 'HZ-B2', 'Canal Campus', 'کینال کیمپس', null, 'Lahore', null, []); }`);

    await pageB.goto(hostUrl(seed.b.host, '/app/academic/onboarding/academic-defaults'), { waitUntil: 'networkidle' });
    await Promise.all([
      pageB.waitForNavigation({ waitUntil: 'networkidle' }),
      pageB.locator('form[action$="/onboarding/academic-defaults"]').evaluate((f) => f.submit()),
    ]);
    await shootBoth(pageB, 'onboarding-b', hostUrl(seed.b.host, '/app/academic/onboarding/academic-defaults'), seed.b.owner_email);

    // Fetch IDs & add starter classes/sections/teaching group in both branches using real Actions, then activate session & run wizard via UI.
    const meta = JSON.parse(runPhp(`
      require 'vendor/autoload.php';
      $app = require 'bootstrap/app.php';
      $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
      $d = Modules\\Platform\\Models\\OrganizationDomain::where('domain', ${JSON.stringify(seed.b.host)})->firstOrFail();
      $org = Modules\\Organization\\Models\\Organization::findOrFail($d->organization_id);
      Modules\\Core\\Tenancy\\Tenancy::actAs($org);
      $owner = Modules\\Identity\\Models\\User::where('email', ${JSON.stringify(seed.b.owner_email)})->firstOrFail();
      $inst = Modules\\Organization\\Models\\Institution::firstOrFail();
      $branches = Modules\\Organization\\Models\\Branch::orderBy('id')->get();
      $b1 = $branches[0]; $b2 = $branches[1];
      $sess = Modules\\Academic\\Models\\AcademicSession::where('institution_id', $inst->id)->where('status', 'planning')->first()
        ?? Modules\\Academic\\Models\\AcademicSession::where('institution_id', $inst->id)->orderBy('id')->firstOrFail();
      $c5 = Modules\\Academic\\Models\\EducationLevel::where('institution_id', $inst->id)->where('code', 'C5')->firstOrFail();
      $c9 = Modules\\Academic\\Models\\EducationLevel::where('institution_id', $inst->id)->where('code', 'C9')->firstOrFail();
      $gen = Modules\\Academic\\Models\\StudyGroup::where('institution_id', $inst->id)->where('code', 'GEN')->firstOrFail();
      $msci = Modules\\Academic\\Models\\StudyGroup::where('institution_id', $inst->id)->where('code', 'MSCI')->firstOrFail();
      $eng = Modules\\Academic\\Models\\Subject::where('institution_id', $inst->id)->where('code', 'ENG')->firstOrFail();
      $createClass = app(Modules\\Academic\\Actions\\CreateAcademicClass::class);
      $createSec = app(Modules\\Academic\\Actions\\CreateSection::class);
      $createTg = app(Modules\\Academic\\Actions\\CreateTeachingGroup::class);
      Modules\\Core\\Tenancy\\Tenancy::actAs($org, $b1);
      $c5b1 = Modules\\Academic\\Models\\AcademicClass::where('branch_id', $b1->id)->where('academic_session_id', $sess->id)->where('education_level_id', $c5->id)->first();
      if (!$c5b1) { $c5b1 = $createClass->execute($b1, $sess, $c5, $gen, [], $owner->id); $createSec->execute($c5b1, ['name' => 'A', 'capacity' => 40], $owner->id); $createTg->execute($c5b1, $eng, ['name' => 'ENG Set 1', 'capacity' => 30], $owner->id); }
      $c9b1 = Modules\\Academic\\Models\\AcademicClass::where('branch_id', $b1->id)->where('academic_session_id', $sess->id)->where('education_level_id', $c9->id)->first();
      if (!$c9b1) { $c9b1 = $createClass->execute($b1, $sess, $c9, $msci, [], $owner->id); $createSec->execute($c9b1, ['name' => 'A', 'capacity' => 35], $owner->id); }
      $tg = Modules\\Academic\\Models\\TeachingGroup::where('academic_class_id', $c5b1->id)->firstOrFail();
      Modules\\Core\\Tenancy\\Tenancy::actAs($org, $b2);
      $c5b2 = Modules\\Academic\\Models\\AcademicClass::where('branch_id', $b2->id)->where('academic_session_id', $sess->id)->where('education_level_id', $c5->id)->first();
      if (!$c5b2) { $c5b2 = $createClass->execute($b2, $sess, $c5, $gen, [], $owner->id); $createSec->execute($c5b2, ['name' => 'A', 'capacity' => 38], $owner->id); }
      Modules\\Core\\Tenancy\\Tenancy::actAs($org, $b1);
      if ($sess->status === Modules\\Academic\\Enums\\SessionStatus::Planning) {
        app(Modules\\Academic\\Actions\\ActivateSession::class)->execute($sess, $owner->id, true, 'Activating first session for P03.2 walkthrough');
      }
      $next = Modules\\Academic\\Models\\AcademicSession::where('institution_id', $inst->id)->where('name', '2027-2028')->first();
      if (!$next) {
        $next = app(Modules\\Academic\\Actions\\CreateSession::class)->execute($inst, ['track' => $sess->track, 'name' => '2027-2028', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31'], $owner->id);
      }
      echo json_encode(['inst' => $inst->uuid, 'src' => $sess->uuid, 'tgt' => $next->uuid, 'tgt_name' => $next->name, 'b1' => $b1->uuid, 'b2' => $b2->uuid, 'class_uuid' => $c9b1->uuid, 'class_tg_uuid' => $c5b1->uuid, 'tg_uuid' => $tg->uuid]);
    `));

    // Capture SCR-ACD-003 wizard steps 1, 2, 3 and run twice via bulk database queue!
    setLocale(seed.b.owner_email, 'en');
    await shootBoth(pageB, 'wizard-step1', hostUrl(seed.b.host, `/app/academic/sessions/wizard?step=1&institution=${meta.inst}&source=${meta.src}&target=${meta.tgt}`), seed.b.owner_email);
    await shootBoth(pageB, 'wizard-step2', hostUrl(seed.b.host, `/app/academic/sessions/wizard?step=2&institution=${meta.inst}&source=${meta.src}&target=${meta.tgt}`), seed.b.owner_email);
    const step3Url = hostUrl(seed.b.host, `/app/academic/sessions/wizard?step=3&institution=${meta.inst}&source=${meta.src}&target=${meta.tgt}&branches[]=${meta.b1}&branches[]=${meta.b2}&copy_steps[]=classes_and_sections&copy_steps[]=class_subjects`);
    await shootBoth(pageB, 'wizard-step3', step3Url, seed.b.owner_email);

    // Run 1 through UI + real database queue worker
    setLocale(seed.b.owner_email, 'en');
    await pageB.goto(step3Url, { waitUntil: 'networkidle' });
    await pageB.fill('#wizard_confirm_name', meta.tgt_name);
    await pageB.fill('#wizard_reason', 'Copying session structure to next academic year');
    await Promise.all([
      pageB.waitForNavigation({ waitUntil: 'networkidle' }),
      pageB.locator('form[action$="/wizard/run"]').evaluate((f) => f.submit()),
    ]);
    const run1Ms = runBulkQueue();
    const run1Summary = runPhp(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $d = Modules\\Platform\\Models\\OrganizationDomain::where('domain', ${JSON.stringify(seed.b.host)})->firstOrFail(); Modules\\Core\\Tenancy\\Tenancy::actAs($d->organization_id); $op = Modules\\Core\\Models\\BulkOperation::where('operation_type', 'academic.copy_session_structure')->orderByDesc('id')->firstOrFail(); echo json_encode(['status' => $op->status->value, 'total' => $op->total_items, 'processed' => $op->processed_items, 'failed' => $op->failed_items, 'summary' => $op->summary]);`);

    // Run 2 (idempotent rerun)
    await pageB.goto(step3Url, { waitUntil: 'networkidle' });
    await pageB.fill('#wizard_confirm_name', meta.tgt_name);
    await pageB.fill('#wizard_reason', 'Idempotent second run of session copy wizard');
    await Promise.all([
      pageB.waitForNavigation({ waitUntil: 'networkidle' }),
      pageB.locator('form[action$="/wizard/run"]').evaluate((f) => f.submit()),
    ]);
    const run2Ms = runBulkQueue();
    const run2Summary = runPhp(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $d = Modules\\Platform\\Models\\OrganizationDomain::where('domain', ${JSON.stringify(seed.b.host)})->firstOrFail(); Modules\\Core\\Tenancy\\Tenancy::actAs($d->organization_id); $op = Modules\\Core\\Models\\BulkOperation::where('operation_type', 'academic.copy_session_structure')->orderByDesc('id')->firstOrFail(); echo json_encode(['status' => $op->status->value, 'total' => $op->total_items, 'processed' => $op->processed_items, 'failed' => $op->failed_items, 'summary' => $op->summary]);`);
    console.log(JSON.stringify({ wizard_run1_ms: run1Ms, wizard_run1: JSON.parse(run1Summary), wizard_run2_ms: run2Ms, wizard_run2: JSON.parse(run2Summary) }));

    // Capture SCR-ACD-009, 010 (3 tabs), 011, 012, 015, 016
    await shootBoth(pageB, 'classes', hostUrl(seed.b.host, `/app/academic/classes?session=${meta.src}`), seed.b.owner_email);
    await shootBoth(pageB, 'class-show-sections', hostUrl(seed.b.host, `/app/academic/classes/${meta.class_tg_uuid}?tab=sections`), seed.b.owner_email);
    await shootBoth(pageB, 'class-show-subjects', hostUrl(seed.b.host, `/app/academic/classes/${meta.class_uuid}?tab=subjects`), seed.b.owner_email);
    await shootBoth(pageB, 'class-show-teaching-groups', hostUrl(seed.b.host, `/app/academic/classes/${meta.class_tg_uuid}?tab=teaching_groups`), seed.b.owner_email);
    await shootBoth(pageB, 'sections', hostUrl(seed.b.host, `/app/academic/sections?session=${meta.src}`), seed.b.owner_email);
    await shootBoth(pageB, 'class-subjects', hostUrl(seed.b.host, `/app/academic/classes/${meta.class_uuid}/subjects`), seed.b.owner_email);
    await shootBoth(pageB, 'teaching-groups', hostUrl(seed.b.host, `/app/academic/teaching-groups?session=${meta.src}`), seed.b.owner_email);
    await shootBoth(pageB, 'teaching-group-show', hostUrl(seed.b.host, `/app/academic/teaching-groups/${meta.tg_uuid}`), seed.b.owner_email);

    // Move session to closing, capture SCR-ACD-005 green and failing check, then close and capture closed banner!
    runPhp(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $d = Modules\\Platform\\Models\\OrganizationDomain::where('domain', ${JSON.stringify(seed.b.host)})->firstOrFail(); $org = Modules\\Organization\\Models\\Organization::findOrFail($d->organization_id); Modules\\Core\\Tenancy\\Tenancy::actAs($org); $owner = Modules\\Identity\\Models\\User::where('email', ${JSON.stringify(seed.b.owner_email)})->firstOrFail(); $s = Modules\\Academic\\Models\\AcademicSession::where('uuid', ${JSON.stringify(meta.src)})->firstOrFail(); if ($s->status === Modules\\Academic\\Enums\\SessionStatus::Active) { app(Modules\\Academic\\Actions\\StartClosingSession::class)->execute($s, $owner->id, 'Moving session to closing for checklist screenshots'); }`);
    await shootBoth(pageB, 'close-green', hostUrl(seed.b.host, `/app/academic/sessions/${meta.src}/close`), seed.b.owner_email);

    // Failing check screenshot via isolated local failServer
    const ctxF = await browser.newContext({ ignoreHTTPSErrors: true });
    const pageF = await ctxF.newPage();
    phpSeed();
    await signIn(pageF, seed.b.host, seed.b.owner_email, seed.b.recovery_code, failPort);
    await shootBoth(pageF, 'close-failing', hostUrl(seed.b.host, `/app/academic/sessions/${meta.src}/close`, failPort), seed.b.owner_email);
    await ctxF.close();

    // Close session and capture SCR-ACD-009 with closed-session banner!
    runPhp(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $d = Modules\\Platform\\Models\\OrganizationDomain::where('domain', ${JSON.stringify(seed.b.host)})->firstOrFail(); $org = Modules\\Organization\\Models\\Organization::findOrFail($d->organization_id); Modules\\Core\\Tenancy\\Tenancy::actAs($org); $owner = Modules\\Identity\\Models\\User::where('email', ${JSON.stringify(seed.b.owner_email)})->firstOrFail(); $s = Modules\\Academic\\Models\\AcademicSession::where('uuid', ${JSON.stringify(meta.src)})->firstOrFail(); if ($s->status === Modules\\Academic\\Enums\\SessionStatus::Closing) { app(Modules\\Academic\\Actions\\CloseSession::class)->execute($s, $owner->id, 'Closing session after P03.2 walkthrough verification'); }`);
    await shootBoth(pageB, 'classes-closed-banner', hostUrl(seed.b.host, `/app/academic/classes?session=${meta.src}`), seed.b.owner_email);
    await ctxB.close();

    if (consoleErrors.length > 0) {
      throw new Error(`Console errors detected: ${consoleErrors.join(' | ')}`);
    }
    console.log('ALL_P032_CAPTURES_DONE');
  } finally {
    await browser.close();
    server.kill();
    failServer.kill();
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
