import { spawn } from 'node:child_process';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { setTimeout as sleep } from 'node:timers/promises';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { WebSocket } = require('ws');

const chromePath =
  process.env.CHROME_PATH ??
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const baseUrl = process.env.P014_BASE_URL ?? 'http://127.0.0.1:8098';
const outDir = path.resolve('docs/agent/reports/screenshots');
const port = 9224;

const screens = [
  'login',
  'otp-request',
  'otp-verify',
  'password-request',
  'password-reset',
  'two-factor-challenge',
  'two-factor-qr',
  'two-factor-recovery',
];

const captures = [];
for (const screen of screens) {
  for (const locale of ['en', 'ur']) {
    for (const width of [1280, 360]) {
      captures.push({
        screen,
        locale,
        width,
        height: width <= 480 ? 800 : 900,
      });
    }
  }
}

function chromeArgs() {
  return [
    `--remote-debugging-port=${port}`,
    '--headless=new',
    '--disable-gpu',
    '--hide-scrollbars',
    '--no-first-run',
    '--no-default-browser-check',
    '--host-resolver-rules=MAP *.darsora.test 127.0.0.1, MAP platform.darsora.test 127.0.0.1',
    '--user-data-dir=' + path.resolve('.chrome-p014-profile'),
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

async function waitForWs(url, attempts = 60) {
  const candidates = [url, url.replace('127.0.0.1', 'localhost')];

  for (let i = 0; i < attempts; i++) {
    for (const candidate of candidates) {
      try {
        const ws = new WebSocket(candidate);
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
        // try next
      }
    }
    await sleep(250);
  }
  throw new Error(`Could not connect to Chrome CDP at ${url}`);
}

async function captureOne(browserWs, { screen, locale, width, height }) {
  const consoleErrors = [];
  const pageUrl = `${baseUrl}/_dev/p01.4?screen=${encodeURIComponent(screen)}&locale=${locale}`;

  const { targetId } = await cdp(browserWs, 'Target.createTarget', {
    url: 'about:blank',
  });
  const { sessionId } = await cdp(browserWs, 'Target.attachToTarget', {
    targetId,
    flatten: true,
  });

  await cdp(browserWs, 'Network.enable', {}, sessionId);
  await cdp(browserWs, 'Runtime.enable', {}, sessionId);
  await cdp(browserWs, 'Page.enable', {}, sessionId);
  await cdp(
    browserWs,
    'Emulation.setDeviceMetricsOverride',
    {
      width,
      height,
      deviceScaleFactor: 1,
      mobile: width <= 480,
    },
    sessionId,
  );

  const onMessage = (raw) => {
    const msg = JSON.parse(String(raw));
    if (msg.sessionId !== sessionId) {
      return;
    }
    if (msg.method === 'Runtime.exceptionThrown') {
      consoleErrors.push(msg.params?.exceptionDetails?.text ?? 'exception');
    }
    if (msg.method === 'Runtime.consoleAPICalled' && msg.params?.type === 'error') {
      const text = (msg.params.args ?? [])
        .map((arg) => arg.value ?? arg.description ?? '')
        .join(' ');
      consoleErrors.push(text);
    }
  };
  browserWs.on('message', onMessage);

  await cdp(browserWs, 'Page.navigate', { url: pageUrl }, sessionId);
  await sleep(2000);

  const metrics = await cdp(
    browserWs,
    'Runtime.evaluate',
    {
      expression: `(() => {
      const doc = document.documentElement;
      return {
        lang: document.documentElement.lang,
        dir: document.documentElement.dir,
        clientWidth: doc.clientWidth,
        scrollWidth: doc.scrollWidth,
        overflow: doc.scrollWidth > doc.clientWidth + 1,
        title: document.title,
        status: document.body?.innerText?.includes('Server Error') ? 'error' : 'ok',
      };
    })()`,
      returnByValue: true,
    },
    sessionId,
  );

  const screenshot = await cdp(
    browserWs,
    'Page.captureScreenshot',
    {
      format: 'png',
      fromSurface: true,
    },
    sessionId,
  );

  browserWs.removeListener('message', onMessage);
  await cdp(browserWs, 'Target.closeTarget', { targetId });

  const info = metrics.result.value;
  const file = path.join(outDir, `P01.4-${screen}-${locale}-${width}.png`);
  await writeFile(file, Buffer.from(screenshot.data, 'base64'));

  return {
    file,
    screen,
    locale,
    width,
    height,
    ...info,
    overflow: Boolean(info.overflow),
    consoleErrors,
  };
}

async function main() {
  await mkdir(outDir, { recursive: true });

  const chrome = spawn(chromePath, chromeArgs(), {
    stdio: 'ignore',
  });

  try {
    await sleep(1000);
    const version = await fetch(`http://127.0.0.1:${port}/json/version`).then((r) => r.json());
    const browserWs = await waitForWs(version.webSocketDebuggerUrl);
    const results = [];

    for (const capture of captures) {
      const result = await captureOne(browserWs, capture);
      results.push(result);
      console.log(JSON.stringify({
        file: result.file,
        screen: result.screen,
        locale: result.locale,
        width: result.width,
        overflow: result.overflow,
        status: result.status,
        consoleErrors: result.consoleErrors,
      }));
      if (result.status === 'error') {
        throw new Error(`Server error page for ${result.file}`);
      }
      if (result.overflow) {
        throw new Error(`Overflow detected for ${result.file}`);
      }
      if (result.consoleErrors.length > 0) {
        throw new Error(`Console errors for ${result.file}: ${result.consoleErrors.join(' | ')}`);
      }
    }

    browserWs.close();
    await writeFile(
      path.join(outDir, 'P01.4-auth-capture-meta.json'),
      JSON.stringify(results, null, 2),
    );
  } finally {
    chrome.kill();
  }
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
