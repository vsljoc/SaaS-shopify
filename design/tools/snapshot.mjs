#!/usr/bin/env node
/**
 * Renders every design/pages/*.html to full-height PNGs at 1440 px and 390 px wide, then rebuilds
 * design/index.html (the gallery). Uses headless Chrome or Edge over the DevTools protocol.
 *
 *   1. Serve the repo root read-only for the design paths, e.g. from the project root:
 *        php -S 127.0.0.1:8091 design/tools/router.php
 *   2. node design/tools/snapshot.mjs                 (all pages)
 *      node design/tools/snapshot.mjs home dashboard  (only these)
 *
 * Options: --base=http://127.0.0.1:8091  --browser="C:\path\to\chrome.exe"
 */
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const design = path.dirname(here);
const pagesDir = path.join(design, 'pages');
const shotsDir = path.join(design, 'screenshots');
fs.mkdirSync(shotsDir, { recursive: true });

const args = process.argv.slice(2);
const opt = (name, fallback) => (args.find((a) => a.startsWith(`--${name}=`)) || '').split('=').slice(1).join('=') || fallback;
const base = opt('base', 'http://127.0.0.1:8091').replace(/\/$/, '');
const only = args.filter((a) => !a.startsWith('--'));
const candidates = [
  opt('browser', ''),
  'C:/Program Files/Google/Chrome/Application/chrome.exe',
  'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
  '/usr/bin/google-chrome', '/usr/bin/chromium', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
].filter(Boolean);
const browser = candidates.find((p) => fs.existsSync(p));
if (!browser) throw new Error('No Chrome or Edge found; pass --browser=<path>');

const pages = fs.readdirSync(pagesDir).filter((f) => f.endsWith('.html')).map((f) => f.slice(0, -5)).sort()
  .filter((p) => !only.length || only.includes(p));
const widths = [{ w: 1440, h: 900, mobile: false }, { w: 390, h: 844, mobile: true }];

const port = 9300 + Math.floor(Math.random() * 400);
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'studio-snapshot-'));
const proc = spawn(browser, ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
  `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, 'about:blank'], { stdio: 'ignore' });

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function json(url, method = 'GET') {
  for (let i = 0; i < 50; i++) {
    try { const r = await fetch(url, { method }); return await r.json(); } catch { await sleep(200); }
  }
  throw new Error('DevTools did not start');
}
function client(wsUrl) {
  const ws = new WebSocket(wsUrl);
  let id = 0; const waiting = new Map(); const listeners = [];
  ws.onmessage = (e) => {
    const msg = JSON.parse(e.data);
    if (msg.id && waiting.has(msg.id)) { const { resolve, reject } = waiting.get(msg.id); waiting.delete(msg.id); msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result); }
    else listeners.forEach((l) => l(msg));
  };
  const ready = new Promise((r) => { ws.onopen = r; });
  return {
    ready,
    send: (method, params = {}) => new Promise((resolve, reject) => { const i = ++id; waiting.set(i, { resolve, reject }); ws.send(JSON.stringify({ id: i, method, params })); }),
    once: (event) => new Promise((r) => { const l = (m) => { if (m.method === event) { listeners.splice(listeners.indexOf(l), 1); r(m.params); } }; listeners.push(l); }),
    close: () => ws.close(),
  };
}

try {
  await json(`http://127.0.0.1:${port}/json/version`);
  for (const page of pages) {
    for (const { w, h, mobile } of widths) {
      const target = await json(`http://127.0.0.1:${port}/json/new?about:blank`, 'PUT');
      const c = client(target.webSocketDebuggerUrl);
      await c.ready;
      await c.send('Page.enable');
      await c.send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile });
      await c.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
      const loaded = c.once('Page.loadEventFired');
      await c.send('Page.navigate', { url: `${base}/design/pages/${page}.html` });
      await Promise.race([loaded, sleep(15000)]);
      await sleep(1200);
      const { result } = await c.send('Runtime.evaluate', { expression: 'Math.ceil(Math.max(document.documentElement.scrollHeight, document.body.scrollHeight))', returnByValue: true });
      const full = Math.min(Number(result.value) || h, 16000);
      await c.send('Emulation.setDeviceMetricsOverride', { width: w, height: full, deviceScaleFactor: 1, mobile });
      await sleep(400);
      const shot = await c.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width: w, height: full, scale: 1 } });
      fs.writeFileSync(path.join(shotsDir, `${page}--${w}.png`), Buffer.from(shot.data, 'base64'));
      c.close();
      await fetch(`http://127.0.0.1:${port}/json/close/${target.id}`).catch(() => {});
      process.stdout.write(`${page} @${w} (${full}px)\n`);
    }
  }
} finally {
  proc.kill();
}

