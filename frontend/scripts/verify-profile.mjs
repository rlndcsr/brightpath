// BrightPath — Feature 001, Increments 3–4: My Profile browser journey (quickstart M1–M13, task T173).
//
// Companion to scripts/verify-auth.mjs, built the same way (its helper section is copied, trimmed to what this
// journey uses, so each harness stays a single dependency-free file). Drives a headless Chromium-based browser
// over the DevTools Protocol with Node's built-in WebSocket and fetch (Node 22 or later), against a running
// frontend and backend:
//
//   backend/scripts/browser-test-backend.ps1 -Start …  (the isolated instance: http://127.0.0.1:3001 and :8001;
//                                                       Feature 003 T038, the only endpoints accepted)
//   frontend/:  node scripts/verify-profile.mjs --browser "<path to Chrome, Chromium or Edge>"
//
// M9 is also the regression check for the lost first click on Save (2026-12-09): the click is made at the
// button's on-screen position with the page at scroll 0 (no scrolling into view, which masks layout shift),
// with a human-length press, and must submit exactly once.
//
// Options (or environment variables):
//   --browser <path>      VERIFY_BROWSER       browser executable (required)
//   --base <url>          VERIFY_BASE_URL      frontend origin (only http://127.0.0.1:3001)
//   --api <url>           VERIFY_API_URL       backend origin (only http://127.0.0.1:8001)
//   --screenshots <dir>   VERIFY_SCREENSHOTS   optional directory for screenshots (none by default)
//
// Safety:
// - Every run creates one new fictional account (example.com address, unique run ID) and edits only that
//   account's profile. It never deletes database rows; the account remains in brightpath_browser_test.
// - It never prints passwords or cookie values (all details pass through a redaction step).
// - The browser profile is created in the OS temporary directory and removed on exit.
// - It stays well inside the backend rate limits (one registration, one sign-in).
// Exit code: 0 = every check passed, 1 = at least one check failed, 2 = could not start.

import { spawn } from "node:child_process";
import { randomBytes } from "node:crypto";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";

// ---------------------------------------------------------------- configuration

const argv = process.argv.slice(2);
function option(name, envName, fallback = "") {
  const i = argv.indexOf(`--${name}`);
  if (i >= 0 && argv[i + 1]) return argv[i + 1];
  return process.env[envName] || fallback;
}
const BROWSER = option("browser", "VERIFY_BROWSER");
// Feature 003 T038 (L4; FR-059, PD-G): only the isolated browser-test instance is accepted, so no run can create
// accounts in, or otherwise reach, the development database. Any other --base/--api value, a missing value after the
// flag, or a different VERIFY_BASE_URL/VERIFY_API_URL is refused before anything starts.
const ISOLATED_BASE = "http://127.0.0.1:3001";
const ISOLATED_API = "http://127.0.0.1:8001";
function isolatedEndpoint(name, envName, expected) {
  const i = argv.indexOf(`--${name}`);
  const values = [];
  if (i >= 0) values.push(argv[i + 1] ?? "");
  if (process.env[envName] !== undefined) values.push(process.env[envName]);
  for (const value of values) {
    if (value.replace(/\/+$/, "") !== expected) {
      console.error(`Refused: --${name} / ${envName} must be ${expected} (the isolated browser-test instance), not another endpoint.`);
      process.exit(2);
    }
  }
  return expected;
}
const BASE = isolatedEndpoint("base", "VERIFY_BASE_URL", ISOLATED_BASE);
const API = isolatedEndpoint("api", "VERIFY_API_URL", ISOLATED_API);
const SHOTS = option("screenshots", "VERIFY_SCREENSHOTS");

if (!BROWSER || !fs.existsSync(BROWSER)) {
  console.error("Set the browser executable with --browser <path> or VERIFY_BROWSER (Chrome, Chromium, or Edge).");
  process.exit(2);
}
try {
  await fetch(`${BASE}/login`);
  await fetch(`${API}/up`);
} catch {
  console.error(`Start the frontend (${BASE}) and the backend (${API}) before running this harness.`);
  process.exit(2);
}

// ---------------------------------------------------------------- fictional run data

const RUN = `${Date.now().toString(36)}${randomBytes(2).toString("hex")}`;
const MARK = `pw${RUN}`; // appears only inside the password
const P = { first: "Ana", last: "Reyes", email: `profile.${RUN}@example.com`, password: `Bulaklak ${MARK} ilaw 9` };

// ---------------------------------------------------------------- results (redacted)

const results = [];
const secrets = new Set([MARK, P.password]);
function redact(text) {
  let out = String(text);
  for (const s of secrets) if (s && s.length >= 6) out = out.split(s).join("[redacted]");
  return out;
}
function rec(id, pass, detail = "") {
  const text = typeof detail === "string" ? detail : JSON.stringify(detail);
  results.push({ id, pass: !!pass, detail: redact(text).slice(0, 420) });
}
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// ---------------------------------------------------------------- rate-limit pacing

const slots = { register: [], login: [] };
/** Wait until fewer than `max` requests of this kind were sent in the trailing 62 s, then reserve one. */
async function slot(kind, max) {
  for (;;) {
    const recent = slots[kind].filter((t) => Date.now() - t < 62_000);
    if (recent.length < max) {
      slots[kind].push(Date.now());
      return;
    }
    await sleep(62_000 - (Date.now() - recent[0]) + 200);
  }
}

// ---------------------------------------------------------------- HTTP client (Node) with a cookie jar

