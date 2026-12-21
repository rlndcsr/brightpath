// BrightPath — Feature 001, Increment 2: browser and HTTP verification harness (OD-5, task T112).
//
// Drives a headless Chromium-based browser over the DevTools Protocol with Node's built-in WebSocket
// and fetch (Node 22 or later; no dependencies), against a running frontend and backend:
//
//   backend/scripts/browser-test-backend.ps1 -Start …  (the isolated instance: http://127.0.0.1:3001 and :8001;
//                                                       Feature 003 T038, the only endpoints accepted)
//   frontend/:  node scripts/verify-auth.mjs --browser "<path to Chrome, Chromium or Edge>"
//
// Options (or environment variables):
//   --browser <path>      VERIFY_BROWSER       browser executable (required)
//   --base <url>          VERIFY_BASE_URL      frontend origin (only http://127.0.0.1:3001)
//   --api <url>           VERIFY_API_URL       backend origin (only http://127.0.0.1:8001)
//   --screenshots <dir>   VERIFY_SCREENSHOTS   optional directory for screenshots (none by default)
//
// Safety:
// - Every run creates new fictional accounts (example.com addresses, unique run ID). It never deletes
//   or edits database rows; the accounts remain in brightpath_browser_test until its next guarded reset.
// - It never prints passwords or cookie values (all details pass through a redaction step).
// - The browser profile is created in the OS temporary directory and removed on exit.
// - It respects the backend rate limits by pacing itself and waits out the sign-in lockout it triggers
//   (quickstart G3), so a full run takes a few minutes.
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
const MARK = `pw${RUN}`; // appears only inside passwords; searched for in URLs, storage, cookies and console
const OD3 = "This email address cannot be used to create an account. If you already have an account, please sign in.";
const A = {
  first: "María José",
  last: "Dela Cruz",
  typed: `  Demo.User+${RUN}@Example.COM `,
  email: `demo.user+${RUN}@example.com`,
  password: `Tala ${MARK} bituin ñ`, // spaces and ñ (quickstart F6)
};
const B = { first: "Lia", last: "Santos", email: `demo.b+${RUN}@example.com`, password: `Ilog ${MARK} bundok 2026` };
const C_PASSWORD = `Kahoy ${MARK} ulan 7`;

// ---------------------------------------------------------------- results (redacted)

const results = [];
const secrets = new Set([MARK, A.password, B.password, C_PASSWORD]);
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
      // The navigation can complete between the sample above and this check. Record the settled state too, so
      // the last sample reflects the page that satisfied `until` (Increment 3 final review: I2/G6 race).
      if (await ev(until)) {
        samples.push(await ev(sampleExpr));
        break;
      }
    } catch {
      // between documents
    }
    await sleep(25);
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
  const map = { Tab: [9, "Tab", ""], Enter: [13, "Enter", "\r"], Space: [32, "Space", " "], Escape: [27, "Escape", ""] };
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
/**
 * Signed-in workspace: Dashboard, My Profile and Sign Out live in the account avatar menu (workspace shell
 * refinement 2026-12-08, Increment 4). Opens the menu if it is closed, then clicks the named item.
 */
const AVATAR = 'header button[aria-label="Account menu"]';
async function accountMenu(text) {
  if (!(await ev(`document.querySelector(${JSON.stringify(AVATAR)})?.getAttribute('aria-expanded') === 'true'`))) {
    await click(AVATAR);
    await waitFor(`document.querySelector(${JSON.stringify(AVATAR)})?.getAttribute('aria-expanded') === 'true'`);
  }
  await clickText(text === "Sign Out" ? "header button" : "header a", text);
}
const focus = (sel) => ev(`document.querySelector(${JSON.stringify(sel)}).focus()`);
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
    if (!a || a.startsWith("BODY") || a.startsWith("NEXTJS-PORTAL") || order.includes(a)) break;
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

// Cookies (values are never printed; they are added to the redaction set).
async function apiCookies() {
  const { cookies } = await send("Network.getCookies", { urls: [`${API}/`] });
  for (const c of cookies) secrets.add(c.value);
  return cookies;
}
const sessionCookie = (cs) => cs.find((c) => c.httpOnly && !c.name.startsWith("remember_"));
const rememberCookie = (cs) => cs.find((c) => c.name.startsWith("remember_web_"));
const xsrfCookie = (cs) => cs.find((c) => c.name === "XSRF-TOKEN");
const flags = (c) =>
  c ? { name: c.name.startsWith("remember_web_") ? "remember_web_*" : c.name, httpOnly: c.httpOnly, sameSite: c.sameSite ?? "(unset)", days: c.expires > 0 ? Math.round(((c.expires * 1000 - Date.now()) / 86_400_000) * 100) / 100 : "session" } : null;
/**
 * Wait until no backend request is in flight. A late response re-sends the session cookie of a still
 * valid session (correct Laravel behaviour), which would silently undo a cookie deletion in a test.
 */
async function apiIdle(timeout = 15_000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    // CORS preflights are excluded: DevTools does not always report a response for them.
    if (!requests.some((r) => r.url.startsWith(API) && r.method !== "OPTIONS" && !r.status && !r.failed)) return true;
    await sleep(100);
  }
  return false;
}
const deleteCookie = async (name) => {
  await apiIdle();
  await send("Network.deleteCookies", { name, url: `${API}/` });
};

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
const dashShows = (d, acct) =>
  d.path === "/dashboard" &&
  d.h1 === `Welcome, ${acct.first}` &&
  d.rows.Name === `${acct.first} ${acct.last}` &&
  d.rows.Email === acct.email &&
  d.rows["Account status"] === "Active" &&
  (d.rows["Email verification"] ?? "").startsWith("Not verified");
// Increment 4: Sign In and Sign Up land on /home (contracts/ui-routes.md). The landing is checked (path and the
// account's own first name), then the unchanged account-data checks run on /dashboard.
const homeReady = `location.pathname === '/home' && /^Welcome, /.test(document.querySelector('main h1')?.textContent ?? '')`;
async function landHomeThenDashboard(acct) {
  const home = (await waitFor(homeReady)) && (await ev(`document.querySelector('main h1')?.textContent.trim().replace(/\\s+/g, ' ')`)) === `Welcome, ${acct.first}!`;
  await go("/dashboard", { hydrate: false });
  const dashOk = await waitFor(dashReady);
  return home && dashOk;
}
const privacySample = (email) =>
  `({ path: location.pathname, painted: (document.body?.innerText ?? '').includes(${JSON.stringify(email)}) || /Welcome, /.test(document.querySelector('main h1')?.textContent ?? ''), busy: !!document.querySelector('main [aria-busy=true]') })`;

