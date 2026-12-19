// BrightPath — Feature 002, Increment 2: Coach onboarding browser harness (task T066; quickstart §5;
// TR-015, TR-017 to TR-019, TR-023).
//
// Drives a headless Chromium-based browser over the DevTools Protocol with Node's built-in WebSocket and fetch
// (Node 22 or later; no dependencies), against the isolated browser-test instances (research R17):
//
//   backend/scripts/browser-test-backend.ps1 -Reset     (REQUIRED before every run, see "State" below)
//   backend/scripts/browser-test-backend.ps1 -Build
//   backend/scripts/browser-test-backend.ps1 -Start
//   node frontend/scripts/verify-coach.mjs --browser "<path to Chrome, Chromium or Edge>"
//   backend/scripts/browser-test-backend.ps1 -Stop
//
// Options (or environment variables):
//   --browser <path>   VERIFY_BROWSER     browser executable (required)
//   --base <url>       VERIFY_BASE_URL    frontend origin (default http://127.0.0.1:3001)
//   --api <url>        VERIFY_API_URL     backend origin (default http://127.0.0.1:8001)
//
// State: the journeys change the fixture accounts (start, save, discard and activate drafts; upload photos), so they
// run ONCE, IN ORDER, right after a fresh `-Reset`. A second run without a reset fails by design (for example,
// bt.ready is already Active). Accounts (CoachStateFixtureSeeder): bt.none (J6 none, J1), bt.draft (J6 draft, resume
// on a second profile), bt.none2 (J2, J8 after Sign Out), bt.photo (J5), bt.ready (J3 activation, J8 session
// expiry), bt.notlisted (J3 denial), bt.deactivated and bt.ineligible (J6 interim status view).
//
// Safety:
// - Fictional fixture accounts on the reserved browser-test.example domain only; the isolated browser-test backend
//   only (never the development database). No real personal data; generated images only (no image files kept).
// - It never prints the fixture password or cookie values (all details pass through a redaction step).
// - The browser profile and the generated image files live in new OS temporary directories, removed on exit. Each
//   account uses its own browser context ("second browser profile" = a separate context with its own cookies).
// - It signs in through the UI like a user. The only cookie manipulation is the deliberate session-expiry
//   simulation (deleting the session cookie), as quickstart §5 J2(d) and J8 call for.
// Results: PASS/FAIL records are assertions. INFO records are recorded outcomes (browser-controlled navigation,
// D-TECH.11) and are never counted as passes or failures. NOT RUN lists what this run cannot exercise.
// Exit code: 0 = every assertion passed, 1 = at least one failed, 2 = could not start.

import { spawn } from "node:child_process";
import { randomBytes } from "node:crypto";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import zlib from "node:zlib";

// ---------------------------------------------------------------- configuration

const argv = process.argv.slice(2);
function option(name, envName, fallback = "") {
  const i = argv.indexOf(`--${name}`);
  if (i >= 0 && argv[i + 1]) return argv[i + 1];
  return process.env[envName] || fallback;
}
const BROWSER = option("browser", "VERIFY_BROWSER");
const BASE = option("base", "VERIFY_BASE_URL", "http://127.0.0.1:3001").replace(/\/+$/, "");
const API = option("api", "VERIFY_API_URL", "http://127.0.0.1:8001").replace(/\/+$/, "");

if (!BROWSER || !fs.existsSync(BROWSER)) {
  console.error("Set the browser executable with --browser <path> or VERIFY_BROWSER (Chrome, Chromium, or Edge).");
  process.exit(2);
}
try {
  await fetch(`${BASE}/login`);
  await fetch(`${API}/up`);
} catch {
  console.error(`Start the browser-test frontend (${BASE}) and backend (${API}) before running this harness.`);
  process.exit(2);
}

// ---------------------------------------------------------------- fixture accounts (CoachStateFixtureSeeder)

const RUN = `${Date.now().toString(36)}${randomBytes(2).toString("hex")}`;
const PASSWORD = "Browser fixture pass 2026"; // fixture value for fictional accounts on the isolated database only
const acct = (key, first, last) => ({ email: `bt.${key}@browser-test.example`, first, last });
const NONE = acct("none", "Ana", "Reyes");
const NONE2 = acct("none2", "Ben", "Cruz");
const DRAFT = acct("draft", "Carla", "Santos");
const READY = acct("ready", "Dino", "Garcia");
const PHOTO = acct("photo", "Ella", "Lopez");
const NOTLISTED = acct("notlisted", "Fe", "Torres");
const DEACTIVATED = acct("deactivated", "Gino", "Ramos");
const INELIGIBLE = acct("ineligible", "Hana", "Flores");

// UI facts (contracts/ui-routes.md §2 to §4; components/coach/*).
const T = {
  intro: "Share what you know. Become a BrightPath Coach.",
  step: ["Professional profile", "Expertise and skills", "Experience and qualifications", "Review and preview"],
  unsavedTitle: "You have unsaved changes",
  discardTitle: "Discard your draft?",
  offlineSave: "We couldn't confirm whether your draft was saved.",
  discardedElsewhere: "This draft was discarded in another tab or device, so your changes weren't saved.",
  activationNote: "Coach activation isn't available yet. Your draft is saved and you can keep editing it.",
  activated: "Your Coach profile is set up.",
  draftSaved: "Draft saved.",
  photoType: "Choose a JPEG, PNG or WebP image.",
  photoSize: "Choose an image of 2 MB or less.",
  photoUnusable: "This photo can't be used. Upload it again.",
  photoUploaded: "New photo uploaded. Save or continue to keep it.",
  statusHeading: "Your Coach status",
  unavailable: "Coach features are currently unavailable.",
};

// ---------------------------------------------------------------- results (redacted)

const results = [];
const infos = [];
const notRun = [];
const secrets = new Set([PASSWORD]);
function redact(text) {
  let out = String(text);
  for (const s of secrets) if (s && s.length >= 6) out = out.split(s).join("[redacted]");
  return out;
}
const fmt = (detail) => redact(typeof detail === "string" ? detail : JSON.stringify(detail)).slice(0, 600);
function rec(id, pass, detail = "") {
  results.push({ id, pass: !!pass, detail: fmt(detail) });
}
/** A recorded outcome that is not an assertion (D-TECH.11: browser-controlled navigation). */
function info(id, detail = "") {
  infos.push({ id, detail: fmt(detail) });
}
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const J = JSON.stringify;

// ---------------------------------------------------------------- rate-limit pacing (login: 30/min per IP)

const slots = { login: [] };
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

// ---------------------------------------------------------------- generated test images (no files kept)

const FILES = fs.mkdtempSync(path.join(os.tmpdir(), "brightpath-coach-files-"));
const CRC = Array.from({ length: 256 }, (_, n) => {
  let c = n;
  for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
  return c >>> 0;
});
function crc32(buf) {
  let c = 0xffffffff;
  for (const b of buf) c = CRC[(c ^ b) & 0xff] ^ (c >>> 8);
  return (c ^ 0xffffffff) >>> 0;
}
function pngChunk(type, data) {
  const len = Buffer.alloc(4);
  len.writeUInt32BE(data.length);
  const body = Buffer.concat([Buffer.from(type, "ascii"), data]);
  const crc = Buffer.alloc(4);
  crc.writeUInt32BE(crc32(body));
  return Buffer.concat([len, body, crc]);
}
/** A minimal valid 8-bit RGB PNG; `row(y)` returns width × 3 bytes. */
function png(width, height, row) {
  const stride = width * 3 + 1;
  const raw = Buffer.alloc(stride * height);
  for (let y = 0; y < height; y++) row(y).copy(raw, y * stride + 1); // filter byte 0 (none)
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(width, 0);
  ihdr.writeUInt32BE(height, 4);
  ihdr[8] = 8; // bit depth
  ihdr[9] = 2; // colour type RGB
  return Buffer.concat([Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]), pngChunk("IHDR", ihdr), pngChunk("IDAT", zlib.deflateSync(raw)), pngChunk("IEND", Buffer.alloc(0))]);
}
const gradient = (w, h, [r, g, b]) =>
  png(w, h, (y) => {
    const line = Buffer.alloc(w * 3);
    for (let x = 0; x < w; x++) line.set([r, Math.round(g * (y / h)), Math.round(b * (x / w))], x * 3);
    return line;
  });
const IMG = {
  a: path.join(FILES, "coach-a.png"),
  b: path.join(FILES, "coach-b.png"),
  big: path.join(FILES, "coach-large.png"),
  text: path.join(FILES, "not-an-image.txt"),
};
fs.writeFileSync(IMG.a, gradient(256, 256, [40, 160, 220])); // ≥ 128 × 128 (contracts §9)
fs.writeFileSync(IMG.b, gradient(320, 320, [220, 120, 60]));
fs.writeFileSync(IMG.big, png(1000, 1000, () => randomBytes(3000))); // incompressible: about 3 MB > 2 MB
fs.writeFileSync(IMG.text, "This is a text file, not an image.\n");

// ---------------------------------------------------------------- CDP connections

const PROFILE = fs.mkdtempSync(path.join(os.tmpdir(), "brightpath-verify-coach-"));
let chrome = null;
let devtoolsPort = 0;
let browser = null; // browser-level connection (Target.*)
let cur = null; // current page connection
const conns = new Set();