class Jar {
  cookies = new Map();
  absorb(response) {
    for (const line of response.headers.getSetCookie()) {
      const [pair, ...attrs] = line.split(";");
      const eq = pair.indexOf("=");
      const name = pair.slice(0, eq).trim();
      const value = pair.slice(eq + 1).trim();
      const expired = attrs.some((a) => {
        const [k, v = ""] = a.trim().split("=");
        return (k.toLowerCase() === "max-age" && Number(v) <= 0) || (k.toLowerCase() === "expires" && Date.parse(v) < Date.now());
      });
      if (expired || !value) this.cookies.delete(name);
      else {
        this.cookies.set(name, value);
        secrets.add(value);
      }
    }
  }
  header() {
    return [...this.cookies].map(([k, v]) => `${k}=${v}`).join("; ");
  }
  xsrf() {
    const v = this.cookies.get("XSRF-TOKEN");
    return v ? decodeURIComponent(v) : null;
  }
}

async function http(method, p, { jar = null, body, origin = BASE, xsrf = true, cookie } = {}) {
  const headers = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };
  if (origin) {
    headers.Origin = origin;
    headers.Referer = `${origin}/`;
  }
  const cookieHeader = cookie ?? jar?.header();
  if (cookieHeader) headers.Cookie = cookieHeader;
  if (body !== undefined) headers["Content-Type"] = "application/json";
  if (xsrf && method === "POST" && jar?.xsrf()) headers["X-XSRF-TOKEN"] = jar.xsrf();
  const response = await fetch(API + p, {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
    redirect: "manual",
  });
  jar?.absorb(response);
  let json = null;
  try {
    json = await response.json();
  } catch {
    // empty or non-JSON body
  }
  return { status: response.status, headers: response.headers, json };
}

async function apiRegister(input) {
  const jar = new Jar();
  await http("GET", "/sanctum/csrf-cookie", { jar });
  await slot("register", 5);
  const r = await http("POST", "/api/v1/auth/register", { jar, body: input });
  return { r, jar };
}

// ---------------------------------------------------------------- browser + CDP client

const PROFILE = fs.mkdtempSync(path.join(os.tmpdir(), "brightpath-verify-"));
let chrome = null;
let ws = null;
let msgId = 0;
const pending = new Map();
const listeners = new Set();

function send(method, params = {}) {
  return new Promise((resolve, reject) => {
    const id = ++msgId;
    const timer = setTimeout(() => {
      pending.delete(id);
      reject(new Error(`CDP timeout: ${method}`));
    }, 30_000);
    pending.set(id, { resolve, reject, timer });
    ws.send(JSON.stringify({ id, method, params }));
  });
}

async function ev(expression) {
  const r = await send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
  if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text);
  return r.result.value;
}

let cleaned = false;
async function cleanup() {
  if (cleaned) return;
  cleaned = true;
  try {
    ws?.close();
  } catch {
    // already closed
  }
  if (chrome && chrome.exitCode === null) {
    const exited = new Promise((resolve) => chrome.once("exit", resolve));
    chrome.kill();
    await Promise.race([exited, sleep(5000)]);
  }
  try {
    fs.rmSync(PROFILE, { recursive: true, force: true, maxRetries: 10, retryDelay: 300 });
  } catch {
    // reported below
  }
  if (fs.existsSync(PROFILE)) console.error(`Could not remove the temporary browser profile: ${PROFILE}`);
}
process.on("SIGINT", () => {
  void cleanup().then(() => process.exit(130));
});

// Network, console and error capture.
const requests = [];
const byId = new Map();
const consoleApi = [];
const logEntries = [];
const pageErrors = [];
listeners.add((m) => {
  const p = m.params;
  if (m.method === "Network.requestWillBeSent") {
    const r = { url: p.request.url, method: p.request.method, post: p.request.postData || "", t: Date.now(), status: 0, headers: {}, failed: "" };
    requests.push(r);
    byId.set(p.requestId, r);
  } else if (m.method === "Network.responseReceived") {
    const r = byId.get(p.requestId);
    if (r) {
      r.status = p.response.status;
      r.headers = Object.fromEntries(Object.entries(p.response.headers).map(([k, v]) => [k.toLowerCase(), v]));
    }
  } else if (m.method === "Network.loadingFailed") {
    const r = byId.get(p.requestId);
    if (r) r.failed = p.errorText;
  } else if (m.method === "Runtime.consoleAPICalled") {
    consoleApi.push(p.args.map((a) => a.value ?? a.description ?? "").join(" "));
  } else if (m.method === "Log.entryAdded") {
    logEntries.push(`${p.entry.text} ${p.entry.url || ""}`);
  } else if (m.method === "Runtime.exceptionThrown") {
    pageErrors.push(p.exceptionDetails.exception?.description || p.exceptionDetails.text);
  }
});

// Simulated backend outage for chosen API paths (quickstart I5, J4): matching requests fail as if
// the connection were refused.
const blocked = new Set();
listeners.add((m) => {
  if (m.method !== "Fetch.requestPaused") return;
  const hit = [...blocked].some((f) => m.params.request.url.includes(f));
  const command = hit
    ? send("Fetch.failRequest", { requestId: m.params.requestId, errorReason: "ConnectionRefused" })
    : send("Fetch.continueRequest", { requestId: m.params.requestId });
  command.catch(() => {});
});
async function block(fragment) {
  blocked.add(fragment);
  await send("Fetch.enable", { patterns: [...blocked].map((f) => ({ urlPattern: `*${f}*` })) });
}
async function unblockAll() {
  blocked.clear();
  await send("Fetch.disable");
}

// ---------------------------------------------------------------- page helpers

