import { spawn, spawnSync } from 'node:child_process';
import { mkdir, writeFile, rm } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { setTimeout as sleep } from 'node:timers/promises';
import { createRequire } from 'node:module';
import os from 'node:os';

const require = createRequire(import.meta.url);
const { WebSocket } = require('ws');

const chromePath = process.env.CHROME_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const port = Number(process.env.P016_CDP_PORT ?? 9227);
const appPort = process.env.P016_APP_PORT ?? '8098';
const outDir = path.resolve('docs/agent/reports/screenshots');
const profileDir = path.join(os.tmpdir(), `darsora-p016-chrome-${process.pid}`);
const adminEmail = 'platform.ms04@darsora.test';
const ownerEmail = 'owner.ms04@darsora.test';
const password = 'Password123!';

function hostUrl(host, pathname = '/') {
  return `http://${host}:${appPort}${pathname}`;
}

function php(args) {
  const result = spawnSync('php', ['tools/p015-ms04.php', ...args], { encoding: 'utf8' });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || 'php helper failed');
  }

  return result.stdout.trim();
}

function chromeArgs() {
  return [
    `--remote-debugging-port=${port}`,
    '--headless=new',
    '--disable-gpu',
    '--hide-scrollbars',
    '--no-first-run',
    '--no-default-browser-check',
    '--remote-allow-origins=*',
    '--host-resolver-rules=MAP *.darsora.test 127.0.0.1, MAP platform.darsora.test 127.0.0.1',
    `--user-data-dir=${profileDir}`,
    'about:blank',
  ];
}

async function cdp(ws, method, params = {}, sessionId) {
  const id = Math.floor(Math.random() * 1_000_000);
  const payload = { id, method, params };
  if (sessionId) {
    payload.sessionId = sessionId;
  }

  return await new Promise((resolve, reject) => {
    const onMessage = (raw) => {
      const msg = JSON.parse(String(raw));
      if (msg.id !== id) {
        return;
      }
      ws.removeListener('message', onMessage);
      if (msg.error) {
        reject(new Error(JSON.stringify(msg.error)));
        return;
      }
      resolve(msg.result);
    };
    ws.on('message', onMessage);
    ws.send(JSON.stringify(payload));
  });
}

async function waitForWs(url) {
  for (let i = 0; i < 40; i++) {
    try {
      const ws = new WebSocket(url);
      await new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('ws open timeout')), 2000);
        ws.once('open', () => {
          clearTimeout(timer);
          resolve();
        });
        ws.once('error', (error) => {
          clearTimeout(timer);
          reject(error);
        });
      });
      return ws;
    } catch {
      await sleep(250);
    }
  }
  throw new Error(`Could not connect to Chrome CDP at ${url}`);
}

async function evaluate(ws, sessionId, expression) {
  const result = await cdp(ws, 'Runtime.evaluate', { expression, returnByValue: true }, sessionId);
  return result.result?.value;
}

async function navigate(ws, sessionId, url) {
  await cdp(ws, 'Page.navigate', { url }, sessionId);
  await sleep(400);
  for (let i = 0; i < 40; i++) {
    const ready = await evaluate(ws, sessionId, 'document.readyState');
    if (ready === 'complete') {
      await sleep(400);
      return;
    }
    await sleep(200);
  }
  throw new Error(`Page did not finish loading: ${url}`);
}

async function setWidth(ws, sessionId, width) {
  await cdp(ws, 'Emulation.setDeviceMetricsOverride', {
    width,
    height: 1600,
    deviceScaleFactor: 1,
    mobile: width <= 480,
  }, sessionId);
}

async function capture(ws, sessionId, name, locale, width) {
  const consoleErrors = [];
  const onMessage = (raw) => {
    const msg = JSON.parse(String(raw));
    if (msg.sessionId !== sessionId) {
      return;
    }
    if (msg.method === 'Runtime.exceptionThrown') {
      consoleErrors.push(msg.params?.exceptionDetails?.text ?? 'exception');
    }
    if (msg.method === 'Runtime.consoleAPICalled' && msg.params?.type === 'error') {
      consoleErrors.push((msg.params.args ?? []).map((arg) => arg.value ?? arg.description ?? '').join(' '));
    }
  };
  ws.on('message', onMessage);
  await sleep(500);

  const info = await evaluate(ws, sessionId, `(() => {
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
      title: document.title,
      href: location.href,
      status: (document.body?.innerText?.includes('Server Error') || document.body?.innerText?.includes('429')) ? 'error' : 'ok',
      text: (document.body?.innerText ?? '').slice(0, 500),
    };
  })()`);

  const screenshot = await cdp(ws, 'Page.captureScreenshot', { format: 'png', fromSurface: true }, sessionId);
  ws.removeListener('message', onMessage);
  const file = path.join(outDir, `P01.6-${name}-${locale}-${width}.png`);
  await writeFile(file, Buffer.from(screenshot.data, 'base64'));
  const result = { file, name, locale, width, consoleErrors, ...info };
  console.log(JSON.stringify({
    file: result.file,
    href: result.href,
    lang: result.lang,
    dir: result.dir,
    overflow: result.overflow,
    unlabeled: result.unlabeled,
    status: result.status,
    consoleErrors,
  }));
  if (result.status === 'error') {
    throw new Error(`Server error on ${file}: ${result.text}`);
  }
  if (result.overflow) {
    throw new Error(`Overflow on ${file}: ${(result.overflowingEls || []).join(', ')}`);
  }
  if ((result.unlabeled || []).length > 0) {
    throw new Error(`Unlabeled inputs on ${file}: ${result.unlabeled.join(', ')}`);
  }
  if (result.consoleErrors.length > 0) {
    throw new Error(`Console errors on ${file}: ${result.consoleErrors.join(' | ')}`);
  }
  if (locale === 'ur' && result.lang !== 'ur') {
    throw new Error(`Urdu screen ${file} has lang=${result.lang}`);
  }
  if (locale === 'ur' && result.dir !== 'rtl') {
    throw new Error(`Urdu screen ${file} has dir=${result.dir}`);
  }

  return result;
}

