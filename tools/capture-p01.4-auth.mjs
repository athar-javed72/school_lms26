import { spawn, spawnSync } from 'node:child_process';
import { mkdir, writeFile, rm } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { setTimeout as sleep } from 'node:timers/promises';
import { createRequire } from 'node:module';
import os from 'node:os';

const require = createRequire(import.meta.url);
const { WebSocket } = require('ws');

const chromePath =
  process.env.CHROME_PATH ??
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const baseUrl = process.env.P014_BASE_URL ?? 'http://127.0.0.1:8098';
const outDir = path.resolve('docs/agent/reports/screenshots');
const port = Number(process.env.P014_CDP_PORT ?? 9224);
const profileDir = path.join(os.tmpdir(), `darsora-p014-chrome-${process.pid}`);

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

async function waitForWs(url, attempts = 80) {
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
  await sleep(2500);

  const metrics = await cdp(
    browserWs,
    'Runtime.evaluate',
    {
      expression: `(() => {
      const doc = document.documentElement;
      const vw = window.innerWidth;
      const overflowingEls = [];
      for (const el of document.body.querySelectorAll('*')) {
        const style = window.getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden') continue;
        const r = el.getBoundingClientRect();
        if (r.width <= 0 || r.height <= 0) continue;
        if (r.right > vw + 1 || r.left < -1) {
          overflowingEls.push({
            tag: el.tagName.toLowerCase(),
            className: (el.className || '').toString().slice(0, 80),
            left: Math.round(r.left),
            right: Math.round(r.right),
          });
          if (overflowingEls.length >= 5) break;
        }
      }
      const unlabeled = Array.from(document.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]), textarea, select'))
        .filter((el) => {
          if (el.getAttribute('aria-label')) return false;
          if (el.getAttribute('aria-labelledby')) return false;
          const id = el.id;
          if (id && document.querySelector('label[for="' + CSS.escape(id) + '"]')) return false;
          if (el.closest('label')) return false;
          return true;
        })
        .map((el) => el.name || el.id || el.type);
      const scrollOverflow = doc.scrollWidth > doc.clientWidth + 1;
      return {
        lang: document.documentElement.lang,
        dir: document.documentElement.dir,
        clientWidth: doc.clientWidth,
        scrollWidth: doc.scrollWidth,
        overflow: scrollOverflow || overflowingEls.length > 0,
        overflowingEls,
        title: document.title,
        unlabeledInputs: unlabeled,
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

async function captureViaOneShotChrome({ screen, locale, width, height }) {
  const pageUrl = `${baseUrl}/_dev/p01.4?screen=${encodeURIComponent(screen)}&locale=${locale}`;
  const shotDir = path.join(os.tmpdir(), `darsora-p014-shot-${screen}-${locale}-${width}-${process.pid}`);
  await mkdir(shotDir, { recursive: true });
  const shotFile = path.join(shotDir, 'shot.png');
  const metricsFile = path.join(shotDir, 'metrics.json');

  // Use CDP one-shot via a tiny inline evaluator: navigate, measure, screenshot.
  const debugPort = 9300 + Math.floor(Math.random() * 400);
  const profile = path.join(shotDir, 'profile');
  const chrome = spawn(
    chromePath,
    [
      `--remote-debugging-port=${debugPort}`,
      '--headless=new',
      '--disable-gpu',
      '--hide-scrollbars',
      '--no-first-run',
      '--no-default-browser-check',
      '--remote-allow-origins=*',
      `--window-size=${width},${height}`,
      `--user-data-dir=${profile}`,
      'about:blank',
    ],
    { stdio: 'ignore' },
  );

  try {
    let version;
    for (let i = 0; i < 40; i++) {
      try {
        version = await fetch(`http://127.0.0.1:${debugPort}/json/version`).then((r) => r.json());
        break;
      } catch {
        await sleep(250);
      }
    }
    if (!version) {
      throw new Error(`Chrome CDP not ready on ${debugPort}`);
    }

    const browserWs = await waitForWs(version.webSocketDebuggerUrl, 40);
    const result = await captureOne(browserWs, { screen, locale, width, height });
    browserWs.close();
    return result;
  } finally {
    chrome.kill();
    await sleep(200);
    await rm(shotDir, { recursive: true, force: true }).catch(() => {});
    void shotFile;
    void metricsFile;
    void pageUrl;
  }
}

async function main() {
  await mkdir(outDir, { recursive: true });
  await rm(profileDir, { recursive: true, force: true }).catch(() => {});

  // Best-effort: free the debugging port if a prior capture left Chrome around.
  spawnSync(
    process.platform === 'win32' ? 'powershell.exe' : 'bash',
    process.platform === 'win32'
      ? ['-NoProfile', '-Command', `Get-NetTCPConnection -LocalPort ${port} -ErrorAction SilentlyContinue | ForEach-Object { Stop-Process -Id $_.OwningProcess -Force -ErrorAction SilentlyContinue }`]
      : ['-lc', `fuser -k ${port}/tcp || true`],
    { stdio: 'ignore' },
  );

  const chrome = spawn(chromePath, chromeArgs(), {
    stdio: 'ignore',
  });

  let useOneShot = false;
  let browserWs;

  try {
    await sleep(1200);
    try {
      const version = await fetch(`http://127.0.0.1:${port}/json/version`).then((r) => r.json());
      browserWs = await waitForWs(version.webSocketDebuggerUrl);
    } catch (error) {
      console.warn('Shared CDP unavailable, falling back to one-shot Chrome per capture:', error.message ?? error);
      useOneShot = true;
      chrome.kill();
    }

    const results = [];

    for (const capture of captures) {
      const result = useOneShot
        ? await captureViaOneShotChrome(capture)
        : await captureOne(browserWs, capture);

      results.push(result);
      console.log(JSON.stringify({
        file: result.file,
        screen: result.screen,
        locale: result.locale,
        width: result.width,
        overflow: result.overflow,
        unlabeledInputs: result.unlabeledInputs ?? [],
        status: result.status,
        consoleErrors: result.consoleErrors,
      }));

      if (result.status === 'error') {
        throw new Error(`Server error page for ${result.file}`);
      }
      if (result.overflow) {
        throw new Error(
          `Overflow detected for ${result.file} (scrollWidth=${result.scrollWidth}, clientWidth=${result.clientWidth})`,
        );
      }
      if ((result.unlabeledInputs ?? []).length > 0) {
        throw new Error(`Unlabeled inputs on ${result.file}: ${result.unlabeledInputs.join(', ')}`);
      }
      if (result.consoleErrors.length > 0) {
        throw new Error(`Console errors for ${result.file}: ${result.consoleErrors.join(' | ')}`);
      }
    }

    if (browserWs) {
      browserWs.close();
    }

    await writeFile(
      path.join(outDir, 'P01.4-auth-capture-meta.json'),
      JSON.stringify(results, null, 2),
    );

    const overflows = results.filter((r) => r.overflow);
    if (overflows.length > 0) {
      throw new Error(`Overflow remains in meta for: ${overflows.map((r) => path.basename(r.file)).join(', ')}`);
    }
  } finally {
    chrome.kill();
    await rm(profileDir, { recursive: true, force: true }).catch(() => {});
  }
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