async function viewport(width, height = 900, mobile = false) {
  await send("Emulation.setDeviceMetricsOverride", { width, height, deviceScaleFactor: 1, mobile });
}
async function waitFor(expr, timeout = 15_000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    try {
      if (await ev(expr)) return true;
    } catch {
      // navigating
    }
    await sleep(60);
  }
  return false;
}
async function go(p, { hydrate = true } = {}) {
  const loaded = new Promise((resolve) => {
    const l = (m) => {
      if (m.method === "Page.loadEventFired") {
        listeners.delete(l);
        resolve();
      }
    };
    listeners.add(l);
  });
  await send("Page.navigate", { url: BASE + p });
  await Promise.race([loaded, sleep(20_000)]);
  if (hydrate) await waitFor(`(() => { const b = document.querySelector('form button[type=submit]'); return b ? !b.disabled : true; })()`);
  await sleep(150);
}
/** Navigate and sample the page continuously until `until` holds (or the timeout passes). */
async function navSample(p, sampleExpr, until, timeout = 15_000) {
  const samples = [];
  await send("Page.navigate", { url: BASE + p });
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    try {
      samples.push(await ev(sampleExpr));
      if (await ev(until)) break;
    } catch {
      // between documents
    }
    await sleep(25);
  }
  // The URL can change between the last sample and the `until` check (a client-side replace, as RequireAuth's
  // forceNavigate() does since Feature 002), so take one final sample once the condition holds.
  try {
    samples.push(await ev(sampleExpr));
  } catch {
    // between documents
  }
  return samples;
}
/** Collect distinct values of `expr` until `until` holds. */
async function observe(expr, until, timeout = 15_000) {
  const seen = new Set();
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    try {
      const v = await ev(expr);
      if (v) seen.add(v);
      if (await ev(until)) break;
    } catch {
      // between documents
    }
    await sleep(20);
  }
  return [...seen];
}
async function key(k, { shift = false } = {}) {
  const map = { Tab: [9, "Tab", ""], Enter: [13, "Enter", "\r"], Space: [32, "Space", " "] };
  const [vk, code, text] = map[k];
  const base = { key: k === "Space" ? " " : k, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk, modifiers: shift ? 8 : 0 };
  await send("Input.dispatchKeyEvent", { type: text ? "keyDown" : "rawKeyDown", ...base, text });
  await send("Input.dispatchKeyEvent", { type: "keyUp", ...base });
  await sleep(40);
}
const type = async (text) => {
  await send("Input.insertText", { text });
  await sleep(30);
};
async function centre(findExpr, what) {
  const box = await ev(`(() => { const el = ${findExpr}; if (!el) return null; el.scrollIntoView({block:'center'}); const r = el.getBoundingClientRect(); return {x: r.x + r.width/2, y: r.y + r.height/2}; })()`);
  if (!box) throw new Error(`not found: ${what}`);
  return box;
}
async function mouse(box, clicks = 1) {
  await send("Input.dispatchMouseEvent", { type: "mouseMoved", x: box.x, y: box.y });
  for (let c = 1; c <= clicks; c++) {
    await send("Input.dispatchMouseEvent", { type: "mousePressed", x: box.x, y: box.y, button: "left", clickCount: c });
    await send("Input.dispatchMouseEvent", { type: "mouseReleased", x: box.x, y: box.y, button: "left", clickCount: c });
  }
  await sleep(80);
}
const click = async (selector, clicks = 1) => mouse(await centre(`document.querySelector(${JSON.stringify(selector)})`, selector), clicks);
const clickText = async (selector, text) =>
  mouse(await centre(`[...document.querySelectorAll(${JSON.stringify(selector)})].find(e => e.offsetParent && e.textContent.trim() === ${JSON.stringify(text)})`, `${selector} "${text}"`));
// 2026-12-09 correction: Dashboard, My Profile and Sign Out live in the account avatar menu (shell refinement,
// Increment 4); Sign In lands on /home.
const AVATAR = 'header button[aria-label="Account menu"]';
async function accountMenu(text) {
  if (!(await ev(`document.querySelector(${JSON.stringify(AVATAR)})?.getAttribute('aria-expanded') === 'true'`))) {
    await click(AVATAR);
    await waitFor(`document.querySelector(${JSON.stringify(AVATAR)})?.getAttribute('aria-expanded') === 'true'`);
  }
  await clickText(text === "Sign Out" ? "header button" : "header a", text);
}
const inputByLabel = (label) =>
  `(() => { const l = [...document.querySelectorAll('label')].find(l => l.textContent.trim().startsWith(${JSON.stringify(label)})); return l ? document.getElementById(l.htmlFor) : null; })()`;
async function fill(label, text) {
  await ev(`${inputByLabel(label)}.focus()`);
  await ev(`${inputByLabel(label)}.select()`);
  await type(text);
}
const errorOf = (label) =>
  ev(`(() => { const i = ${inputByLabel(label)}; const ids = (i.getAttribute('aria-describedby')||'').split(' ').filter(Boolean); return ids.map(id => document.getElementById(id)?.textContent || '').join(' | '); })()`);
const statusTexts = async () => (await ev(`[...document.querySelectorAll('[role=status]')].map(s => s.textContent.trim())`)).filter(Boolean);
const activeLabel = () =>
  ev(`(() => { const a = document.activeElement; if (!a) return ''; const l = a.labels?.[0]?.textContent?.trim(); return (a.tagName + ':' + (l || a.getAttribute('aria-label') || a.textContent.trim().slice(0,40) || a.getAttribute('href') || '')).replace(/\\s+/g,' '); })()`);