async function shootBoth(ws, sessionId, name, reloadUrl, actorEmail) {
  for (const locale of ['en', 'ur']) {
    php(['locale', actorEmail, locale]);
    const url = new URL(reloadUrl);
    url.searchParams.set('locale', locale);
    await navigate(ws, sessionId, url.toString());
    await sleep(2500);
    for (const width of [1280, 360]) {
      await setWidth(ws, sessionId, width);
      await sleep(250);
      await capture(ws, sessionId, name, locale, width);
    }
  }
}

async function fillAndSubmit(ws, sessionId, fields) {
  const outcome = await evaluate(ws, sessionId, `(() => {
    const fields = ${JSON.stringify(fields)};
    const form = document.querySelector('form');
    if (!form) return 'missing form';
    for (const [name, value] of Object.entries(fields)) {
      const el = form.querySelector('[name="' + name + '"]');
      if (!el) return 'missing ' + name;
      el.value = value;
    }
    form.submit();
    return 'ok';
  })()`);
  if (outcome !== 'ok') {
    throw new Error(String(outcome));
  }
  await sleep(500);
  for (let i = 0; i < 40; i++) {
    const ready = await evaluate(ws, sessionId, 'document.readyState');
    if (ready === 'complete') {
      await sleep(400);
      return;
    }
    await sleep(200);
  }
  throw new Error('Submit did not finish loading');
}

async function signIn(ws, sessionId, host, email, recoveryCode) {
  await navigate(ws, sessionId, hostUrl(host, '/login'));
  await fillAndSubmit(ws, sessionId, { identifier: email, password });
  const pathName = await evaluate(ws, sessionId, 'location.pathname');
  if (String(pathName).includes('two-factor')) {
    await fillAndSubmit(ws, sessionId, { recovery_code: recoveryCode });
  }
  const landed = await evaluate(ws, sessionId, 'location.pathname');
  if (String(landed).includes('two-factor') || String(landed).includes('login')) {
    const body = await evaluate(ws, sessionId, 'document.body.innerText.slice(0, 400)');
    throw new Error(`Sign-in for ${email} stayed on ${landed}: ${body}`);
  }
}

async function main() {
  await mkdir(outDir, { recursive: true });
  await rm(profileDir, { recursive: true, force: true }).catch(() => {});
  php(['seed']);
  php(['ensure-admin']);
  php(['ensure-owner']);
  php(['locale', adminEmail, 'en']);
  php(['locale', ownerEmail, 'en']);

  const server = spawn('php', ['artisan', 'serve', `--host=127.0.0.1`, `--port=${appPort}`], {
    stdio: 'ignore',
  });
  const chrome = spawn(chromePath, chromeArgs(), { stdio: 'ignore' });
  try {
    await sleep(1500);
    const version = await fetch(`http://127.0.0.1:${port}/json/version`).then((response) => response.json());
    const ws = await waitForWs(version.webSocketDebuggerUrl);
    const { targetId } = await cdp(ws, 'Target.createTarget', { url: 'about:blank' });
    const { sessionId } = await cdp(ws, 'Target.attachToTarget', { targetId, flatten: true });
    await cdp(ws, 'Page.enable', {}, sessionId);
    await cdp(ws, 'Runtime.enable', {}, sessionId);

    const only = process.env.P016_ONLY ?? '';
    const tenant = 'ms04demo.darsora.test';
    if (only !== 'platform') {
      await signIn(ws, sessionId, tenant, ownerEmail, 'MS04OWNER1');
      await shootBoth(ws, sessionId, 'owner-home', hostUrl(tenant, '/app'), ownerEmail);
    }

    if (only !== 'owner') {
      const platform = 'platform.darsora.test';
      await signIn(ws, sessionId, platform, adminEmail, 'MS04RECOVERY1');
      await shootBoth(ws, sessionId, 'platform-home', hostUrl(platform, '/platform'), adminEmail);
    }

    ws.close();
  } finally {
    chrome.kill();
    server.kill();
    await rm(profileDir, { recursive: true, force: true }).catch(() => {});
  }
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
