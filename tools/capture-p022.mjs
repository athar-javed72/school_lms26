import { spawn, spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { setTimeout as sleep } from 'node:timers/promises';
import { chromium } from 'playwright';

const phpBin = process.env.PHP_BIN ?? 'C:\\php\\php-8.5.11-nts-Win32-vs17-x64\\php.exe';
const appPort = process.env.P022_APP_PORT ?? '8099';
const smsPort = process.env.P022_SMS_PORT ?? '8025';
const outDir = path.resolve('docs/agent/reports/screenshots');
const password = 'Password123!';
const chromePath = process.env.CHROME_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';

function hostUrl(host, pathname = '/') {
  return `http://${host}:${appPort}${pathname}`;
}

function phpMs04(args) {
  const result = spawnSync(phpBin, ['tools/p015-ms04.php', ...args], { encoding: 'utf8' });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || 'php ms04 helper failed');
  }
  return result.stdout.trim();
}

function phpSeed() {
  const result = spawnSync(phpBin, ['tools/p022-seed.php'], {
    encoding: 'utf8',
    env: { ...process.env, P022_SMS_PORT: smsPort },
  });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || 'p022-seed failed');
  }
  const lines = result.stdout.trim().split(/\r?\n/);
  const jsonLine = lines.reverse().find((line) => line.startsWith('{'));
  if (!jsonLine) {
    throw new Error('p022-seed produced no JSON');
  }
  return JSON.parse(jsonLine);
}