const focusVisible = `(() => { const s = getComputedStyle(document.activeElement); const oc = s.outlineColor.replace(/\\s/g, ''); return (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0 && oc !== 'rgba(0,0,0,0)' && oc !== 'transparent') || s.boxShadow !== 'none'; })()`;
async function tabOrder(limit = 20) {
  await ev("document.activeElement?.blur(); window.scrollTo(0,0)");
  const order = [];
  const noRing = [];
  for (let i = 0; i < limit; i++) {
    await key("Tab");
    const a = await activeLabel();
    // Placeholders legitimately share names (Messages in the top bar and the sidebar): stop at the cycle start.
    if (!a || a.startsWith("BODY") || a.startsWith("NEXTJS-PORTAL") || a === order[0] || order.length >= 30) break;
    order.push(a);
    if (!(await ev(focusVisible))) noRing.push(a);
  }
  return { order, noRing };
}
/** Wait for finite animations (such as the entrance fade) to finish, so captures show the settled page. */
const settle = () =>
  ev(`Promise.race([Promise.all(document.getAnimations().filter(a => a.effect?.getComputedTiming().iterations !== Infinity).map(a => a.finished.catch(() => null))), new Promise(r => setTimeout(r, 3000))]).then(() => true)`);
async function screenshot(name, { full = false } = {}) {
  if (!SHOTS) return;
  await settle();
  fs.mkdirSync(SHOTS, { recursive: true });
  const params = { format: "png", captureBeyondViewport: full };
  if (full) {
    const m = await send("Page.getLayoutMetrics");
    const size = m.cssContentSize || m.contentSize;
    params.clip = { x: 0, y: 0, width: size.width, height: size.height, scale: 1 };
  }
  const { data } = await send("Page.captureScreenshot", params);
  fs.writeFileSync(path.join(SHOTS, `${name}.png`), Buffer.from(data, "base64"));
}

// API traffic seen by the browser.
const apiReq = (fragment, since = 0, method) =>
  requests.filter((r) => r.t >= since && r.url.startsWith(API) && r.url.includes(fragment) && (!method || r.method === method));
async function waitFinal(fragment, since, { method = "POST", timeout = 20_000 } = {}) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    const done = apiReq(fragment, since, method).filter((r) => (r.status && r.status !== 419) || r.failed);
    if (done.length) return done.at(-1);
    await sleep(50);
  }
  return null;
}

// Dashboard reading.
const dashReady = `location.pathname === '/dashboard' && !!document.querySelector('main dl')`;
const dash = () =>
  ev(`(() => { const rows = {}; for (const d of document.querySelectorAll('main dl > div')) rows[d.querySelector('dt').textContent.trim()] = d.querySelector('dd').innerText.trim().replace(/\\s+/g, ' '); return { path: location.pathname, h1: document.querySelector('main h1')?.textContent.trim().replace(/\\s+/g, ' ') ?? null, rows }; })()`);

async function signInUI(acct) {
  await go("/login");
  await fill("Email address", acct.email);
  await fill("Password", acct.password);
  await slot("login", 25);
  const since = Date.now();
  await click("form button[type=submit]");
  const seen = await observe(`document.querySelector('form button[type=submit]')?.textContent.trim()`, `location.pathname !== '/login'`, 20_000);
  const home = await waitFor(`location.pathname === '/home' && document.querySelector('main h1')?.textContent.trim() === ${JSON.stringify(`Welcome, ${acct.first}!`)}`);
  await accountMenu("Dashboard");
  const ok = home && (await waitFor(dashReady));
  return { since, seen, ok };
}

// Contrast of visible text in the signed-in shell (T116). Backgrounds are composited from ancestor
// background colours; text over the decorative sky band is also checked against each band colour stop.
const CONTRAST = `(() => {
  const cv = document.createElement('canvas'); cv.width = cv.height = 1; const cx = cv.getContext('2d', { willReadFrequently: true });
  const rgba = (c) => { cx.clearRect(0, 0, 1, 1); cx.fillStyle = 'rgba(0,0,0,0)'; cx.fillStyle = c; cx.fillRect(0, 0, 1, 1); const d = cx.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
  const over = (t, b) => { const a = t[3] + b[3] * (1 - t[3]); return a ? [0, 1, 2].map(i => (t[i] * t[3] + b[i] * b[3] * (1 - t[3])) / a).concat(a) : [0, 0, 0, 0]; };
  const lum = (c) => { const [r, g, b] = c.slice(0, 3).map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
  const ratio = (a, b) => { const [h, l] = [lum(a), lum(b)].sort((x, y) => y - x); return (h + 0.05) / (l + 0.05); };
  const bgOf = (el) => { const layers = []; for (let n = el; n; n = n.parentElement) { const c = rgba(getComputedStyle(n).backgroundColor); if (c[3] > 0) layers.push(c); if (c[3] >= 1) break; } let bg = [255, 255, 255, 1]; for (const l of layers.reverse()) bg = over(l, bg); return bg; };
  const sky = document.querySelector('.sky'); const skyRect = sky?.getBoundingClientRect();
  const stops = sky ? (getComputedStyle(sky).backgroundImage.match(/(rgba?|oklch|oklab|lab|lch|color|hsla?)\\([^)]*\\)/g) || []).map(rgba) : [];
  const els = [...document.querySelectorAll('header *, main *')].filter(e => e.offsetParent && !e.closest('.sr-only, .skip-link, [aria-hidden=true]') && [...e.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()));
  return els.map(e => {
    const s = getComputedStyle(e); const r = e.getBoundingClientRect(); const bg = bgOf(e);
    let op = 1; for (let n = e; n; n = n.parentElement) op *= parseFloat(getComputedStyle(n).opacity);
    const tc = rgba(s.color); tc[3] *= op; const fg = over(tc, bg);
    let min = ratio(fg, bg);
    if (skyRect && r.top < skyRect.bottom && r.bottom > skyRect.top) for (const st of stops) { const b2 = over(st, bg); min = Math.min(min, ratio(over(tc, b2), b2)); }
    const size = parseFloat(s.fontSize); const large = size >= 24 || (size >= 18.66 && Number(s.fontWeight) >= 700);
    return { text: e.textContent.trim().slice(0, 28), ratio: Math.round(min * 100) / 100, need: large ? 3 : 4.5 };
  });
})()`;

