import { spawn, spawnSync } from 'node:child_process';
import { mkdir, writeFile, rm } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import process from 'node:process';
import { setTimeout as sleep } from 'node:timers/promises';
import { chromium } from 'playwright';

const phpBin = process.env.PHP_BIN ?? 'C:\\php\\php-8.5.11-nts-Win32-vs17-x64\\php.exe';
const appPort = process.env.P023_APP_PORT ?? '8098';
const outDir = path.resolve('docs/agent/reports/screenshots');
const password = 'Password123!';
const chromePath = process.env.CHROME_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';

function hostUrl(host, pathname = '/') {
  return `http://${host}:${appPort}${pathname}`;
}

function phpSeed() {
  const result = spawnSync(phpBin, ['tools/p023-seed.php'], { encoding: 'utf8' });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || 'p023-seed failed');
  }
  const jsonLine = result.stdout.trim().split(/\r?\n/).reverse().find((l) => l.startsWith('{'));
  if (!jsonLine) {
    throw new Error('p023-seed produced no JSON');
  }
  return JSON.parse(jsonLine);
}

function setLocale(email, locale) {
  const result = spawnSync(phpBin, ['tools/p015-ms04.php', 'locale', email, locale], { encoding: 'utf8' });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || 'locale switch failed');
  }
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
    const unlabeled = Array.from(document.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]), textarea, select'))
      .filter((el) => {
        if (el.getAttribute('aria-label') || el.getAttribute('aria-labelledby')) return false;
        if (el.id && document.querySelector('label[for="' + CSS.escape(el.id) + '"]')) return false;
        if (el.closest('label')) return false;
        return true;
      })
      .map((el) => el.name || el.id || el.type);
    return {
      lang: doc.lang,
      dir: doc.dir,
      overflow: doc.scrollWidth > doc.clientWidth + 1 || overflowingEls.length > 0,
      overflowingEls,
      unlabeled,
      href: location.href,
      status: (document.body?.innerText?.includes('Server Error') || document.body?.innerText?.includes('429')) ? 'error' : 'ok',
      text: (document.body?.innerText ?? '').slice(0, 500),
    };
  });

  console.log(JSON.stringify({ file, href: info.href, lang: info.lang, dir: info.dir, overflow: info.overflow, unlabeled: info.unlabeled, status: info.status }));

  if (info.status === 'error') {
    throw new Error(`Server error on ${file}: ${info.text}`);
  }
  if (info.overflow) {
    throw new Error(`Overflow on ${file}: ${(info.overflowingEls || []).join(', ')}`);
  }
  if ((info.unlabeled || []).length > 0) {
    throw new Error(`Unlabeled inputs on ${file}: ${info.unlabeled.join(', ')}`);
  }
  if (locale === 'ur' && info.lang !== 'ur') {
    throw new Error(`Urdu screen ${file} has lang=${info.lang}`);
  }
  if (locale === 'ur' && info.dir !== 'rtl') {
    throw new Error(`Urdu screen ${file} has dir=${info.dir}`);
  }
}

async function signIn(page, host, email, recoveryCode) {
  await page.goto(hostUrl(host, '/login'), { waitUntil: 'domcontentloaded' });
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

  if (page.url().includes('two-factor') || page.url().includes('login')) {
    const body = await page.locator('body').innerText();
    throw new Error(`Sign-in stayed on ${page.url()}: ${body.slice(0, 400)}`);
  }
}

async function shootBoth(page, name, targetUrl, actorEmail) {
  for (const locale of ['en', 'ur']) {
    setLocale(actorEmail, locale);
    const url = new URL(targetUrl);
    url.searchParams.set('locale', locale);
    await page.goto(url.toString(), { waitUntil: 'networkidle' });
    await sleep(600);
    for (const width of [1280, 360]) {
      await page.setViewportSize({ width, height: 1200 });
      await sleep(200);
      const file = path.join(outDir, `P02.3-${name}-${locale}-${width}.png`);
      await assertPageOk(page, file, locale);
      await page.screenshot({ path: file, fullPage: false });
    }
  }
}