async function assertPageOk(page, file, locale) {
  const info = await page.evaluate(() => {
    const doc = document.documentElement;
    const vw = window.innerWidth;
    const overflowingEls = [];
    for (const el of document.body.querySelectorAll('*')) {
      const style = window.getComputedStyle(el);
      if (style.display === 'none' || style.visibility === 'hidden') continue;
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
    throw new Error(`Sign-in for ${email} stayed on ${page.url()}: ${body.slice(0, 400)}`);
  }
}

async function shootBoth(page, name, targetUrl, actorEmail, afterGoto = null, beforeLocale = null) {
  for (const locale of ['en', 'ur']) {
    if (beforeLocale) {
      beforeLocale(locale);
    }
    phpMs04(['locale', actorEmail, locale]);
    const url = new URL(targetUrl);
    url.searchParams.set('locale', locale);
    await page.goto(url.toString(), { waitUntil: 'networkidle' });
    await sleep(800);
    if (afterGoto) {
      await afterGoto(page, locale);
      await sleep(300);
    }
    for (const width of [1280, 360]) {
      await page.setViewportSize({ width, height: 1400 });
      await sleep(250);
      const file = path.join(outDir, `P02.2-${name}-${locale}-${width}.png`);
      await assertPageOk(page, file, locale);
      await page.screenshot({ path: file, fullPage: false });
    }
  }
}

async function main() {
  await mkdir(outDir, { recursive: true });

  const seed = phpSeed();
  const adminEmail = seed.admin_email;

  const smsCapture = spawn(phpBin, ['-S', `127.0.0.1:${smsPort}`, 'tools/sms-capture-server.php'], {
    stdio: 'ignore',
  });
  const server = spawn(phpBin, ['artisan', 'serve', '--host=127.0.0.1', `--port=${appPort}`], {
    stdio: 'ignore',
    env: {
      ...process.env,
      SECURITY_OUTBOUND_ALLOW_INSECURE: 'true',
      SECURITY_OUTBOUND_ALLOWED_PORTS: `443,${smsPort}`,
    },
  });

  try {
    await sleep(1800);
    await fetch(`http://127.0.0.1:${smsPort}/`, { method: 'DELETE' });

    // 1. Trigger Urdu OTP through the engine to local capture endpoint.
    const otpCode = `
      require 'vendor/autoload.php';
      $app = require 'bootstrap/app.php';
      $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
      $user = Modules\\Identity\\Models\\User::query()->withoutGlobalScopes()->where('email', ${JSON.stringify(adminEmail)})->firstOrFail();
      $user->forceFill(['locale' => 'ur'])->save();
      $org = Modules\\Organization\\Models\\Organization::query()->findOrFail($user->organization_id);
      Modules\\Core\\Tenancy\\Tenancy::actAs($org);
      app(Modules\\Identity\\Services\\OtpService::class)->issue((string) $user->mobile_e164, Modules\\Identity\\Enums\\OtpPurpose::VerifyMobile, $user->fresh(), Modules\\Identity\\Enums\\OtpChannel::Sms);
      $dispatch = Modules\\Notification\\Models\\NotificationDispatch::query()->where('event_key', 'identity.otp_code')->latest('id')->firstOrFail();
      echo json_encode(['segments' => $dispatch->segments, 'locale' => $dispatch->locale, 'status' => $dispatch->status->value, 'rendered_body' => $dispatch->rendered_body], JSON_UNESCAPED_UNICODE);
    `;
    const otpResult = spawnSync(phpBin, ['-r', otpCode], {
      encoding: 'utf8',
      env: {
        ...process.env,
        QUEUE_CONNECTION: 'sync',
        SECURITY_OUTBOUND_ALLOW_INSECURE: 'true',
        SECURITY_OUTBOUND_ALLOWED_PORTS: `443,${smsPort}`,
      },
    });
    if (otpResult.status !== 0) {
      throw new Error(otpResult.stderr || otpResult.stdout || 'Urdu OTP capture failed');
    }
    console.log('OTP_ENGINE_RESULT:', otpResult.stdout.trim());

    // 2. Launch browser, sign in, capture SCR-NTF-001, SCR-NTF-002, SCR-NTF-004, and SCR-NTF-007 (plus send test SMS).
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

    await signIn(page, seed.host, adminEmail, 'MS04ADMIN1');

    await shootBoth(
      page,
      'scr-ntf-001-centre',
      hostUrl(seed.host, '/app/notification/notifications'),
      adminEmail,
      null,
      (locale) => {
        const seedDigest = `
          require 'vendor/autoload.php';
          $app = require 'bootstrap/app.php';
          $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
          $user = Modules\\Identity\\Models\\User::query()->withoutGlobalScopes()->where('email', ${JSON.stringify(adminEmail)})->firstOrFail();
          $user->forceFill(['locale' => ${JSON.stringify(locale)}])->save();
          $org = Modules\\Organization\\Models\\Organization::query()->findOrFail($user->organization_id);
          Modules\\Core\\Tenancy\\Tenancy::actAs($org);
          Illuminate\\Notifications\\DatabaseNotification::query()
            ->where('organization_id', $org->id)
            ->where('notifiable_id', $user->id)
            ->delete();
          app(Modules\\Notification\\Services\\NotificationDispatcher::class)->dispatchEventKey(
            'approval.daily_digest',
            ['count' => 4, 'url' => '/app/approval/inbox'],
            null,
            [
              'organization_id' => (int) $org->id,
              'user_id' => (int) $user->id,
              'recipients' => [Modules\\Notification\\Data\\ResolvedRecipient::fromUser($user)],
              'channels' => ['in_app'],
              'dedupe_salt' => (string) Illuminate\\Support\\Str::ulid(),
            ],
          );
        `;
        const res = spawnSync(phpBin, ['-r', seedDigest], {
          encoding: 'utf8',
          env: { ...process.env, QUEUE_CONNECTION: 'sync' },
        });
        if (res.status !== 0) {
          throw new Error(res.stderr || res.stdout || 'seedDigest failed');
        }
      },
    );
    await shootBoth(page, 'scr-ntf-002-preferences', hostUrl(seed.host, '/app/notification/preferences'), adminEmail);
    await shootBoth(page, 'scr-ntf-004-template-editor', hostUrl(seed.host, '/app/notification/templates/identity.otp_code/sms/edit'), adminEmail);

    // SCR-NTF-007: open Test modal on providers index and capture screenshots; also submit test send once.
    await shootBoth(
      page,
      'scr-ntf-007-test-send',
      hostUrl(seed.host, '/app/notification/providers'),
      adminEmail,
      async (p) => {
        await p.locator('button', { hasText: /Test|آزمائیں/ }).first().click();
      },
    );

    // Actually click "Send test" in the modal so SCR-NTF-007 hits the capture endpoint too.
    await page.locator('form[action$="/test"] button[type="submit"]').first().click();
    await page.waitForLoadState('networkidle');
    await sleep(500);

    const capturedRes = await fetch(`http://127.0.0.1:${smsPort}/?format=json`);
    const capturedJson = await capturedRes.json();
    console.log('CAPTURED_SMS:', JSON.stringify(capturedJson, null, 2));

    await browser.close();
  } finally {
    server.kill();
    smsCapture.kill();
  }
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