// ================================================================ profile journey (quickstart M)

const profReady = `location.pathname === '/dashboard/profile' && !!document.querySelector('#personal-heading')`;
const rows = () =>
  ev(`(() => { const out = {}; for (const d of document.querySelectorAll('main dl > div')) out[d.querySelector('dt').textContent.trim()] = d.querySelector('dd').innerText.trim().replace(/\\s+/g, ' '); return out; })()`);
// 2026-12-09: since the approved profile layout (286ff50) the full name and the bio are in the summary card;
// the rows list First/Last/Middle/Suffix separately.
const card = () =>
  ev(`(() => { const ps = [...document.querySelectorAll('section[aria-labelledby=profile-heading] p')]; return { name: ps[0]?.textContent.trim() ?? null, bio: ps[2]?.innerText.trim() ?? null }; })()`);
const NO_BIO = "No short bio yet. Add one with Edit profile.";
const valueOf = (label) => ev(`${inputByLabel(label)}?.value ?? null`);
async function setValue(label, value) {
  await ev(`(() => { const el = ${inputByLabel(label)}; const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype; Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, ${JSON.stringify(value)}); el.dispatchEvent(new Event('input', { bubbles: true })); })()`);
  await sleep(40);
}
const pageProfile = () =>
  ev(`fetch(${JSON.stringify(API + "/api/v1/profile")}, { credentials: 'include', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(async r => ({ status: r.status, cc: r.headers.get('cache-control'), json: await r.json().catch(() => null) }))`);
const overflow = () => ev(`({ sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth })`);
const shot = (name) => screenshot(name, { full: true });
const CONTRAST_ALL = CONTRAST.replace("'header *, main *'", "'header *, nav *, main *'");

