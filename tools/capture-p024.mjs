import { spawn, spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { setTimeout as sleep } from 'node:timers/promises';
import { chromium } from 'playwright';

const phpBin = process.env.PHP_BIN ?? 'C:\\php\\php-8.5.11-nts-Win32-vs17-x64\\php.exe';
const appPort = process.env.P024_APP_PORT ?? '8097';
const outDir = path.resolve('docs/agent/reports/screenshots');
const password = 'Password123!';
const chromePath = process.env.CHROME_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';

function hostUrl(host, pathname = '/') {
  return `http://${host}:${appPort}${pathname}`;
}

function phpSeed() {
  const result = spawnSync(phpBin, ['tools/p024-seed.php'], { encoding: 'utf8' });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || 'p024-seed failed');
  }
  const jsonLine = result.stdout.trim().split(/\r?\n/).reverse().find((l) => l.startsWith('{'));
  if (!jsonLine) {
    throw new Error('p024-seed produced no JSON');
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
    };
  });

  console.log(JSON.stringify({ file, href: info.href, lang: info.lang, dir: info.dir, overflow: info.overflow, unlabeled: info.unlabeled, status: info.status }));

  if (info.status === 'error') {
    throw new Error(`Server error on ${file}`);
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

async function shootBoth(page, prefix, name, targetUrl, actorEmail) {
  for (const locale of ['en', 'ur']) {
    setLocale(actorEmail, locale);
    const url = new URL(targetUrl);
    url.searchParams.set('locale', locale);
    await page.goto(url.toString(), { waitUntil: 'networkidle' });
    await sleep(500);
    for (const width of [1280, 360]) {
      await page.setViewportSize({ width, height: 1100 });
      await sleep(200);
      const file = path.join(outDir, `${prefix}-${name}-${locale}-${width}.png`);
      await assertPageOk(page, file, locale);
      await page.screenshot({ path: file, fullPage: false });
    }
  }
}

async function main() {
  await mkdir(outDir, { recursive: true });
  const seed = phpSeed();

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

    // P02.4 screens
    await shootBoth(page, 'P02.4', 'scr-doc-001-templates', hostUrl(seed.host, '/app/document/templates'), seed.owner_email);
    await shootBoth(page, 'P02.4', 'scr-doc-002-edit', hostUrl(seed.host, `/app/document/templates/${seed.template_uuid}/edit`), seed.owner_email);
    await shootBoth(page, 'P02.4', 'scr-doc-004-issued', hostUrl(seed.host, '/app/document/issued'), seed.owner_email);
    await shootBoth(page, 'P02.4', 'scr-doc-005-manage', hostUrl(seed.host, `/app/document/issued/${seed.issued_uuid}/manage`), seed.owner_email);

    // P02.3 carry-over fix re-capture
    await shootBoth(page, 'P02.3', 'scr-imx-003-show', hostUrl(seed.host, `/app/import-export/import-jobs/${seed.import_job_uuid}`), seed.owner_email);

    await browser.close();
  } finally {
    server.kill();
  }
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
