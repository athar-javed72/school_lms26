import { spawn, spawnSync } from 'node:child_process';
import { mkdir, rm } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { setTimeout as sleep } from 'node:timers/promises';
import { createRequire } from 'node:module';
import os from 'node:os';

const require = createRequire(import.meta.url);
const { WebSocket } = require('ws');

const chromePath = process.env.CHROME_PATH ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const port = Number(process.env.P015_CDP_PORT ?? 9227);
const appPort = process.env.P015_APP_PORT ?? '8099';
const outDir = path.resolve('docs/agent/reports/screenshots');
const profileDir = path.join(os.tmpdir(), `darsora-p015-review-${process.pid}`);
const ownerEmail = 'owner.ms04@darsora.test';
const slug = 'ms04demo';
const password = 'Password123!';
const totpSecret = 'JBSWY3DPEHPK3PXP';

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
      await sleep(300);
      return;
    }
    await sleep(200);
  }
  throw new Error(`Page did not finish loading: ${url}`);
}

async function setWidth(ws, sessionId, width) {
  await cdp(ws, 'Emulation.setDeviceMetricsOverride', {
    width,
    height: width <= 480 ? 800 : 900,
    deviceScaleFactor: 1,
    mobile: width <= 480,
  }, sessionId);
}

async function capture(ws, sessionId, name, locale, width) {
  const body = await evaluate(ws, sessionId, `(() => {
    const text = document.body?.innerText ?? '';
    if (text.includes('Server Error') || text.includes('429')) {
      return 'bad page: ' + text.slice(0, 120);
    }
    const overflow = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1;
    if (overflow) {
      return 'horizontal overflow';
    }
    const unlabeled = [...document.querySelectorAll('input, select, textarea')]
      .filter((el) => el.type !== 'hidden' && el.type !== 'submit' && !el.closest('[hidden]'))
      .filter((el) => {
        const id = el.id;
        if (id && document.querySelector('label[for="' + id + '"]')) return false;
        if (el.getAttribute('aria-label')) return false;
        if (el.closest('label')) return false;
        return true;
      });
    if (unlabeled.length) {
      return 'unlabeled: ' + unlabeled.map((el) => el.name || el.id || el.type).join(',');
    }
    const errors = window.__consoleErrors ?? [];
    if (errors.length) {
      return 'console: ' + errors.join(' | ');
    }
    return 'ok';
  })()`);
  if (body !== 'ok') {
    throw new Error(`${name} ${locale} ${width}: ${body}`);
  }

  const shot = await cdp(ws, 'Page.captureScreenshot', { format: 'png', fromSurface: true }, sessionId);
  const file = path.join(outDir, `P01.5-${name}-${locale}-${width}.png`);
  const { writeFile } = await import('node:fs/promises');
  await writeFile(file, Buffer.from(shot.data, 'base64'));
}

async function shootBoth(ws, sessionId, name, reloadUrl, actorEmail) {
  for (const locale of ['en', 'ur']) {
    php(['locale', actorEmail, locale]);
    await navigate(ws, sessionId, reloadUrl);
    for (const width of [1280, 360]) {
      await setWidth(ws, sessionId, width);
      await sleep(250);
      await capture(ws, sessionId, name, locale, width);
    }
  }
  php(['locale', actorEmail, 'en']);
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
  await sleep(800);
  for (let i = 0; i < 40; i++) {
    const ready = await evaluate(ws, sessionId, 'document.readyState');
    if (ready === 'complete') {
      await sleep(300);
      return;
    }
    await sleep(200);
  }
  throw new Error('Submit did not finish loading');
}

async function main() {
  await mkdir(outDir, { recursive: true });
  await rm(profileDir, { recursive: true, force: true }).catch(() => {});
  php(['seed']);
  php(['ensure-owner']);

  const chrome = spawn(chromePath, chromeArgs(), { stdio: 'ignore' });
  try {
    await sleep(1200);
    const version = await fetch(`http://127.0.0.1:${port}/json/version`).then((response) => response.json());
    const ws = await waitForWs(version.webSocketDebuggerUrl);
    const { targetId } = await cdp(ws, 'Target.createTarget', { url: 'about:blank' });
    const { sessionId } = await cdp(ws, 'Target.attachToTarget', { targetId, flatten: true });
    await cdp(ws, 'Page.enable', {}, sessionId);
    await cdp(ws, 'Runtime.enable', {}, sessionId);
    await evaluate(ws, sessionId, `window.__consoleErrors = [];
      window.addEventListener('error', (e) => window.__consoleErrors.push(String(e.message || e)));
      window.addEventListener('unhandledrejection', (e) => window.__consoleErrors.push(String(e.reason || e)));`);

    const tenant = `${slug}.darsora.test`;
    await navigate(ws, sessionId, hostUrl(tenant, '/login'));
    await sleep(65000);
    await fillAndSubmit(ws, sessionId, { identifier: ownerEmail, password });
    await navigate(ws, sessionId, hostUrl(tenant, '/two-factor-challenge'));
    const code = php(['totp', totpSecret]);
    await fillAndSubmit(ws, sessionId, { code });

    await shootBoth(ws, sessionId, 'onboarding', hostUrl(tenant, '/app/organization/onboarding'), ownerEmail);
    await shootBoth(ws, sessionId, 'rooms', hostUrl(tenant, '/app/organization/rooms'), ownerEmail);
    ws.close();
  } finally {
    chrome.kill();
    await rm(profileDir, { recursive: true, force: true }).catch(() => {});
  }
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