class Conn {
  constructor(url, name) {
    this.url = url;
    this.name = name;
    this.pending = new Map();
    this.listeners = new Set();
    this.msgId = 0;
    this.dialogs = []; // native JavaScript dialogs (beforeunload), recorded then accepted
    this.blocked = new Set();
  }
  async open() {
    this.ws = new WebSocket(this.url);
    await new Promise((resolve, reject) => {
      this.ws.addEventListener("open", resolve, { once: true });
      this.ws.addEventListener("error", reject, { once: true });
    });
    this.ws.addEventListener("message", (event) => {
      const m = JSON.parse(event.data);
      if (m.id && this.pending.has(m.id)) {
        const p = this.pending.get(m.id);
        this.pending.delete(m.id);
        clearTimeout(p.timer);
        if (m.error) p.reject(new Error(m.error.message));
        else p.resolve(m.result);
      } else if (m.method) for (const l of [...this.listeners]) l(m);
    });
    conns.add(this);
    return this;
  }
  send(method, params = {}) {
    return new Promise((resolve, reject) => {
      const id = ++this.msgId;
      const timer = setTimeout(() => {
        this.pending.delete(id);
        reject(new Error(`CDP timeout: ${method}`));
      }, 30_000);
      this.pending.set(id, { resolve, reject, timer });
      try {
        this.ws.send(JSON.stringify({ id, method, params }));
      } catch (e) {
        clearTimeout(timer);
        this.pending.delete(id);
        reject(e);
      }
    });
  }
  close() {
    conns.delete(this);
    try {
      this.ws.close();
    } catch {
      // already closed
    }
  }
}
const send = (method, params) => cur.send(method, params);

// Network, console, error and dialog capture (all pages).
const requests = [];
const consoleApi = [];
const pageErrors = [];
function capture(conn) {
  const byId = new Map();
  conn.listeners.add((m) => {
    const p = m.params;
    if (m.method === "Network.requestWillBeSent") {
      const r = { page: conn.name, url: p.request.url, method: p.request.method, post: p.request.postData || "", t: Date.now(), status: 0, failed: "" };
      requests.push(r);
      byId.set(p.requestId, r);
    } else if (m.method === "Network.responseReceived") {
      const r = byId.get(p.requestId);
      if (r) r.status = p.response.status;
    } else if (m.method === "Network.loadingFailed") {
      const r = byId.get(p.requestId);
      if (r) r.failed = p.errorText;
    } else if (m.method === "Runtime.consoleAPICalled") {
      consoleApi.push(p.args.map((a) => a.value ?? a.description ?? "").join(" "));
    } else if (m.method === "Runtime.exceptionThrown") {
      pageErrors.push(p.exceptionDetails.exception?.description || p.exceptionDetails.text);
    } else if (m.method === "Page.javascriptDialogOpening") {
      conn.dialogs.push({ type: p.type, t: Date.now() });
      conn.send("Page.handleJavaScriptDialog", { accept: true }).catch(() => {});
    } else if (m.method === "Fetch.requestPaused") {
      // Simulated backend outage for chosen API paths: matching requests fail as if the connection were refused.
      const hit = [...conn.blocked].some((f) => p.request.url.includes(f));
      const command = hit ? conn.send("Fetch.failRequest", { requestId: p.requestId, errorReason: "ConnectionRefused" }) : conn.send("Fetch.continueRequest", { requestId: p.requestId });
      command.catch(() => {});
    }
  });
}
async function block(fragment) {
  cur.blocked.add(fragment);
  await send("Fetch.enable", { patterns: [...cur.blocked].map((f) => ({ urlPattern: `*${f}*` })) });
}
async function unblockAll() {
  cur.blocked.clear();
  await send("Fetch.disable");
}

/** A new page (tab). Without `contextId` it opens a new browser context: a separate "browser profile". */
async function newPage(name, contextId) {
  let browserContextId = contextId;
  if (!browserContextId) browserContextId = (await browser.send("Target.createBrowserContext", {})).browserContextId;
  const { targetId } = await browser.send("Target.createTarget", { url: "about:blank", browserContextId });
  const conn = await new Conn(`ws://127.0.0.1:${devtoolsPort}/devtools/page/${targetId}`, name).open();
  conn.targetId = targetId;
  conn.contextId = browserContextId;
  conn.ownsContext = !contextId;
  capture(conn);
  for (const d of ["Page", "Runtime", "Network", "DOM"]) await conn.send(`${d}.enable`);
  await conn.send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
  return conn;
}
async function closePage(conn) {
  conn.close();
  await browser.send("Target.closeTarget", { targetId: conn.targetId }).catch(() => {});
  if (conn.ownsContext) await browser.send("Target.disposeBrowserContext", { browserContextId: conn.contextId }).catch(() => {});
}
const focusPage = (conn) => {
  cur = conn;
  return conn;
};

let cleaned = false;
async function cleanup() {
  if (cleaned) return;
  cleaned = true;
  for (const c of [...conns]) c.close();
  if (chrome && chrome.exitCode === null) {
    const exited = new Promise((resolve) => chrome.once("exit", resolve));
    chrome.kill();
    await Promise.race([exited, sleep(5000)]);
  }
  for (const dir of [PROFILE, FILES]) {
    try {
      fs.rmSync(dir, { recursive: true, force: true, maxRetries: 10, retryDelay: 300 });
    } catch {
      // reported below
    }
    if (fs.existsSync(dir)) console.error(`Could not remove the temporary directory: ${dir}`);
  }
}
process.on("SIGINT", () => {
  void cleanup().then(() => process.exit(130));
});

// ---------------------------------------------------------------- page helpers (verify-auth.mjs style)

