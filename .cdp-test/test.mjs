// CDP smoke test: load workbook + worksheet pages as an authed admin,
// capture console/page errors, click Filter, screenshot.
import { spawn } from 'node:child_process';
import fs from 'node:fs';

const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PORT = 9223;
const SESSID = process.env.SESSID || '';
const BASE = 'http://localhost/workbook';
const PROF = 'C:/xampp/htdocs/workbook/.cdp-test/profile';

const chrome = spawn(CHROME, [
  '--headless=new', `--remote-debugging-port=${PORT}`,
  `--user-data-dir=${PROF}`,
  '--no-first-run', '--disable-gpu', '--disable-extensions', 'about:blank'
], { stdio: 'ignore' });

const sleep = ms => new Promise(r => setTimeout(r, ms));

async function getWsUrl() {
  for (let i = 0; i < 50; i++) {
    try {
      const r = await fetch(`http://localhost:${PORT}/json/version`);
      const j = await r.json();
      return j.webSocketDebuggerUrl;
    } catch { await sleep(200); }
  }
  throw new Error('Chrome did not start');
}

const wsUrl = await getWsUrl();
const ws = new WebSocket(wsUrl);
await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });

let idc = 0;
const pending = new Map();
const events = {};

ws.onmessage = (m) => {
  const msg = JSON.parse(m.data);
  if (msg.id && pending.has(msg.id)) {
    const { resolve, reject } = pending.get(msg.id);
    pending.delete(msg.id);
    if (msg.error) reject(new Error(JSON.stringify(msg.error)));
    else resolve(msg.result);
  } else if (msg.method) {
    (events[msg.method] ||= []).push(msg.params);
  }
};

function send(method, params = {}, sessionId) {
  const id = ++idc;
  const payload = { id, method, params };
  if (sessionId) payload.sessionId = sessionId;
  ws.send(JSON.stringify(payload));
  return new Promise((resolve, reject) => pending.set(id, { resolve, reject }));
}

const { targetId } = await send('Target.createTarget', { url: 'about:blank' });
const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
const S = sessionId;

await send('Page.enable', {}, S);
await send('Runtime.enable', {}, S);
await send('Network.enable', {}, S);
await send('Network.setCookie', {
  name: 'PHPSESSID', value: SESSID, domain: 'localhost', path: '/', httpOnly: true
}, S);

events['Runtime.exceptionThrown'] = [];
events['Runtime.consoleAPICalled'] = [];

function nav(url) {
  return send('Page.navigate', { url }, S).then(() => new Promise(res => {
    const h = (p) => { if (p && p.type === 'load') { ws.removeEventListener('message', h); res(); } };
    ws.addEventListener('message', h);
    setTimeout(res, 4000);
  }));
}

const results = {};
for (const [name, path] of [['workbooks', '/workbooks/index.php'], ['worksheets', '/worksheets/index.php']]) {
  await nav(BASE + path);
  await sleep(500);
  const r = await send('Runtime.evaluate', {
    expression: `JSON.stringify({
      title: document.title,
      hasFilter: !!document.querySelector('form[method=get] select'),
      filterBtn: !!document.querySelector('form[method=get] button[type=submit]'),
      rows: document.querySelectorAll('table tbody tr').length,
      downloadBtns: document.querySelectorAll('a[href*="download.php"]').length,
      bodyText: document.body.innerText.slice(0, 120).replace(/\\n/g,' | ')
    })`, returnByValue: true
  }, S);
  results[name] = JSON.parse(r.result.value);
  const shot = await send('Page.captureScreenshot', { format: 'png' }, S);
  fs.writeFileSync(`C:/xampp/htdocs/workbook/.cdp-test/${name}.png`, Buffer.from(shot.data, 'base64'));
}

// Click the Filter button on workbooks page
await nav(BASE + '/workbooks/index.php');
await sleep(500);
const clickRes = await send('Runtime.evaluate', {
  expression: `(() => {
    const btn = document.querySelector('form[method=get] button[type=submit]');
    if (!btn) return 'no filter btn';
    btn.click();
    return 'clicked';
  })()`, returnByValue: true
}, S);
results.filterClick = clickRes.result.value;
await sleep(1500);
const urlAfter = await send('Runtime.evaluate', { expression: 'location.href', returnByValue: true }, S);
results.urlAfterFilterClick = urlAfter.result.value;

await sleep(200);
const consoleMsgs = events['Runtime.consoleAPICalled'].map(p =>
  `console.${p.type}: ` + (p.args || []).map(a => a.value ?? a.description ?? '').join(' ')
);
const exc = events['Runtime.exceptionThrown'].map(p =>
  (p.exceptionDetails && p.exceptionDetails.text) + ' ' +
  ((p.exceptionDetails && p.exceptionDetails.exception && p.exceptionDetails.exception.description) || '')
);

console.log(JSON.stringify({ results, consoleMsgs, exceptions: exc }, null, 2));
ws.close();
chrome.kill();
process.exit(0);