async function signInUI(acct, { email = acct.email, remember = false, beforeSubmit } = {}) {
  await go("/login");
  await fill("Email address", email);
  await fill("Password", acct.password);
  if (remember) await click("form input[type=checkbox]");
  if (beforeSubmit) await beforeSubmit();
  await slot("login", 25);
  const since = Date.now();
  await click("form button[type=submit]");
  const seen = await observe(`document.querySelector('form button[type=submit]')?.textContent.trim()`, `location.pathname !== '/login'`, 20_000);
  const ok = await landHomeThenDashboard(acct);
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

// ---------------------------------------------------------------- checks

async function httpChecks() {
  const jar = new Jar();
  const h1 = await http("GET", "/sanctum/csrf-cookie", { jar });
  const names = [...jar.cookies.keys()];
  rec(
    "H1 csrf-cookie: 204, XSRF-TOKEN + session cookie, CORS for the frontend origin",
    h1.status === 204 && names.includes("XSRF-TOKEN") && names.length >= 2 && h1.headers.get("access-control-allow-origin") === BASE && h1.headers.get("access-control-allow-credentials") === "true",
    { status: h1.status, cookies: names, acao: h1.headers.get("access-control-allow-origin"), acac: h1.headers.get("access-control-allow-credentials") },
  );
  rec("H1b Retry-After exposed to the frontend (CORS)", /retry-after/i.test(h1.headers.get("access-control-expose-headers") || ""), h1.headers.get("access-control-expose-headers") || "(none)");

  const h2 = await http("POST", "/api/v1/auth/login", { jar, body: { email: `nobody+${RUN}@example.com`, password: "not-a-real-password" }, xsrf: false });
  rec("H2 POST /login with cookies but no X-XSRF-TOKEN → 419", h2.status === 419, { status: h2.status, message: h2.json?.message });

  const preflight = (origin) =>
    fetch(`${API}/api/v1/auth/login`, {
      method: "OPTIONS",
      headers: { Origin: origin, "Access-Control-Request-Method": "POST", "Access-Control-Request-Headers": "content-type,x-xsrf-token" },
    });
  const EVIL = "http://evil.localhost:5555";
  const evil = await preflight(EVIL);
  const good = await preflight(BASE);
  // With a single allowed origin, Laravel's CORS handler always answers with that configured origin,
  // never the requester's; a browser at a foreign origin therefore refuses the response. The property
  // checked is that the foreign origin (or a wildcard) is never granted.
  const evilAcao = evil.headers.get("access-control-allow-origin");
  rec(
    "H4 CORS preflight: foreign origin never granted (no echo, no wildcard); frontend origin allowed with credentials",
    evilAcao !== EVIL && evilAcao !== "*" && good.headers.get("access-control-allow-origin") === BASE && good.headers.get("access-control-allow-credentials") === "true",
    { evilOriginGets: evilAcao ?? "(none)", good: good.headers.get("access-control-allow-origin"), goodMethods: good.headers.get("access-control-allow-methods") },
  );

  const me = await http("GET", "/api/v1/auth/me");
  const cc = me.headers.get("cache-control") || "";
  rec("H6 /me as guest: 401 JSON with Cache-Control no-store + private", me.status === 401 && /no-store/.test(cc) && /private/.test(cc) && typeof me.json?.message === "string", { status: me.status, cacheControl: cc, message: me.json?.message });

  const user = await http("GET", "/api/user");
  rec("Route inventory: Laravel's default /api/user is absent", user.status === 404, `status=${user.status}`);
}

async function freshProfileCheck() {
  await viewport(1440, 900);
  await send("Emulation.setCPUThrottlingRate", { rate: 6 });
  const samples = await navSample("/dashboard", privacySample(A.email), `location.pathname === '/login'`, 25_000);
  await send("Emulation.setCPUThrottlingRate", { rate: 1 });
  rec(
    "I2 fresh profile: /dashboard → /login, no account data painted (CPU 6× slowdown)",
    samples.at(-1)?.path === "/login" && !samples.some((s) => s.painted),
    `samples=${samples.length} skeletonSeen=${samples.some((s) => s.busy)} final=${samples.at(-1)?.path}`,
  );
  // Increment 4: the new protected routes behave the same for guests.
  const i2b = [];
  for (const p of ["/home", "/discover", "/dashboard/profile"]) {
    const s = await navSample(p, privacySample(A.email), `location.pathname === '/login'`, 20_000);
    i2b.push({ route: p, final: s.at(-1)?.path, painted: s.some((x) => x.painted) });
  }
  rec("I2b guest: /home, /discover and /dashboard/profile → /login, no account data painted", i2b.every((x) => x.final === "/login" && !x.painted), i2b);
}

async function increment1Regression() {
  const since = Date.now();
  await viewport(1440, 900);

  // A. Sign Up page
  await go("/signup");
  const a1 = await ev(`({
    h1: document.querySelector('h1')?.textContent.trim(),
    labels: [...document.querySelectorAll('label')].map(l => l.textContent.trim().replace(/\\s+/g,' ')),
    google: !!document.querySelector('button[type=button]') && document.body.innerText.includes('Continue with Google'),
    submit: document.querySelector('form button[type=submit]')?.textContent.trim(),
    signInLink: !!document.querySelector('main a[href="/login"]'),
    siteNav: !!document.querySelector('nav[aria-label=Main]'), footer: !!document.querySelector('footer'),
    forbidden: document.querySelectorAll('input[type=date],input[type=tel],select,input[type=radio]').length,
    roleWords: /\\b(learner or coach|i am a|role)\\b/i.test(document.querySelector('form').innerText),
    title: document.title,
  })`);
  rec("A1 page content", a1.h1 === "Create your account" && a1.labels.length === 6 && a1.google && a1.submit === "Create Account" && a1.signInLink && !a1.siteNav && !a1.footer && a1.forbidden === 0 && !a1.roleWords, a1);
  rec("D7 title /signup", a1.title === "Sign Up · BrightPath", a1.title);

  await focus("form button[type=submit]");
  await key("Enter");
  await sleep(150);
  const a2 = await ev(`({ invalid: document.querySelectorAll('[aria-invalid=true]').length, active: document.activeElement.labels?.[0]?.textContent.trim() })`);
  rec("A2 empty submit errors + focus first field, no request", a2.invalid === 6 && a2.active === "First name" && (await statusTexts()).length === 0, a2);
  rec("FR-014 error association (first name)", (await errorOf("First name")).includes("Enter your first name."), await errorOf("First name"));

  await go("/signup");
  await fill("First name", "   ");
  await key("Tab");
  rec("A3 whitespace name → error", (await errorOf("First name")).includes("Enter your first name."), await errorOf("First name"));
  rec("FR-013 untouched field shows no error", !(await errorOf("Last name")).includes("Enter"), (await errorOf("Last name")) || "none");

  let a4ok = true;
  const a4 = [];
  for (const n of ["María José", "Dela Cruz", "O'Neil", "Sto. Tomas", "Ñino"]) {
    await fill("First name", n);
    await key("Tab");
    const e = await errorOf("First name");
    if (e.includes("first name")) a4ok = false;
    a4.push(`${n}:${e || "ok"}`);
  }
  rec("A4 diverse names accepted", a4ok, a4.join(", "));

  await fill("First name", "x".repeat(101));
  const nameLen = await ev(`${inputByLabel("First name")}.value.length`);
  rec("A5 name capped at 100", nameLen === 100, `length=${nameLen}`);

  const a6 = [];
  for (const e of ["maria@", "maria.example.com", "maria@example."]) {
    await fill("Email address", e);
    await key("Tab");
    a6.push((await errorOf("Email address")).includes("like name@example.com"));
  }
  rec("A6 malformed emails rejected", a6.every(Boolean), a6);
  await fill("Email address", "  maria@example.com  ");
  await key("Tab");
  rec("A7 padded email accepted", !(await errorOf("Email address")).includes("Enter"), (await errorOf("Email address")) || "none");
  const long = `${"a".repeat(64)}@${"b".repeat(186)}.com`; // 255 characters
  await fill("Email address", `${long}c`);
  const emailLen = await ev(`${inputByLabel("Email address")}.value.length`);
  await key("Tab");
  rec("A8 email capped at 255 (Increment 2 limit) and accepted", emailLen === 255 && long.length === 255 && !(await errorOf("Email address")).includes("Enter"), `length=${emailLen}`);

  // A9 (updated for Increment 2): the 12-character minimum now applies.
  await fill("Password", "a");
  await key("Tab");
  rec("A9 short password → 12-character minimum error", (await errorOf("Password")).includes("Use at least 12 characters."), await errorOf("Password"));

  await fill("Password", "abcdefghijkl");
  await key("Tab");
  await fill("Confirm password", "abcdefghijkm");
  await key("Tab");
  rec("A10 mismatch error", (await errorOf("Confirm password")).includes("Passwords don't match"), await errorOf("Confirm password"));
  await fill("Password", "abcdefghijkm");
  await sleep(80);
  rec("A11 mismatch clears live", !(await errorOf("Confirm password")).includes("match"), (await errorOf("Confirm password")) || "cleared");

  const pw = inputByLabel("Password");
  const cpw = inputByLabel("Confirm password");
  await click(`button[aria-label="Show password"]`);
  const a12 = await ev(`({ type: ${pw}.type, label: document.querySelector('button[aria-controls="' + ${pw}.id + '"]').getAttribute('aria-label'), confirmType: ${cpw}.type })`);
  rec("A12 password toggle", a12.type === "text" && a12.label === "Hide password" && a12.confirmType === "password", a12);
  await click(`button[aria-label="Show password confirmation"]`);
  const a13 = await ev(`({ c: ${cpw}.type, p: ${pw}.type })`);
  rec("A13 confirm toggle independent", a13.c === "text" && a13.p === "text", a13);
  await focus(`button[aria-label="Hide password"]`);
  await key("Space");
  rec("FR-017 toggle operable by keyboard", (await ev(`${pw}.type`)) === "password", await ev(`${pw}.type`));

  await go("/signup");
  const urlBefore = await ev("location.href");
  // Only page targets count: background targets (workers) come and go on their own.
  const pageCount = async () => (await (await fetch(`http://127.0.0.1:${devtoolsPort}/json/list`)).json()).filter((t) => t.type === "page").length;
  const tabsBefore = await pageCount();
  await click("main button[type=button]");
  await sleep(250);
  const a16 = await statusTexts();
  const tabsAfter = await pageCount();
  rec("A16 Google notice only, no popup", a16.length === 1 && a16[0].startsWith("Google sign-in isn't available yet") && tabsAfter <= tabsBefore && (await ev("location.href")) === urlBefore, { a16, pagesBefore: tabsBefore, pagesAfter: tabsAfter });

  const hrefs = await ev(`[...document.querySelectorAll('form label a')].map(a => a.getAttribute('href'))`);
  const tabs = await ev(`[...document.querySelectorAll('form label a')].map(a => a.target + '|' + a.rel + '|' + a.textContent.includes('(opens in a new tab)'))`);
  rec("A17a terms/privacy open in a new tab, announced", JSON.stringify(tabs) === '["_blank|noopener noreferrer|true","_blank|noopener noreferrer|true"]', tabs);
  await go("/terms", { hydrate: false });
  const terms = await ev(`({ path: location.pathname, txt: document.querySelector('main').innerText, nav: !!document.querySelector('nav[aria-label=Main]'), title: document.title })`);
  await go("/privacy", { hydrate: false });
  const priv = await ev(`({ txt: document.querySelector('main').innerText, title: document.title, back: !!document.querySelector('main a[href="/signup"]') })`);
  rec("A17 terms/privacy placeholders", JSON.stringify(hrefs) === '["/terms","/privacy"]' && terms.path === "/terms" && terms.txt.includes("haven't been published") && terms.nav && priv.txt.includes("hasn't been published") && priv.back, { hrefs, terms: terms.title, priv: priv.title });
  rec("D7 titles terms/privacy", terms.title === "Terms of Service · BrightPath" && priv.title === "Privacy Notice · BrightPath", `${terms.title} | ${priv.title}`);

  // B. Sign In page
  await go("/login");
  const b1 = await ev(`({ h1: document.querySelector('h1')?.textContent.trim(), labels: [...document.querySelectorAll('label')].map(l => l.textContent.trim()), forgot: !!document.querySelector('a[href="/forgot-password"]'), signup: !!document.querySelector('main a[href="/signup"]'), submit: document.querySelector('form button[type=submit]')?.textContent.trim(), nav: !!document.querySelector('nav[aria-label=Main]'), title: document.title, toggles: document.querySelectorAll('button[aria-label="Show password"]').length })`);
  rec("B1 page content", b1.h1 === "Welcome back" && JSON.stringify(b1.labels) === '["Email address","Password","Remember me"]' && b1.forgot && b1.signup && b1.submit === "Sign In" && !b1.nav && b1.toggles === 1, b1);
  rec("D7 title /login", b1.title === "Sign In · BrightPath", b1.title);
  await focus("form button[type=submit]");
  await key("Enter");
  await sleep(150);
  const b2 = await ev(`({ invalid: document.querySelectorAll('[aria-invalid=true]').length, active: document.activeElement.labels?.[0]?.textContent.trim() })`);
  rec("B2 empty submit", b2.invalid === 2 && b2.active === "Email address", b2);
  await go("/login");
  await fill("Email address", "maria@");
  await key("Tab");
  rec("B3 email format error", (await errorOf("Email address")).includes("like name@example.com"), await errorOf("Email address"));
  await go("/login");
  await click("main button[type=button]");
  await sleep(250);
  const b6 = await statusTexts();
  rec("B6 Google notice", b6.length === 1 && b6[0].startsWith("Google sign-in isn't available yet"), b6);
  await click(`a[href="/forgot-password"]`);
  await waitFor(`location.pathname === '/forgot-password'`);
  await sleep(300);
  const b7 = await ev(`({ h1: document.querySelector('h1')?.textContent.trim(), txt: document.querySelector('main').innerText, back: !!document.querySelector('main a[href="/login"]'), home: !!document.querySelector('main a[href="/"]'), title: document.title })`);
  rec("B7 forgot password placeholder", b7.h1 === "Forgot Password" && b7.txt.includes("Password reset isn't available yet") && b7.back && b7.home, { h1: b7.h1, back: b7.back, home: b7.home });
  rec("D7 title forgot", b7.title === "Forgot Password · BrightPath", b7.title);

  // C. Navigation (signed out)
  await go("/", { hydrate: false });
  await sleep(600); // let the session check settle; the signed-out header must not change
  const c1 = await ev(`({ login: [...document.querySelectorAll('header a[href="/login"]')].map(a => a.textContent.trim()), signup: [...document.querySelectorAll('header a[href="/signup"]')].map(a => a.textContent.trim()), dashboard: document.querySelectorAll('header a[href="/home"]').length, footer: [...document.querySelectorAll('footer a')].map(a => a.textContent.trim() + '->' + a.getAttribute('href')), logIn: document.body.innerText.includes('Log In') })`);
  await click(`header a[href="/login"]`);
  await waitFor(`location.pathname === '/login'`);
  const c1a = await ev("location.pathname");
  await go("/", { hydrate: false });
  await click(`header a[href="/signup"]`);
  await waitFor(`location.pathname === '/signup'`);
  rec("C1 desktop header (signed out, unchanged from Increment 1)", c1.login[0] === "Sign In" && c1.signup[0].startsWith("Sign Up") && c1.dashboard === 0 && c1a === "/login" && (await ev("location.pathname")) === "/signup" && !c1.logIn, { login: c1.login, signup: c1.signup, dashboard: c1.dashboard });
  rec("C3 footer links", c1.footer.includes("Sign In->/login") && c1.footer.includes("Sign Up->/signup"), c1.footer);
  await viewport(375, 812, true);
  await go("/", { hydrate: false });
  await click(`button[aria-controls=mobile-menu]`);
  await waitFor(`!!document.getElementById('mobile-menu')`);
  const mob = await ev(`[...document.querySelectorAll('#mobile-menu a, #mobile-menu button')].map(a => a.textContent.trim()).join('|')`);
  await click(`#mobile-menu a[href="/login"]`);
  await waitFor(`location.pathname === '/login'`);
  const c2a = await ev("location.pathname");
  await go("/", { hydrate: false });
  await click(`button[aria-controls=mobile-menu]`);
  await waitFor(`!!document.getElementById('mobile-menu')`);
  await click(`#mobile-menu a[href="/signup"]`);
  await waitFor(`location.pathname === '/signup'`);
  rec("C2 mobile menu (signed out)", mob.includes("Sign In") && !mob.includes("Sign Out") && c2a === "/login" && (await ev("location.pathname")) === "/signup" && !(await ev(`!!document.getElementById('mobile-menu')`)), mob);
  await viewport(1440, 900);
  await go("/signup");
  await click(`main a[href="/login"]`);
  await waitFor(`location.pathname === '/login'`);
  const c4a = await ev("location.pathname");
  await click(`main a[href="/signup"]`);
  await waitFor(`location.pathname === '/signup'`);
  rec("C4 switch prompts", c4a === "/login" && (await ev("location.pathname")) === "/signup", c4a);
  await click(`header a[aria-label="BrightPath home"]`);
  await waitFor(`location.pathname === '/'`);
  const c5a = await ev("location.pathname");
  await go("/login");
  await click(`header a[href="/"]:not([aria-label])`);
  await waitFor(`location.pathname === '/'`);
  rec("C5 logo + back to home", c5a === "/" && (await ev("location.pathname")) === "/", c5a);
  await go("/signup");
  await fill("Password", "secret-value-1");
  await click(`button[aria-label="Show password"]`);
  await click(`header a[href="/"]:not([aria-label])`);
  await waitFor(`location.pathname === '/'`);
  await ev("history.back()");
  await waitFor(`location.pathname === '/signup' && !!document.querySelector('form')`);
  await sleep(300);
  const c6 = await ev(`${inputByLabel("Password")}.type`);
  rec("C6 history back, password hidden", c6 === "password", c6);
  const slugs = ["/", "/coaches", "/how-it-works", "/resources", "/become-a-coach", "/coaches/ana-reyes", "/login", "/signup", "/forgot-password", "/terms", "/privacy", "/dashboard", "/home", "/discover"];
  const codes = [];
  for (const s of slugs) codes.push(`${s}:${(await fetch(BASE + s)).status}`);
  rec("C7 all URLs 200 (public routes incl. /coaches, /coaches/[id], /become-a-coach + /dashboard, /home, /discover)", codes.every((c) => c.endsWith(":200")), codes.join(" "));

  // C7b: the pre-rename public URLs redirect (307) to their Coach equivalents, keeping profile IDs and query strings
  const moved = [
    ["/tutors", "/coaches"],
    ["/tutors/ana-reyes", "/coaches/ana-reyes"],
    ["/tutors?category=languages", "/coaches?category=languages"],
    ["/become-a-tutor", "/become-a-coach"],
  ];
  const c7b = [];
  for (const [from, to] of moved) {
    const r = await fetch(BASE + from, { redirect: "manual" });
    const loc = r.headers.get("location") || "";
    const target = loc ? new URL(loc, BASE) : null;
    const final = target ? (await fetch(target)).status : 0;
    c7b.push({ from, status: r.status, location: target ? target.pathname + target.search : "", final, ok: r.status === 307 && target?.pathname + target?.search === to && final === 200 });
  }
  rec("C7b old URLs /tutors, /tutors/[id], /tutors?category=, /become-a-tutor → 307 to the Coach URL (ID and query kept), target 200", c7b.every((x) => x.ok), c7b);

  // C7c: public pages use Coach terminology and link only to the Coach routes
  const c7c = [];
  for (const p of ["/", "/coaches", "/coaches/ana-reyes", "/become-a-coach", "/how-it-works"]) {
    await go(p, { hydrate: false });
    await waitFor(`!!document.querySelector('h1')`);
    c7c.push(await ev(`({ path: location.pathname, title: document.title, tutorWords: (document.body.innerText.match(/\\btutors?\\b/gi) || []).length, coach: /\\bcoach(es)?\\b/i.test(document.body.innerText), oldLinks: [...document.querySelectorAll('a[href]')].map(a => a.getAttribute('href')).filter(h => /^\\/(tutors|become-a-tutor)(\\/|\\?|$)/.test(h)) })`));
  }
  rec("C7c public pages: no Tutor/Tutors text, Coach wording present, no links to the old routes", c7c.every((x) => x.tutorWords === 0 && x.coach && x.oldLinks.length === 0 && !/tutor/i.test(x.title)), c7c);
  const c7d = await ev(`[...document.querySelectorAll('header a[href="/coaches"], header a[href="/become-a-coach"], footer a[href="/coaches"], footer a[href="/become-a-coach"]')].map(a => a.textContent.trim())`);
  rec("C7d header and footer link Find a Coach → /coaches and Become a Coach → /become-a-coach", ["Find a Coach", "Become a Coach"].every((t) => c7d.filter((x) => x === t).length >= 2), c7d);

  // D. Responsive and accessibility (signed-out pages)
  const pages = ["/signup", "/login", "/forgot-password", "/terms", "/privacy"];
  for (const w of [320, 375, 640, 768, 1024, 1280, 1440]) {
    await viewport(w, 900, w < 768);
    const bad = [];
    for (const p of pages) {
      await go(p, { hydrate: p === "/signup" || p === "/login" });
      const o = await ev(`({ sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth, panel: !!document.querySelector('aside') && getComputedStyle(document.querySelector('aside')).display !== 'none' })`);
      if (o.sw > o.cw) bad.push(`${p} sw=${o.sw}>cw=${o.cw}`);
      if ((p === "/signup" || p === "/login") && o.panel !== w >= 1024) bad.push(`${p} panel=${o.panel}`);
    }
    rec(`D1 no overflow + panel rule @${w}${w === 640 ? " (=1280 at 200% zoom)" : ""}`, bad.length === 0, bad.join("; ") || "ok");
  }
  await viewport(1440, 900);
  for (const p of ["/signup", "/login"]) {
    await go(p);
    const { order, noRing } = await tabOrder();
    rec(`D3 tab order ${p}`, order.length > 8, order.join(" → "));
    rec(`D3 focus visible ${p}`, noRing.length === 0, noRing.join("; ") || "all focused elements show an outline or ring");
  }
  for (const [p, expected] of [
    ["/signup", '["","","you@example.com","Create a password","Confirm your password"]'],
    ["/login", '["you@example.com","Enter your password"]'],
  ]) {
    await go(p);
    const ph = await ev(`(() => { const ins = [...document.querySelectorAll('form input:not([type=checkbox])')]; const st = (el) => { const s = getComputedStyle(el, '::placeholder'); return s.color + '|' + s.fontSize + '|' + s.fontFamily; }; const email = ins.find(e => e.type === 'email'); return { list: JSON.stringify(ins.map(e => e.placeholder)), sameStyle: ins.filter(e => e.placeholder).every(e => st(e) === st(email)), labelled: ins.every(e => e.labels.length === 1 && e.labels[0].textContent.trim().length > 0) }; })()`);
    rec(`P1 placeholders ${p}`, ph.list === expected && ph.sameStyle && ph.labelled, ph);
  }

  // V1/V2 input focus and error states (Increment 1 "F1/F2" visual checks, renamed to avoid the
  // quickstart F-series IDs).
  {
    const NAVY = "rgb(27, 37, 80)";
    const ERR = "rgb(179, 36, 59)";
    const NONE = ["rgba(0, 0, 0, 0)", "transparent"];
    const st = (i) =>
      `(() => { const el = document.querySelectorAll('form input:not([type=checkbox])')[${i}]; const s = getComputedStyle(el); const r = el.getBoundingClientRect(); const f = el.form.getBoundingClientRect(); const sub = el.form.querySelector('button[type=submit]').getBoundingClientRect(); const rgb = (c) => { const cv = document.createElement('canvas'); cv.width = cv.height = 1; const x = cv.getContext('2d'); x.fillStyle = c; x.fillRect(0, 0, 1, 1); const d = x.getImageData(0, 0, 1, 1).data; return d[3] === 255 ? 'rgb(' + d[0] + ', ' + d[1] + ', ' + d[2] + ')' : 'rgba(' + d[0] + ', ' + d[1] + ', ' + d[2] + ', ' + (d[3] / 255).toFixed(2) + ')'; }; const shEff = s.boxShadow === 'none' ? 'none' : (s.boxShadow.split('rgba(0, 0, 0, 0) 0px 0px 0px 0px').map(x => x.trim().replace(/^,|,$/g, '').trim()).filter(Boolean).join(', ') || 'none'); return { label: el.labels[0].textContent.trim(), bc: rgb(s.borderTopColor), sh: shEff, bw: s.borderTopWidth, oc: s.outlineColor, radius: s.borderTopLeftRadius, rect: [r.x, r.y, r.width, r.height].map(Math.round).join(','), form: [f.height, sub.y].map(Math.round).join(','), active: document.activeElement === el }; })()`;
    for (const p of ["/signup", "/login"]) {
      await go(p);
      await ev("window.scrollTo(0,0)");
      const n = await ev(`document.querySelectorAll('form input:not([type=checkbox])').length`);
      const bad = [];
      for (let i = 0; i < n; i++) {
        await ev(`document.activeElement?.blur()`);
        await sleep(250);
        const d = await ev(st(i));
        if (!/^rgba\(2[678], 3[678], (79|80|81), 0\.55\)$/.test(d.bc) || d.sh !== "none" || d.bw !== "1px") bad.push(`default ${d.label} ${d.bc} ${d.sh}`);
        await ev(`(() => { const all = [...document.querySelectorAll('a[href],button:not([disabled]),input')].filter(e => e.offsetParent); const el = document.querySelectorAll('form input:not([type=checkbox])')[${i}]; all[all.indexOf(el) - 1].focus(); })()`);
        await key("Tab");
        await sleep(250);
        const k = await ev(st(i));
        const ok = k.active && k.bc === NAVY && k.sh.includes(NAVY) && k.sh.includes("inset") && NONE.includes(k.oc) && k.rect === d.rect && k.form === d.form && k.bw === "1px" && k.radius !== "4px";
        if (!ok) bad.push(`keyboard ${k.label} ${JSON.stringify(k)} vs ${d.rect}/${d.form}`);
      }
      const emailIdx = p === "/signup" ? 2 : 0;
      await click(`form input[type=email]`);
      await sleep(250);
      const m = await ev(st(emailIdx));
      if (!(m.active && m.bc === NAVY && m.sh.includes(NAVY) && NONE.includes(m.oc))) bad.push(`mouse ${JSON.stringify(m)}`);
      rec(`V1 single navy focus border, no outline, no shift ${p}`, bad.length === 0, bad.join(" | ") || `${n} inputs ok`);
      await click(`form button[type=submit]`);
      await sleep(200);
      const eb = [];
      for (let i = 0; i < n; i++) {
        await ev(`document.activeElement?.blur()`);
        await sleep(250);
        const e = await ev(st(i));
        const inv = await ev(`document.querySelectorAll('form input:not([type=checkbox])')[${i}].getAttribute('aria-invalid')`);
        if (inv !== "true") continue;
        if (e.bc !== ERR || e.sh !== "none") eb.push(`error ${e.label} ${e.bc} ${e.sh}`);
        await ev(`document.querySelectorAll('form input:not([type=checkbox])')[${i}].focus()`);
        await sleep(250);
        const ef = await ev(st(i));
        if (!(ef.bc === ERR && ef.sh.includes(ERR) && ef.sh.includes("inset") && NONE.includes(ef.oc) && ef.rect === e.rect)) eb.push(`error+focus ${ef.label} ${JSON.stringify(ef)}`);
      }
      const errCount = await ev(`document.querySelectorAll('form [aria-invalid=true]').length`);
      rec(`V2 error border kept, red focus, no outline ${p}`, eb.length === 0 && errCount > 0, eb.join(" | ") || `${errCount} invalid fields ok`);
    }
  }

  await send("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: "reduce" }] });
  await go("/signup");
  const anim = await ev(`getComputedStyle(document.querySelector('.rise')).animationName`);
  await send("Emulation.setEmulatedMedia", { features: [] });
  await go("/signup");
  const animOn = await ev(`getComputedStyle(document.querySelector('.rise')).animationName`);
  rec("D6 reduced motion disables entrance", anim === "none" && animOn !== "none", `reduce=${anim} normal=${animOn}`);

  for (const p of ["/signup", "/login"]) {
    await go(p);
    const small = await ev(`(() => {
      const els = [...document.querySelectorAll('a,button,input')].filter(e => e.offsetParent && !e.classList.contains('skip-link'));
      const rects = els.map(e => e.getBoundingClientRect());
      return els.map((e, i) => { const r = rects[i]; const inline = e.tagName === 'A' && getComputedStyle(e).display === 'inline';
        const cx = r.x + r.width / 2, cy = r.y + r.height / 2;
        const spaced = rects.every((o, j) => { if (j === i) return true; const dx = Math.max(o.left - cx, 0, cx - o.right), dy = Math.max(o.top - cy, 0, cy - o.bottom); return Math.hypot(dx, dy) >= 12; });
        return { n: (e.getAttribute('aria-label') || e.textContent.trim() || e.type).slice(0,30), w: Math.round(r.width), h: Math.round(r.height), inline, spaced }; })
        .filter(x => x.w < 24 || x.h < 24);
    })()`);
    const land = await ev(`({ h1: document.querySelectorAll('h1').length, main: document.querySelectorAll('main').length, header: document.querySelectorAll('header').length, aside: document.querySelectorAll('aside').length, formName: document.getElementById(document.querySelector('form').getAttribute('aria-labelledby'))?.textContent.trim(), skip: document.querySelector('a.skip-link')?.getAttribute('href') })`);
    rec(`D8 target size ${p}`, small.every((s) => s.inline || s.spaced), small);
    rec(`FR-033 structure ${p}`, land.h1 === 1 && land.main === 1 && land.header === 1 && land.aside === 1 && !!land.formName && land.skip === "#main", land);
  }

  // E5. JavaScript disabled
  await send("Emulation.setScriptExecutionDisabled", { value: true });
  for (const p of ["/signup", "/login"]) {
    await go(p, { hydrate: false });
    const doc = await send("DOM.getDocument", { depth: -1 });
    const btn = await send("DOM.querySelector", { nodeId: doc.root.nodeId, selector: "form button[type=submit]" });
    const attrs = (await send("DOM.getAttributes", { nodeId: btn.nodeId })).attributes;
    const email = await send("DOM.querySelector", { nodeId: doc.root.nodeId, selector: "input[type=email]" });
    await send("DOM.focus", { nodeId: email.nodeId });
    await type(`nojs+${RUN}@example.com`);
    const start = Date.now();
    await key("Enter");
    await sleep(1200);
    const nav = requests.filter((r) => r.t >= start && (r.method !== "GET" || r.url.includes("?")));
    const html = (await send("DOM.getOuterHTML", { nodeId: doc.root.nodeId })).outerHTML;
    rec(`E5 JS disabled ${p}`, attrs.includes("disabled") && nav.length === 0 && /This form needs JavaScript/.test(html), `submitDisabled=${attrs.includes("disabled")} posts/queries=${nav.length}`);
  }
  await send("Emulation.setScriptExecutionDisabled", { value: false });

  // E6 / K4. Server-rendered HTML
  for (const p of ["/signup", "/login"]) {
    const html = await (await fetch(BASE + p)).text();
    const form = html.slice(html.indexOf("<form"), html.indexOf("</form>"));
    const inputs = form.match(/<input[^>]*>/g) || [];
    const buttons = form.match(/<button[^>]*>/g) || [];
    rec(
      `E6/K4 server HTML ${p}: nameless inputs, method=post, submit disabled before hydration`,
      inputs.length > 0 &&
        inputs.every((i) => !/\sname=/.test(i)) &&
        /method="post"/.test(form) &&
        buttons.filter((b) => /type="submit"/.test(b)).every((b) => /disabled/.test(b)) &&
        buttons.filter((b) => !/type="submit"/.test(b)).every((b) => /type="button"/.test(b)) &&
        /<noscript>/.test(form),
      `inputs=${inputs.length} buttons=${buttons.length}`,
    );
  }

  const posts = apiReq("/api/", since, "POST");
  rec("R-net no API POST during the regression pass (client validation gates every invalid submit)", posts.length === 0, `posts=${posts.length}`);
}

async function registrationAndSessionFlows() {
  await viewport(1440, 900);

  // ----- F4: password length boundaries (client side; the backend rules are covered by PHPUnit)
  await go("/signup");
  const f4 = {};
  for (const [label, len] of [["11", 11], ["12", 12], ["128", 128], ["129", 129]]) {
    await fill("Password", "k".repeat(len - 1) + "Z");
    await key("Tab");
    f4[label] = { error: await errorOf("Password"), length: await ev(`${inputByLabel("Password")}.value.length`) };
  }
  rec(
    "F4 password 11 and 129 rejected, 12 and 128 accepted, 129 not truncated",
    f4["11"].error.includes("Use at least 12 characters.") && !f4["12"].error.includes("Use ") && !f4["128"].error.includes("Use ") && f4["129"].error.includes("Use 128 characters or fewer.") && f4["129"].length === 129,
    Object.fromEntries(Object.entries(f4).map(([k, v]) => [k, `${v.length}:${v.error || "ok"}`])),
  );

  // ----- F1, F2, F6, F7: register account A
  await go("/signup");
  await fill("First name", A.first);
  await fill("Last name", A.last);
  await fill("Email address", A.typed);
  await fill("Password", A.password);
  await fill("Confirm password", A.password);
  await click("form input[type=checkbox]");
  await slot("register", 5);
  const f1Since = Date.now();
  await click("form button[type=submit]");
  const f1Busy = await observe(
    `(() => { const b = document.querySelector('form button[type=submit]'); return b ? b.textContent.trim() + '|' + (b.form.getAttribute('aria-busy') ?? '-') : ''; })()`,
    `location.pathname !== '/signup'`,
    20_000,
  );
  const f1Home = await landHomeThenDashboard(A);
  const f1 = await dash();
  const regPosts = apiReq("/api/v1/auth/register", f1Since, "POST");
  rec("F1 valid Sign Up → busy label → /home (Welcome, first name) → /dashboard with entered names, Active, Not verified", f1Home && dashShows(f1, A) && f1Busy.includes("Creating account…|true") && regPosts.length === 1 && regPosts[0].status === 201, { busy: f1Busy, posts: regPosts.map((r) => r.status), dash: f1 });
  rec("F2 padded mixed-case email stored and shown lowercased", f1.rows.Email === A.email, f1.rows.Email);
  rec("F6/F7 passphrase with spaces and ñ; names María José / Dela Cruz accepted", regPosts[0]?.status === 201 && f1.rows.Name === "María José Dela Cruz", f1.rows.Name);
  let bodyKeys = [];
  try {
    bodyKeys = Object.keys(JSON.parse(regPosts[0]?.post || "{}")).sort();
  } catch {
    bodyKeys = ["(unparseable)"];
  }
  rec("FR-046 register request carries exactly the five fields (no Terms flag)", JSON.stringify(bodyKeys) === '["email","first_name","last_name","password","password_confirmation"]', bodyKeys);

  // ----- G7 (part 1): cookie flags after registration
  const cRegistered = await apiCookies();
  const sReg = sessionCookie(cRegistered);
  const xReg = xsrfCookie(cRegistered);
  rec(
    "G7a session cookie HttpOnly + SameSite=Lax; XSRF-TOKEN readable (not HttpOnly); no remember cookie after registration",
    sReg?.httpOnly && sReg.sameSite === "Lax" && xReg && !xReg.httpOnly && xReg.sameSite === "Lax" && !rememberCookie(cRegistered),
    [flags(sReg), flags(xReg), flags(rememberCookie(cRegistered))],
  );

  // ----- I1: reload the dashboard → skeleton, then the same data; one /me per load; no-store
  const i1Since = Date.now();
  const i1 = await navSample("/dashboard", `({ busy: !!document.querySelector('main [aria-busy=true][aria-live=polite]'), ready: ${dashReady} })`, dashReady, 20_000);
  const i1d = await dash();
  await sleep(500);
  const meCalls = apiReq("/api/v1/auth/me", i1Since, "GET");
  const meHeaders = meCalls.at(-1)?.headers ?? {};
  rec("I1 reload /dashboard: skeleton (aria-busy, aria-live) then the same account data", i1.some((s) => s.busy) && dashShows(i1d, A), `skeletonSeen=${i1.some((s) => s.busy)} samples=${i1.length}`);
  rec("I1b exactly one /me request per dashboard load", meCalls.length === 1, `me requests=${meCalls.length}`);
  rec("H6b /me signed in: 200 with Cache-Control no-store + private", meCalls.at(-1)?.status === 200 && /no-store/.test(meHeaders["cache-control"] || "") && /private/.test(meHeaders["cache-control"] || ""), { status: meCalls.at(-1)?.status, cacheControl: meHeaders["cache-control"] });

  // ----- I3: signed in, /login and /signup go to /home (Increment 4; was /dashboard)
  const i3 = [];
  for (const p of ["/login", "/signup"]) {
    await go(p, { hydrate: false });
    await waitFor(`location.pathname === '/home'`);
    i3.push(`${p}→${await ev("location.pathname")}`);
  }
  rec("I3 signed in: /login and /signup redirect to /home", i3.every((s) => s.endsWith("→/home")), i3);

  // ----- I4 / US8: public pages stay accessible; the header shows My BrightPath (/home) + Sign Out
  const i4 = [];
  for (const p of ["/", "/coaches"]) {
    await go(p, { hydrate: false });
    await waitFor(`!!document.querySelector('header a[href="/home"]')`);
    i4.push(await ev(`({ path: location.pathname, h1: !!document.querySelector('h1'), dashboard: [...document.querySelectorAll('header a[href="/home"]')].filter(a => a.offsetParent).map(a => a.textContent.trim()), signOut: [...document.querySelectorAll('header button')].filter(b => b.offsetParent && b.textContent.trim() === 'Sign Out').length, signIn: [...document.querySelectorAll('header a[href="/login"], header a[href="/signup"]')].filter(a => a.offsetParent).length })`));
  }
  rec("I4/US8 signed in at 1440: / and /coaches accessible; header shows My BrightPath + Sign Out, no Sign In/Up", i4.every((x) => x.h1 && x.dashboard.join() === "My BrightPath" && x.signOut === 1 && x.signIn === 0), i4);
  await screenshot("header-signed-in-1440");

  // ----- G6: without Remember Me, deleting the session cookie ends the session
  await deleteCookie(sessionCookie(await apiCookies()).name);
  const g6Since = Date.now();
  const g6 = await navSample("/dashboard", privacySample(A.email), `location.pathname === '/login'`, 20_000);
  const g6Me = apiReq("/api/v1/auth/me", g6Since, "GET").map((r) => r.status || r.failed || "pending");
  const g6Alert = await ev(`document.querySelector('main [role=alert]')?.textContent.trim() ?? ''`).catch(() => "");
  if (g6.at(-1)?.path !== "/login") {
    const all = requests.filter((r) => r.t >= g6Since).map((r) => `${r.method} ${r.url.replace(BASE, "").replace(API, "API").slice(0, 70)} ${r.status || r.failed || "pending"}`);
    console.error(`G6 diagnostics: busy=${g6.at(-1)?.busy} requests=${JSON.stringify(all)} errors=${JSON.stringify(pageErrors.slice(-3))}`);
  }
  rec(
    "G6 no Remember Me: session cookie deleted → reload /dashboard → /login, no data painted",
    g6.at(-1)?.path === "/login" && !g6.some((s) => s.painted),
    `final=${g6.at(-1)?.path} painted=${g6.some((s) => s.painted)} me=${JSON.stringify(g6Me)} alert=${g6Alert || "none"} cookies=${JSON.stringify((await apiCookies()).map(flags))}`,
  );

  // ----- G2: wrong password and unknown email → identical message, both 401
  const g2 = [];
  for (const [email, password] of [[A.email, `Wrong ${RUN} value`], [`nobody+${RUN}@example.com`, `Wrong ${RUN} value`]]) {
    await go("/login");
    await fill("Email address", email);
    await fill("Password", password);
    await slot("login", 25);
    const since = Date.now();
    await click("form button[type=submit]");
    const r = await waitFinal("/api/v1/auth/login", since);
    await sleep(300);
    g2.push({ status: r?.status, notice: (await statusTexts()).join(" | "), path: await ev("location.pathname") });
  }
  rec("G2 wrong password and unknown email: same message, both 401", g2.every((x) => x.status === 401 && x.notice === "The email or password is incorrect." && x.path === "/login"), g2);

  // ----- G1: correct credentials, mixed-case email, with Remember Me
  const g1 = await signInUI(A, { email: `DEMO.User+${RUN}@example.COM`, remember: true });
  const g1d = await dash();
  rec("G1 Sign In with mixed-case email + Remember Me → busy label → /home → /dashboard", g1.ok && dashShows(g1d, A) && g1.seen.includes("Signing in…"), { busy: g1.seen, path: g1d.path });
  const cRemember = await apiCookies();
  const rem = rememberCookie(cRemember);
  rec(
    "G7b remember cookie HttpOnly + SameSite=Lax, lifetime ≈ 30 days; session cookie HttpOnly + Lax",
    rem?.httpOnly && rem.sameSite === "Lax" && typeof flags(rem).days === "number" && flags(rem).days > 29.9 && flags(rem).days <= 30.01 && sessionCookie(cRemember)?.httpOnly && sessionCookie(cRemember).sameSite === "Lax",
    [flags(rem), flags(sessionCookie(cRemember))],
  );

  // ----- G4: with Remember Me, deleting the session cookie restores the session from the remember cookie
  const s0 = sessionCookie(cRemember);
  await deleteCookie(s0.name);
  const g4 = await navSample("/dashboard", `({ path: location.pathname })`, dashReady, 20_000);
  const g4d = await dash();
  const s1 = sessionCookie(await apiCookies());
  rec("G4 Remember Me: session cookie deleted → still signed in; a new session cookie is issued", dashShows(g4d, A) && !!s1 && s1.value !== s0.value && !g4.some((x) => x.path === "/login"), `final=${g4d.path} newSessionCookie=${!!s1 && s1.value !== s0.value}`);

  // ----- N1 (Increment 4): Dashboard and My Profile through the account menu, from Home; ends on the dashboard
  await go("/home", { hydrate: false });
  await waitFor(homeReady);
  const n1 = {};
  const n1Menu = await ev(`(async () => { document.querySelector(${JSON.stringify(AVATAR)}).click(); await new Promise(r => setTimeout(r, 150)); const p = document.getElementById(document.querySelector(${JSON.stringify(AVATAR)}).getAttribute('aria-controls')); return p.innerText.replace(/\\s+/g, ' ').trim(); })()`);
  await accountMenu("Dashboard");
  n1.dashboard = (await waitFor(dashReady)) && dashShows(await dash(), A);
  const n1Since = Date.now();
  await accountMenu("My Profile");
  n1.profile = await waitFor(`location.pathname === '/dashboard/profile' && !!document.querySelector('#personal-heading') && document.querySelector('main').innerText.includes(${JSON.stringify(A.email)})`, 20_000);
  n1.profileGet = apiReq("/api/v1/profile", n1Since, "GET").at(-1)?.status;
  await accountMenu("Dashboard");
  n1.back = await waitFor(dashReady);
  rec(
    "N1 account menu (name, email, Dashboard, My Profile, Account Settings Coming soon, Sign Out): Dashboard and My Profile load real account data",
    n1Menu.startsWith(`${A.first} ${A.last} ${A.email}`) && /Dashboard My Profile Account Settings.*Coming soon.*Sign Out/.test(n1Menu) && n1.dashboard && n1.profile && n1.profileGet === 200 && n1.back,
    { menu: n1Menu, ...n1 },
  );

  // ----- J1: Sign Out from the dashboard (account menu)
  const before = await apiCookies();
  const S1 = sessionCookie(before);
  const R1 = rememberCookie(before);
  const X1 = xsrfCookie(before);
  const j1Since = Date.now();
  await accountMenu("Sign Out");
  const j1Busy = await observe(`[...document.querySelectorAll('header button')].map(b => b.textContent.trim()).join('|')`, `location.pathname === '/login'`, 20_000);
  await waitFor(`location.pathname === '/login'`);
  await sleep(300);
  const after = await apiCookies();
  const logoutReq = apiReq("/api/v1/auth/logout", j1Since, "POST").at(-1);
  rec(
    "J1 Sign Out → busy label → /login; remember cookie cleared; new session cookie and XSRF-TOKEN",
    (await ev("location.pathname")) === "/login" && logoutReq?.status === 200 && j1Busy.some((t) => t.includes("Signing out…")) && !rememberCookie(after) && sessionCookie(after)?.value !== S1.value && xsrfCookie(after)?.value !== X1.value,
    { logout: logoutReq?.status, busy: j1Busy, remember: !!rememberCookie(after), sessionChanged: sessionCookie(after)?.value !== S1.value, xsrfChanged: xsrfCookie(after)?.value !== X1.value },
  );

  // ----- J3: replaying the old session cookie, or the old remember cookie, is refused
  const j3s = await http("GET", "/api/v1/auth/me", { cookie: `${S1.name}=${S1.value}` });
  const j3r = await http("GET", "/api/v1/auth/me", { cookie: `${R1.name}=${R1.value}` });
  rec("J3 old session cookie → 401; old remember cookie → 401", j3s.status === 401 && j3r.status === 401, { session: j3s.status, remember: j3r.status });

  // ----- H3: XSRF-TOKEN deleted before Sign In → one CSRF fetch, then the sign-in
  const h3 = await signInUI(A, { beforeSubmit: () => deleteCookie("XSRF-TOKEN") });
  // Feature 002 supersession rows 2, 3 and 5 (FR-073 to FR-075): the shell and /home now read the backend-confirmed Coach
  // state, GET /api/v1/coach, on landing, as they already did /me. It is excluded like /me; the CSRF sequence is unchanged.
  const h3Seq = requests.filter((r) => r.t >= h3.since && r.url.startsWith(API) && r.method !== "OPTIONS" && !r.url.includes("/auth/me") && new URL(r.url).pathname !== "/api/v1/coach").map((r) => `${r.method} ${new URL(r.url).pathname} ${r.status}`);
  rec("H3 XSRF-TOKEN deleted → csrf-cookie, then login; Sign In succeeds", h3.ok && h3Seq.join(",") === "GET /sanctum/csrf-cookie 204,POST /api/v1/auth/login 200", h3Seq);

  // ----- J2: Back after Sign Out returns to a dashboard document showing account data; it must not
  // paint that data again (including a back/forward-cache restore) and must end on /login.
  // History: /dashboard (document, data shown) → / (new document) → header Sign Out (replaces / with /login) → Back.
  await go("/", { hydrate: false });
  await waitFor(`!!document.querySelector('header a[href="/home"]')`);
  await clickText("header button", "Sign Out");
  await waitFor(`location.pathname === '/login'`);
  await sleep(300);
  const j2 = [];
  let bfcacheNotUsed = "";
  const bfListener = (m) => {
    if (m.method === "Page.backForwardCacheNotUsed") bfcacheNotUsed = m.params.notRestoredExplanations.map((x) => x.reason).join(",") || "not used";
  };
  listeners.add(bfListener);
  await ev("history.back()").catch(() => {});
  const j2End = Date.now() + 6000;
  while (Date.now() < j2End) {
    try {
      j2.push(await ev(privacySample(A.email)));
    } catch {
      // navigating
    }
    await sleep(15);
  }
  listeners.delete(bfListener);
  const j2Paths = [...new Set(j2.map((s) => s.path))];
  rec(
    "J2 Back after Sign Out (to a dashboard document): no account data painted; ends on /login",
    j2Paths.includes("/dashboard") && !j2.some((s) => s.painted) && j2.at(-1)?.path === "/login",
    `paths=${j2Paths.join(",")} painted=${j2.some((s) => s.painted)} samples=${j2.length} backForwardCache=${bfcacheNotUsed ? `not used (${bfcacheNotUsed})` : "restored"}`,
  );
  await signInUI(A);

  // ----- I5: backend unreachable on reload → error panel with Try again, no redirect; recovery
  await block("/api/v1/auth/me");
  await go("/dashboard", { hydrate: false });
  await waitFor(`!!document.querySelector('main [role=alert]')`);
  await sleep(2500);
  const i5 = await ev(`({ path: location.pathname, alert: document.querySelector('main [role=alert]')?.textContent.trim(), retry: [...document.querySelectorAll('main button')].some(b => b.textContent.trim() === 'Try again'), painted: (document.body.innerText).includes(${JSON.stringify(A.email)}) })`);
  await unblockAll();
  await clickText("main button", "Try again");
  const i5ok = await waitFor(dashReady);
  rec("I5 backend unreachable: error panel (role=alert) + Try again, no redirect; Try again recovers", i5.path === "/dashboard" && i5.alert === "We couldn't check your account right now." && i5.retry && !i5.painted && i5ok && dashShows(await dash(), A), i5);

  // ----- J4: Sign Out while the backend is unreachable → error, still signed in; retry works
  await block("/api/v1/auth/logout");
  await accountMenu("Sign Out");
  await waitFor(`[...document.querySelectorAll('header [role=status]')].some(s => s.textContent.includes("couldn't sign you out"))`);
  const j4 = await ev(`({ path: location.pathname, status: [...document.querySelectorAll('header [role=status]')].map(s => s.textContent.trim()).filter(Boolean), data: ${dashReady} })`);
  await unblockAll();
  await accountMenu("Sign Out");
  const j4ok = await waitFor(`location.pathname === '/login'`);
  rec("J4 Sign Out with backend unreachable: error announced (role=status), still on dashboard; retry signs out", j4.path === "/dashboard" && j4.data && j4.status.join().includes("We couldn't sign you out. Check your connection and try again.") && j4ok, j4);

  // ----- H3c: stale XSRF token → 419 → exactly one CSRF refresh and one retry
  const h3c = await signInUI(A, { beforeSubmit: async () => {
      await apiIdle();
      await ev(`document.cookie = 'XSRF-TOKEN=stale${RUN}; path=/'`);
    },
  });
  // GET /api/v1/coach excluded like /me: Feature 002 supersession rows 2, 3 and 5 (see H3 above).
  const h3cSeq = requests.filter((r) => r.t >= h3c.since && r.url.startsWith(API) && r.method !== "OPTIONS" && !r.url.includes("/auth/me") && new URL(r.url).pathname !== "/api/v1/coach").map((r) => `${r.method} ${new URL(r.url).pathname} ${r.status}`);
  rec("H3c stale XSRF token: 419 → one csrf-cookie refresh → one retry → signed in", h3c.ok && h3cSeq.join(",") === "POST /api/v1/auth/login 419,GET /sanctum/csrf-cookie 204,POST /api/v1/auth/login 200", h3cSeq);

  // ----- J5: Sign Out from the site header (desktop), then from the mobile menu
  await go("/", { hydrate: false });
  await waitFor(`!!document.querySelector('header a[href="/home"]')`);
  await clickText("header button", "Sign Out");
  const j5a = await waitFor(`location.pathname === '/login'`);
  await sleep(400);
  const j5aHeader = await ev(`document.cookie.includes('XSRF-TOKEN')`);
  await signInUI(A);
  await viewport(375, 812, true);
  await go("/", { hydrate: false });
  await waitFor(`!!document.querySelector('header a[href="/home"]')`);
  await click(`button[aria-controls=mobile-menu]`);
  await waitFor(`!!document.getElementById('mobile-menu')`);
  const menu = await ev(`[...document.querySelectorAll('#mobile-menu a, #mobile-menu button')].map(a => a.textContent.trim()).join('|')`);
  await screenshot("header-signed-in-375-menu");
  await clickText("#mobile-menu button", "Sign Out");
  const j5b = await waitFor(`location.pathname === '/login'`);
  await viewport(1440, 900);
  rec("J5 Sign Out from the site header (desktop) and the mobile menu → /login", j5a && j5aHeader && j5b && menu.includes("My BrightPath") && menu.includes("Sign Out") && !menu.includes("Sign In"), { desktop: j5a, mobile: j5b, menu });

  // ----- F3: duplicate email (different letter case) → OD-3 message on the email field
  await go("/signup");
  await fill("First name", "Dup");
  await fill("Last name", "Check");
  await fill("Email address", A.email.toUpperCase());
  await fill("Password", C_PASSWORD);
  await fill("Confirm password", C_PASSWORD);
  await click("form input[type=checkbox]");
  await slot("register", 5);
  const f3Since = Date.now();
  await click("form button[type=submit]");
  const f3r = await waitFinal("/api/v1/auth/register", f3Since);
  await sleep(300);
  const f3err = await errorOf("Email address");
  rec("F3 duplicate email → 422; email field shows the OD-3 message; stays on /signup", f3r?.status === 422 && f3err.includes(OD3) && (await ev("location.pathname")) === "/signup", { status: f3r?.status, error: f3err });

  // ----- F8: double-click Create Account → exactly one register POST (account B)
  await go("/signup");
  await fill("First name", B.first);
  await fill("Last name", B.last);
  await fill("Email address", B.email);
  await fill("Password", B.password);
  await fill("Confirm password", B.password);
  await click("form input[type=checkbox]");
  await slot("register", 5);
  const f8Since = Date.now();
  await click("form button[type=submit]", 2);
  const f8Home = await landHomeThenDashboard(B);
  await sleep(800);
  const f8Posts = apiReq("/api/v1/auth/register", f8Since, "POST");
  rec("F8 double-click Create Account → exactly one register POST → /home", f8Home && f8Posts.length === 1 && f8Posts[0].status === 201 && dashShows(await dash(), B), `posts=${f8Posts.length} status=${f8Posts.map((r) => r.status)}`);
}

async function dashboardResponsiveAndA11y() {
  // T116 / I8 / I9 (signed in as B)
  const widths = [320, 375, 640, 768, 1024, 1280, 1440];
  const bad = [];
  for (const w of widths) {
    await viewport(w, 900, w < 768);
    await go("/dashboard", { hydrate: false });
    await waitFor(dashReady);
    // Sign Out sits in the account menu: check the avatar in the bar, then the opened menu's Sign Out.
    const o = await ev(`(() => { const r = (el) => el?.getBoundingClientRect(); const logo = r(document.querySelector('header a[aria-label="BrightPath home"]')); const av = r(document.querySelector(${JSON.stringify(AVATAR)})); const cw = document.documentElement.clientWidth; return { sw: document.documentElement.scrollWidth, cw, avatarInside: !!av && av.right <= cw && av.left >= 0, overlap: !!(logo && av) && logo.right > av.left && logo.bottom > av.top && av.bottom > logo.top }; })()`);
    await click(AVATAR);
    await sleep(150);
    o.menuSignOutInside = await ev(`(() => { const b = [...document.querySelectorAll('header button')].find(b => b.offsetParent && b.textContent.trim() === 'Sign Out'); const r = b?.getBoundingClientRect(); return !!r && r.left >= 0 && r.right <= document.documentElement.clientWidth && r.bottom <= innerHeight; })()`);
    o.swMenuOpen = await ev(`document.documentElement.scrollWidth`);
    await key("Escape");
    if (o.sw > o.cw || o.swMenuOpen > o.cw || !o.avatarInside || !o.menuSignOutInside || o.overlap) bad.push(`@${w} ${JSON.stringify(o)}`);
    await screenshot(`dashboard-${w}${w === 640 ? "-zoom200" : ""}`, { full: true });
  }
  rec("T116/I8 dashboard: no overflow, avatar and the account menu's Sign Out inside the viewport, no header overlap at 320–1440 and 200% zoom (640)", bad.length === 0, bad.join("; ") || "ok");

  await viewport(1440, 900);
  await go("/dashboard", { hydrate: false });
  await waitFor(dashReady);
  const { order, noRing } = await tabOrder();
  const iSkip = order.findIndex((a) => a.includes("Skip to content"));
  const iHome = order.findIndex((a) => a.includes("BrightPath home"));
  const iMenu = order.findIndex((a) => a.includes("Account menu"));
  // Open the account menu from the keyboard and Tab to Sign Out.
  await focus(AVATAR);
  await key("Enter");
  await sleep(150);
  const menuOrder = [];
  let signOutRing = false;
  for (let i = 0; i < 6; i++) {
    await key("Tab");
    const a = await activeLabel();
    menuOrder.push(a);
    if (a.includes("Sign Out")) {
      signOutRing = await ev(focusVisible);
      break;
    }
  }
  await key("Escape");
  const escFocus = await activeLabel();
  const mi = (s) => menuOrder.findIndex((a) => a.includes(s));
  rec(
    "T116/I9 dashboard keyboard order: skip link → home → account menu (Enter) → Dashboard → My Profile → Account Settings → Sign Out; focus visible on each; Escape returns focus",
    iSkip === 0 && iHome > iSkip && iMenu > iHome && noRing.length === 0 && mi("Dashboard") === 0 && mi("My Profile") === 1 && mi("Account Settings") === 2 && mi("Sign Out") === 3 && signOutRing && escFocus.includes("Account menu"),
    { order, noRing, menuOrder, signOutRing, escFocus },
  );
  const structure = await ev(`({ h1: document.querySelectorAll('main h1').length, main: document.querySelectorAll('main#main').length, dl: document.querySelectorAll('main dl dt').length, title: document.title, robots: document.querySelector('meta[name=robots]')?.content })`);
  rec("T116 dashboard structure: one h1, main#main, 4 account rows, title, noindex", structure.h1 === 1 && structure.main === 1 && structure.dl === 4 && structure.title === "Dashboard · BrightPath" && /noindex/.test(structure.robots || ""), structure);

  for (const [w, mobile] of [[1440, false], [375, true]]) {
    await viewport(w, 900, mobile);
    await go("/dashboard", { hydrate: false });
    await waitFor(dashReady);
    await settle();
    const c = await ev(CONTRAST);
    const failing = c.filter((x) => x.ratio < x.need);
    rec(`T116 dashboard text contrast @${w} (WCAG AA; computed, see note)`, c.length > 5 && failing.length === 0, failing.length ? failing : `${c.length} text elements, min ratio ${Math.min(...c.map((x) => x.ratio))}`);
  }
  await viewport(1440, 900);
}

async function rateLimitAndApiChecks() {
  // Sign B out from the dashboard first.
  await go("/dashboard", { hydrate: false });
  await waitFor(dashReady);
  await accountMenu("Sign Out");
  await waitFor(`location.pathname === '/login'`);

  // ----- G3: six wrong attempts for one email → the 6th is 429 with Retry-After
  await go("/login");
  await fill("Email address", B.email);
  const statuses = [];
  let firstFail = 0;
  let last = null;
  for (let i = 1; i <= 6; i++) {
    await fill("Password", `Wrong ${i} ${RUN}`);
    await slot("login", 25);
    const since = Date.now();
    if (i === 1) firstFail = since;
    await click("form button[type=submit]");
    last = await waitFinal("/api/v1/auth/login", since);
    statuses.push(last?.status ?? 0);
    await sleep(300);
  }
  const notice = (await statusTexts()).join(" | ");
  const retryAfter = Number(last?.headers?.["retry-after"]);
  rec(
    "G3 six wrong attempts for one email: 1–5 → 401, 6th → 429 with Retry-After; wait message shown",
    JSON.stringify(statuses) === "[401,401,401,401,401,429]" && retryAfter > 0 && /retry-after/i.test(last?.headers?.["access-control-expose-headers"] || "") && /^Too many attempts\. Try again in about \d+ seconds\.$/.test(notice),
    { statuses, retryAfter, notice },
  );

  // ----- L2 / L3 (MySQL behaviour through the API; fictional rows)
  const jose = await apiRegister({ first_name: "ñ".repeat(100), last_name: "Demo", email: `jose.demo+${RUN}@example.com`, password: C_PASSWORD, password_confirmation: C_PASSWORD });
  const me = await http("GET", "/api/v1/auth/me", { jar: jose.jar });
  const fn = me.json?.data?.profile?.first_name ?? "";
  rec("L3 100 × ñ first name stored and returned intact", jose.r.status === 201 && fn === "ñ".repeat(100), `register=${jose.r.status} me=${me.status} codePoints=${[...fn].length}`);
  const keys = Object.keys(me.json?.data ?? {}).sort().join(",");
  rec("API /me returns only the documented fields (no remember_expires_at, password, tokens)", keys === "email,email_verified_at,id,profile,status", keys);
  const accent = await apiRegister({ first_name: "José", last_name: "Demo", email: `josé.demo+${RUN}@example.com`, password: C_PASSWORD, password_confirmation: C_PASSWORD });
  const accentErr = accent.r.json?.errors?.email?.[0] ?? "";
  rec(
    "L2a josé.demo vs jose.demo: never treated as a duplicate (utf8mb4_bin)",
    accent.r.status === 201 || (accent.r.status === 422 && accentErr && accentErr !== OD3),
    { status: accent.r.status, outcome: accent.r.status === 201 ? "accepted as a distinct account" : accentErr },
  );
  const upper = await apiRegister({ first_name: "Case", last_name: "Demo", email: `JOSE.Demo+${RUN}@EXAMPLE.com`, password: C_PASSWORD, password_confirmation: C_PASSWORD });
  rec("L2b different-case duplicate → 422 with the OD-3 message (never 500)", upper.r.status === 422 && upper.r.json?.errors?.email?.[0] === OD3, { status: upper.r.status, error: upper.r.json?.errors?.email?.[0] });
  for (const j of [jose.jar, accent.r.status === 201 ? accent.jar : null].filter(Boolean)) await http("POST", "/api/v1/auth/logout", { jar: j });

  // ----- G3 (continued): works again after the window
  const wait = firstFail + 63_000 - Date.now();
  if (wait > 0) await sleep(wait);
  const g3b = await signInUI(B);
  rec("G3b after the lockout window, the correct password works again", g3b.ok && dashShows(await dash(), B), `waited=${Math.max(0, Math.round(wait / 1000))}s path=${await ev("location.pathname")}`);
  await accountMenu("Sign Out");
  await waitFor(`location.pathname === '/login'`);
}

async function privacyChecks() {
  // K1: the password marker never appears outside the API request bodies that must carry it.
  const inUrls = requests.filter((r) => r.url.includes(MARK)).length;
  const otherBodies = requests.filter((r) => r.post.includes(MARK) && !/\/api\/v1\/auth\/(register|login)$/.test(new URL(r.url).pathname)).length;
  const storage = await ev(`JSON.stringify({ ls: Object.keys(localStorage).length, ss: Object.keys(sessionStorage).length, lsHas: JSON.stringify(Object.entries(localStorage)).includes(${JSON.stringify(MARK)}), ssHas: JSON.stringify(Object.entries(sessionStorage)).includes(${JSON.stringify(MARK)}) })`);
  const idb = await ev(`indexedDB.databases ? indexedDB.databases().then(d => d.length) : 0`);
  const { cookies } = await send("Storage.getCookies");
  const inCookies = cookies.some((c) => c.value.includes(MARK) || c.name.includes(MARK));
  const inConsole = [...consoleApi, ...logEntries].filter((m) => m.includes(MARK)).length;
  const s = JSON.parse(storage);
  rec(
    "K1 password marker: 0 in URLs, other requests, localStorage, sessionStorage, IndexedDB, cookies, console; Web Storage unused",
    inUrls === 0 && otherBodies === 0 && !s.lsHas && !s.ssHas && s.ls === 0 && s.ss === 0 && idb === 0 && !inCookies && inConsole === 0,
    { inUrls, otherBodies, localStorageKeys: s.ls, sessionStorageKeys: s.ss, indexedDB: idb, inCookies, inConsole },
  );
  rec("K1b the app wrote nothing to the console", consoleApi.length === 0, `console.* calls=${consoleApi.length}`);
  rec("K1c no uncaught page errors", pageErrors.length === 0, pageErrors.slice(0, 3).join(" | ") || "none");
  const apiUrls = requests.filter((r) => r.url.startsWith(API)).map((r) => new URL(r.url).pathname);
  // /api/v1/profile is documented in contracts/profile-api.md (Increment 3); N1 opens My Profile.
  // Feature 002 supersession rows 2, 3 and 5 (FR-073 to FR-075): the shell's Coach navigation and the /home Become a
  // Coach card are driven by GET /api/v1/coach (002 contracts/coach-api.md §1). It is the only path added; none of
  // these Feature 001 journeys opens a Coach page, so no other Coach path is allowed.
  const unexpected = [...new Set(apiUrls)].filter((p) => !["/sanctum/csrf-cookie", "/api/v1/auth/me", "/api/v1/auth/register", "/api/v1/auth/login", "/api/v1/auth/logout", "/api/v1/profile", "/api/v1/coach"].includes(p));
  rec("Browser called only the seven documented backend paths (six Feature 001 + GET /api/v1/coach, F002 supersession rows 2/3/5)", unexpected.length === 0, unexpected.join(", ") || [...new Set(apiUrls)].join(", "));
}

// ---------------------------------------------------------------- run

let devtoolsPort = 0;
const started = Date.now();
try {
  chrome = spawn(
    BROWSER,
    [
      "--headless=new",
      "--remote-debugging-port=0",
      `--user-data-dir=${PROFILE}`,
      "--no-first-run",
      "--no-default-browser-check",
      "--disable-extensions",
      "--disable-sync",
      "--disable-background-networking",
      "about:blank",
    ],
    { stdio: "ignore" },
  );
  for (let i = 0; i < 80 && !devtoolsPort; i++) {
    try {
      devtoolsPort = Number(fs.readFileSync(path.join(PROFILE, "DevToolsActivePort"), "utf8").split("\n")[0]);
    } catch {
      // not written yet
    }
    if (!devtoolsPort) await sleep(250);
  }
  if (!devtoolsPort) throw new Error("The browser did not start a DevTools endpoint.");
  let target = null;
  for (let i = 0; i < 40 && !target; i++) {
    try {
      target = (await (await fetch(`http://127.0.0.1:${devtoolsPort}/json/list`)).json()).find((t) => t.type === "page");
    } catch {
      // not ready
    }
    if (!target) await sleep(250);
  }
  if (!target) throw new Error("No page target found.");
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

  console.log(`BrightPath verify-auth — run ${RUN}\nFrontend ${BASE} · Backend ${API}\nFictional accounts: ${A.email}, ${B.email}, jose.demo+${RUN}@example.com\n`);

  await httpChecks();
  await freshProfileCheck();
  await increment1Regression();
  await registrationAndSessionFlows();
  await dashboardResponsiveAndA11y();
  await rateLimitAndApiChecks();
  await privacyChecks();
} catch (e) {
  rec("HARNESS ERROR", false, e?.stack || String(e));
} finally {
  for (const r of results) console.log(`${r.pass ? "PASS" : "FAIL"}  ${r.id}\n      ${r.detail}`);
  const failed = results.filter((r) => !r.pass);
  console.log(`\nSUMMARY: ${results.length - failed.length}/${results.length} passed in ${Math.round((Date.now() - started) / 1000)} s (run ${RUN})`);
  if (failed.length) console.log(`FAILED: ${failed.map((r) => r.id).join("; ")}`);
  await cleanup();
  process.exitCode = failed.length ? 1 : 0;
}