async function profileJourney() {
  await viewport(1440, 900);
  const { r } = await apiRegister({ first_name: P.first, last_name: P.last, email: P.email, password: P.password, password_confirmation: P.password });
  rec("setup: fictional profile account registered", r.status === 201, { status: r.status });

  // M1
  const s = await signInUI(P);
  rec("M1 Sign In → /home (Welcome, first name) → account menu Dashboard", s.ok, { seen: s.seen });

  // M2 (account menu; no sidebar item is current on account pages since Increment 4)
  const t0 = Date.now();
  await accountMenu("My Profile");
  const busySeen = await observe(`document.querySelector('main [aria-busy=true]') ? 'busy' : (document.querySelector('#personal-heading') ? 'ready' : '')`, profReady);
  // Feature 002 supersession row 5 (ui-routes §3): the workspace switcher marks the current workspace with
  // aria-current="true"; "no stale aria-current" concerns page highlights, so only aria-current="page" is counted.
  const m2 = await ev(`({ path: location.pathname, h1: document.querySelector('main h1')?.textContent.trim(), current: document.querySelectorAll('nav [aria-current="page"]').length, title: document.title, robots: document.querySelector('meta[name=robots]')?.content })`);
  rec("M2 My Profile from the account menu (loading then page; no stale aria-current; title; noindex)", m2.path === "/dashboard/profile" && m2.h1 === "My Profile" && m2.current === 0 && m2.title === "My Profile · BrightPath" && /noindex/.test(m2.robots || ""), { ...m2, busySeen, getMs: Date.now() - t0 });

  // M3
  const v = await rows();
  const c3 = await card();
  rec(
    "M3 view: names, Not provided, read-only account info",
    c3.name === "Ana Reyes" && c3.bio === NO_BIO && v["First name"] === "Ana" && v["Last name"] === "Reyes" && v["Middle name"] === "Not provided" && v.Suffix === "Not provided" && v["Display name"] === "Not provided" && v["Mobile number"] === "Not provided" && v.Email === P.email && v["Email verification"] === "Not verified" && v["Account status"] === "Active" && /\d{4}/.test(v["Member since"] || ""),
    { rows: v, card: c3 },
  );
  await shot("profile-view-1440");

  // M10 Cancel
  await clickText("main button", "Edit profile");
  await sleep(200);
  const focusOnEdit = await activeLabel();
  await setValue("First name", "Cancelled Name");
  const sinceCancel = Date.now();
  await clickText("main button", "Cancel");
  await sleep(400);
  const afterCancel = await rows();
  const focusAfterCancel = await activeLabel();
  rec(
    "M10 Cancel discards edits, sends no PATCH, focus returns to Edit profile (first field focused on edit)",
    afterCancel["First name"] === "Ana" && (await card()).name === "Ana Reyes" && apiReq("/api/v1/profile", sinceCancel, "PATCH").length === 0 && focusAfterCancel.includes("Edit profile") && focusOnEdit.startsWith("INPUT:First name"),
    { focusOnEdit, focusAfterCancel, firstName: afterCancel["First name"] },
  );

  // M9 invalid input (client checks; the server's 422 rules are covered by PHPUnit), with the lost-click
  // regression: focus is in an edited field and Save is pressed once where it is on screen, page at scroll 0.
  // Before the 2026-12-09 fix, the press blurred the field, its error appeared above Save and pushed it down
  // ~27 px before release, so the click landed on the form and nothing was validated. The viewport is tall
  // enough for Save to be visible without scrolling; scrolling it into view would let scroll anchoring hide
  // the shift. The 120 ms press is a human-length click, not a wait for the page.
  await viewport(1440, 1300);
  await clickText("main button", "Edit profile");
  await sleep(200);
  await ev("window.scrollTo(0, 0)");
  await setValue("First name", "");
  await setValue("Mobile number", "12345");
  await setValue("Short bio", "x".repeat(501));
  await ev(`${inputByLabel("Short bio")}.focus()`);
  const sinceInvalid = Date.now();
  await ev(`(() => { window.__submits = 0; document.querySelector('main form').addEventListener('submit', () => window.__submits++, true); return true; })()`);
  const saveRect = `(() => { const r = document.querySelector('main form button[type=submit]').getBoundingClientRect(); return { x: r.x + r.width / 2, y: r.y + r.height / 2, top: Math.round(r.top), bottom: Math.round(r.bottom), inView: r.top >= 0 && r.bottom <= innerHeight, scrollY }; })()`;
  const hitAt = (p) => `(() => { const e = document.elementFromPoint(${p.x}, ${p.y}); return (e?.closest('button')?.textContent.trim() ?? e?.tagName) + ''; })()`;
  const before = await ev(saveRect);
  const activeBefore = await activeLabel();
  await send("Input.dispatchMouseEvent", { type: "mouseMoved", x: before.x, y: before.y });
  await send("Input.dispatchMouseEvent", { type: "mousePressed", x: before.x, y: before.y, button: "left", clickCount: 1 });
  await sleep(120);
  const pressed = await ev(saveRect);
  const hitAtRelease = await ev(hitAt(before));
  await send("Input.dispatchMouseEvent", { type: "mouseReleased", x: before.x, y: before.y, button: "left", clickCount: 1 });
  await sleep(300);
  const submits = await ev("window.__submits");
  const e = { first: await errorOf("First name"), mobile: await errorOf("Mobile number"), bio: await errorOf("Short bio") };
  const kept = { first: await valueOf("First name"), mobile: await valueOf("Mobile number"), bioLen: (await valueOf("Short bio"))?.length };
  const focusInvalid = await activeLabel();
  const shift = pressed.top - before.top;
  rec(
    "M9 invalid input + lost-click regression: one press/release on Save at scroll 0 submits once, shows every field error, focuses First name, keeps entries, sends nothing",
    before.inView && before.scrollY === 0 && activeBefore.startsWith("TEXTAREA:Short bio") && hitAtRelease === "Save changes" && submits === 1 && e.first.includes("Enter your first name.") && e.mobile.includes("Philippine mobile number") && e.bio.includes("500 characters or fewer") && focusInvalid.startsWith("INPUT:First name") && kept.mobile === "12345" && kept.bioLen === 501 && apiReq("/api/v1/profile", sinceInvalid, "PATCH").length === 0,
    { submits, shiftPx: shift, hitAtRelease, activeBefore, before: { top: before.top, scrollY: before.scrollY, inView: before.inView }, e, kept, focusInvalid },
  );
  await shot("profile-invalid-1440");
  await viewport(1440, 900);

  // M4 + M5 save (double activation must send one PATCH)
  await setValue("First name", "María José");
  await setValue("Middle name", "Santos");
  await setValue("Last name", "Reyes");
  await setValue("Suffix", "Jr.");
  await setValue("Display name", "Majo");
  await setValue("Short bio", "Learning guitar.\nAlso calculus.");
  await setValue("Mobile number", "0917-123-4567");
  const sinceSave = Date.now();
  const box = await centre(`document.querySelector('main form button[type=submit]')`, "save");
  await mouse(box, 2);
  const labels = await observe(`document.querySelector('main form button[type=submit]')?.textContent.trim()`, `!document.querySelector('main form')`, 20_000);
  const final = await waitFinal("/api/v1/profile", sinceSave, { method: "PATCH" });
  await waitFor(`!!document.querySelector('#personal-heading') && !document.querySelector('main form')`);
  await sleep(200);
  const saved = await rows();
  const c5 = await card();
  const status = await statusTexts();
  const focusSaved = await activeLabel();
  rec(
    "M5 save: busy label, one PATCH (double activation ignored), success message, backend values shown, focus on Edit profile",
    labels.includes("Saving…") && final?.status === 200 && apiReq("/api/v1/profile", sinceSave, "PATCH").length === 1 && status.includes("Your profile was saved.") && c5.name === "María José Santos Reyes Jr." && saved["First name"] === "María José" && saved["Middle name"] === "Santos" && saved["Last name"] === "Reyes" && saved.Suffix === "Jr." && saved["Display name"] === "Majo" && saved["Mobile number"] === "+63 917 123 4567 Not verified" && c5.bio === "Learning guitar.\nAlso calculus." && focusSaved.includes("Edit profile"),
    { labels, patches: apiReq("/api/v1/profile", sinceSave, "PATCH").length, status, saved, card: c5, focusSaved },
  );
  await shot("profile-saved-1440");

  // M6 persistence through the API with the browser session
  const api = await pageProfile();
  rec(
    "M6 persistence: GET /api/v1/profile returns the saved, normalized values with no-store",
    api.status === 200 && api.json?.data?.profile?.first_name === "María José" && api.json.data.profile.mobile_number === "+639171234567" && api.json.data.profile.bio === "Learning guitar.\nAlso calculus." && /no-store/.test(api.cc || ""),
    { status: api.status, profile: api.json?.data?.profile, cc: api.cc },
  );

  // M7 dashboard reflects the change without reload
  // The header now shows initials; the account menu shows the full name.
  await click(AVATAR);
  await sleep(150);
  const headerName = await ev(`(() => { const p = document.getElementById(document.querySelector(${JSON.stringify(AVATAR)}).getAttribute('aria-controls')); return { name: p.querySelector('p')?.textContent.trim(), initials: document.querySelector(${JSON.stringify(AVATAR)}).textContent.trim() }; })()`);
  await accountMenu("Dashboard");
  await waitFor(dashReady);
  const d = await dash();
  rec("M7 dashboard greeting, Name row and account menu (name, initials) use the new first name without reload", headerName.name === "María José Reyes" && headerName.initials === "MR" && d.h1 === "Welcome, María José" && d.rows.Name === "María José Reyes", { headerName, h1: d.h1, name: d.rows.Name });

  // M8 refresh keeps values
  await go("/dashboard/profile", { hydrate: false });
  await waitFor(profReady);
  const refreshed = await rows();
  const c8 = await card();
  rec("M8 refresh: saved values remain", c8.name === "María José Santos Reyes Jr." && c8.bio === "Learning guitar.\nAlso calculus." && refreshed["Display name"] === "Majo", { rows: refreshed, card: c8 });

  // Privacy: nothing in Web Storage or IndexedDB
  const storage = await ev(`(async () => ({ ls: localStorage.length, ss: sessionStorage.length, dump: JSON.stringify({ ...localStorage }) + JSON.stringify({ ...sessionStorage }), idb: (await indexedDB.databases()).length }))()`);
  rec("Privacy: no profile data in localStorage, sessionStorage or IndexedDB", storage.ls === 0 && storage.ss === 0 && storage.idb === 0 && !storage.dump.includes("Majo"), storage);

  // Network failure while saving: values kept, no automatic retry, manual retry works
  await clickText("main button", "Edit profile");
  await sleep(200);
  await setValue("Short bio", "Offline test");
  await block("/api/v1/profile");
  const sinceOffline = Date.now();
  await click("main form button[type=submit]");
  await waitFor(`[...document.querySelectorAll('[role=status]')].some(s => s.textContent.includes("couldn't confirm"))`, 20_000);
  await sleep(1500);
  const offline = { notice: await statusTexts(), bio: await valueOf("Short bio"), attempts: apiReq("/api/v1/profile", sinceOffline, "PATCH").length, editing: await ev(`!!document.querySelector('main form')`) };
  await unblockAll();
  const sinceRetry = Date.now();
  await click("main form button[type=submit]");
  const retried = await waitFinal("/api/v1/profile", sinceRetry, { method: "PATCH" });
  await waitFor(`!document.querySelector('main form')`);
  rec(
    "Network failure: uncertain-outcome message, entries kept, no automatic retry; manual save succeeds",
    offline.notice.some((n) => n.includes("couldn't confirm")) && offline.bio === "Offline test" && offline.editing && offline.attempts <= 1 && retried?.status === 200 && (await card()).bio === "Offline test",
    { ...offline, retry: retried?.status },
  );

  // M11 responsive (and edit mode) at 320, 375, 1440
  const bad = [];
  for (const [w, mobile] of [[320, true], [375, true], [1440, false]]) {
    await viewport(w, 900, mobile);
    await go("/dashboard/profile", { hydrate: false });
    await waitFor(profReady);
    const o1 = await overflow();
    await shot(`profile-view-${w}`);
    await clickText("main button", "Edit profile");
    await sleep(250);
    const o2 = await overflow();
    const actions = await ev(`(() => { const cw = document.documentElement.clientWidth; return [...document.querySelectorAll('main form button')].every(b => { const r = b.getBoundingClientRect(); return r.left >= 0 && r.right <= cw && r.width >= 44 && r.height >= 40; }); })()`);
    await shot(`profile-edit-${w}`);
    if (o1.sw > o1.cw || o2.sw > o2.cw || !actions) bad.push(`@${w} view ${JSON.stringify(o1)} edit ${JSON.stringify(o2)} actions ${actions}`);
    await clickText("main button", "Cancel");
  }
  rec("M11 responsive: no horizontal overflow in view and edit mode at 320, 375, 1440; actions inside viewport", bad.length === 0, bad.join("; ") || "ok");

  // Keyboard order, focus visibility, structure and contrast at 1440
  await viewport(1440, 900);
  await go("/dashboard/profile", { hydrate: false });
  await waitFor(profReady);
  const { order, noRing } = await tabOrder();
  const idx = (s) => order.findIndex((a) => a.includes(s));
  rec(
    "Keyboard order: skip → home → Account menu → Home → Discover Coaches → … → Edit profile; focus visible on each",
    idx("Skip to content") === 0 && idx("BrightPath home") > 0 && idx("Account menu") > idx("BrightPath home") && idx("Home") > idx("Account menu") && idx("Discover Coaches") > idx("Home") && idx("Edit profile") > idx("Discover Coaches") && noRing.length === 0,
    { order, noRing },
  );
  // Feature 002 supersession row 5 (spec "Feature 001 Contract Supersession"; FR-071 to FR-075): the shell gained a
  // Learner/Coach switcher, its own labelled nav ("Switch workspace"), so the first <nav> is no longer the sidebar, and
  // the sidebar nav is now named for its workspace ("Learner workspace" here). Every nav must still be labelled, and the
  // sidebar nav must still exist with its label: the check moves from the first nav to the named ones.
  const structure = await ev(`({ h1: document.querySelectorAll('main h1').length, h2: [...document.querySelectorAll('main h2')].map(h => h.textContent.trim()), navLabels: [...document.querySelectorAll('nav')].map(n => n.getAttribute('aria-label')) })`);
  rec(
    "Structure: one h1, Personal information and Account information sections, labelled nav (F002 supersession row 5: switcher + Learner workspace nav)",
    structure.h1 === 1 && structure.h2.join("|") === "Personal information|Account information" && structure.navLabels.length > 0 && structure.navLabels.every((l) => !!l && l.trim().length > 0) && structure.navLabels.includes("Switch workspace") && structure.navLabels.includes("Learner workspace"),
    structure,
  );
  await clickText("main button", "Edit profile");
  await sleep(250);
  const labelled = await ev(`[...document.querySelectorAll('main form input, main form textarea')].every(el => el.labels?.length === 1 && el.labels[0].textContent.trim().length > 0)`);
  rec("Edit form: every input and the textarea has exactly one visible label", labelled, { labelled });
  for (const [w, mobile] of [[1440, false], [375, true]]) {
    await viewport(w, 900, mobile);
    await settle();
    const c = await ev(CONTRAST_ALL);
    const failing = c.filter((x) => x.ratio < x.need);
    rec(`Contrast @${w} in edit mode incl. nav (WCAG AA, computed)`, c.length > 5 && failing.length === 0, failing.length ? failing : `${c.length} text elements, min ${Math.min(...c.map((x) => x.ratio))}`);
  }
  await viewport(1440, 900);
  await clickText("main button", "Cancel");

  // M13 clear optional fields
  await clickText("main button", "Edit profile");
  await sleep(200);
  for (const label of ["Middle name", "Suffix", "Short bio", "Mobile number"]) await setValue(label, "");
  await setValue("Display name", "   ");
  const sinceClear = Date.now();
  await click("main form button[type=submit]");
  const cleared = await waitFinal("/api/v1/profile", sinceClear, { method: "PATCH" });
  await waitFor(`!document.querySelector('main form')`);
  const c13 = await rows();
  const k13 = await card();
  const apiCleared = await pageProfile();
  const p13 = apiCleared.json?.data?.profile ?? {};
  rec(
    "M13 clearing optional fields: shown as Not provided, stored as null",
    cleared?.status === 200 && k13.name === "María José Reyes" && k13.bio === NO_BIO && c13["Middle name"] === "Not provided" && c13.Suffix === "Not provided" && c13["Display name"] === "Not provided" && c13["Mobile number"] === "Not provided" && [p13.middle_name, p13.suffix, p13.display_name, p13.bio, p13.mobile_number].every((x) => x === null),
    { rows: c13, card: k13, profile: p13 },
  );

  // M12 Sign Out (account menu), then protected access is denied
  const m12Since = Date.now();
  await accountMenu("Sign Out");
  const m12Login = await waitFor(`location.pathname === '/login'`, 20_000);
  const m12Diag = { reachedLogin: m12Login, logout: apiReq("/api/v1/auth/logout", m12Since, "POST").map((r) => r.status) };
  const samples = await navSample("/dashboard/profile", `({ path: location.pathname, leak: (document.body?.innerText ?? '').includes(${JSON.stringify(P.email)}) || (document.body?.innerText ?? '').includes('María José') })`, `location.pathname === '/login'`);
  const after = await pageProfile();
  rec(
    "M12 Sign Out → /login; /dashboard/profile redirects to /login without showing data; API 401",
    samples.at(-1)?.path === "/login" && !samples.some((x) => x.leak) && after.status === 401,
    { finalPath: samples.at(-1)?.path, leaks: samples.filter((x) => x.leak).length, api: after.status, ...m12Diag, samples: samples.length, me: apiReq("/api/v1/auth/me", m12Since, "GET").map((r) => r.status ?? (r.failed ? "failed" : "pending")), main: await ev(`document.querySelector('main')?.innerText.slice(0, 160) ?? null`) },
  );

  rec("No uncaught page errors during the journey", pageErrors.length === 0, pageErrors.slice(0, 3));
}