async function ev(expression) {
  const r = await send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
  if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text);
  return r.result.value;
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
async function loaded(action) {
  const done = new Promise((resolve) => {
    const l = (m) => {
      if (m.method === "Page.loadEventFired") {
        cur.listeners.delete(l);
        resolve();
      }
    };
    cur.listeners.add(l);
  });
  await action();
  await Promise.race([done, sleep(20_000)]);
  await sleep(150);
}
const go = (p) => loaded(() => send("Page.navigate", { url: BASE + p }));
const reload = () => loaded(() => send("Page.reload"));
/** Navigate and sample the page continuously until `until` holds (or the timeout passes). */
async function navSample(p, sampleExpr, until, timeout = 15_000) {
  const samples = [];
  await send("Page.navigate", { url: BASE + p });
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    try {
      samples.push(await ev(sampleExpr));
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
/** Sample until `until` holds; reports whether any dialog was open meanwhile, and how long it took. */
async function watchUntil(until, timeout = 15_000) {
  const t0 = Date.now();
  let dialogSeen = false;
  let ok = false;
  while (Date.now() - t0 < timeout) {
    try {
      if (await ev(`!!document.querySelector('dialog[open]')`)) dialogSeen = true;
      if (await ev(until)) {
        ok = true;
        break;
      }
    } catch {
      // between documents
    }
    await sleep(25);
  }
  return { ok, dialogSeen, ms: Date.now() - t0 };
}
async function key(k) {
  const map = { Tab: [9, "Tab", ""], Enter: [13, "Enter", "\r"], Escape: [27, "Escape", ""] };
  const [vk, code, text] = map[k];
  const base = { key: k, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk };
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
async function mouse(box) {
  await send("Input.dispatchMouseEvent", { type: "mouseMoved", x: box.x, y: box.y });
  await send("Input.dispatchMouseEvent", { type: "mousePressed", x: box.x, y: box.y, button: "left", clickCount: 1 });
  await send("Input.dispatchMouseEvent", { type: "mouseReleased", x: box.x, y: box.y, button: "left", clickCount: 1 });
  await sleep(80);
}
const visible = (selector, test) => `[...document.querySelectorAll(${J(selector)})].find(e => e.offsetParent && (${test}))`;
const click = async (selector) => mouse(await centre(`document.querySelector(${J(selector)})`, selector));
const clickText = async (selector, text) => mouse(await centre(visible(selector, `e.textContent.trim() === ${J(text)}`), `${selector} "${text}"`));
const clickStarts = async (selector, text) => mouse(await centre(visible(selector, `e.textContent.trim().startsWith(${J(text)})`), `${selector} "${text}…"`));
/** The visible Learner sidebar's Home item (application-controlled navigation, ui-routes §3.1). */
const sidebarHome = async () => mouse(await centre(visible('nav[aria-label="Learner workspace"] a', `e.getAttribute('href') === '/home'`), "sidebar Home"));
const inputByLabel = (label) =>
  `(() => { const l = [...document.querySelectorAll('label')].find(l => l.textContent.trim().startsWith(${J(label)})); return l ? document.getElementById(l.htmlFor) : null; })()`;
async function fill(label, text) {
  await ev(`${inputByLabel(label)}.focus()`);
  await ev(`${inputByLabel(label)}.select()`);
  await type(text);
}
/** Replace a field's value by clicking it (a real user activation), selecting its text and typing. */
async function setText(id, text) {
  await click(`#${id}`);
  await ev(`document.getElementById(${J(id)}).select()`);
  await type(text);
}
const valueOf = (id) => ev(`document.getElementById(${J(id)})?.value ?? null`);
const path_ = () => ev("location.pathname");
const statusTexts = async () => (await ev(`[...document.querySelectorAll('[role=status]')].map(s => s.textContent.trim().replace(/\\s+/g, ' '))`)).filter(Boolean);
const mainText = () => ev(`document.querySelector('main')?.innerText ?? ''`);
const bodyHas = (text) => ev(`(document.body?.innerText ?? '').includes(${J(text)})`);

// Account menu (Feature 001 shell): opens the avatar menu if closed, then clicks the item.
const AVATAR = 'header button[aria-label="Account menu"]';
async function accountMenu(text) {
  if (!(await ev(`document.querySelector(${J(AVATAR)})?.getAttribute('aria-expanded') === 'true'`))) {
    await click(AVATAR);
    await waitFor(`document.querySelector(${J(AVATAR)})?.getAttribute('aria-expanded') === 'true'`);
  }
  await clickText(text === "Sign Out" ? "header button" : "header a", text);
}
async function closeMenu() {
  if (await ev(`!document.querySelector('dialog[open]') && document.querySelector(${J(AVATAR)})?.getAttribute('aria-expanded') === 'true'`)) await key("Escape");
}

// Cookies (values are never printed; they are added to the redaction set).
async function apiCookies() {
  const { cookies } = await send("Network.getCookies", { urls: [`${API}/`] });
  for (const c of cookies) secrets.add(c.value);
  return cookies;
}
const sessionCookie = (cs) => cs.find((c) => c.httpOnly && !c.name.startsWith("remember_") && c.name !== "XSRF-TOKEN");
async function apiIdle(timeout = 15_000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    if (!requests.some((r) => r.page === cur.name && r.url.startsWith(API) && r.method !== "OPTIONS" && !r.status && !r.failed)) return true;
    await sleep(100);
  }
  return false;
}
/** Session expiry simulation (J2(d), J8): delete this browser profile's session cookie once the API is idle. */
async function expireSession() {
  await apiIdle();
  const s = sessionCookie(await apiCookies());
  if (s) await send("Network.deleteCookies", { name: s.name, url: `${API}/` });
  return !!s;
}

// API traffic seen by the browser.
const apiPath = (r) => new URL(r.url).pathname;
const apiReq = (pathTest, since = 0, method) =>
  requests.filter((r) => r.t >= since && r.url.startsWith(API) && r.method !== "OPTIONS" && (typeof pathTest === "string" ? apiPath(r) === pathTest : pathTest.test(apiPath(r))) && (!method || r.method === method));
async function waitFinal(pathTest, since, method, timeout = 20_000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    const done = apiReq(pathTest, since, method).filter((r) => (r.status && r.status !== 419) || r.failed);
    if (done.length) return done.at(-1);
    await sleep(50);
  }
  return null;
}
const DRAFT_PATH = "/api/v1/coach/onboarding-draft";
const PHOTOS = "/api/v1/coach/photos";
const PHOTO_ID = /^\/api\/v1\/coach\/photos\/[^/]+$/;
const PHOTO_DISCARD = /^\/api\/v1\/coach\/photos\/[^/]+\/discard$/;

// Coach pages.
const stepIs = (title) => `document.querySelector('#step-heading')?.textContent.trim() === ${J(title)} && !document.querySelector('main [aria-busy=true]')`;
const introShown = `document.querySelector('#intro-heading')?.textContent.trim() === ${J(T.intro)}`;
const stepTitle = () => ev(`document.querySelector('#step-heading')?.textContent.trim() ?? null`);
const onboardingReady = `location.pathname === '/coach/onboarding' && (${introShown} || (!!document.querySelector('#step-heading') && !document.querySelector('main [aria-busy=true]')))`;
const homeReady = `location.pathname === '/home' && /^Welcome, /.test(document.querySelector('main h1')?.textContent ?? '') && !document.querySelector('section[aria-labelledby=coach-heading] [aria-busy=true]')`;
const homeCard = () => ev(`document.querySelector('section[aria-labelledby=coach-heading] a')?.textContent.trim() ?? null`);
const homeCardHref = () => ev(`document.querySelector('section[aria-labelledby=coach-heading] a')?.getAttribute('href') ?? null`);
const sidebarLinks = () => ev(`[...document.querySelectorAll('aside nav a, nav[aria-label$="workspace"] a')].filter(a => a.offsetParent).map(a => a.textContent.trim() + '→' + a.getAttribute('href'))`);
const continueBtn = "main form button[type=submit]";
const mainButtons = "main button:not(dialog *)";
const dialogInfo = () =>
  ev(`(() => { const d = document.querySelector('dialog[open]'); if (!d) return null; const t = document.getElementById(d.getAttribute('aria-labelledby') || ''); return { title: t?.textContent.trim() ?? null, described: !!document.getElementById(d.getAttribute('aria-describedby') || ''), buttons: [...d.querySelectorAll('button')].map(b => b.textContent.trim()), focus: d.contains(document.activeElement) ? document.activeElement.textContent.trim() : '(outside)' }; })()`);
const dialogOpen = (timeout = 4000) => waitFor(`!!document.querySelector('dialog[open]')`, timeout);
const dialogClosed = (timeout = 4000) => waitFor(`!document.querySelector('dialog[open]')`, timeout);
const pressed = (containerId) => ev(`[...document.querySelectorAll('#${containerId} button[aria-pressed=true]')].map(b => b.textContent.trim().split('\\n')[0])`);
const skills = () => ev(`[...document.querySelectorAll('ul[aria-label="Selected subjects and skills"] li')].map(li => li.textContent.trim())`);
const photoField = () =>
  ev(`(() => { const f = document.getElementById('co-photo-label')?.parentElement; if (!f) return null; const img = f.querySelector('img'); return { img: img ? img.getAttribute('src') : null, initials: img ? null : (f.querySelector('span[aria-hidden=true]')?.textContent.trim() ?? null), button: document.getElementById('co-photo-button')?.textContent.trim() ?? null, error: document.getElementById('co-photo-error')?.textContent.trim() ?? null, status: f.querySelector('[role=status]')?.textContent.trim() ?? '' }; })()`);
/** No Coach information on screen (guest and signed-out checks). */
const coachPainted = `!!document.querySelector('#intro-heading, #step-heading') || /Your Coach status|Coach status:|Coach workspace|Welcome, /.test(document.querySelector('main')?.innerText ?? '')`;

/** Use the wizard's own Back until step 1 (no request is sent). */
async function toStep(n) {
  for (let i = 0; i < 4; i++) {
    const t = await stepTitle();
    const idx = T.step.indexOf(t);
    if (idx + 1 === n) return true;
    if (idx + 1 < n || idx < 0) return false;
    await clickText(mainButtons, "Back");
    await waitFor(`document.querySelector('#step-heading')?.textContent.trim() === ${J(T.step[idx - 1])}`, 5000);
  }
  return (await stepTitle()) === T.step[n - 1];
}
async function openOnboarding() {
  await go("/coach/onboarding");
  return waitFor(onboardingReady, 20_000);
}
async function chooseFile(file) {
  const { root } = await send("DOM.getDocument", { depth: 0 });
  const { nodeId } = await send("DOM.querySelector", { nodeId: root.nodeId, selector: "#co-photo" });
  if (!nodeId) throw new Error("photo input not found");
  await send("DOM.setFileInputFiles", { files: [file], nodeId });
}
async function storageCheck(label) {
  const s = await ev(`({ ls: Object.keys(localStorage).length, ss: Object.keys(sessionStorage).length })`);
  storageSeen.push({ profile: label, ...s });
}
const storageSeen = [];

async function signIn(account) {
  await go("/login");
  await waitFor(`!!document.querySelector('form button[type=submit]') && !document.querySelector('form button[type=submit]').disabled`);
  await fill("Email address", account.email);
  await fill("Password", PASSWORD);
  await slot("login", 25);
  await click("form button[type=submit]");
  const ok = await waitFor(homeReady, 25_000);
  return ok && (await ev(`document.querySelector('main h1')?.textContent.trim()`)) === `Welcome, ${account.first}!`;
}
/** A fresh browser profile (context) signed in as `account`; becomes the current page. */
async function profileFor(account, label) {
  focusPage(await newPage(label));
  const ok = await signIn(account);
  if (!ok) throw new Error(`sign-in failed for ${label}`);
  return cur;
}
async function fillStep1({ headline, introduction, languages }) {
  await setText("co-headline", headline);
  await setText("co-introduction", introduction);
  const on = await pressed("co-languages");
  for (const l of languages) if (!on.includes(l)) await clickText("#co-languages button", l);
}
async function saveAndExitMain() {
  const since = Date.now();
  await clickText(mainButtons, "Save and exit");
  const r = await waitFinal(DRAFT_PATH, since, "PATCH");
  const home = r?.status === 200 ? await waitFor(homeReady, 15_000) : false;
  const flash = home ? await waitFor(`[...document.querySelectorAll('main [role=status]')].some(s => s.textContent.trim() === ${J(T.draftSaved)})`, 5000) : false;
  return { status: r?.status ?? (r?.failed || "none"), home, flash };
}

// ---------------------------------------------------------------- checks

async function httpChecks() {
  const r = await fetch(`${API}/api/v1/coach`, { headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest", Origin: BASE } });
  rec("H-C1 GET /api/v1/coach as a guest → 401 (protected)", r.status === 401, `status=${r.status}`);
}

/** J8 (guests) + KI-1 repeats on Coach routes (TR-019, TR-023). */
async function j8Guests() {
  focusPage(await newPage("guest"));
  const repeats = 5;
  const outcome = [];
  await send("Emulation.setCPUThrottlingRate", { rate: 4 });
  for (let i = 1; i <= repeats; i++) {
    for (const p of ["/coach/onboarding", "/coach/dashboard"]) {
      const since = Date.now();
      const s = await navSample(p, `({ path: location.pathname, painted: ${coachPainted} })`, `location.pathname === '/login'`, 20_000);
      const o = { run: i, route: p, final: s.at(-1)?.path, painted: s.some((x) => x.painted), samples: s.length };
      if (o.final !== "/login") {
        o.me = apiReq("/api/v1/auth/me", since, "GET").map((r) => r.status || r.failed || "pending");
        o.alert = await ev(`document.querySelector('main [role=alert]')?.textContent.trim() ?? ''`).catch(() => "");
      }
      outcome.push(o);
    }
  }
  await send("Emulation.setCPUThrottlingRate", { rate: 1 });
  const failed = outcome.filter((o) => o.final !== "/login" || o.painted);
  rec(`J8a guest: /coach/onboarding and /coach/dashboard → /login, no Coach information painted (${repeats} repeats each, CPU 4×; KI-1, TR-023)`, failed.length === 0, failed.length ? failed : `${outcome.length} navigations, all → /login, nothing painted`);
  if (failed.length) info("J8a KI-1 recurrence diagnostics (cause not assumed)", failed);

  await go("/become-a-coach");
  const b = await ev(`({ path: location.pathname, h1: !!document.querySelector('h1'), links: [...document.querySelectorAll('main a')].filter(a => a.offsetParent).map(a => a.textContent.trim() + '→' + a.getAttribute('href')) })`);
  rec("J8b guest: /become-a-coach is public, with Sign in to get started (/login) and Sign Up (/signup)", b.path === "/become-a-coach" && b.h1 && b.links.includes("Sign in to get started→/login") && b.links.includes("Sign Up→/signup"), b);
  await storageCheck("guest");
  await closePage(cur);
}

/** J6 (none) + J1 onboarding (bt.none), with resume and discard on a second browser profile. */
async function j1Onboarding() {
  const p1 = await profileFor(NONE, "none-1");

  // ----- J6 none: entry points, no lifecycle status, no draft until Get started
  const card = await homeCard();
  const side = await sidebarLinks();
  rec("J6a none: Home card Become a Coach → /coach/onboarding; sidebar Become a Coach", card === "Become a Coach" && (await homeCardHref()) === "/coach/onboarding" && side.includes("Become a Coach→/coach/onboarding"), { card, side });
  const sinceIntro = Date.now();
  await go("/coach/dashboard");
  const toIntro = await waitFor(`location.pathname === '/coach/onboarding' && ${introShown}`, 20_000);
  rec("J6b none: /coach/dashboard → /coach/onboarding introduction; no Coach status shown; no draft created", toIntro && !(await bodyHas("Coach status")) && apiReq(DRAFT_PATH, sinceIntro, "POST").length === 0 && apiReq("/api/v1/coach/dashboard", sinceIntro).length === 0, { toIntro, path: await path_() });

  // ----- J1a Get started creates the draft; focus moves to the step heading
  const since1 = Date.now();
  await clickText(mainButtons, "Get started");
  const started = await waitFor(stepIs(T.step[0]), 15_000);
  const post = apiReq(DRAFT_PATH, since1, "POST").at(-1);
  rec("J1a Get started → POST draft 201 → step 1 Professional profile, focus on the step heading", started && post?.status === 201 && (await ev(`document.activeElement?.id`)) === "step-heading", { status: post?.status, step: await stepTitle(), focus: await ev(`document.activeElement?.id`) });

  // ----- J1b Continue with empty step 1 → client errors, focus first field, summary, no request
  const since2 = Date.now();
  await click(continueBtn);
  await sleep(400);
  const e1 = await ev(`({ invalid: document.querySelectorAll('main [aria-invalid=true]').length, focus: document.activeElement?.id, headlineDesc: (document.getElementById('co-headline')?.getAttribute('aria-describedby') || '').split(' ').map(id => document.getElementById(id)?.textContent.trim()).join(' | ') })`);
  const summary = (await statusTexts()).join(" | ");
  rec("J1b empty step 1: errors linked by aria-describedby, focus on the headline, summary in a status region, no PATCH", e1.invalid >= 2 && e1.focus === "co-headline" && /Enter a professional headline\./.test(e1.headlineDesc) && /needs? attention/.test(summary) && apiReq(DRAFT_PATH, since2, "PATCH").length === 0, { ...e1, summary });

  // ----- J1c Continue does not advance without a 200 (backend unreachable)
  const S = { headline: "Science coach for curious learners", introduction: "I help learners understand science through simple experiments and clear explanations.", languages: ["Filipino", "English"] };
  await fillStep1(S);
  await block(DRAFT_PATH);
  await click(continueBtn);
  const offline = await waitFor(`[...document.querySelectorAll('[role=status]')].some(s => s.textContent.includes(${J(T.offlineSave)}))`, 10_000);
  const stayed = await stepTitle();
  await unblockAll();
  rec("J1c Continue with the backend unreachable: stays on step 1, input kept, failure announced (no false Saved)", offline && stayed === T.step[0] && (await valueOf("co-headline")) === S.headline && !(await statusTexts()).some((t) => t === T.draftSaved), { offline, step: stayed });

  // ----- J1d Continue saves with advance: true and advances only after a 200
  const since3 = Date.now();
  await click(continueBtn);
  const r3 = await waitFinal(DRAFT_PATH, since3, "PATCH");
  const at2 = await waitFor(stepIs(T.step[1]), 10_000);
  rec("J1d Continue → PATCH 200 (advance: true) → step 2 Expertise and skills", r3?.status === 200 && /"advance":true/.test(r3.post) && at2, { status: r3?.status, step: await stepTitle() });

  // Step 2: an area and a custom skill.
  await clickStarts("#co-learning-areas button", "Academics");
  await click("#co-skill-input");
  await type("Physics");
  await key("Enter");
  await sleep(150);
  const since4 = Date.now();
  await click(continueBtn);
  const r4 = await waitFinal(DRAFT_PATH, since4, "PATCH");
  const at3 = await waitFor(stepIs(T.step[2]), 10_000);

  // ----- J1e the wizard's Back keeps input without a request
  const since5 = Date.now();
  await clickText(mainButtons, "Back");
  await waitFor(stepIs(T.step[1]), 5000);
  const kept = { skills: await skills(), areas: await pressed("co-learning-areas") };
  rec("J1e step 3 → wizard Back → step 2 with the values kept, no request sent", r4?.status === 200 && at3 && kept.skills.some((s) => s.startsWith("Physics")) && kept.areas.some((a) => a.startsWith("Academics")) && apiReq(DRAFT_PATH, since5).length === 0, kept);
  await click(continueBtn);
  await waitFor(stepIs(T.step[2]), 10_000);

  // ----- J1f Save and exit → 200 → /home with "Draft saved." (once)
  const experience = "Five years of tutoring high school science.";
  await setText("co-experience", experience);
  const sx = await saveAndExitMain();
  const cardAfter = await homeCard();
  await clickText("aside nav a, nav a", "Discover Coaches");
  await waitFor(`location.pathname === '/discover'`);
  await clickText("aside nav a, nav a", "Home");
  await waitFor(homeReady);
  const again = (await statusTexts()).includes(T.draftSaved);
  rec("J1f Save and exit → PATCH 200 → /home announces Draft saved. once (role=status); card Continue Coach setup", sx.status === 200 && sx.home && sx.flash && !again && cardAfter === "Continue Coach setup", { ...sx, cardAfter, shownAgainAfterNavigation: again });

  // ----- J1g resume on a second browser profile at the saved step with every saved value (SC-002)
  const p2 = await profileFor(NONE, "none-2");
  await openOnboarding();
  const resume = { step: await stepTitle(), experience: await valueOf("co-experience"), progress: (await mainText()).match(/Draft progress: \d+%/)?.[0] ?? null };
  await toStep(2);
  resume.skills = await skills();
  resume.areas = await pressed("co-learning-areas");
  await toStep(1);
  resume.headline = await valueOf("co-headline");
  resume.introduction = await valueOf("co-introduction");
  resume.languages = await pressed("co-languages");
  rec(
    "J1g second browser profile: resumes at step 3 with every saved value (step 1 to 3)",
    resume.step === T.step[2] && resume.experience === experience && resume.skills.some((s) => s.startsWith("Physics")) && resume.areas.some((a) => a.startsWith("Academics")) && resume.headline === S.headline && resume.introduction === S.introduction && S.languages.every((l) => resume.languages.includes(l)),
    resume,
  );

  // Profile 1 edits step 3 without saving; profile 2 then discards the draft.
  focusPage(p1);
  await openOnboarding();
  await waitFor(stepIs(T.step[2]), 10_000);
  await setText("co-experience", `Changed in profile one ${RUN}`);

  focusPage(p2);
  await clickText(mainButtons, "Discard draft");
  await dialogOpen();
  const dd = await dialogInfo();
  await clickText("dialog[open] button", "Keep draft");
  const keptDraft = (await dialogClosed()) && (await stepTitle()) === T.step[0];
  const since6 = Date.now();
  await clickText(mainButtons, "Discard draft");
  await dialogOpen();
  await clickText("dialog[open] button", "Discard draft");
  const r6 = await waitFinal(`${DRAFT_PATH}/discard`, since6, "POST");
  const intro2 = await waitFor(introShown, 10_000);
  const discardNotice = (await statusTexts()).join(" | ");
  rec(
    "J1h discard: confirmation (Discard your draft?, initial focus Keep draft); Keep draft keeps it; Discard draft → 200 → introduction, announced",
    dd?.title === T.discardTitle && dd.described && dd.focus === "Keep draft" && keptDraft && r6?.status === 200 && intro2 && discardNotice.length > 0,
    { dialog: dd, keptDraft, status: r6?.status, notice: discardNotice },
  );
  await storageCheck("none-2");
  await closePage(p2);

  // ----- J1i a save after discard in another profile returns to the entry state, honestly
  focusPage(p1);
  const since7 = Date.now();
  await clickText(mainButtons, "Save and exit");
  const r7 = await waitFinal(DRAFT_PATH, since7, "PATCH");
  const w7 = await watchUntil(introShown, 10_000);
  const n7 = (await statusTexts()).join(" | ");
  rec("J1i save after discard elsewhere → 404 → introduction with the discarded-elsewhere notice, no dialog, no Saved", r7?.status === 404 && w7.ok && !w7.dialogSeen && n7.includes(T.discardedElsewhere) && (await path_()) === "/coach/onboarding" && !n7.includes(T.draftSaved), { status: r7?.status, ...w7, notice: n7 });
  await storageCheck("none-1");
  await closePage(p1);
}

/** J6 (draft) + resume of the seeded draft on two browser profiles. */
async function j6Draft() {
  const a = await profileFor(DRAFT, "draft-1");
  const card = await homeCard();
  const side = await sidebarLinks();
  await go("/coach/dashboard");
  const redirected = await waitFor(`location.pathname === '/coach/onboarding' && ${stepIs(T.step[1])}`, 20_000);
  rec("J6c draft: Home card Continue Coach setup; sidebar Become a Coach; /coach/dashboard → onboarding at the saved step 2; no Coach status", card === "Continue Coach setup" && side.includes("Become a Coach→/coach/onboarding") && redirected && !(await bodyHas("Coach status")), { card, side, step: await stepTitle() });
  const read = async () => {
    await openOnboarding();
    const step = await stepTitle();
    await toStep(1);
    return { step, headline: await valueOf("co-headline"), introduction: await valueOf("co-introduction"), languages: await pressed("co-languages") };
  };
  const first = await read();
  const b = await profileFor(DRAFT, "draft-2");
  const second = await read();
  const expected = (x) => x.step === T.step[1] && x.headline === "Mathematics and physics coach" && x.introduction === "I help high school learners understand algebra and physics through worked examples." && x.languages.includes("Filipino") && x.languages.includes("English");
  rec("J6d draft resume on two browser profiles: step 2, saved step-1 values intact on both (SC-002)", expected(first) && expected(second), { first, second });
  await storageCheck("draft-2");
  await closePage(b);
  focusPage(a);
  await storageCheck("draft-1");
  await closePage(a);
}

/** J2 unsaved changes (FR-108 as clarified by D-TECH.11): (a) asserted, (b) recorded, (c) asserted, (d) asserted. */
async function j2Unsaved() {
  focusPage(await newPage("none2"));
  await signIn(NONE2);
  await openOnboarding();
  await clickText(mainButtons, "Get started");
  await waitFor(stepIs(T.step[0]));
  let saved = "Coding coach for new programmers";
  await fillStep1({ headline: saved, introduction: "I teach beginners how to write their first programs, one small project at a time.", languages: ["English"] });
  await click(continueBtn);
  await waitFor(stepIs(T.step[1]), 10_000);
  await toStep(1);

  // ----- (a) every application-controlled surface opens the dialog; Stay keeps everything
  const U1 = `Unsaved one ${RUN}`;
  await setText("co-headline", U1);
  const surfaces = [
    ["logo", () => click('header a[aria-label="BrightPath home"]')],
    ["sidebar Home", sidebarHome],
    ["switcher Coach", () => clickText('nav[aria-label="Switch workspace"] a', "Coach")],
    ["account menu Dashboard", () => accountMenu("Dashboard")],
    ["account menu My Profile", () => accountMenu("My Profile")],
    ["Sign Out", () => accountMenu("Sign Out")],
    ["in-page Go to My Profile", () => click('main a[href="/dashboard/profile"]')],
  ];
  const a = [];
  for (const [name, act] of surfaces) {
    const since = Date.now();
    await act();
    const opened = await dialogOpen();
    const d = await dialogInfo();
    const pathOpen = await path_();
    if (opened) await clickText("dialog[open] button", "Stay");
    const closed = await dialogClosed();
    await closeMenu();
    a.push({ name, opened, title: d?.title, buttons: d?.buttons, focus: d?.focus, path: pathOpen, closed, kept: (await valueOf("co-headline")) === U1, requests: apiReq(/\/api\/v1\/(auth\/logout|coach\/onboarding-draft)/, since).length });
  }
  const aOk = a.every((x) => x.opened && x.title === T.unsavedTitle && x.focus === "Stay" && x.buttons?.join("|") === "Stay|Leave without saving|Save and exit" && x.path === "/coach/onboarding" && x.closed && x.kept && x.requests === 0);
  rec("J2a(1) with unsaved changes, logo, sidebar, switcher, account menu (Dashboard, My Profile), Sign Out and the in-page My Profile link each open the dialog (initial focus Stay); Stay keeps input and route, no request", aOk, a);

  // Leave without saving: continues, discards only the unsaved change.
  const sinceLeave = Date.now();
  await sidebarHome();
  await dialogOpen();
  await clickText("dialog[open] button", "Leave without saving");
  const left = await waitFor(homeReady, 10_000);
  const noSave = apiReq(DRAFT_PATH, sinceLeave, "PATCH").length === 0;
  await clickText("section[aria-labelledby=coach-heading] a", "Continue Coach setup");
  await waitFor(onboardingReady, 15_000);
  await toStep(1);
  const afterLeave = await valueOf("co-headline");
  rec("J2a(2) Leave without saving → destination, no save; on return the last saved value (unsaved change gone)", left && noSave && afterLeave === saved, { left, noSave, headline: afterLeave });

  // Save and exit from the dialog: saves, then continues.
  const U2 = `Saved two ${RUN}`;
  await setText("co-headline", U2);
  const sinceSx = Date.now();
  await click('main a[href="/dashboard/profile"]');
  await dialogOpen();
  await clickText("dialog[open] button", "Save and exit");
  const rSx = await waitFinal(DRAFT_PATH, sinceSx, "PATCH");
  const atProfile = await waitFor(`location.pathname === '/dashboard/profile'`, 15_000);
  await openOnboarding();
  await toStep(1);
  const afterSx = await valueOf("co-headline");
  rec("J2a(3) dialog Save and exit → PATCH 200 → destination; the change is saved", rSx?.status === 200 && atProfile && afterSx === U2, { status: rSx?.status, atProfile, headline: afterSx });
  saved = U2;

  // Failed Save and exit: stays with the input and a failure message.
  const U3 = `Unsaved three ${RUN}`;
  await setText("co-headline", U3);
  await block(DRAFT_PATH);
  await sidebarHome();
  await dialogOpen();
  await clickText("dialog[open] button", "Save and exit");
  const failMsg = await waitFor(`[...document.querySelectorAll('[role=status]')].some(s => s.textContent.includes(${J(T.offlineSave)}))`, 10_000);
  await unblockAll();
  const fail = { message: failMsg, dialogClosed: await dialogClosed(), path: await path_(), headline: await valueOf("co-headline") };
  rec("J2a(4) failed Save and exit (backend unreachable): stays on onboarding with the input and a failure message", fail.message && fail.dialogClosed && fail.path === "/coach/onboarding" && fail.headline === U3, fail);

  // No dialog without changes.
  await setText("co-headline", saved);
  await sleep(150);
  await sidebarHome();
  const clean = await watchUntil(homeReady, 10_000);
  rec("J2a(5) without unsaved changes: sidebar navigation leaves at once, no dialog", clean.ok && !clean.dialogSeen, clean);

  // Sign Out with unsaved changes → Leave without saving signs out at once.
  await clickText("section[aria-labelledby=coach-heading] a", "Continue Coach setup");
  await waitFor(onboardingReady, 15_000);
  await toStep(1);
  await setText("co-headline", `Unsaved four ${RUN}`);
  const sinceOut = Date.now();
  await accountMenu("Sign Out");
  await dialogOpen();
  await clickText("dialog[open] button", "Leave without saving");
  const out = await waitFor(`location.pathname === '/login'`, 15_000);
  const logout = apiReq("/api/v1/auth/logout", sinceOut, "POST").at(-1);
  rec("J2a(6) Sign Out with unsaved changes → dialog → Leave without saving → signed out (/login), no draft save", out && logout?.status === 200 && apiReq(DRAFT_PATH, sinceOut, "PATCH").length === 0, { out, logout: logout?.status });

  // ----- J8c signed out: Coach routes redirect, nothing painted (KI-1 repeat after Sign Out, as F001 M12)
  const signedOut = [];
  for (const p of ["/coach/onboarding", "/coach/dashboard", "/coach/onboarding"]) {
    const s = await navSample(p, `({ path: location.pathname, painted: ${coachPainted} })`, `location.pathname === '/login'`, 20_000);
    signedOut.push({ route: p, final: s.at(-1)?.path, painted: s.some((x) => x.painted) });
  }
  rec("J8c after Sign Out: /coach/onboarding and /coach/dashboard → /login, no Coach information painted (KI-1 repeats)", signedOut.every((x) => x.final === "/login" && !x.painted), signedOut);

  // ----- (b) browser-controlled navigation, recorded; (c) saved draft intact, asserted
  await signIn(NONE2);
  await openOnboarding();
  await toStep(1);
  await setText("co-headline", `Unsaved reload ${RUN}`);
  const dialogsBefore = cur.dialogs.length;
  await reload();
  await waitFor(onboardingReady, 20_000);
  info("J2b(1) reload with unsaved changes (Chromium headless): beforeunload warning requested?", { beforeunloadDialogs: cur.dialogs.slice(dialogsBefore).map((d) => d.type), path: await path_() });
  const resumedStep = await stepTitle();
  await toStep(1);
  const c1 = await valueOf("co-headline");
  rec("J2c(1) after reload: the last saved draft is intact (saved headline, resume step), the unsaved text is not shown", c1 === saved && !!resumedStep && !(await bodyHas(`Unsaved reload ${RUN}`)), { headline: c1, resumedStep });

  // Browser Back and Forward between application pages.
  await go("/home");
  await waitFor(homeReady);
  await clickText("section[aria-labelledby=coach-heading] a", "Continue Coach setup");
  await waitFor(onboardingReady, 15_000);
  await toStep(1);
  const U5 = `Unsaved history ${RUN}`;
  await setText("co-headline", U5);
  const d0 = cur.dialogs.length;
  await ev("history.back()").catch(() => {});
  const back = await watchUntil(`location.pathname !== '/coach/onboarding'`, 6000);
  const backPath = await path_();
  await ev("history.forward()").catch(() => {});
  await waitFor(onboardingReady, 15_000);
  const fwdPath = await path_();
  await toStep(1);
  const c2 = await valueOf("co-headline");
  info("J2b(2) browser Back then Forward with unsaved changes (expected: no dialog or warning, unsaved input lost)", { backPath, appDialogSeen: back.dialogSeen, beforeunloadDialogs: cur.dialogs.slice(d0).map((d) => d.type), forwardPath: fwdPath, unsavedInputAfterForward: c2 === U5 });
  // (c) is judged from the backend: a fresh load after Forward must show the last saved draft.
  await reload();
  await waitFor(onboardingReady, 20_000);
  await toStep(1);
  const c2Saved = await valueOf("co-headline");
  rec("J2c(2) after Back and Forward: a fresh load shows the last saved draft intact", c2Saved === saved, { headline: c2Saved });

  // Tab close.
  const main = cur;
  const tab = focusPage(await newPage("none2-tab", main.contextId));
  await openOnboarding();
  await toStep(1);
  await setText("co-headline", `Unsaved tab close ${RUN}`);
  // Page.close runs the page's beforeunload handlers; not awaited, because the page may go away before it answers.
  tab.send("Page.close").catch(() => {});
  await sleep(2500);
  const stillThere = (await browser.send("Target.getTargets")).targetInfos.some((t) => t.targetId === tab.targetId);
  info("J2b(3) tab close with unsaved changes: beforeunload warning requested?", { beforeunloadDialogs: tab.dialogs.map((d) => d.type), closed: !stillThere });
  await closePage(tab);
  focusPage(main);
  await openOnboarding();
  await toStep(1);
  const c3 = await valueOf("co-headline");
  rec("J2c(3) after closing a tab with unsaved changes: the saved draft is intact", c3 === saved, { headline: c3 });

  // ----- (d) security-driven redirects take precedence: session expired
  const U6 = `Unsaved expiry ${RUN}`;
  await setText("co-headline", U6);
  const had = await expireSession();
  await click(continueBtn);
  const w = await watchUntil(`location.pathname === '/login'`, 15_000);
  rec("J2d(1) session expired during onboarding: the next save → /login with no unsaved-changes dialog, promptly", had && w.ok && !w.dialogSeen && w.ms < 10_000, { sessionCookieDeleted: had, ...w });
  await signIn(NONE2);
  const homeLeak = await bodyHas(U6);
  await openOnboarding();
  await toStep(1);
  const after = await valueOf("co-headline");
  rec("J2d(2) after signing in again: the unsaved input is not shown anywhere; the saved draft is intact", !homeLeak && after === saved && !(await bodyHas(U6)), { homeLeak, headline: after });

  // ----- (d) Coach state change: the draft is discarded in another tab while this one holds unsaved input
  const U7 = `Unsaved state change ${RUN}`;
  await setText("co-headline", U7);
  const other = focusPage(await newPage("none2-other", main.contextId));
  await openOnboarding();
  await clickText(mainButtons, "Discard draft");
  await dialogOpen();
  const sinceD = Date.now();
  await clickText("dialog[open] button", "Discard draft");
  const rd = await waitFinal(`${DRAFT_PATH}/discard`, sinceD, "POST");
  await closePage(other);
  focusPage(main);
  await click(continueBtn);
  const ws = await watchUntil(introShown, 10_000);
  const notice = (await statusTexts()).join(" | ");
  rec("J2d(3) Coach state change (draft discarded in another tab): the next save → introduction with the notice, no dialog, unsaved input not shown", rd?.status === 200 && ws.ok && !ws.dialogSeen && notice.includes(T.discardedElsewhere) && !(await bodyHas(U7)), { discard: rd?.status, ...ws, notice });
  notRun.push("J2d account deactivated mid-session: Feature 001 has no deactivation action and no Increment 2 fixture deactivates an account during a session");
  await storageCheck("none2");
  await closePage(main);
}

/** J5 photo (onboarding path; TR-017). */
async function j5Photo() {
  const main = focusPage(await newPage("photo"));
  await signIn(PHOTO);
  await openOnboarding();
  await waitFor(stepIs(T.step[0]), 10_000);
  const p0 = await photoField();
  rec("J5a no photo: initials fallback (EL) and Choose photo", p0?.initials === "EL" && p0.button === "Choose photo" && !p0.img, p0);

  const since1 = Date.now();
  await chooseFile(IMG.text);
  await waitFor(`!!document.getElementById('co-photo-error')`, 5000);
  const wrong = await photoField();
  await chooseFile(IMG.big);
  await waitFor(`document.getElementById('co-photo-error')?.textContent.includes(${J(T.photoSize)})`, 5000);
  const big = await photoField();
  rec("J5b client rejection: wrong type and over 2 MB are refused with the documented messages, no upload request", wrong.error?.includes(T.photoType) && big.error?.includes(T.photoSize) && apiReq(PHOTOS, since1, "POST").length === 0 && (await ev(`document.getElementById('co-photo')?.getAttribute('aria-describedby')?.includes('co-photo-error')`)), { wrong: wrong.error, big: big.error });

  const since2 = Date.now();
  await chooseFile(IMG.a);
  const up1 = await waitFinal(PHOTOS, since2, "POST", 30_000);
  await waitFor(`!!document.getElementById('co-photo-label')?.parentElement.querySelector('img')`, 10_000);
  const prev1 = await photoField();
  rec("J5c valid upload → staged (2xx) → local preview, Change photo, announced, error cleared", up1?.status >= 200 && up1.status < 300 && prev1.img?.startsWith("blob:") && prev1.button === "Change photo" && prev1.status === T.photoUploaded && !prev1.error, { status: up1?.status, ...prev1 });

  const since3 = Date.now();
  await chooseFile(IMG.b);
  const up2 = await waitFinal(PHOTOS, since3, "POST", 30_000);
  await waitFor(`document.getElementById('co-photo-label')?.parentElement.querySelector('img')?.getAttribute('src') !== ${J(prev1.img)}`, 10_000);
  const prev2 = await photoField();
  rec("J5d replace: a second upload replaces the preview", up2?.status >= 200 && up2.status < 300 && prev2.img?.startsWith("blob:") && prev2.img !== prev1.img, { status: up2?.status, changed: prev2.img !== prev1.img });

  // Cancel (Leave without saving) discards the staged upload.
  const since4 = Date.now();
  await sidebarHome();
  const asked = await dialogOpen();
  await clickText("dialog[open] button", "Leave without saving");
  await waitFor(homeReady, 10_000);
  const discard = await waitFinal(PHOTO_DISCARD, since4, "POST", 10_000);
  await openOnboarding();
  const p5 = await photoField();
  rec("J5e a staged photo counts as unsaved; Leave without saving discards it (POST …/discard) and nothing is attached", asked && !!discard && apiReq(DRAFT_PATH, since4, "PATCH").length === 0 && p5?.initials === "EL" && !p5.img, { asked, discard: discard?.status, after: p5 });

  // Save: Continue attaches the staged photo; it is shown again from the backend.
  await fillStep1({ headline: "Art coach for young creators", introduction: "I guide beginners through drawing basics, colour and composition with friendly feedback.", languages: ["English"] });
  const since5 = Date.now();
  await chooseFile(IMG.a);
  await waitFinal(PHOTOS, since5, "POST", 30_000);
  await waitFor(`!!document.getElementById('co-photo-label')?.parentElement.querySelector('img')`, 10_000);
  const since6 = Date.now();
  await click(continueBtn);
  const r6 = await waitFinal(DRAFT_PATH, since6, "PATCH");
  await waitFor(stepIs(T.step[1]), 10_000);
  await toStep(1);
  const shown = await waitFor(`(document.getElementById('co-photo-label')?.parentElement.querySelector('img')?.getAttribute('src') ?? '').startsWith('blob:')`, 10_000);
  const get = apiReq(PHOTO_ID, since6, "GET").at(-1);
  rec("J5f save: Continue sends photo_id → 200; the saved photo is shown again (owner-only GET → local blob URL)", r6?.status === 200 && /"photo_id":"/.test(r6.post) && shown && get?.status === 200, { save: r6?.status, get: get?.status });

  // Two tabs: the older tab's staged photo is superseded; its save gets 409.
  const tab = focusPage(await newPage("photo-tab", main.contextId));
  await openOnboarding();
  await toStep(1);
  focusPage(main);
  const s7 = Date.now();
  await chooseFile(IMG.b);
  await waitFinal(PHOTOS, s7, "POST", 30_000);
  focusPage(tab);
  const s8 = Date.now();
  await chooseFile(IMG.a);
  await waitFinal(PHOTOS, s8, "POST", 30_000);
  focusPage(main);
  const s9 = Date.now();
  await clickText(mainButtons, "Save and exit");
  const r9 = await waitFinal(DRAFT_PATH, s9, "PATCH");
  await waitFor(`document.getElementById('co-photo-error')?.textContent.includes(${J(T.photoUnusable)})`, 10_000);
  const older = { status: r9?.status, error: (await photoField())?.error, path: await path_() };
  focusPage(tab);
  const sx = await saveAndExitMain();
  rec("J5g two tabs: the older tab's save with a superseded staged photo → 409 with the documented message (stays); the newer tab saves", older.status === 409 && older.error?.includes(T.photoUnusable) && older.path === "/coach/onboarding" && sx.status === 200 && sx.flash, { older, newer: sx });
  await closePage(tab);
  focusPage(main);

  // Remove: Remove + save sends photo_id null; the initials fallback returns.
  await openOnboarding();
  await toStep(1);
  await waitFor(`!!document.getElementById('co-photo-label')?.parentElement.querySelector('img')`, 10_000);
  await clickText(mainButtons, "Remove photo");
  await sleep(200);
  const removed = await photoField();
  const s10 = Date.now();
  const sx2 = await saveAndExitMain();
  const body10 = apiReq(DRAFT_PATH, s10, "PATCH").at(-1)?.post ?? "";
  await openOnboarding();
  await toStep(1);
  await sleep(400);
  const p10 = await photoField();
  rec("J5h remove → announced, initials shown; Save and exit sends photo_id null → 200; after reload no photo (initials EL)", removed?.initials === "EL" && /removed/i.test(removed.status) && sx2.status === 200 && /"photo_id":null/.test(body10) && p10?.initials === "EL" && !p10.img, { removed, save: sx2.status, after: p10 });
  await storageCheck("photo");
  await closePage(main);
}

/** J3 Increment 2 part: activation (bt.ready) and the honest denial (bt.notlisted); J8 session expiry on Coach. */
async function j3Activation() {
  focusPage(await newPage("ready"));
  await signIn(READY);
  const card = await homeCard();
  await clickText("section[aria-labelledby=coach-heading] a", "Continue Coach setup");
  await waitFor(stepIs(T.step[3]), 20_000);
  const btn = await ev(`(() => { const b = document.querySelector(${J(continueBtn)}); return { text: b?.textContent.trim(), disabled: b?.getAttribute('aria-disabled'), note: !!document.getElementById('co-activate-note'), selfReported: document.querySelector('main')?.innerText.includes('(self-reported)') }; })()`);
  const since = Date.now();
  await click(continueBtn);
  const r = await waitFinal(`${DRAFT_PATH}/activate`, since, "POST");
  const dash = await watchUntil(`location.pathname === '/coach/dashboard' && /^Welcome, /.test(document.querySelector('main h1')?.textContent ?? '')`, 20_000);
  await sleep(300);
  const d = await ev(`(() => { const m = document.querySelector('main'); const t = m?.innerText ?? ''; return { h1: m?.querySelector('h1')?.textContent.trim(), status: [...m.querySelectorAll('[role=status]')].map(s => s.textContent.trim()).filter(Boolean), active: t.includes('Coach status: Active'), comingSoon: (t.match(/Coming soon/g) || []).length, digits: (t.match(/\\d+/g) || []), peso: t.includes('₱'), percent: t.includes('%'), current: document.querySelector('nav[aria-label="Switch workspace"] [aria-current]')?.textContent.trim() ?? null }; })()`);
  rec(
    "J3a allowlisted: Review shows an enabled Activate; activation → 201 → /coach/dashboard, Active confirmed and announced; switcher marks Coach current",
    card === "Continue Coach setup" && btn.text === "Activate Coach profile" && !btn.disabled && !btn.note && btn.selfReported && r?.status === 201 && dash.ok && !dash.dialogSeen && d.h1 === `Welcome, ${READY.first}` && d.active && d.status.includes(T.activated) && d.current === "Coach (current workspace)",
    { card, button: btn, status: r?.status, ...d },
  );
  rec("J3b interim dashboard shows no figure: Coming soon placeholders, no digit, no ₱, no % (SC-006, TR-021)", d.comingSoon >= 4 && d.digits.length === 0 && !d.peso && !d.percent, { comingSoon: d.comingSoon, digits: d.digits, peso: d.peso, percent: d.percent });

  await reload();
  const reloaded = await waitFor(`location.pathname === '/coach/dashboard' && (document.querySelector('main')?.innerText ?? '').includes('Coach status: Active')`, 20_000);
  const announcedAgain = (await statusTexts()).includes(T.activated);
  await go("/coach/onboarding");
  const noRepeat = await waitFor(`location.pathname === '/coach/dashboard'`, 20_000);
  await go("/home");
  await waitFor(homeReady);
  const card2 = await homeCard();
  const side2 = await sidebarLinks();
  rec("J3c reload restores Active from the backend (notice not repeated); /coach/onboarding → /coach/dashboard (no repeated onboarding); Home card Go to Coach workspace, no Become a Coach", reloaded && !announcedAgain && noRepeat && card2 === "Go to Coach workspace" && !side2.some((s) => s.startsWith("Become a Coach")), { reloaded, announcedAgain, noRepeat, card2, side2 });

  // J8d session expiry on a Coach page: reload → /login, nothing painted.
  await go("/coach/dashboard");
  await waitFor(`(document.querySelector('main')?.innerText ?? '').includes('Coach status: Active')`, 20_000);
  const had = await expireSession();
  const s = await navSample("/coach/dashboard", `({ path: location.pathname, painted: ${coachPainted} })`, `location.pathname === '/login'`, 20_000);
  rec("J8d session expired on /coach/dashboard: reload → /login, no Coach information painted (TR-019; KI-1 repeat)", had && s.at(-1)?.path === "/login" && !s.some((x) => x.painted), { sessionCookieDeleted: had, final: s.at(-1)?.path, painted: s.some((x) => x.painted), samples: s.length });
  await storageCheck("ready");
  await closePage(cur);

  // Denial: not allowlisted.
  focusPage(await newPage("notlisted"));
  await signIn(NOTLISTED);
  await openOnboarding();
  await waitFor(stepIs(T.step[3]), 20_000);
  const deny = await ev(`(() => { const b = document.querySelector(${J(continueBtn)}); return { text: b?.textContent.trim(), disabled: b?.getAttribute('aria-disabled'), describedBy: b?.getAttribute('aria-describedby'), note: document.getElementById('co-activate-note')?.textContent.trim() ?? null }; })()`);
  const sinceA = Date.now();
  await click(continueBtn);
  await sleep(1500);
  const activations = apiReq(`${DRAFT_PATH}/activate`, sinceA).length;
  rec("J3d not allowlisted: Activate not enabled (aria-disabled, described by the honest explanation); pressing it sends nothing", deny.text === "Activate Coach profile" && deny.disabled === "true" && deny.describedBy === "co-activate-note" && deny.note === T.activationNote && activations === 0, { ...deny, activations });
  await clickText(mainButtons, "Edit professional profile");
  await waitFor(stepIs(T.step[0]), 5000);
  await setText("co-headline", "Web development coach for beginners");
  const sinceE = Date.now();
  await click(continueBtn);
  const re = await waitFinal(DRAFT_PATH, sinceE, "PATCH");
  const at2 = await waitFor(stepIs(T.step[1]), 10_000);
  const sx = await saveAndExitMain();
  const card3 = await homeCard();
  rec("J3e not allowlisted: draft functions work (Edit → step 1, Continue 200, Save and exit 200 + Draft saved.); still a draft", re?.status === 200 && at2 && sx.status === 200 && sx.flash && card3 === "Continue Coach setup", { save: re?.status, at2, exit: sx, card3 });
  await storageCheck("notlisted");
  await closePage(cur);
}

/** J6 interim status view: Deactivated and eligibility lost (ui-routes §2.1). */
async function j6StatusView() {
  for (const [account, label, expectText, statusRow] of [
    [DEACTIVATED, "deactivated", null, "Deactivated"],
    [INELIGIBLE, "ineligible", T.unavailable, null],
  ]) {
    focusPage(await newPage(label));
    await signIn(account);
    const card = await homeCard();
    const side = await sidebarLinks();
    await clickText("section[aria-labelledby=coach-heading] a", "Go to Coach workspace");
    await waitFor(`document.querySelector('main h1')?.textContent.trim() === ${J(T.statusHeading)}`, 20_000);
    await sleep(800); // a redirect would happen within this time
    const v = await ev(`(() => { const m = document.querySelector('main'); const rows = {}; for (const dt of m.querySelectorAll('dl dt')) rows[dt.textContent.trim()] = dt.nextElementSibling?.textContent.trim(); return { path: location.pathname, text: m.innerText, rows, buttons: [...m.querySelectorAll('button')].filter(b => b.offsetParent).map(b => b.textContent.trim()), links: [...m.querySelectorAll('a')].filter(a => a.offsetParent).map(a => a.textContent.trim() + '→' + a.getAttribute('href')) }; })()`);
    const coachLinks = [...side, ...v.links].filter((l) => /→\/coach\//.test(l) && !/→\/coach\/(dashboard|onboarding)$/.test(l));
    const ok =
      card === "Go to Coach workspace" &&
      !side.some((s) => s.startsWith("Become a Coach")) &&
      v.path === "/coach/dashboard" &&
      (statusRow ? v.rows.Status === statusRow : v.text.includes(expectText) && !v.rows.Status) &&
      v.buttons.length === 0 &&
      v.links.join("|") === "Go to Home→/home" &&
      coachLinks.length === 0;
    rec(`J6e ${label}: Home card Go to Coach workspace → interim status view (Your Coach status, ${statusRow ?? "unavailable"}), no Coach action, only Go to Home, no redirect, no link to a missing route`, ok, { card, side, path: v.path, rows: v.rows, buttons: v.buttons, links: v.links, coachLinks });
    await go("/coach/onboarding");
    await waitFor(`document.querySelector('main h1')?.textContent.trim() === ${J(T.statusHeading)}`, 20_000);
    await sleep(800);
    const onb = { path: await path_(), h1: await ev(`document.querySelector('main h1')?.textContent.trim()`) };
    await clickText("main a", "Go to Home");
    const home = await waitFor(homeReady, 10_000);
    rec(`J6f ${label}: /coach/onboarding shows the same status view (no onboarding, no redirect); Go to Home → /home`, onb.path === "/coach/onboarding" && onb.h1 === T.statusHeading && home, { ...onb, home });
    if (label === "deactivated") {
      await go("/become-a-coach");
      // The page shows Sign In and Sign Up while the session is still being checked; wait for the signed-in action.
      await waitFor(`[...document.querySelectorAll('main a')].some(a => a.getAttribute('href') === '/coach/dashboard')`, 15_000);
      const b = await ev(`[...document.querySelectorAll('main a')].filter(a => a.offsetParent).map(a => a.textContent.trim() + '→' + a.getAttribute('href'))`);
      rec("J8e signed in: /become-a-coach shows Go to Coach workspace (→ /coach/dashboard), no sign-in or sign-up", b.includes("Go to Coach workspace→/coach/dashboard") && !b.some((x) => /→\/(login|signup)$/.test(x)), b);
    }
    await storageCheck(label);
    await closePage(cur);
  }
}

function privacyChecks() {
  const apiPaths = [...new Set(requests.filter((r) => r.url.startsWith(API)).map(apiPath))];
  const allowed = (p) =>
    ["/sanctum/csrf-cookie", "/api/v1/auth/me", "/api/v1/auth/login", "/api/v1/auth/logout", "/api/v1/profile", "/api/v1/coach", DRAFT_PATH, `${DRAFT_PATH}/discard`, `${DRAFT_PATH}/activate`, PHOTOS].includes(p) || PHOTO_ID.test(p) || PHOTO_DISCARD.test(p);
  const unexpected = apiPaths.filter((p) => !allowed(p));
  rec("Browser called only documented backend paths; never GET /api/v1/coach/dashboard (Increment 2)", unexpected.length === 0 && !apiPaths.includes("/api/v1/coach/dashboard"), unexpected.join(", ") || apiPaths.map((p) => p.replace(/photos\/[^/]+/, "photos/{id}")).filter((p, i, a) => a.indexOf(p) === i).join(", "));
  rec("Web Storage unused in every profile (no draft input in localStorage or sessionStorage)", storageSeen.length > 0 && storageSeen.every((s) => s.ls === 0 && s.ss === 0), storageSeen);
  const inUrls = requests.filter((r) => r.url.includes(PASSWORD) || r.url.includes(encodeURIComponent(PASSWORD))).length;
  const inBodies = requests.filter((r) => r.post.includes(PASSWORD) && apiPath(r) !== "/api/v1/auth/login").length;
  const inConsole = consoleApi.filter((m) => m.includes(PASSWORD)).length;
  rec("Password only in the sign-in request: 0 in URLs, other request bodies and console", inUrls === 0 && inBodies === 0 && inConsole === 0, { inUrls, inBodies, inConsole });
  rec("The app wrote nothing to the console", consoleApi.length === 0, `console.* calls=${consoleApi.length}`);
  rec("No uncaught page errors", pageErrors.length === 0, pageErrors.slice(0, 3).join(" | ") || "none");
}

// ---------------------------------------------------------------- run

const started = Date.now();
try {
  chrome = spawn(BROWSER, ["--headless=new", "--remote-debugging-port=0", `--user-data-dir=${PROFILE}`, "--no-first-run", "--no-default-browser-check", "--disable-extensions", "--disable-sync", "--disable-background-networking", "about:blank"], { stdio: "ignore" });
  for (let i = 0; i < 80 && !devtoolsPort; i++) {
    try {
      devtoolsPort = Number(fs.readFileSync(path.join(PROFILE, "DevToolsActivePort"), "utf8").split("\n")[0]);
    } catch {
      // not written yet
    }
    if (!devtoolsPort) await sleep(250);
  }
  if (!devtoolsPort) throw new Error("The browser did not start a DevTools endpoint.");
  const version = await (await fetch(`http://127.0.0.1:${devtoolsPort}/json/version`)).json();
  browser = await new Conn(version.webSocketDebuggerUrl, "browser").open();

  console.log(`BrightPath verify-coach — run ${RUN}\nFrontend ${BASE} · Backend ${API}\nBrowser ${version.Browser}\nRequires a fresh backend/scripts/browser-test-backend.ps1 -Reset before this run.\n`);

  const journeys = [
    ["HTTP", httpChecks],
    ["J8 guests", j8Guests],
    ["J1 + J6 none", j1Onboarding],
    ["J6 draft", j6Draft],
    ["J2", j2Unsaved],
    ["J5", j5Photo],
    ["J3", j3Activation],
    ["J6 status view", j6StatusView],
  ];
  for (const [name, fn] of journeys) {
    try {
      await fn();
    } catch (e) {
      rec(`HARNESS ERROR in ${name}`, false, e?.stack || String(e));
      for (const c of [...conns]) if (c !== browser) await closePage(c).catch(() => {});
    }
  }
  privacyChecks();
} catch (e) {
  rec("HARNESS ERROR", false, e?.stack || String(e));
} finally {
  for (const r of results) console.log(`${r.pass ? "PASS" : "FAIL"}  ${r.id}\n      ${r.detail}`);
  for (const r of infos) console.log(`INFO  ${r.id}\n      ${r.detail}`);
  for (const n of notRun) console.log(`NOT RUN  ${n}`);
  const failed = results.filter((r) => !r.pass);
  console.log(`\nSUMMARY: ${results.length - failed.length}/${results.length} passed, ${infos.length} recorded (INFO), ${notRun.length} not run, in ${Math.round((Date.now() - started) / 1000)} s (run ${RUN})`);
  if (failed.length) console.log(`FAILED: ${failed.map((r) => r.id).join("; ")}`);
  await cleanup();
  process.exitCode = failed.length ? 1 : 0;
}