async function main() {
  await mkdir(outDir, { recursive: true });
  const seed = phpSeed();
  const stamp = Date.now();
  const csvPathEn = path.join(os.tmpdir(), `p023-demo-users-en-${stamp}.csv`);
  const csvPathUr = path.join(os.tmpdir(), `p023-demo-users-ur-${stamp}.csv`);
  await writeFile(
    csvPathEn,
    [
      'Full name,Urdu name,Mobile,Email,Username,Initial role slug,Branch code',
      `Amina Tariq,آمنہ طارق,0309111${String(stamp).slice(-4)},amina.${stamp}@ms04demo.test,amina_${stamp},subject_teacher,${seed.branch_code}`,
      `Bilal Ahmed,بلال احمد,0309222${String(stamp).slice(-4)},bilal.${stamp}@ms04demo.test,bilal_${stamp},class_teacher,${seed.branch_code}`,
      `Bad Role User,,0309333${String(stamp).slice(-4)},bad.${stamp}@ms04demo.test,bad_${stamp},invalid_role,${seed.branch_code}`,
      '',
    ].join('\n'),
    'utf8',
  );
  await writeFile(
    csvPathUr,
    [
      'پورا نام,اردو نام,موبائل نمبر,ای میل,صارف نام,ابتدائی کردار کوڈ,شاخ کوڈ',
      `Sana Malik,ثنا ملک,0309444${String(stamp).slice(-4)},sana.${stamp}@ms04demo.test,sana_${stamp},subject_teacher,${seed.branch_code}`,
      `Hamza Ali,حمزہ علی,0309555${String(stamp).slice(-4)},hamza.${stamp}@ms04demo.test,hamza_${stamp},class_teacher,${seed.branch_code}`,
      `Bad Role Urdu,غلط کردار صارف,0309666${String(stamp).slice(-4)},badur.${stamp}@ms04demo.test,badur_${stamp},invalid_role,${seed.branch_code}`,
      '',
    ].join('\n'),
    'utf8',
  );

  const server = spawn(phpBin, ['artisan', 'serve', '--host=127.0.0.1', `--port=${appPort}`], {
    stdio: 'ignore',
    env: {
      ...process.env,
      QUEUE_CONNECTION: 'sync',
      MAIL_MAILER: 'log',
      FILESYSTEM_DISK: 'private',
    },
  });

  try {
    await sleep(1800);
    const browser = await chromium.launch({
      executablePath: chromePath,
      headless: true,
      args: [
        '--hide-scrollbars',
        '--host-resolver-rules=MAP *.darsora.test 127.0.0.1, MAP platform.darsora.test 127.0.0.1',
      ],
    });
    const context = await browser.newContext({ ignoreHTTPSErrors: true });
    const page = await context.newPage();
    page.on('pageerror', (error) => {
      throw new Error(`Console pageerror: ${error.message}`);
    });
    page.on('console', (msg) => {
      if (msg.type() === 'error') {
        throw new Error(`Console error: ${msg.text()}`);
      }
    });

    await signIn(page, seed.host, seed.owner_email, 'MS04OWNER1');

    // Step 1-2: SCR-IMX-002 upload screen
    await shootBoth(page, 'scr-imx-002-upload', hostUrl(seed.host, '/app/import-export/import-jobs/create?type=users'), seed.owner_email);

    // Upload English CSV through wizard
    setLocale(seed.owner_email, 'en');
    await page.goto(hostUrl(seed.host, '/app/import-export/import-jobs/create?type=users&locale=en'), { waitUntil: 'networkidle' });
    await page.setInputFiles('input[name="file"]', csvPathEn);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('form button[type="submit"]').first().click(),
    ]);
    const mapUrl = page.url();
    console.log('MAP_URL:', mapUrl);

    // Step 3: Mapping screenshots
    await shootBoth(page, 'scr-imx-002-map', mapUrl, seed.owner_email);

    // Submit English validation (with sync queue)
    setLocale(seed.owner_email, 'en');
    await page.goto(mapUrl + '?locale=en', { waitUntil: 'networkidle' });
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('form[action$="/validate"] button[type="submit"]').click(),
    ]);
    const previewUrlEn = page.url();
    console.log('PREVIEW_URL_EN:', previewUrlEn);

    // Step 4: English Preview screenshots
    for (const width of [1280, 360]) {
      await page.setViewportSize({ width, height: 1200 });
      await sleep(200);
      const file = path.join(outDir, `P02.3-scr-imx-002-preview-en-${width}.png`);
      await assertPageOk(page, file, 'en');
      await page.screenshot({ path: file, fullPage: false });
    }

    // Step 5: Commit English valid rows (with sync queue)
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('form[action$="/commit"] button[type="submit"]').click(),
    ]);
    const showUrlEn = page.url();
    console.log('SHOW_URL_EN:', showUrlEn);

    // SCR-IMX-003 English job status screenshots
    for (const width of [1280, 360]) {
      await page.setViewportSize({ width, height: 1200 });
      await sleep(200);
      const file = path.join(outDir, `P02.3-scr-imx-003-show-en-${width}.png`);
      await assertPageOk(page, file, 'en');
      await page.screenshot({ path: file, fullPage: false });
    }

    // Upload & validate a separate Urdu CSV so validation messages are generated in Urdu
    setLocale(seed.owner_email, 'ur');
    await page.goto(hostUrl(seed.host, '/app/import-export/import-jobs/create?type=users&locale=ur'), { waitUntil: 'networkidle' });
    await page.setInputFiles('input[name="file"]', csvPathUr);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('form button[type="submit"]').first().click(),
    ]);
    const mapUrlUr = page.url();
    console.log('MAP_URL_UR:', mapUrlUr);

    await page.goto(mapUrlUr + '?locale=ur', { waitUntil: 'networkidle' });
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('form[action$="/validate"] button[type="submit"]').click(),
    ]);
    const previewUrlUr = page.url();
    console.log('PREVIEW_URL_UR:', previewUrlUr);

    // Step 4: Urdu Preview screenshots
    for (const width of [1280, 360]) {
      await page.setViewportSize({ width, height: 1200 });
      await sleep(200);
      const file = path.join(outDir, `P02.3-scr-imx-002-preview-ur-${width}.png`);
      await assertPageOk(page, file, 'ur');
      await page.screenshot({ path: file, fullPage: false });
    }

    // Step 5: Commit Urdu valid rows (with sync queue)
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('form[action$="/commit"] button[type="submit"]').click(),
    ]);
    const showUrlUr = page.url();
    console.log('SHOW_URL_UR:', showUrlUr);

    // SCR-IMX-003 Urdu job status screenshots
    for (const width of [1280, 360]) {
      await page.setViewportSize({ width, height: 1200 });
      await sleep(200);
      const file = path.join(outDir, `P02.3-scr-imx-003-show-ur-${width}.png`);
      await assertPageOk(page, file, 'ur');
      await page.screenshot({ path: file, fullPage: false });
    }

    // SCR-AUD-005 export audit log screen + submit export
    await shootBoth(page, 'scr-aud-005-export', hostUrl(seed.host, '/app/audit/logs/export'), seed.owner_email);
    setLocale(seed.owner_email, 'en');
    await page.goto(hostUrl(seed.host, '/app/audit/logs/export?locale=en'), { waitUntil: 'networkidle' });
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('form button[type="submit"]').click(),
    ]);
    console.log('EXPORTS_URL:', page.url());

    // SCR-IMX-005 exports list screenshots
    await shootBoth(page, 'scr-imx-005-exports', hostUrl(seed.host, '/app/import-export/export-jobs'), seed.owner_email);

    await browser.close();
  } finally {
    server.kill();
    await rm(csvPathEn, { force: true });
    await rm(csvPathUr, { force: true });
  }
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