// ---------------------------------------------------------------- run
let devtoolsPort = 0;
const started = Date.now();
try {
  chrome = spawn(BROWSER, ["--headless=new", "--remote-debugging-port=0", `--user-data-dir=${PROFILE}`, "--no-first-run", "--no-default-browser-check", "--disable-extensions", "--disable-sync", "--disable-background-networking", "about:blank"], { stdio: "ignore" });
  for (let i = 0; i < 80 && !devtoolsPort; i++) {
    try {
      devtoolsPort = Number(fs.readFileSync(path.join(PROFILE, "DevToolsActivePort"), "utf8").split("\n")[0]);
    } catch {}
    if (!devtoolsPort) await sleep(250);
  }
  let target = null;
  for (let i = 0; i < 40 && !target; i++) {
    try {
      target = (await (await fetch(`http://127.0.0.1:${devtoolsPort}/json/list`)).json()).find((t) => t.type === "page");
    } catch {}
    if (!target) await sleep(250);
  }
  ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((resolve, reject) => {
    ws.addEventListener("open", resolve, { once: true });
    ws.addEventListener("error", reject, { once: true });
  });
  ws.addEventListener("message", (event) => {
    const m = JSON.parse(event.data);
    if (m.id && pending.has(m.id)) {
      const p = pending.get(m.id);
      pending.delete(m.id);
      clearTimeout(p.timer);
      if (m.error) p.reject(new Error(m.error.message));
      else p.resolve(m.result);
    } else if (m.method) for (const l of [...listeners]) l(m);
  });
  for (const d of ["Page", "Runtime", "Network", "Log", "DOM"]) await send(`${d}.enable`);
  console.log(`BrightPath profile journey — run ${RUN} · account ${P.email}\n`);
  await profileJourney();
} catch (e) {
  rec("SCRIPT ERROR", false, e?.stack || String(e));
} finally {
  for (const r of results) console.log(`${r.pass ? "PASS" : "FAIL"}  ${r.id}\n      ${r.detail}`);
  const failed = results.filter((r) => !r.pass);
  console.log(`\nSUMMARY: ${results.length - failed.length}/${results.length} passed in ${Math.round((Date.now() - started) / 1000)} s (run ${RUN})`);
  await cleanup();
  process.exitCode = failed.length ? 1 : 0;
}