// Gallery: every page with its two renders.
const titleOf = (file) => (fs.readFileSync(path.join(pagesDir, `${file}.html`), 'utf8').match(/<title>([^<]*)<\/title>/) || [, file])[1];
const all = fs.readdirSync(pagesDir).filter((f) => f.endsWith('.html')).map((f) => f.slice(0, -5)).sort();
const groups = [
  ['Public site and sign-in', (p) => /^(home|login|register|verify|accept|error)/.test(p)],
  ['Onboarding', (p) => /^(create-site|provisioning)/.test(p)],
  ['Site admin', (p) => /^(dashboard|site-design|products|product-form|projects|project-form|team|account-settings|orders|order-detail|payment-settings|admin-)/.test(p)],
  ['Platform console', (p) => /^(plans|plan-create|console|platform-)/.test(p)],
  ['Online store templates', (p) => /^(store-|template-preview)/.test(p)],
  ['Website templates', (p) => /^site-(business|creative|project)/.test(p)],
];
const esc = (s) => s.replace(/[&<>"]/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch]));
const card = (p) => `<li><a href="pages/${p}.html"><img src="screenshots/${p}--1440.png" alt="" loading="lazy" width="720" height="450"></a><div><strong>${esc(titleOf(p))}</strong><span>${p}.html</span><nav><a href="pages/${p}.html">Open</a><a href="screenshots/${p}--1440.png">Desktop PNG</a><a href="screenshots/${p}--390.png">Phone PNG</a></nav></div></li>`;
const used = new Set();
const sections = groups.map(([name, test]) => {
  const list = all.filter((p) => !used.has(p) && test(p)); list.forEach((p) => used.add(p));
  return list.length ? `<section><h2>${name}</h2><ul>${list.map(card).join('')}</ul></section>` : '';
}).join('') + (all.some((p) => !used.has(p)) ? `<section><h2>Other</h2><ul>${all.filter((p) => !used.has(p)).map(card).join('')}</ul></section>` : '');
fs.writeFileSync(path.join(design, 'index.html'), `<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Studio design · every page</title>
<style>
body{margin:0;font:15px/1.5 system-ui,sans-serif;background:#edf2f7;color:#0e1822}
header{padding:40px clamp(16px,4vw,48px) 8px}h1{margin:0;font-size:clamp(28px,4vw,44px);letter-spacing:-.03em}header p{max-width:70ch;color:#4b5b6b}
section{padding:24px clamp(16px,4vw,48px)}h2{margin:0 0 14px;font-size:20px}
ul{list-style:none;margin:0;padding:0;display:grid;gap:20px;grid-template-columns:repeat(auto-fill,minmax(min(100%,300px),1fr))}
li{background:#fff;border:1px solid #e3e8ee;border-radius:12px;overflow:hidden}li>a{display:block;aspect-ratio:16/10;overflow:hidden;background:#f5f8fb}
li img{width:100%;height:100%;object-fit:cover;object-position:top}li div{padding:12px 14px 14px;display:grid;gap:2px}li span{color:#6b7a89;font-size:13px}
nav{display:flex;flex-wrap:wrap;gap:12px;margin-top:6px}nav a{color:#2b7cc0;font-weight:600;font-size:14px}
</style></head><body>
<header><h1>Studio: every page, designed</h1><p>Static designs for the platform, the site admin, the platform console and the four site templates. Open a page to use it at any width (serve the repo with design/tools/router.php so the CSS loads), or open the PNGs rendered at 1440 px and 390 px. See README.md for the system.</p></header>
${sections}
</body></html>
`);
console.log(`gallery: ${all.length} pages`);
