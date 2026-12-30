// BrightPath — Feature 002: Coach browser harness (Increment 2, task T066; extended in Increment 3, task T079;
// quickstart §5; TR-015 to TR-021, TR-023).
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
//   --base <url>       VERIFY_BASE_URL    frontend origin (only http://127.0.0.1:3001)
//   --api <url>        VERIFY_API_URL     backend origin (only http://127.0.0.1:8001)
//
// State: the journeys change the fixture accounts (start, save, discard and activate drafts; upload photos), so they
// run ONCE, IN ORDER, right after a fresh `-Reset`. A second run without a reset fails by design (for example,
// bt.ready is already Active). Accounts (CoachStateFixtureSeeder): bt.none (J6 none, J1), bt.draft (J6 draft, resume
// on a second profile), bt.none2 (J2, J8 after Sign Out), bt.photo (J5 onboarding path), bt.ready (J3 activation and
// the Increment 3 part, J8 session expiry), bt.notlisted (J3 denial), bt.deactivated and bt.ineligible (J6, now
// redirected to /coach/profile), bt.active (J6 active, J5 profile path, J9, J10), bt.paused (J6 paused, J9) and
// bt.editor (J4 profile modal, including the simulated edit-permission revocation). Increment 4 (T088): bt.suspactive,
// bt.susppaused and bt.suspdeact (J6 Suspended over Active, Paused and Deactivated), bt.inelpaused (J6 ineligible over
// Paused), bt.inactive (J6 account not active: sign-in refused), bt.lifecycle (J7 walk-through: Pause, Resume,
// Deactivate, Reactivate, each cancelled first, and J10 for the lifecycle panel), bt.stale (J7 stale Pause from a second
// tab), bt.deactnl (J7 Deactivated without eligibility) and bt.revoke (J2(d) and J4(d): a real Coach-state change and a
// real loss of edit permission, a 403 from the backend).
//
// Journeys: HTTP, J8 (guests, signed out, session expiry), J1, J2, J3 (Increment 2 part and Increment 3 part, SC-001),
// J4 (profile modal; T079), J5 (onboarding path and profile path), J6 (every FR-073 entry state; T088), J7 (lifecycle:
// confirm, cancel, denied, stale; T088), J2(d) and J4(d) real revocation (T088), J9 (honesty scans of every Coach page and
// form), J10 (320 to 1440 px, keyboard-only editor, lifecycle panel and confirmation).
//
// Simulated server responses: Increment 3 had no route that could revoke edit permission, so J4 uses CDP Fetch
// interception of the browser's own requests (a 403 on PATCH /api/v1/coach/profile; a rewritten GET /api/v1/coach with
// capabilities.edit_profile false) to exercise the editor's revocation path. Each such record says "simulated server
// response"; the interception is removed afterwards. Real server enforcement is covered by PHPUnit.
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
const ACTIVE = acct("active", "Ivy", "Mendoza");
const PAUSED = acct("paused", "Jun", "Bautista");
const EDITOR = acct("editor", "Kim", "Navarro");
// Increment 4 (T088).
const SUSPACTIVE = acct("suspactive", "Lea", "Aquino");
const SUSPPAUSED = acct("susppaused", "Mon", "Castillo");
const SUSPDEACT = acct("suspdeact", "Nia", "Villanueva");
const INELPAUSED = acct("inelpaused", "Oscar", "Domingo");
const INACTIVE = acct("inactive", "Pia", "Salazar");
const LIFECYCLE = acct("lifecycle", "Quin", "Morales");
const STALE = acct("stale", "Rosa", "Pascual");
const DEACTNL = acct("deactnl", "Sam", "Ocampo");
const REVOKE = acct("revoke", "Tess", "Marquez");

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
    this.rules = []; // simulated server responses (see simulate())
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
      // Simulated server responses for chosen paths (J4), then the simulated backend outage for chosen API paths:
      // matching requests fail as if the connection were refused.
      const atResponse = p.responseStatusCode !== undefined && p.responseStatusCode !== null;
      const { pathname } = new URL(p.request.url);
      const rule = conn.rules.find((r) => r.path === pathname && (!r.method || r.method === p.request.method) && r.stage === (atResponse ? "Response" : "Request"));
      if (rule) {
        rule.hits += 1;
        rule.respond(conn, p).catch(() => conn.send(atResponse ? "Fetch.continueResponse" : "Fetch.continueRequest", { requestId: p.requestId }).catch(() => {}));
        return;
      }
      const hit = !atResponse && [...conn.blocked].some((f) => p.request.url.includes(f));
      const command = hit ? conn.send("Fetch.failRequest", { requestId: p.requestId, errorReason: "ConnectionRefused" }) : conn.send(atResponse ? "Fetch.continueResponse" : "Fetch.continueRequest", { requestId: p.requestId });
      command.catch(() => {});
    }
  });
}
async function applyFetch() {
  const patterns = [...cur.blocked].map((f) => ({ urlPattern: `*${f}*` }));
  for (const r of cur.rules) patterns.push({ urlPattern: `*${r.path}*`, requestStage: r.stage });
  if (patterns.length === 0) await send("Fetch.disable");
  else await send("Fetch.enable", { patterns });
}
async function block(fragment) {
  cur.blocked.add(fragment);
  await applyFetch();
}
async function unblockAll() {
  cur.blocked.clear();
  await applyFetch();
}
// Simulated server responses (J4 edit-permission revocation): the page's own request is answered by the harness.
const CORS = () => [
  { name: "Access-Control-Allow-Origin", value: BASE },
  { name: "Access-Control-Allow-Credentials", value: "true" },
  { name: "Content-Type", value: "application/json" },
];
/** Answers a matching request with `status` and a JSON body, without sending it to the backend. */
const fulfil = (status, body) => (conn, p) => conn.send("Fetch.fulfillRequest", { requestId: p.requestId, responseCode: status, responseHeaders: CORS(), body: Buffer.from(JSON.stringify(body)).toString("base64") });
/** Lets the request reach the backend, then edits its JSON response before the page sees it. */
const rewrite = (mutate) => async (conn, p) => {
  const { body, base64Encoded } = await conn.send("Fetch.getResponseBody", { requestId: p.requestId });
  const json = JSON.parse(base64Encoded ? Buffer.from(body, "base64").toString("utf8") : body);
  mutate(json);
  const headers = (p.responseHeaders ?? []).filter((h) => !/^(content-length|content-encoding|transfer-encoding)$/i.test(h.name));
  await conn.send("Fetch.fulfillRequest", { requestId: p.requestId, responseCode: p.responseStatusCode, responseHeaders: headers, body: Buffer.from(JSON.stringify(json)).toString("base64") });
};
async function simulate(rule) {
  const r = { hits: 0, stage: "Request", ...rule };
  cur.rules.push(r);
  await applyFetch();
  return r;
}
async function clearSimulations() {
  cur.rules.length = 0;
  await applyFetch();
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
async function watchUntil(until, timeout = 15_000, seen = `!!document.querySelector('dialog[open]')`) {
  const t0 = Date.now();
  let dialogSeen = false;
  let ok = false;
  while (Date.now() - t0 < timeout) {
    try {
      if (await ev(seen)) dialogSeen = true;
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
async function key(k, { shift = false } = {}) {
  const map = { Tab: [9, "Tab", ""], Enter: [13, "Enter", "\r"], Escape: [27, "Escape", ""] };
  const [vk, code, text] = map[k];
  const base = { key: k, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk, modifiers: shift ? 8 : 0 };
  await send("Input.dispatchKeyEvent", { type: text ? "keyDown" : "rawKeyDown", ...base, text });
  await send("Input.dispatchKeyEvent", { type: "keyUp", ...base });
  await sleep(40);
}
/** Select all in the focused field through the keyboard shortcut's editing command. */
async function selectAllKey() {
  const base = { key: "a", code: "KeyA", windowsVirtualKeyCode: 65, nativeVirtualKeyCode: 65, modifiers: 2 };
  await send("Input.dispatchKeyEvent", { type: "rawKeyDown", ...base, commands: ["selectAll"] });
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

// ---------------------------------------------------------------- Increment 3 helpers (profile, dashboard, editor)

const PROFILE_PATH = "/api/v1/coach/profile";
const DASH_PATH = "/api/v1/coach/dashboard";
const STATUS_PATH = "/api/v1/coach";
const REVOKED = "Your changes couldn't be saved.";
const SAVED = "Profile saved.";
const SIM_403 = "This isn't available for your Coach profile right now."; // the contract's capabilityDenied message

const dashReady = `location.pathname === '/coach/dashboard' && !!document.querySelector('[role=progressbar]')`;
const profReady = `location.pathname === '/coach/profile' && document.querySelector('main h1')?.textContent.trim() === 'My Coach Profile' && !!document.querySelector('section[aria-labelledby=profile-heading] dl')`;
const editorUp = `[...document.querySelectorAll('dialog[open]')].some(d => d.querySelector('#profile-editor-title'))`;
const confirmTitle = /Discard your changes\?|You have unsaved changes/;
/** Either confirmation (the editor's own, or the application-controlled navigation one) is open. */
const anyConfirm = `[...document.querySelectorAll('dialog[open]')].some(d => ${confirmTitle}.test(d.textContent) && !d.querySelector('#profile-editor-title'))`;
const discardConfirm = `[...document.querySelectorAll('dialog[open]')].some(d => d.textContent.includes('Discard your changes?') && !d.querySelector('#profile-editor-title'))`;
const noDialog = `!document.querySelector('dialog[open]')`;
const onEditButton = `document.activeElement?.textContent.trim() === 'Edit profile'`;

const openProfile = async () => {
  await go("/coach/profile");
  return waitFor(profReady, 20_000);
};
const openDashboard = async () => {
  await go("/coach/dashboard");
  return waitFor(dashReady, 20_000);
};
const hasEdit = () => ev(`[...document.querySelectorAll('main button')].some(b => b.textContent.trim() === 'Edit profile')`);
async function openEditor() {
  await clickText("main button", "Edit profile");
  return waitFor(`${editorUp} && document.activeElement?.id === 'profile-editor-title'`, 6000);
}
const editorButton = (text) => clickText("dialog[open] button", text);
/** Cancel and, when asked, Discard changes; leaves no dialog open. */
async function discardEditor() {
  if (!(await ev(editorUp))) return;
  await editorButton("Cancel");
  if (await waitFor(discardConfirm, 1500)) await editorButton("Discard changes");
  await waitFor(noDialog, 5000);
}
/** Saved values as the profile page shows them. */
const profFacts = () =>
  ev(`(() => { const rows = {}; for (const dt of document.querySelectorAll('section[aria-labelledby=profile-heading] dl dt')) { const dd = dt.nextElementSibling; const items = [...dd.querySelectorAll('li')]; rows[dt.textContent.trim()] = items.length ? items.map(li => li.textContent.replace(/\\(opens in a new tab\\)/, '').trim()) : dd.textContent.trim(); } return rows; })()`);
const dashFacts = () =>
  ev(`(() => { const sec = document.querySelector('section[aria-labelledby=profile-heading]'); const bar = document.querySelector('[role=progressbar]'); return { percent: Number(bar?.getAttribute('aria-valuenow')), text: bar?.getAttribute('aria-valuetext'), headline: sec?.querySelector('.min-w-0 p:nth-child(2)')?.textContent.trim(), skills: [...document.querySelectorAll('ul[aria-label="Your top subjects and skills"] li')].map(li => li.textContent.trim()), img: !!sec?.querySelector('img'), initials: sec?.querySelector('span[aria-hidden=true]')?.textContent.trim() ?? null }; })()`);
const areasOn = () => ev(`[...document.querySelectorAll('#co-learning-areas button[aria-pressed=true] span.block:first-of-type')].map(s => s.textContent.trim())`);
const skillNames = () => ev(`[...document.querySelectorAll('ul[aria-label="Selected subjects and skills"] li')].map(li => li.querySelector('span')?.textContent.trim())`);
const linkValues = () => ev(`[...document.querySelectorAll('#co-links input')].map(i => i.value.trim()).filter(Boolean)`);
/** Type and size of the photo shown on the profile page, read from its owner-only object URL. */
const photoSig = () => ev(`(async () => { const img = document.querySelector('section[aria-labelledby=profile-heading] img'); if (!img) return null; const b = await (await fetch(img.src)).blob(); return b.type + ':' + b.size; })()`);
const focusInfo = () => ev(`({ tag: document.activeElement?.tagName, id: document.activeElement?.id || '', text: document.activeElement?.textContent.trim().slice(0, 40) || '', inDialog: !!document.activeElement?.closest('dialog'), inMain: !!document.activeElement?.closest('main, header, aside, nav') && !document.activeElement?.closest('dialog'), body: document.activeElement === document.body })`);
const noteTexts = async () => (await statusTexts()).join(" | ");
const sameSet = (a, b) => J([...a].sort()) === J([...b].sort());
async function viewport(width, height = 900) {
  await send("Emulation.setDeviceMetricsOverride", { width, height, deviceScaleFactor: 1, mobile: false });
  await sleep(200);
}
async function pressUntil(k, until, max = 80, opts) {
  for (let i = 0; i < max; i++) {
    if (await ev(until)) return i;
    await key(k, opts);
  }
  return (await ev(until)) ? max : -1;
}

// J9 honesty scans: every Coach page and form records what it shows; the checks are reported once at the end.
const honesty = [];
async function scanHonesty(label, { metrics = false, dashboard = false } = {}) {
  const s = await ev(`(() => {
    const parts = [document.querySelector('main')?.innerText ?? '', ...[...document.querySelectorAll('dialog[open]')].map(d => d.innerText)];
    const controls = [...document.querySelectorAll('main input, main textarea, main select, dialog input, dialog textarea, dialog select')].map(c => ({ type: c.type, id: c.id, accept: c.accept || '', label: ((c.labels && c.labels[0] && c.labels[0].textContent) || c.getAttribute('aria-label') || c.placeholder || c.name || '').trim() }));
    const labels = [...document.querySelectorAll('main label, dialog label, main legend, dialog legend, main h2, main h3, dialog h2, dialog h3')].map(l => l.textContent.trim());
    const rows = (sel) => [...document.querySelectorAll(sel)].map(li => li.textContent.trim());
    const tile = [...document.querySelectorAll('section[aria-label="Overview"] h2')].find(h => h.textContent.trim() === 'Published Services')?.nextElementSibling;
    return { text: parts.join('\\n'), published: tile?.textContent.trim() ?? null, controls, labels, checkboxes: document.querySelectorAll('main [type=checkbox], dialog [type=checkbox], main [role=checkbox], dialog [role=checkbox]').length, checklist: rows('section[aria-labelledby=checklist-heading] li'), verification: rows('section[aria-labelledby=verification-heading] li') };
  })()`);
  const all = `${s.text}\n${s.labels.join("\n")}\n${s.controls.map((c) => c.label).join("\n")}`;
  const entry = {
    page: label,
    // Feature 004 (FR-056): Published Services is the one real figure, an actual 0 for these accounts. No other 0 may appear.
    zero: metrics && /(^|\s)0(\s|$)/m.test(dashboard ? s.text.replace(/(Published Services\s+)0(?=\s|$)/, "$1") : s.text),
    peso: /₱/.test(all),
    rating: /\b(ratings?|rated|stars?|badges?|top[- ]rated)\b|★|⭐/i.test(all),
    milestone: false,
    collect: /date of birth|birth ?date|birthday|\bdob\b|\bage\b|\bgender\b|identity (document|card|number)|government|passport|driver|national id|\bssn\b|id (card|document)|proof of|qualification evidence|upload (a |your )?(certificate|diploma|credential|document|id)\b/i.test(all),
    files: s.controls.filter((c) => c.type === "file" && !(c.id === "co-photo" && /image/.test(c.accept) && !/pdf|doc/.test(c.accept))).length,
    legal: /\bterms\b|terms of (service|use)|agreement|consent|privacy policy|\bi agree\b|\bi accept\b|conditions|\blegal\b/i.test(all) || s.checkboxes > 0,
  };
  if (dashboard) {
    const done = s.checklist.filter((r) => /Complete$/.test(r));
    const soon = s.checklist.filter((r) => /Coming soon$/.test(r));
    // Feature 004 (FR-066): the first service is a real step, not done for these accounts, which have no service.
    const firstService = s.checklist.filter((r) => /^Create your first service.*Not done yet$/s.test(r));
    entry.published = s.published;
    entry.milestone = s.published !== "0" || !(s.checklist.length === 4 && done.length === 1 && /^Set up your Coach profile/.test(done[0]) && soon.length === 2 && firstService.length === 1) || s.verification.some((r) => !/(Coming soon|Not verified)$/.test(r));
    entry.checklist = s.checklist;
  }
  honesty.push(entry);
}
function honestyReport() {
  const pages = honesty.map((h) => h.page);
  const need = ["dashboard (active)", "profile (active)", "editor (active)", "dashboard (paused)", "onboarding introduction"];
  const covered = need.every((n) => pages.includes(n)) && pages.filter((p) => /^onboarding step/.test(p)).length >= 4;
  const bad = (key) => honesty.filter((h) => h[key]).map((h) => h.page);
  rec(`J9a no 0 except the real Published Services count, no ₱, rating, badge or completed future milestone on any Coach page (${honesty.length} pages scanned; SC-006, TR-021; Feature 004 FR-056, FR-066)`, covered && !bad("zero").length && !bad("peso").length && !bad("rating").length && !bad("milestone").length, { covered, pages, zero: bad("zero"), peso: bad("peso"), rating: bad("rating"), milestone: bad("milestone") });
  rec("J9b no date-of-birth, age, identity-document or qualification-evidence field or upload on any Coach form; the only file input is the photo (FR-012)", covered && !bad("collect").length && honesty.every((h) => h.files === 0), { collect: bad("collect"), fileInputs: honesty.filter((h) => h.files).map((h) => h.page) });
  rec("J9c no Terms, Coach agreement, consent or legal-policy wording and no checkbox on any Coach page (FR-099)", covered && !bad("legal").length, { legal: bad("legal") });
}

/** The draft's values as the wizard shows them (J3: read before activation, and walks every onboarding step). */
async function captureDraft() {
  const d = {};
  await toStep(1);
  await scanHonesty("onboarding step 1");
  d.headline = (await valueOf("co-headline")).trim();
  d.introduction = (await valueOf("co-introduction")).trim();
  d.languages = await pressed("co-languages");
  await click(continueBtn);
  await waitFor(stepIs(T.step[1]), 10_000);
  await scanHonesty("onboarding step 2");
  d.areas = await areasOn();
  d.skills = await skillNames();
  await click(continueBtn);
  await waitFor(stepIs(T.step[2]), 10_000);
  await scanHonesty("onboarding step 3");
  d.experience = (await valueOf("co-experience"))?.trim() ?? "";
  d.education = (await valueOf("co-education"))?.trim() ?? "";
  d.certifications = (await valueOf("co-certifications"))?.trim() ?? "";
  d.links = await linkValues();
  await click(continueBtn);
  await waitFor(stepIs(T.step[3]), 10_000);
  await scanHonesty("onboarding step 4 (review)");
  return d;
}
/** Mismatches between the wizard's draft values and what the Dashboard and the profile page show. */
function savedMismatches({ dash, prof }, d) {
  const miss = [];
  const text = (v) => (v && v !== "Not provided" ? v : "");
  if (dash.percent !== 70) miss.push(`dashboard percent ${dash.percent}`);
  if (dash.headline !== d.headline) miss.push("dashboard headline");
  if (!sameSet(dash.skills, d.skills.slice(0, 5))) miss.push("dashboard skills");
  if (prof["Professional headline"] !== d.headline) miss.push("headline");
  if (prof["Professional introduction"] !== d.introduction) miss.push("introduction");
  if (!sameSet(String(prof.Languages).split(", "), d.languages)) miss.push("languages");
  if (!sameSet(String(prof["Learning areas"]).split(", "), d.areas)) miss.push("learning areas");
  if (!sameSet(Array.isArray(prof["Subjects and skills"]) ? prof["Subjects and skills"] : [], d.skills)) miss.push("skills");
  if (text(prof["Experience (self-reported)"]) !== d.experience) miss.push("experience");
  if (text(prof["Education (self-reported)"]) !== d.education) miss.push("education");
  if (text(prof["Certifications (self-reported)"]) !== d.certifications) miss.push("certifications");
  const links = prof["Portfolio or professional links (self-reported)"];
  if (!sameSet(Array.isArray(links) ? links : [], d.links)) miss.push("links");
  return miss;
}
async function readSaved() {
  const dashOk = await openDashboard();
  const dash = await dashFacts();
  const profOk = await openProfile();
  const prof = await profFacts();
  return { dashOk, profOk, dash, prof };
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
  await scanHonesty("onboarding introduction");
  rec("J6b none: /coach/dashboard → /coach/onboarding introduction; no Coach status shown; no draft created", toIntro && !(await bodyHas("Coach status")) && apiReq(DRAFT_PATH, sinceIntro, "POST").length === 0 && apiReq("/api/v1/coach/dashboard", sinceIntro).length === 0, { toIntro, path: await path_() });

  // ----- J1a Get started creates the draft; focus moves to the step heading
  const since1 = Date.now();
  await clickText(mainButtons, "Get started");
  const started = await waitFor(stepIs(T.step[0]), 15_000);
  const post = apiReq(DRAFT_PATH, since1, "POST").at(-1);
  rec("J1a Get started → POST draft 201 → step 1 Professional profile, focus on the step heading", started && post?.status === 201 && (await ev(`document.activeElement?.id`)) === "step-heading", { status: post?.status, step: await stepTitle(), focus: await ev(`document.activeElement?.id`) });

  // ----- J1a2 the switcher identifies Coach as the current workspace in Coach onboarding (US3 scenario 8, FR-075)
  const obCurrent = await ev(`document.querySelector('nav[aria-label="Switch workspace"] [aria-current]')?.textContent.trim() ?? null`);
  rec("J1a2 onboarding: workspace switcher marks Coach as current (aria-current and text, not only colour)", obCurrent === "Coach (current workspace)", { current: obCurrent });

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
    // Coach is the current workspace on onboarding (FR-075), so its text ends with " (current workspace)".
    ["switcher Coach", () => clickStarts('nav[aria-label="Switch workspace"] a', "Coach")],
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
  notRun.push("J2d account deactivated mid-session (Feature 001 account status): no endpoint or fixture changes an account's status during a session; the Coach-state change cases are covered by J2d(3) and J2d(4 real), and a non-active account is refused at sign-in in J6 (account not active)");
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
  const main = focusPage(await newPage("ready"));
  await signIn(READY);
  const card = await homeCard();
  await clickText("section[aria-labelledby=coach-heading] a", "Continue Coach setup");
  await waitFor(stepIs(T.step[3]), 20_000);
  // Increment 3 part, step 1: the draft's values as the wizard shows them (also the J9 scan of every onboarding step).
  const draftBefore = await captureDraft();
  const btn = await ev(`(() => { const b = document.querySelector(${J(continueBtn)}); return { text: b?.textContent.trim(), disabled: b?.getAttribute('aria-disabled'), note: !!document.getElementById('co-activate-note'), selfReported: document.querySelector('main')?.innerText.includes('(self-reported)') }; })()`);
  const since = Date.now();
  await click(continueBtn);
  const r = await waitFinal(`${DRAFT_PATH}/activate`, since, "POST");
  const dash = await watchUntil(`location.pathname === '/coach/dashboard' && /^Welcome, /.test(document.querySelector('main h1')?.textContent ?? '')`, 20_000);
  await waitFor(`!!document.querySelector('[role=progressbar]')`, 20_000);
  await sleep(300);
  const d = await ev(`(() => { const m = document.querySelector('main'); const t = m?.innerText ?? ''; const overview = m.querySelector('section[aria-label="Overview"]'); return { h1: m?.querySelector('h1')?.textContent.trim(), status: [...m.querySelectorAll('[role=status]')].map(s => s.textContent.trim()).filter(Boolean), active: t.includes('Coach status: Active'), tilesSoon: ((overview?.innerText ?? '').match(/Coming soon/g) || []).length, metricDigits: ((overview?.innerText ?? '').match(/\\d+/g) || []), peso: t.includes('₱'), current: document.querySelector('nav[aria-label="Switch workspace"] [aria-current]')?.textContent.trim() ?? null }; })()`);
  await scanHonesty("dashboard (ready, after activation)", { metrics: true, dashboard: true });
  rec(
    "J3a allowlisted: Review shows an enabled Activate; activation → 201 → /coach/dashboard, Active confirmed and announced; switcher marks Coach current",
    card === "Continue Coach setup" && btn.text === "Activate Coach profile" && !btn.disabled && !btn.note && btn.selfReported && r?.status === 201 && dash.ok && !dash.dialogSeen && d.h1 === `Welcome, ${READY.first}` && d.active && d.status.includes(T.activated) && d.current === "Coach (current workspace)",
    { card, button: btn, status: r?.status, ...d },
  );
  // Superseded in Increment 3 (T079): the interim dashboard had no digit and no %; the Dashboard now shows the backend
  // completeness percentage (J3f). Superseded in Feature 004 (FR-056): Published Services shows the real count, 0 here.
  // What stays asserted: that is the only figure in the tiles, the other three say Coming soon, and no ₱ appears.
  rec("J3b dashboard metric tiles: Published Services shows the real 0 and nothing else shows a figure; the other three say Coming soon, no ₱ (SC-006, TR-021; Feature 004 FR-056)", d.tilesSoon === 3 && J(d.metricDigits) === J(["0"]) && !d.peso, { tilesSoon: d.tilesSoon, metricDigits: d.metricDigits, peso: d.peso });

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

  // ----- J3f Increment 3 part (SC-001): 70% and 100% of the saved values on the Dashboard and /coach/profile, after a
  // reload and in a second browser context.
  const first = await readSaved();
  await reload();
  await waitFor(profReady, 20_000);
  const afterProfileReload = { prof: await profFacts() };
  await go("/coach/dashboard");
  await waitFor(dashReady, 20_000);
  const afterDashReload = { dash: await dashFacts() };
  await reload();
  await waitFor(dashReady, 20_000);
  const reloadedDash = await dashFacts();
  const second = focusPage(await newPage("ready-2"));
  await signIn(READY);
  const other = await readSaved();
  await storageCheck("ready-2");
  await closePage(second);
  focusPage(main);
  const m1 = savedMismatches(first, draftBefore);
  const m2 = savedMismatches({ dash: reloadedDash, prof: afterProfileReload.prof }, draftBefore);
  const m3 = savedMismatches(other, draftBefore);
  rec("J3f Dashboard shows 70% completeness (progressbar, text) and 100% of the saved profile values match the wizard's draft on the Dashboard and /coach/profile", first.dashOk && first.profOk && m1.length === 0 && first.dash.text === "70% complete", { mismatches: m1, percent: first.dash.percent, text: first.dash.text });
  rec("J3g after a reload (profile page and Dashboard): the same saved values and 70%", m2.length === 0 && afterDashReload.dash.percent === 70, { mismatches: m2 });
  rec("J3h second browser context (separate cookies): the same saved values and 70% on the Dashboard and /coach/profile (SC-001)", other.dashOk && other.profOk && m3.length === 0, { mismatches: m3, percent: other.dash.percent });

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

/**
 * J6 Deactivated and eligibility lost. Superseded in Increment 3 (T079): the Increment 2 interim status view at
 * /coach/dashboard is replaced by /coach/profile (ui-routes §2, §2.1), where the same two states land read-only.
 */
async function j6StatusView() {
  const statusRead = () =>
    ev(`(() => { const m = document.querySelector('main'); const rows = {}; for (const dt of m.querySelectorAll('#coach-status-heading ~ dl dt')) rows[dt.textContent.trim()] = dt.nextElementSibling?.textContent.trim(); const panel = document.querySelector('#coach-status-heading')?.closest('section'); return { path: location.pathname, h1: m.querySelector('h1')?.textContent.trim(), panelH: document.querySelector('#coach-status-heading')?.tagName, panelText: panel?.innerText ?? '', rows, text: m.innerText, buttons: [...m.querySelectorAll('button')].filter(b => b.offsetParent).map(b => b.textContent.trim()) }; })()`);
  for (const [account, label, expectText, statusRow] of [
    [DEACTIVATED, "deactivated", "Your Coach profile is deactivated.", "Deactivated"],
    [INELIGIBLE, "ineligible", T.unavailable, null],
  ]) {
    focusPage(await newPage(label));
    await signIn(account);
    const card = await homeCard();
    const side = await sidebarLinks();
    await clickText("section[aria-labelledby=coach-heading] a", "Go to Coach workspace");
    await waitFor(profReady, 20_000);
    await sleep(500);
    const v = await statusRead();
    await scanHonesty(`profile (${label})`, { metrics: true });
    const ok =
      card === "Go to Coach workspace" &&
      !side.some((s) => s.startsWith("Become a Coach")) &&
      v.path === "/coach/profile" &&
      v.panelH === "H2" &&
      v.panelText.includes(expectText) &&
      (statusRow ? v.rows.Status === statusRow : !v.rows.Status) &&
      !v.buttons.includes("Edit profile") &&
      !/suspend|restrict/i.test(v.panelText);
    rec(`J6e ${label}: Home card Go to Coach workspace → /coach/profile (superseded: no interim status view), read-only: Your Coach status (${statusRow ?? "unavailable"}) panel, no Edit profile button, no restriction details`, ok, { card, side, path: v.path, rows: v.rows, panel: v.panelText.slice(0, 160), buttons: v.buttons });
    const lc = label === "ineligible"
      ? v.buttons.includes("Pause participation") && v.buttons.includes("Deactivate Coach profile") && !v.buttons.includes("Resume participation") && !v.buttons.includes("Reactivate Coach profile")
      : !v.buttons.includes("Pause participation") && !v.buttons.includes("Resume participation") && !v.buttons.includes("Deactivate Coach profile") && (v.buttons.includes("Reactivate Coach profile") !== v.panelText.includes("Reactivation isn't available for your account right now."));
    rec(`J6e2 ${label}: offered lifecycle actions match the state (${label === "ineligible" ? "Pause and Deactivate, no Resume or Reactivate" : "no Pause, Resume or Deactivate; Reactivate offered, or the not-available note shown, never both"})`, lc, { buttons: v.buttons });
    await go("/coach/dashboard");
    const dashRedirect = await waitFor(profReady, 20_000);
    await go("/coach/onboarding");
    const onbRedirect = await waitFor(profReady, 20_000);
    await clickText('nav[aria-label="Switch workspace"] a', "Learner");
    const home = await waitFor(homeReady, 10_000);
    rec(`J6f ${label}: /coach/dashboard and /coach/onboarding → /coach/profile (no dashboard, no onboarding); the Learner switcher → /home`, dashRedirect && onbRedirect && home, { dashRedirect, onbRedirect, home });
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

/** Runs a sub-journey; a harness error is recorded and the next one still runs. */
async function sub(name, fn) {
  try {
    await fn();
  } catch (e) {
    rec(`HARNESS ERROR in ${name}`, false, e?.stack || String(e));
  }
}

/** J4 profile modal (quickstart J4; FR-045, FR-108 as clarified by D-TECH.11; TR-016), bt.editor. */
async function j4Editor() {
  const A = focusPage(await newPage("editor"));
  await signIn(EDITOR);
  await openProfile();
  const H0 = (await profFacts())["Professional headline"];

  await sub("J4 open and Cancel", async () => {
    const since = Date.now();
    await openEditor();
    const o = await ev(`(() => { const d = [...document.querySelectorAll('dialog[open]')].find(d => d.querySelector('#profile-editor-title')); return { title: document.getElementById(d.getAttribute('aria-labelledby'))?.textContent.trim(), described: !!document.getElementById(d.getAttribute('aria-describedby') || ''), focus: document.activeElement?.id, headline: document.getElementById('co-headline')?.value, modal: d.matches(':modal'), buttons: [...d.querySelectorAll('button')].map(b => b.textContent.trim()).filter(Boolean) }; })()`);
    rec("J4a Edit profile opens a labelled, described modal with the saved values; focus on its title; no request sent", o.title === "Edit your Coach profile" && o.described && o.modal && o.focus === "profile-editor-title" && o.headline === H0 && o.buttons.includes("Cancel") && o.buttons.includes("Save changes") && apiReq(PROFILE_PATH, since, "PATCH").length === 0, o);
    await editorButton("Cancel");
    const closed = await waitFor(noDialog, 4000);
    const back = await waitFor(onEditButton, 3000);
    rec("J4b Cancel with nothing changed closes at once (no confirmation); focus returns to Edit profile", closed && back, { closed, focus: await focusInfo() });

    const U1 = `Unsaved cancel ${RUN}`;
    await openEditor();
    await setText("co-headline", U1);
    await editorButton("Cancel");
    const asked = await waitFor(discardConfirm, 4000);
    const dlg = await ev(`(() => { const d = [...document.querySelectorAll('dialog[open]')].find(d => d.textContent.includes('Discard your changes?') && !d.querySelector('#profile-editor-title')); return { described: !!document.getElementById(d.getAttribute('aria-describedby') || ''), buttons: [...d.querySelectorAll('button')].map(b => b.textContent.trim()), focus: document.activeElement?.textContent.trim(), editorStillOpen: ${editorUp} }; })()`);
    await editorButton("Keep editing");
    const kept = { confirmGone: !(await ev(discardConfirm)), editorOpen: await ev(editorUp), value: await valueOf("co-headline"), focus: await focusInfo() };
    await editorButton("Cancel");
    await waitFor(discardConfirm, 3000);
    await editorButton("Discard changes");
    const allClosed = await waitFor(noDialog, 5000);
    const focusBack = await waitFor(onEditButton, 3000);
    const viewHeadline = (await profFacts())["Professional headline"];
    await openEditor();
    const reopened = await valueOf("co-headline");
    await discardEditor();
    rec("J4c Cancel with changes asks 'Discard your changes?' (focus Keep editing); Keep editing returns with the input and focus in the editor; Discard changes closes both, restores the saved value, focus on Edit profile", asked && dlg.described && dlg.focus === "Keep editing" && dlg.buttons.join("|") === "Keep editing|Discard changes" && dlg.editorStillOpen && kept.confirmGone && kept.editorOpen && kept.value === U1 && kept.focus.inDialog && allClosed && focusBack && viewHeadline === H0 && reopened === H0, { dlg, kept, allClosed, focusBack, viewHeadline, reopened });
  });

  await sub("J4 Escape", async () => {
    await openEditor();
    await key("Escape");
    const closed = await waitFor(noDialog, 3000);
    const back = await waitFor(onEditButton, 3000);
    rec("J4d(1) a single Escape with nothing changed closes the editor; focus returns to Edit profile", closed && back, { closed, focus: await focusInfo() });

    const U2 = `Unsaved escape ${RUN}`;
    await openEditor();
    await setText("co-headline", U2);
    const steps = [];
    for (let i = 1; i <= 4; i++) {
      // Escape only: no click, no typing between presses, so the browser grants no user activation (ui-routes §6.1).
      await key("Escape");
      await sleep(350);
      steps.push({ press: i, editorOpen: await ev(editorUp), confirm: await ev(discardConfirm), value: await valueOf("co-headline"), viewHeadline: (await profFacts())["Professional headline"] });
    }
    const first = steps[0];
    rec("J4d(2) Escape with unsaved changes: the editor stays open and asks for confirmation; repeated Escape (4 presses, no interaction between) never closes the editor or loses the input; the saved profile is unchanged", first.editorOpen && first.confirm && steps.every((x) => x.editorOpen && x.value === U2 && x.viewHeadline === H0), steps);
    if (await ev(discardConfirm)) await editorButton("Keep editing");
    await discardEditor();
    await waitFor(onEditButton, 3000);
  });

  await sub("J4 backdrop", async () => {
    const backdrop = () => mouse({ x: 6, y: 450 });
    await openEditor();
    await backdrop();
    const closed = await waitFor(noDialog, 3000);
    const back = await waitFor(onEditButton, 3000);
    rec("J4e(1) a backdrop click with nothing changed closes the editor at once; focus returns to Edit profile", closed && back, { closed, focus: await focusInfo() });
    const U3 = `Unsaved backdrop ${RUN}`;
    await openEditor();
    await setText("co-headline", U3);
    await backdrop();
    const asked = await waitFor(discardConfirm, 3000);
    await editorButton("Keep editing");
    const after = { editorOpen: await ev(editorUp), value: await valueOf("co-headline"), confirmGone: !(await ev(discardConfirm)) };
    rec("J4e(2) a backdrop click with unsaved changes asks for confirmation; Keep editing returns with the input kept", asked && after.editorOpen && after.value === U3 && after.confirmGone, { asked, ...after });
    await discardEditor();
  });

  await sub("J4 focus containment", async () => {
    await openEditor();
    const seen = [];
    for (let i = 0; i < 45; i++) {
      await key("Tab");
      seen.push(await focusInfo());
    }
    for (let i = 0; i < 12; i++) {
      await key("Tab", { shift: true });
      seen.push(await focusInfo());
    }
    const escaped = seen.filter((f) => f.inMain);
    const inside = seen.filter((f) => f.inDialog).length;
    const outsideBody = seen.filter((f) => f.body).length;
    rec("J4f focus containment: 45 Tab and 12 Shift+Tab presses never reach the page behind the modal (the browser's own interface may take focus; recorded)", escaped.length === 0 && inside > 20, { inside, outsideBody, escaped: escaped.slice(0, 3) });
    await discardEditor();
    const back = await waitFor(onEditButton, 3000);
    rec("J4g after the final close, focus is on the Edit profile button (FR-051)", back, await focusInfo());
  });

  await sub("J4 client validation and 422", async () => {
    await openEditor();
    await setText("co-headline", "ab");
    const since = Date.now();
    await editorButton("Save changes");
    await sleep(500);
    const e = await ev(`({ invalid: document.getElementById('co-headline')?.getAttribute('aria-invalid'), focus: document.activeElement?.id, summary: [...document.querySelectorAll('dialog[open] [role=status]')].map(s => s.textContent.trim().replace(/\\s+/g, ' ')).join(' | '), described: (document.getElementById('co-headline')?.getAttribute('aria-describedby') || '').split(' ').map(id => document.getElementById(id)?.textContent.trim()).join(' | ') })`);
    rec("J4h client validation: Save with a too-short headline keeps the modal open, shows the linked error and summary, focuses the headline, sends no request", e.invalid === "true" && e.focus === "co-headline" && /5 to 80/.test(e.described) && /needs? attention/.test(e.summary) && apiReq(PROFILE_PATH, since, "PATCH").length === 0 && (await ev(editorUp)), e);

    // 422 path: the real backend applies the same strict rules as the client, so the server's 422 is answered here.
    const U4 = `Valid headline for 422 ${RUN}`;
    await setText("co-headline", U4);
    const rule = await simulate({ path: PROFILE_PATH, method: "PATCH", respond: fulfil(422, { message: "The given data was invalid.", errors: { "fields.headline": ["Use 5 to 80 characters for your headline."] } }) });
    const s2 = Date.now();
    await editorButton("Save changes");
    const r = await waitFinal(PROFILE_PATH, s2, "PATCH");
    await sleep(500);
    const f = await ev(`({ invalid: document.getElementById('co-headline')?.getAttribute('aria-invalid'), focus: document.activeElement?.id, value: document.getElementById('co-headline')?.value, editorOpen: ${editorUp}, error: document.getElementById('co-headline-error')?.textContent.trim() ?? '' })`);
    await clearSimulations();
    rec("J4i 422 (simulated server response): the modal stays open, the field error is shown on the headline, focus on it, the input is kept", rule.hits === 1 && r?.status === 422 && f.editorOpen && f.invalid === "true" && f.focus === "co-headline" && f.value === U4 && /5 to 80/.test(f.error), { hits: rule.hits, status: r?.status, ...f });
    await discardEditor();
  });

  await sub("J4 save", async () => {
    await openEditor();
    const NEW = `Algebra and geometry coach ${RUN}`;
    await setText("co-headline", NEW);
    const since = Date.now();
    await editorButton("Save changes");
    const r = await waitFinal(PROFILE_PATH, since, "PATCH");
    const closed = await waitFor(noDialog, 8000);
    const announced = await waitFor(`[...document.querySelectorAll('[role=status]')].some(s => s.textContent.trim() === ${J(SAVED)})`, 5000);
    const view = (await profFacts())["Professional headline"];
    const back = await waitFor(onEditButton, 3000);
    let body = {};
    try {
      body = JSON.parse(r?.post || "{}");
    } catch {
      // reported below
    }
    rec("J4j Save changes → PATCH 200 (revision and only the changed field) → editor closes, 'Profile saved.' announced (role=status), the view shows the new value, focus on Edit profile", r?.status === 200 && typeof body.revision === "number" && J(Object.keys(body.fields ?? {})) === '["headline"]' && !("photo_id" in body) && closed && announced && view === NEW && back, { status: r?.status, keys: Object.keys(body), closed, announced, view, back, focus: await focusInfo(), editButton: await hasEdit() });
    await reload();
    await waitFor(profReady, 20_000);
    const again = (await noteTexts()).includes(SAVED);
    rec("J4k after a reload the saved value is shown by the backend; the announcement is not repeated; no editor is open", (await profFacts())["Professional headline"] === NEW && !again && (await ev(noDialog)), { again });
  });

  const SAVED_HEADLINE = async () => (await profFacts())["Professional headline"];

  await sub("J4 conflict", async () => {
    await openProfile();
    await openEditor();
    const MINE = `Mine, not yet saved ${RUN}`;
    await setText("co-headline", MINE);
    const B = focusPage(await newPage("editor-2"));
    await signIn(EDITOR);
    await openProfile();
    await openEditor();
    const THEIRS = `Saved in profile two ${RUN}`;
    await setText("co-headline", THEIRS);
    const sb = Date.now();
    await editorButton("Save changes");
    const rb = await waitFinal(PROFILE_PATH, sb, "PATCH");
    await waitFor(noDialog, 8000);
    focusPage(A);
    const sa = Date.now();
    await editorButton("Save changes");
    const ra = await waitFinal(PROFILE_PATH, sa, "PATCH");
    const shown = await waitFor(`[...document.querySelectorAll('dialog[open] button')].some(b => b.textContent.trim() === 'Load latest version')`, 8000);
    const c = await ev(`({ text: document.querySelector('dialog[open] [role=status]')?.innerText ?? '', value: document.getElementById('co-headline')?.value, editorOpen: ${editorUp} })`);
    rec("J4l conflict (two contexts): the older context's Save → 409; 'Your profile was changed elsewhere.' with Load latest version; the modal stays open and the input is kept", rb?.status === 200 && ra?.status === 409 && shown && /changed elsewhere/.test(c.text) && c.value === MINE && c.editorOpen, { b: rb?.status, a: ra?.status, ...c });
    await editorButton("Load latest version");
    await waitFor(`document.getElementById('co-headline')?.value === ${J(THEIRS)}`, 8000);
    const l = await ev(`({ value: document.getElementById('co-headline')?.value, note: document.querySelector('dialog[open] [role=status]')?.innerText ?? '', editorOpen: ${editorUp} })`);
    await editorButton("Cancel");
    const closed = await waitFor(noDialog, 4000);
    rec("J4m Load latest version replaces the input with the other context's saved value (announced) and nothing is lost on the backend; Cancel then closes at once", l.value === THEIRS && /latest saved version/.test(l.note) && l.editorOpen && closed && (await SAVED_HEADLINE()) === THEIRS, { ...l, closed, view: await SAVED_HEADLINE() });
    await closePage(B);
    focusPage(A);
  });

  await sub("J4 unsaved (a), (b), (c)", async () => {
    await openProfile();
    const saved = await SAVED_HEADLINE();
    const UA = `Unsaved navigation ${RUN}`;
    await openEditor();
    await setText("co-headline", UA);
    // (a) While the modal is open the page is inert: the sidebar, account menu and Sign Out cannot be operated. A real
    // click on them lands on the backdrop, which asks for confirmation; nothing navigates and nobody is signed out.
    const surfaces = [
      ["sidebar Overview", `document.querySelector('nav[aria-label="Coach workspace"] a[href="/coach/dashboard"], aside a[href="/coach/dashboard"]')`],
      ["account menu", `document.querySelector(${J(AVATAR)})`],
      ["logo", `document.querySelector('header a[aria-label="BrightPath home"]')`],
    ];
    const a = [];
    for (const [name, find] of surfaces) {
      const since = Date.now();
      const box = await ev(`(() => { const el = ${find}; if (!el) return null; const r = el.getBoundingClientRect(); return { x: r.x + r.width / 2, y: r.y + r.height / 2 }; })()`);
      if (!box) {
        a.push({ name, reachable: false });
        continue;
      }
      await mouse(box);
      const asked = await waitFor(discardConfirm, 2500);
      if (asked) await editorButton("Keep editing");
      a.push({ name, asked, path: await path_(), value: await valueOf("co-headline"), menuOpen: await ev(`document.querySelector(${J(AVATAR)})?.getAttribute('aria-expanded') === 'true'`), navigated: apiReq(/logout/, since).length > 0 });
    }
    rec("J4n(a) unsaved edits: a click on the sidebar, account menu or logo (the page is inert behind the modal) asks for confirmation and neither navigates nor signs out; Sign Out cannot be reached; the input is kept", a.every((x) => x.asked && x.path === "/coach/profile" && x.value === UA && !x.menuOpen && !x.navigated), a);
    // Application navigation started by script (a link activated programmatically) must not leave silently either.
    await ev(`document.querySelector('aside a[href="/coach/dashboard"], nav a[href="/coach/dashboard"]')?.click()`);
    await sleep(900);
    const prog = { path: await path_(), unsavedDialog: await ev(`[...document.querySelectorAll('dialog[open]')].some(d => d.textContent.includes('You have unsaved changes'))`), editorOpen: await ev(editorUp), value: await valueOf("co-headline") };
    if (prog.unsavedDialog) await clickText("dialog[open] button", "Stay");
    rec("J4o(a) a programmatically activated sidebar link with unsaved edits does not leave without confirmation (route unchanged, editor and input intact)", prog.path === "/coach/profile" && prog.editorOpen && prog.value === UA, prog);

    // (b) browser-controlled navigation: recorded, never asserted as a dialog or warning.
    const d0 = cur.dialogs.length;
    await reload();
    await waitFor(profReady, 20_000);
    info("J4p(b)(1) reload with unsaved edits in the editor (Chromium headless): beforeunload warning requested?", { beforeunloadDialogs: cur.dialogs.slice(d0).map((d) => d.type), editorOpenAfter: await ev(editorUp) });
    rec("J4q(c)(1) after the reload the saved profile is unchanged and the unsaved edit is not shown", (await SAVED_HEADLINE()) === saved && !(await bodyHas(UA)) && !(await ev(editorUp)), { headline: await SAVED_HEADLINE() });
    await openDashboard();
    await go("/coach/profile");
    await waitFor(profReady, 20_000);
    await openEditor();
    const UB = `Unsaved history ${RUN}`;
    await setText("co-headline", UB);
    const d1 = cur.dialogs.length;
    await ev("history.back()").catch(() => {});
    const back = await watchUntil(`location.pathname !== '/coach/profile'`, 5000, anyConfirm);
    const backPath = await path_();
    await ev("history.forward()").catch(() => {});
    await waitFor(`location.pathname === '/coach/profile'`, 10_000);
    await sleep(600);
    info("J4p(b)(2) browser Back then Forward with unsaved edits (expected: no dialog or warning required)", { backPath, confirmShown: back.dialogSeen, beforeunloadDialogs: cur.dialogs.slice(d1).map((d) => d.type), forwardPath: await path_(), editorOpenAfterForward: await ev(editorUp), unsavedShownAfterForward: await bodyHas(UB) });
    await reload();
    await waitFor(profReady, 20_000);
    rec("J4q(c)(2) after Back and Forward a fresh load shows the saved profile unchanged", (await SAVED_HEADLINE()) === saved && !(await bodyHas(UB)), { headline: await SAVED_HEADLINE() });
  });

  await sub("J4 forced redirect", async () => {
    await openProfile();
    const saved = await SAVED_HEADLINE();
    const UD = `Unsaved expiry ${RUN}`;
    await openEditor();
    await setText("co-headline", UD);
    const had = await expireSession();
    await editorButton("Save changes");
    const w = await watchUntil(`location.pathname === '/login'`, 15_000, anyConfirm);
    rec("J4r(d)(1) forced redirect (session expired): the next Save → /login, the editor closes without its confirmation, promptly", had && w.ok && !w.dialogSeen && w.ms < 10_000, { sessionCookieDeleted: had, ...w });
    await signIn(EDITOR);
    const leak = await bodyHas(UD);
    await openProfile();
    rec("J4s(d)(2) after signing in again the unsaved edits are not shown anywhere and the saved profile is unchanged; no editor is open", !leak && !(await bodyHas(UD)) && (await SAVED_HEADLINE()) === saved && !(await ev(editorUp)), { leak, headline: await SAVED_HEADLINE() });
    await openEditor();
    rec("J4s(d)(3) re-opening the editor shows the saved values, not the unsaved edit", (await valueOf("co-headline")) === saved, { value: await valueOf("co-headline") });
    await discardEditor();
  });

  await sub("J4 revocation (i) 403", async () => {
    await openProfile();
    const saved = await SAVED_HEADLINE();
    const UR = `Unsaved revoked 403 ${RUN}`;
    await openEditor();
    await setText("co-headline", UR);
    const rule = await simulate({ path: PROFILE_PATH, method: "PATCH", respond: fulfil(403, { message: SIM_403 }) });
    const since = Date.now();
    await editorButton("Save changes");
    const w = await watchUntil(noDialog, 12_000, anyConfirm);
    const r = await waitFinal(PROFILE_PATH, since, "PATCH");
    await sleep(500);
    const notice = await noteTexts();
    const afterEdit = await hasEdit();
    await clearSimulations();
    const text = await ev(`document.body.innerText`);
    rec("J4t(i) edit permission revoked: a 403 on Save (simulated server response) closes the editor with no unsaved-changes confirmation and says only that the changes couldn't be saved", rule.hits === 1 && r?.status === 403 && w.ok && !w.dialogSeen && notice.includes(REVOKED), { hits: rule.hits, status: r?.status, closed: w.ok, confirmSeen: w.dialogSeen, notice });
    rec("J4u(i) after the simulated 403: the unsaved input is not shown, no restriction details (the server's message is not echoed), the dirty registration is cleared (sidebar leaves without a dialog), the saved profile is unchanged", !text.includes(UR) && !text.includes(SIM_403) && !/restrict|suspend|violation/i.test(text) && (await SAVED_HEADLINE()) === saved, { editButtonStillShown: afterEdit, headline: await SAVED_HEADLINE() });
    if (afterEdit) {
      await openEditor();
      rec("J4v(i) re-opening the editor (the real backend still permits editing, so Edit remains) shows the saved values, not the revoked input", (await valueOf("co-headline")) === saved, { value: await valueOf("co-headline") });
      await discardEditor();
    }
    await clickText("aside nav a, nav a", "Overview");
    const left = await watchUntil(`location.pathname === '/coach/dashboard'`, 10_000, anyConfirm);
    rec("J4w(i) after the revocation, application navigation leaves without any unsaved-changes dialog (dirty state cleared)", left.ok && !left.dialogSeen, left);
  });

  await sub("J4 revocation (ii) refreshed state", async () => {
    await openProfile();
    const UR = `Unsaved revoked state ${RUN}`;
    await openEditor();
    await setText("co-headline", UR);
    // Another context saves, so this context's Save gets a stale-revision 409, which refreshes GET /api/v1/coach.
    const B = focusPage(await newPage("editor-3"));
    await signIn(EDITOR);
    await openProfile();
    await openEditor();
    await setText("co-headline", `Saved elsewhere ${RUN}`);
    const sb = Date.now();
    await editorButton("Save changes");
    await waitFinal(PROFILE_PATH, sb, "PATCH");
    await waitFor(noDialog, 8000);
    const elsewhere = await SAVED_HEADLINE();
    await closePage(B);
    focusPage(A);
    const rule = await simulate({
      path: STATUS_PATH,
      method: "GET",
      stage: "Response",
      respond: rewrite((json) => {
        (json.data ?? json).capabilities.edit_profile = false;
      }),
    });
    const since = Date.now();
    await editorButton("Save changes");
    const w = await watchUntil(noDialog, 12_000, anyConfirm);
    await sleep(700);
    const notice = await noteTexts();
    const text = await ev(`document.body.innerText`);
    const edit = await hasEdit();
    const viewRefreshed = await waitFor(`[...document.querySelectorAll('section[aria-labelledby=profile-heading] dl dt')].find(dt => dt.textContent.trim() === 'Professional headline')?.nextElementSibling.textContent.trim() === ${J(elsewhere)}`, 5000);
    const view = await SAVED_HEADLINE();
    const status = apiReq(STATUS_PATH, since, "GET").map((r) => r.status);
    await clearSimulations();
    rec("J4x(ii) edit permission revoked by a refreshed state (simulated server response: GET /api/v1/coach with capabilities.edit_profile false after a stale-save 409): the editor closes with no unsaved-changes confirmation", rule.hits >= 1 && w.ok && !w.dialogSeen && notice.includes(REVOKED), { hits: rule.hits, closed: w.ok, confirmSeen: w.dialogSeen, notice, status });
    rec("J4y(ii) after the simulated revocation: no Edit profile button, the unsaved input is not shown, no restriction details, the saved profile is the other context's value", !edit && !text.includes(UR) && !/restrict|suspend|violation|isn't available/i.test(text), { editButton: edit });
    info("J4y(ii) whether the page view refreshed to the other context's saved value without a reload after the simulated revocation", { viewRefreshed, view, elsewhere });
    await reload();
    await waitFor(profReady, 20_000);
    rec("J4z interception removed: after a reload the backend's saved profile is the other context's value (the revoked input was never saved) and the real state returns (Edit profile shown, no editor open, no unsaved input)", (await hasEdit()) && !(await ev(editorUp)) && !(await bodyHas(UR)) && (await SAVED_HEADLINE()) === elsewhere, { edit: await hasEdit(), headline: await SAVED_HEADLINE(), elsewhere });
    notRun.push("J4 an open unsaved-changes confirmation closing on a revocation signal: the confirmation is modal and the revocation signals (a 403 or a refreshed state after Save) arrive only from Save, which cannot be pressed while it is open");
  });
  await storageCheck("editor");
  await closePage(A);
}


/** J6 Active and Paused entry (FR-073), J9 scans of the Dashboard and profile pages. */
async function j6ActivePaused() {
  for (const [account, label, paused] of [
    [ACTIVE, "active", false],
    [PAUSED, "paused", true],
  ]) {
    focusPage(await newPage(label));
    await signIn(account);
    const card = await homeCard();
    const side = await sidebarLinks();
    await clickText("section[aria-labelledby=coach-heading] a", "Go to Coach workspace");
    const onDash = await waitFor(dashReady, 20_000);
    await sleep(300);
    const d = await ev(`(() => { const m = document.querySelector('main'); const t = m.innerText; const banner = [...m.querySelectorAll('p')].find(p => p.textContent.includes('Your Coach participation is paused')); return { h1: m.querySelector('h1')?.textContent.trim(), status: t.includes('Coach status: ${paused ? "Paused" : "Active"}'), banner: !!banner, bannerLink: banner?.querySelector('a')?.getAttribute('href') ?? null, bannerLinkText: banner?.querySelector('a')?.textContent.trim() ?? null, nav: [...document.querySelectorAll('aside nav a, nav[aria-label$="workspace"] a')].filter(a => a.offsetParent).map(a => a.textContent.trim() + '→' + a.getAttribute('href')) }; })()`);
    await scanHonesty(`dashboard (${label})`, { metrics: true, dashboard: true });
    rec(`J6g ${label}: Home card Go to Coach workspace → /coach/dashboard with Coach status: ${paused ? "Paused" : "Active"}; sidebar has no Become a Coach; ${paused ? "the Paused banner links to /coach/profile#lifecycle" : "no Paused banner"}`, card === "Go to Coach workspace" && !side.some((s) => s.startsWith("Become a Coach")) && onDash && d.h1 === `Welcome, ${account.first}` && d.status && d.banner === paused && (!paused || (d.bannerLink === "/coach/profile#lifecycle" && d.bannerLinkText === "Go to your Coach status")), { card, side, ...d });
    rec(`J6h ${label}: the Coach sidebar offers Overview and My Coach Profile`, d.nav.includes("Overview→/coach/dashboard") && d.nav.includes("My Coach Profile→/coach/profile"), d.nav);
    await go("/coach/onboarding");
    const redirected = await waitFor(dashReady, 20_000);
    rec(`J6i ${label}: /coach/onboarding → /coach/dashboard (no repeated onboarding)`, redirected, { path: await path_() });
    if (paused) {
      await click('main a[href="/coach/profile#lifecycle"]');
      await waitFor(profReady, 20_000);
      const p = await ev(`({ path: location.pathname, hash: location.hash, status: document.querySelector('#coach-status-heading ~ dl dd')?.textContent.trim(), text: document.querySelector('#lifecycle')?.innerText ?? '', edit: [...document.querySelectorAll('main button')].some(b => b.textContent.trim() === 'Edit profile') })`);
      await scanHonesty("profile (paused)", { metrics: true });
      rec("J6j paused: the banner link opens /coach/profile#lifecycle showing Status Paused and the paused explanation", p.path === "/coach/profile" && p.hash === "#lifecycle" && p.status === "Paused" && p.text.includes("Your Coach participation is paused."), p);
      info("J6k paused: whether the backend lets a Paused Coach edit the profile (capabilities.edit_profile)", { editButtonShown: p.edit });
    }
    await storageCheck(label);
    await closePage(cur);
  }
}

// ---------------------------------------------------------------- Increment 4 (T088): J6 all states, J7, J2(d) and J4(d) real

const PARTICIPATION = /^\/api\/v1\/coach\/participation\/(pause|resume|deactivate|reactivate)$/;
const partPath = (action) => `/api/v1/coach/participation/${action}`;
const STATUS_CHANGED = "Your Coach status changed. Review it and try again.";
const GENERIC_RESTRICTED = "Your Coach participation is restricted. Some Coach features are unavailable.";
const NO_CHANGES = "No participation changes are available right now.";
const NO_REACTIVATION = "Reactivation isn't available for your account right now.";
const LIFECYCLE_LABELS = ["Pause participation", "Resume participation", "Deactivate Coach profile", "Reactivate Coach profile"];
/** The lifecycle buttons on the page (not the confirmation dialog's own buttons). */
const OPENER = "#lifecycle button:not(dialog *)";
const lcReady = `location.pathname === '/coach/profile' && document.querySelector('main h1')?.textContent.trim() === 'My Coach Profile' && !!document.getElementById('coach-status-heading') && !document.querySelector('main [aria-busy=true]')`;
const lcStatusIs = (status) => `document.querySelector('#coach-status-heading ~ dl dd')?.textContent.trim() === ${J(status)}`;
const lcAnnounced = (text) => `[...document.querySelectorAll('[role=status]')].some(x => x.textContent.trim() === ${J(text)})`;
const openLifecycle = async () => {
  await go("/coach/profile");
  return waitFor(lcReady, 20_000);
};
/** What the status panel and its lifecycle section show right now. */
const lcRead = () =>
  ev(`(() => { const sec = document.getElementById('lifecycle'); const dd = sec?.querySelector('#coach-status-heading ~ dl dd'); return { path: location.pathname, status: dd?.textContent.trim() ?? null, panel: sec?.innerText ?? '', lifecycleHeading: [...(sec?.querySelectorAll('h3') ?? [])].map(h => h.textContent.trim()), buttons: [...(sec?.querySelectorAll('button') ?? [])].filter(b => b.offsetParent && !b.closest('dialog')).map(b => b.textContent.trim()), edit: [...document.querySelectorAll('main button')].some(b => b.textContent.trim() === 'Edit profile'), main: document.querySelector('main')?.innerText ?? '', mainHtml: document.querySelector('main')?.innerHTML ?? '' }; })()`);
/** An authenticated GET from the signed-in page (same session as the user; response bodies for the SC-016 check). */
const apiBody = (p) =>
  ev(`(async () => { const r = await fetch(${J(API + p)}, { credentials: 'include', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }); return { status: r.status, text: await r.text() }; })()`);

// Confidential Suspended-interface text (SC-016, FR-090): no reason category, no actor, no dates, no underlying status.
const CONF_WORDS = /\b(policy|safety|security|fraud|reasons?|administrators?|admin|moderat\w*|violations?|investigat\w*|audit)\b/i;
const DATE_TEXT = /\b(19|20)\d{2}\b|\b\d{1,2}[/.-]\d{1,2}[/.-]\d{2,4}\b|\b(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\.? \d{1,2}\b/i;
const STATUS_WORDS = /\b(paused|deactivated|active)\b/i;
const CONF_JSON = /status_revision|restricted_at|reason|actor|audit|underlying|category|"event/i;

/** J6 (T088): suspended ×3, ineligible over Paused, and an account that is not active. */
async function j6Restricted() {
  const readLifecycle = async () => (await waitFor(lcReady, 20_000), await sleep(500), lcRead());

  for (const [account, label, underlying] of [
    [SUSPACTIVE, "suspended over Active", "active"],
    [SUSPPAUSED, "suspended over Paused", "paused"],
    [SUSPDEACT, "suspended over Deactivated", "deactivated"],
  ]) {
    await sub(`J6 ${label}`, async () => {
      focusPage(await newPage(`susp-${underlying}`));
      await signIn(account);
      const card = await homeCard();
      const side = await sidebarLinks();
      await clickText("section[aria-labelledby=coach-heading] a", "Go to Coach workspace");
      const v = await readLifecycle();
      await scanHonesty(`profile (${label})`, { metrics: true });
      const noLifecycle = v.lifecycleHeading.length === 0 && v.buttons.length === 0 && LIFECYCLE_LABELS.every((t) => !v.main.includes(t)) && !v.panel.includes("Coach participation\n");
      rec(`J6l ${label}: Home card → /coach/profile; status panel shows Status Suspended, the generic explanation and the unavailable capabilities; no Edit profile, no lifecycle section or action`, card === "Go to Coach workspace" && !side.some((s) => s.startsWith("Become a Coach")) && v.path === "/coach/profile" && v.status === "Suspended" && v.panel.includes(GENERIC_RESTRICTED) && v.panel.includes("Currently unavailable") && v.panel.includes("Editing your Coach profile") && v.panel.includes("Changing your professional photo") && v.panel.includes("The Coach Dashboard") && !v.edit && noLifecycle, { card, side, status: v.status, buttons: v.buttons, headings: v.lifecycleHeading, edit: v.edit, panel: v.panel.slice(0, 260) });
      // Confidential text (SC-016, TR-029): nothing beyond the allowlist, on screen, in the markup, or in the API bodies.
      const shown = v.main.replace(GENERIC_RESTRICTED, "");
      const leaks = [CONF_WORDS, DATE_TEXT, STATUS_WORDS].map((re) => shown.match(re)?.[0] ?? null).filter(Boolean);
      rec(`J6m ${label}: no confidential text in the Suspended interface (no reason category, actor, date, underlying status or revision; SC-016)`, leaks.length === 0 && !/status_revision|revision/i.test(v.mainHtml), { leaks });
      const apis = [];
      for (const p of [STATUS_PATH, PROFILE_PATH]) {
        const r = await apiBody(p);
        let d = {};
        try {
          const j = JSON.parse(r.text);
          d = j.data ?? j;
        } catch {
          // reported below
        }
        const caps = Object.entries(d.capabilities ?? {});
        apis.push({
          path: p,
          status: r.status,
          jsonLeak: r.text.match(CONF_JSON)?.[0] ?? null,
          wordLeak: r.text.replace(GENERIC_RESTRICTED, "").match(CONF_WORDS)?.[0] ?? null,
          dateLeak: r.text.replace(GENERIC_RESTRICTED, "").match(DATE_TEXT)?.[0] ?? null,
          statusLeak: r.text.match(/"(active|paused|deactivated)"/i)?.[0] ?? null,
          revision: "status_revision" in d,
          suspended: p === STATUS_PATH ? d.state === "suspended" && d.lifecycle_status === "suspended" : true,
          capsOk: p === STATUS_PATH ? caps.length > 0 && caps.every(([k, val]) => val === (k === "view_profile" || k === "view_services")) : true,
        });
      }
      rec(`J6n ${label}: GET /api/v1/coach and GET /api/v1/coach/profile contain only the Suspended allowlist (no revision, reason, actor, date or underlying status; only view_profile and, from Feature 004 FR-006, view_services true)`, apis.every((a) => a.status === 200 && !a.jsonLeak && !a.wordLeak && !a.dateLeak && !a.statusLeak && !a.revision && a.suspended && a.capsOk), apis);
      if (underlying === "active") {
        await viewport(320, 700);
        const w = await ev(`({ doc: document.documentElement.scrollWidth - window.innerWidth, body: document.body.scrollWidth - window.innerWidth })`);
        await viewport(1440, 900);
        rec("J10 320 px: no horizontal overflow on the Suspended status page", w.doc <= 0 && w.body <= 0, w);
      }
      await go("/coach/dashboard");
      const dashRedirect = await waitFor(lcReady, 20_000);
      await go("/coach/onboarding");
      const onbRedirect = await waitFor(lcReady, 20_000);
      await clickText('nav[aria-label="Switch workspace"] a', "Learner");
      const home = await waitFor(homeReady, 10_000);
      rec(`J6o ${label}: /coach/dashboard and /coach/onboarding → /coach/profile; the Learner switcher → /home`, dashRedirect && onbRedirect && home, { dashRedirect, onbRedirect, home });
      await storageCheck(`susp-${underlying}`);
      await closePage(cur);
    });
  }

  await sub("J6 ineligible over Paused", async () => {
    focusPage(await newPage("inelpaused"));
    await signIn(INELPAUSED);
    const card = await homeCard();
    await clickText("section[aria-labelledby=coach-heading] a", "Go to Coach workspace");
    const v = await readLifecycle();
    await scanHonesty("profile (ineligible, persisted Paused)", { metrics: true });
    rec("J6p ineligible over Paused: 'Coach features are currently unavailable.' with no Status line and no claim of paused, deactivated or suspended; Deactivate offered; Pause, Resume and Reactivate not offered; no Edit profile (FR-087)", card === "Go to Coach workspace" && v.path === "/coach/profile" && v.panel.includes(T.unavailable) && v.status === null && !/paused|deactivated|suspend|restrict/i.test(v.panel) && J(v.buttons) === J(["Deactivate Coach profile"]) && !v.edit, { card, status: v.status, buttons: v.buttons, panel: v.panel.slice(0, 200) });
    await go("/coach/dashboard");
    const dashRedirect = await waitFor(lcReady, 20_000);
    await go("/coach/onboarding");
    const onbRedirect = await waitFor(lcReady, 20_000);
    rec("J6q ineligible over Paused: /coach/dashboard and /coach/onboarding → /coach/profile", dashRedirect && onbRedirect, { dashRedirect, onbRedirect });
    await storageCheck("inelpaused");
    await closePage(cur);
  });

  await sub("J6 account not active", async () => {
    focusPage(await newPage("inactive"));
    await go("/login");
    await waitFor(`!!document.querySelector('form button[type=submit]') && !document.querySelector('form button[type=submit]').disabled`);
    await fill("Email address", INACTIVE.email);
    await fill("Password", PASSWORD);
    await slot("login", 25);
    const since = Date.now();
    await click("form button[type=submit]");
    const noticeRe = "/can't be used|incorrect|couldn't|not be used/i";
    await waitFor(`location.pathname !== '/login' || ${noticeRe}.test(document.body.innerText)`, 15_000);
    await sleep(500);
    const o = await ev(`({ path: location.pathname, notice: document.body.innerText.split('\\n').map(l => l.trim()).find(l => ${noticeRe}.test(l)) ?? null, home: ${homeReady} })`);
    const coachCalls = apiReq(STATUS_PATH, since, "GET").concat(apiReq(PROFILE_PATH, since, "GET")).map((r) => r.status);
    info("J6r account not active: the sign-in outcome observed for an account with status suspended (Feature 001 handling)", o);
    await go("/coach/profile");
    const guest = await watchUntil(`location.pathname === '/login'`, 15_000);
    const painted = await ev(coachPainted);
    rec("J6r account not active (an Active Coach profile under a suspended account): sign-in is refused with the account-not-usable message, the user stays on /login, no Coach information is requested or reachable (/coach/profile → /login)", o.path === "/login" && !o.home && !!o.notice && coachCalls.length === 0 && guest.ok && !painted, { ...o, coachCalls, guest: guest.ok, painted });
    await storageCheck("inactive");
    await closePage(cur);
  });
}

/** J7 lifecycle (T088): every permitted transition cancelled then confirmed, denied transitions, stale Pause; J10 panel. */
async function j7Lifecycle() {
  await sub("J7 walk-through (bt.lifecycle)", async () => {
    const A = focusPage(await newPage("lifecycle"));
    await signIn(LIFECYCLE);
    await openLifecycle();
    await waitFor(profReady, 20_000);
    const facts0 = await profFacts();
    const start = await lcRead();
    rec("J7a Active: Status Active; Pause participation and Deactivate Coach profile offered; Resume and Reactivate not offered; Edit profile available", start.status === "Active" && J(start.buttons) === J(["Pause participation", "Deactivate Coach profile"]) && start.edit && start.lifecycleHeading.includes("Coach participation"), { status: start.status, buttons: start.buttons, edit: start.edit });
    await scanHonesty("profile (lifecycle, Active)", { metrics: true });

    // J10 (320 and 1440 px): the lifecycle panel and a confirmation dialog.
    await sub("J10 lifecycle responsive", async () => {
      for (const width of [320, 1440]) {
        await viewport(width, width < 768 ? 700 : 900);
        await sleep(300);
        const page = await ev(`({ doc: document.documentElement.scrollWidth - window.innerWidth, body: document.body.scrollWidth - window.innerWidth })`);
        await clickText(OPENER, "Pause participation");
        await dialogOpen();
        await sleep(300);
        const d = await ev(`(() => { const d = document.querySelector('dialog[open]'); const r = d.getBoundingClientRect(); const bs = [...d.querySelectorAll('button')].map(b => b.getBoundingClientRect()); return { overflowX: d.scrollWidth - d.clientWidth, insideX: r.left >= 0 && r.right <= window.innerWidth, buttonsInside: bs.every(b => b.left >= 0 && b.right <= window.innerWidth), w: Math.round(r.width), h: Math.round(r.height), vh: window.innerHeight, focus: document.activeElement?.textContent.trim() }; })()`);
        await clickText("dialog[open] button", "Cancel");
        await dialogClosed();
        rec(`J10 ${width} px: no horizontal overflow on the status panel with its lifecycle actions; the confirmation dialog fits the viewport with its buttons reachable and focus on Cancel`, page.doc <= 0 && page.body <= 0 && d.overflowX <= 0 && d.insideX && d.buttonsInside && d.focus === "Cancel", { page, dialog: d });
      }
      await viewport(1440, 900);
    });

    // Escape on a confirmation cancels it.
    {
      const since = Date.now();
      await clickText(OPENER, "Pause participation");
      await dialogOpen();
      await scanHonesty("lifecycle confirmation (Pause)");
      await key("Escape");
      const closed = await dialogClosed(3000);
      await sleep(250);
      const s = await lcRead();
      rec("J7b Escape on the Pause confirmation cancels it: the dialog closes, no request is sent, the status is unchanged", closed && apiReq(PARTICIPATION, since, "POST").length === 0 && s.status === "Active", { closed, status: s.status });
    }

    const steps = [
      { action: "pause", label: "Pause participation", title: "Pause your Coach participation?", confirm: "Pause participation", message: "Coach participation paused.", status: "Paused", buttons: ["Resume participation", "Deactivate Coach profile"], edit: null, revision: true },
      { action: "resume", label: "Resume participation", title: "Resume your Coach participation?", confirm: "Resume participation", message: "Coach participation resumed.", status: "Active", buttons: ["Pause participation", "Deactivate Coach profile"], edit: true, revision: true },
      { action: "deactivate", label: "Deactivate Coach profile", title: "Deactivate your Coach profile?", confirm: "Deactivate profile", message: "Coach profile deactivated.", status: "Deactivated", buttons: ["Reactivate Coach profile"], edit: false, revision: false },
      { action: "reactivate", label: "Reactivate Coach profile", title: "Reactivate your Coach profile?", confirm: "Reactivate profile", message: "Coach profile reactivated.", status: "Active", buttons: ["Pause participation", "Deactivate Coach profile"], edit: true, revision: true },
    ];
    let n = 0;
    for (const s of steps) {
      n += 1;
      const before = await lcRead();
      // Cancel first: nothing is sent and nothing changes.
      let since = Date.now();
      await clickText(OPENER, s.label);
      const opened = await dialogOpen();
      const d = await dialogInfo();
      await clickText("dialog[open] button", "Cancel");
      const closed = await dialogClosed();
      await sleep(250);
      const afterCancel = await lcRead();
      rec(`J7c${n} ${s.action}: the confirmation '${s.title}' opens (labelled, described, focus on Cancel); Cancel closes it, sends no request and leaves the status and offered actions unchanged`, opened && d.title === s.title && d.described && d.focus === "Cancel" && d.buttons.includes("Cancel") && d.buttons.includes(s.confirm) && closed && apiReq(PARTICIPATION, since, "POST").length === 0 && afterCancel.status === before.status && J(afterCancel.buttons) === J(before.buttons), { dialog: d, closed, before: before.status, after: afterCancel.status, buttons: afterCancel.buttons, focus: await focusInfo() });
      // Confirm.
      since = Date.now();
      await clickText(OPENER, s.label);
      await dialogOpen();
      await clickText("dialog[open] button", s.confirm);
      const r = await waitFinal(partPath(s.action), since, "POST");
      const changed = await waitFor(lcStatusIs(s.status), 8000);
      const gone = await dialogClosed(5000);
      const announced = await waitFor(lcAnnounced(s.message), 5000);
      let body = null;
      try {
        body = JSON.parse(r?.post || "{}");
      } catch {
        // reported below
      }
      const bodyOk = body && (s.revision ? J(Object.keys(body)) === '["status_revision"]' && typeof body.status_revision === "number" : Object.keys(body).length === 0);
      await sleep(300);
      // Edit profile depends on the profile reload that follows the state change (GET /coach/profile): wait for it.
      if (s.edit !== null) {
        await waitFor(`[...document.querySelectorAll('main button')].some(b => b.textContent.trim() === 'Edit profile') === ${s.edit}`, 8000);
      }
      const after = await lcRead();
      const editOk = s.edit === null ? true : after.edit === s.edit;
      if (s.edit === null) info("J7 paused: whether Edit profile is shown to a Paused Coach after Pause (capabilities.edit_profile)", { edit: after.edit });
      rec(`J7d${n} ${s.action}: Confirm → POST ${partPath(s.action)} → 200 (${s.revision ? "status_revision only" : "empty body"}, sent once); the dialog closes; Status ${s.status}; '${s.message}' announced (role=status); offered actions: ${s.buttons.join(", ")}${s.edit === false ? "; Edit profile gone" : ""}`, r?.status === 200 && apiReq(PARTICIPATION, since, "POST").length === 1 && bodyOk && changed && gone && announced && J(after.buttons) === J(s.buttons) && editOk, { status: r?.status, body: r?.post, changed, gone, announced, buttons: after.buttons, edit: after.edit, notes: await noteTexts(), focus: await focusInfo() });
      if (s.action === "deactivate") {
        await go("/coach/dashboard");
        const dash = await waitFor(lcReady, 20_000);
        const deactState = await lcRead();
        rec("J7e Deactivated: /coach/dashboard → /coach/profile (read-only); the profile and its status remain visible", dash && deactState.status === "Deactivated" && !deactState.edit, { dash, status: deactState.status, edit: deactState.edit });
      }
    }
    await reload();
    await waitFor(profReady, 20_000);
    const facts1 = await profFacts();
    const end = await lcRead();
    rec("J7f after Reactivate and a reload the status is Active and the same profile data is shown (reactivation reuses the profile, no onboarding)", end.status === "Active" && J(facts1) === J(facts0) && Object.keys(facts0).length > 0, { status: end.status, same: J(facts1) === J(facts0), keys: Object.keys(facts0).length });
    await storageCheck("lifecycle");
    await closePage(A);
  });

  await sub("J7 stale Pause (bt.stale)", async () => {
    const A = focusPage(await newPage("stale-a"));
    await signIn(STALE);
    await openLifecycle();
    const B = focusPage(await newPage("stale-b", A.contextId));
    await openLifecycle();
    const bBefore = await lcRead();
    focusPage(A);
    let since = Date.now();
    await clickText(OPENER, "Pause participation");
    await dialogOpen();
    await clickText("dialog[open] button", "Pause participation");
    const ra = await waitFinal(partPath("pause"), since, "POST");
    const aPaused = await waitFor(lcStatusIs("Paused"), 8000);
    focusPage(B);
    const stillOffered = (await lcRead()).buttons.includes("Pause participation") && (await lcRead()).status === "Active";
    since = Date.now();
    await clickText(OPENER, "Pause participation");
    await dialogOpen();
    await clickText("dialog[open] button", "Pause participation");
    const rb = await waitFinal(partPath("pause"), since, "POST");
    const changed = await waitFor(lcStatusIs("Paused"), 8000);
    const announced = await waitFor(lcAnnounced(STATUS_CHANGED), 5000);
    await dialogClosed(5000);
    await sleep(500);
    const bAfter = await lcRead();
    rec("J7g stale Pause from a second tab: tab A pauses (200); tab B, still showing Pause, confirms → 409 (sent once), 'Your Coach status changed. Review it and try again.' is announced, and tab B then shows Paused with Resume and Deactivate offered", bBefore.status === "Active" && ra?.status === 200 && aPaused && stillOffered && rb?.status === 409 && apiReq(partPath("pause"), since, "POST").length === 1 && announced && changed && J(bAfter.buttons) === J(["Resume participation", "Deactivate Coach profile"]) && !(await ev(`!!document.querySelector('dialog[open]')`)), { before: bBefore.status, a: ra?.status, aPaused, stillOffered, b: rb?.status, announced, changed, buttons: bAfter.buttons, notes: await noteTexts() });
    await storageCheck("stale-b");
    await closePage(B);
    focusPage(A);
    await storageCheck("stale-a");
    await closePage(A);
  });

  await sub("J7 Deactivated without eligibility (bt.deactnl)", async () => {
    const A = focusPage(await newPage("deactnl"));
    const since = Date.now();
    await signIn(DEACTNL);
    await openLifecycle();
    await waitFor(profReady, 20_000);
    await sleep(400);
    const v = await lcRead();
    await scanHonesty("profile (deactivated, no eligibility)", { metrics: true });
    rec("J7h Deactivated and not eligible: Status Deactivated; Reactivate not offered (no lifecycle action at all); 'Reactivation isn't available for your account right now.' and 'No participation changes are available right now.' shown; read-only; no request possible", v.status === "Deactivated" && v.buttons.length === 0 && v.panel.includes(NO_REACTIVATION) && v.panel.includes(NO_CHANGES) && !v.edit && apiReq(PARTICIPATION, since, "POST").length === 0, { status: v.status, buttons: v.buttons, edit: v.edit, panel: v.panel.slice(0, 300) });
    await storageCheck("deactnl");
    await closePage(A);
  });
}

/** J2(d) and J4(d) (T088): a real Coach-state change from a second tab removes edit permission during unsaved editing. */
async function jRevocation() {
  const A = focusPage(await newPage("revoke"));
  await signIn(REVOKE);
  await openProfile();
  const H0 = (await profFacts())["Professional headline"];
  const U = `Unsaved real revocation ${RUN}`;
  await openEditor();
  await setText("co-headline", U);

  // Tab B (same browser profile) deactivates the Coach profile through the lifecycle UI.
  const B = focusPage(await newPage("revoke-b", A.contextId));
  await openLifecycle();
  await waitFor(profReady, 20_000);
  const sb = Date.now();
  await clickText(OPENER, "Deactivate Coach profile");
  await dialogOpen();
  await clickText("dialog[open] button", "Deactivate profile");
  const rd = await waitFinal(partPath("deactivate"), sb, "POST");
  const deact = await waitFor(lcStatusIs("Deactivated"), 8000);
  await closePage(B);
  focusPage(A);

  const stillOpen = await ev(editorUp);
  const since = Date.now();
  await editorButton("Save changes");
  const w = await watchUntil(noDialog, 12_000, anyConfirm);
  const r = await waitFinal(PROFILE_PATH, since, "PATCH");
  const noticeShown = await waitFor(`[...document.querySelectorAll('[role=status]')].some(s => s.textContent.trim() === ${J(REVOKED)})`, 5000);
  await sleep(600);
  const notice = await noteTexts();
  const refreshed = await waitFor(`${lcStatusIs("Deactivated")} && ![...document.querySelectorAll('main button')].some(b => b.textContent.trim() === 'Edit profile')`, 8000);
  const v = await lcRead();
  const text = await ev(`document.body.innerText`);
  rec("J4d real revocation (a 403 from the backend): the Coach profile is deactivated in another tab (200); the next Save here → 403 → the editor closes with no unsaved-changes confirmation and 'Your changes couldn't be saved.' is shown", rd?.status === 200 && deact && stillOpen && r?.status === 403 && w.ok && !w.dialogSeen && noticeShown && notice.includes(REVOKED), { deactivate: rd?.status, stillOpen, patch: r?.status, closed: w.ok, confirmSeen: w.dialogSeen, notice });
  rec("J4d real revocation: afterwards the unsaved input is not shown anywhere, no restriction details or server message are shown, the page is the read-only Deactivated mode (Status Deactivated, no Edit profile button, no editor open), and the saved headline is unchanged", refreshed && !text.includes(U) && !text.includes(SIM_403) && !/restrict|suspend|violation/i.test(text) && v.status === "Deactivated" && !v.edit && !(await ev(editorUp)) && (await profFacts())["Professional headline"] === H0, { refreshed, status: v.status, edit: v.edit, headline: (await profFacts())["Professional headline"], h0: H0 });
  // J2(d): the same Coach-state change with the navigation guard: the dirty registration is cleared, so leaving is silent.
  const left = await (async () => {
    await clickText('nav[aria-label="Switch workspace"] a', "Learner");
    return watchUntil(homeReady, 10_000, anyConfirm);
  })();
  rec("J2d(4 real) Coach state change (deactivated in another tab) with unsaved input: no unsaved-changes dialog at any point, the unsaved input is not retained, and application navigation then leaves without a dialog (dirty state cleared)", left.ok && !left.dialogSeen && !(await bodyHas(U)), left);
  await openLifecycle();
  await waitFor(profReady, 20_000);
  rec("J4d real revocation: after navigating back and reloading, the backend's saved headline is unchanged, the unsaved text is shown nowhere, and Edit profile stays absent", !(await bodyHas(U)) && !(await hasEdit()) && (await profFacts())["Professional headline"] === H0, { headline: (await profFacts())["Professional headline"] });
  await storageCheck("revoke");
  await closePage(A);
}

/** J5 photo (profile path, ui-routes §6.2), J9 scans of the profile page and editor, J10 responsive and keyboard; bt.active. */
async function jActive() {
  const A = focusPage(await newPage("active"));
  await signIn(ACTIVE);
  await openProfile();
  await waitFor(`!!document.querySelector('section[aria-labelledby=profile-heading] img')`, 15_000);

  await sub("J9 Active pages", async () => {
    await scanHonesty("profile (active)", { metrics: true });
    await openEditor();
    await scanHonesty("editor (active)");
    await discardEditor();
    await openDashboard();
    await scanHonesty("dashboard (active)", { metrics: true, dashboard: true });
    await openProfile();
  });

  const sigs = {};
  await sub("J5 profile path", async () => {
    await waitFor(`!!document.querySelector('section[aria-labelledby=profile-heading] img')`, 15_000);
    sigs.fixture = await photoSig();
    const view = await ev(`({ img: !!document.querySelector('section[aria-labelledby=profile-heading] img'), initials: document.querySelector('section[aria-labelledby=profile-heading] span[aria-hidden=true]')?.textContent.trim() ?? null })`);
    rec("J5p-a saved photo: the profile page shows the attached photo (owner-only GET → local blob URL), not the initials", !!sigs.fixture && view.img && !view.initials, { sig: sigs.fixture, ...view });

    await openEditor();
    const saved = await photoField();
    // client rejection: wrong type, then over 2 MB; neither is uploaded
    const s1 = Date.now();
    await chooseFile(IMG.text);
    await waitFor(`!!document.getElementById('co-photo-error')`, 5000);
    const wrong = await photoField();
    await chooseFile(IMG.big);
    await waitFor(`document.getElementById('co-photo-error')?.textContent.includes(${J(T.photoSize)})`, 5000);
    const big = await photoField();
    rec("J5p-b editor: the saved photo is shown with Change photo; a wrong type and an over-2 MB file are refused with the documented messages and are not uploaded", saved?.img?.startsWith("blob:") && saved.button === "Change photo" && wrong.error?.includes(T.photoType) && big.error?.includes(T.photoSize) && apiReq(PHOTOS, s1, "POST").length === 0, { saved, wrong: wrong.error, big: big.error });

    // preview of a staged upload
    const s2 = Date.now();
    await chooseFile(IMG.a);
    const up = await waitFinal(PHOTOS, s2, "POST", 30_000);
    await waitFor(`document.getElementById('co-photo-label')?.parentElement.querySelector('img')?.getAttribute('src') !== ${J(saved.img)}`, 10_000);
    const prev = await photoField();
    rec("J5p-c a valid file is staged (2xx) and previewed locally (a new blob, not the saved photo); announced; the error is cleared", up?.status >= 200 && up.status < 300 && prev.img?.startsWith("blob:") && prev.img !== saved.img && prev.status === T.photoUploaded && !prev.error, { status: up?.status, ...prev });

    // Cancel discards the staged upload
    const s3 = Date.now();
    await editorButton("Cancel");
    const asked = await waitFor(discardConfirm, 4000);
    await editorButton("Discard changes");
    const closed = await waitFor(noDialog, 5000);
    const discard = await waitFinal(PHOTO_DISCARD, s3, "POST", 10_000);
    const sigAfter = await photoSig();
    rec("J5p-d a staged photo counts as unsaved; Cancel → Discard changes calls POST …/discard and the saved photo is unchanged", asked && closed && !!discard && apiReq(PROFILE_PATH, s3, "PATCH").length === 0 && sigAfter === sigs.fixture, { asked, discard: discard?.status, same: sigAfter === sigs.fixture });

    // Save attaches the staged photo
    await openEditor();
    await chooseFile(IMG.a);
    await waitFinal(PHOTOS, Date.now() - 1, "POST", 30_000).catch(() => null);
    await waitFor(`(document.getElementById('co-photo-label')?.parentElement.querySelector('img')?.getAttribute('src') ?? '').startsWith('blob:') && document.getElementById('co-photo-button')?.textContent.trim() === 'Change photo' && !document.querySelector('#co-photo:disabled')`, 15_000);
    await sleep(500);
    const s4 = Date.now();
    await editorButton("Save changes");
    const r4 = await waitFinal(PROFILE_PATH, s4, "PATCH");
    const closed4 = await waitFor(noDialog, 8000);
    const announced = await waitFor(`[...document.querySelectorAll('[role=status]')].some(s => s.textContent.trim() === ${J(SAVED)})`, 5000);
    await reload();
    await waitFor(profReady, 20_000);
    await waitFor(`!!document.querySelector('section[aria-labelledby=profile-heading] img')`, 15_000);
    sigs.a = await photoSig();
    rec("J5p-e Save changes sends photo_id → 200 → 'Profile saved.'; after a reload the new photo is shown from the backend (it differs from the previous photo)", r4?.status === 200 && /"photo_id":"/.test(r4.post) && closed4 && announced && !!sigs.a && sigs.a !== sigs.fixture, { status: r4?.status, closed4, announced, before: sigs.fixture, after: sigs.a });

    // Replace: a second selection replaces the first; Save keeps the latest
    await openEditor();
    await chooseFile(IMG.a);
    await waitFor(`(document.getElementById('co-photo-label')?.parentElement.querySelector('img')?.getAttribute('src') ?? '').startsWith('blob:') && document.getElementById('co-photo-button')?.textContent.trim() === 'Change photo'`, 15_000);
    await sleep(600);
    const p1 = await photoField();
    await chooseFile(IMG.b);
    await waitFor(`document.getElementById('co-photo-label')?.parentElement.querySelector('img')?.getAttribute('src') !== ${J(p1.img)} && !document.querySelector('#co-photo:disabled')`, 15_000);
    await sleep(600);
    const p2 = await photoField();
    const s5 = Date.now();
    await editorButton("Save changes");
    const r5 = await waitFinal(PROFILE_PATH, s5, "PATCH");
    await waitFor(noDialog, 8000);
    await reload();
    await waitFor(profReady, 20_000);
    await waitFor(`!!document.querySelector('section[aria-labelledby=profile-heading] img')`, 15_000);
    sigs.b = await photoSig();
    rec("J5p-f replace: choosing a second file replaces the staged preview (earlier staged photo superseded); Save attaches the latest, which differs from the first", p2.img?.startsWith("blob:") && p2.img !== p1.img && r5?.status === 200 && !!sigs.b && sigs.b !== sigs.a, { status: r5?.status, changed: p2.img !== p1.img, a: sigs.a, b: sigs.b });
  });

  await sub("J5 two contexts", async () => {
    await openProfile();
    await openEditor();
    const KEEP = `Keep this entry ${RUN}`;
    await setText("co-headline", KEEP);
    await chooseFile(IMG.a);
    await waitFor(`(document.getElementById('co-photo-label')?.parentElement.querySelector('img')?.getAttribute('src') ?? '').startsWith('blob:') && document.getElementById('co-photo-button')?.textContent.trim() === 'Change photo' && !document.querySelector('#co-photo:disabled')`, 15_000);
    await sleep(500);
    const B = focusPage(await newPage("active-2"));
    await signIn(ACTIVE);
    await openProfile();
    await openEditor();
    const sb = Date.now();
    await chooseFile(IMG.b);
    await waitFinal(PHOTOS, sb, "POST", 30_000);
    await waitFor(`document.getElementById('co-photo-button')?.textContent.trim() === 'Change photo' && !document.querySelector('#co-photo:disabled') && (document.getElementById('co-photo-label')?.parentElement.querySelector('img')?.getAttribute('src') ?? '').startsWith('blob:')`, 15_000);
    await sleep(500);
    focusPage(A);
    const sa = Date.now();
    await editorButton("Save changes");
    const ra = await waitFinal(PROFILE_PATH, sa, "PATCH");
    await waitFor(`document.getElementById('co-photo-error')?.textContent.includes(${J(T.photoUnusable)})`, 10_000);
    const older = { status: ra?.status, field: await photoField(), headline: await valueOf("co-headline"), editorOpen: await ev(editorUp) };
    rec("J5p-g two contexts: the older context's Save with a superseded staged photo → 409 with 'This photo can't be used. Upload it again.'; the selection clears (the saved photo is shown again) and the other input is kept; the editor stays open", older.status === 409 && older.field?.error?.includes(T.photoUnusable) && older.field.button === "Change photo" && older.headline === KEEP && older.editorOpen, older);
    await discardEditor();
    focusPage(B);
    const sb2 = Date.now();
    await editorButton("Save changes");
    const rb = await waitFinal(PROFILE_PATH, sb2, "PATCH");
    const okB = await waitFor(noDialog, 8000);
    const announcedB = await waitFor(`[...document.querySelectorAll('[role=status]')].some(s => s.textContent.trim() === ${J(SAVED)})`, 5000);
    rec("J5p-h the newer context saves its photo (200, 'Profile saved.')", rb?.status === 200 && okB && announcedB, { status: rb?.status, okB, announcedB });
    await storageCheck("active-2");
    await closePage(B);
    focusPage(A);
  });

  await sub("J5 remove", async () => {
    await openProfile();
    await waitFor(`!!document.querySelector('section[aria-labelledby=profile-heading] img')`, 15_000);
    await openEditor();
    await waitFor(`!!document.getElementById('co-photo-label')?.parentElement.querySelector('img')`, 10_000);
    await editorButton("Remove photo");
    await sleep(250);
    const removed = await photoField();
    const s = Date.now();
    await editorButton("Save changes");
    const r = await waitFinal(PROFILE_PATH, s, "PATCH");
    await waitFor(noDialog, 8000);
    await reload();
    await waitFor(profReady, 20_000);
    await sleep(500);
    const view = await ev(`({ img: !!document.querySelector('section[aria-labelledby=profile-heading] img'), initials: document.querySelector('section[aria-labelledby=profile-heading] span[aria-hidden=true]')?.textContent.trim() ?? null })`);
    await openDashboard();
    const dash = await dashFacts();
    rec("J5p-i Remove photo → announced, initials (IM) in the editor; Save sends photo_id null → 200; after a reload the profile page and the Dashboard show the initials fallback, no photo", removed?.initials === "IM" && /removed/i.test(removed.status) && r?.status === 200 && /"photo_id":null/.test(r.post) && !view.img && view.initials === "IM" && !dash.img && dash.initials === "IM", { removed, status: r?.status, view, dash: { img: dash.img, initials: dash.initials } });
  });

  // ---------------------------------------------------------------- J10 responsive and keyboard
  await sub("J10 responsive", async () => {
    for (const width of [320, 375, 768, 1024, 1440]) {
      await viewport(width, width < 768 ? 700 : 900);
      const over = async () => ev(`({ doc: document.documentElement.scrollWidth - window.innerWidth, body: document.body.scrollWidth - window.innerWidth, dialog: (() => { const d = document.querySelector('dialog[open]'); return d ? d.scrollWidth - d.clientWidth : 0; })() })`);
      await openDashboard();
      await sleep(300);
      const dash = await over();
      await openProfile();
      await sleep(300);
      const prof = await over();
      await openEditor();
      await sleep(300);
      const ed = await over();
      const box = await ev(`(() => { const d = document.querySelector('dialog[open]').getBoundingClientRect(); return { w: Math.round(d.width), h: Math.round(d.height) }; })()`);
      await discardEditor();
      const worst = Math.max(dash.doc, dash.body, prof.doc, prof.body, ed.doc, ed.body, ed.dialog);
      rec(`J10 ${width} px: no horizontal overflow on the Dashboard, the profile page and the open editor`, worst <= 0, { dash, prof, editor: ed, dialog: box });
    }
    await viewport(1440, 900);
  });

  await sub("J10 keyboard", async () => {
    await openProfile();
    const KB = `Keyboard headline ${RUN}`;
    const toEdit = await pressUntil("Tab", onEditButton, 90);
    await key("Enter");
    const opened = await waitFor(`${editorUp} && document.activeElement?.id === 'profile-editor-title'`, 5000);
    const toHeadline = await pressUntil("Tab", `document.activeElement?.id === 'co-headline'`, 40);
    await selectAllKey();
    await type(KB);
    const toSave = await pressUntil("Tab", `document.activeElement?.textContent.trim() === 'Save changes'`, 80);
    const s = Date.now();
    await key("Enter");
    const r = await waitFinal(PROFILE_PATH, s, "PATCH");
    const closed = await waitFor(noDialog, 8000);
    const announced = await waitFor(`[...document.querySelectorAll('[role=status]')].some(s => s.textContent.trim() === ${J(SAVED)})`, 5000);
    const back = await waitFor(onEditButton, 3000);
    const view = (await profFacts())["Professional headline"];
    rec("J10 keyboard-only: Tab to Edit profile, Enter opens the editor (focus on its title), Tab to the headline, type, Tab to Save changes, Enter → 200, 'Profile saved.', focus returns to Edit profile", toEdit >= 0 && opened && toHeadline >= 0 && toSave >= 0 && r?.status === 200 && closed && announced && back && view === KB, { toEdit, opened, toHeadline, toSave, status: r?.status, closed, announced, back, view, focus: await focusInfo(), editButton: await hasEdit() });

    // Keyboard only: if focus was not returned to Edit profile (recorded above), Tab to it again.
    await pressUntil("Tab", onEditButton, 90);
    await key("Enter");
    await waitFor(`${editorUp} && document.activeElement?.id === 'profile-editor-title'`, 5000);
    await pressUntil("Tab", `document.activeElement?.id === 'co-headline'`, 40);
    await selectAllKey();
    await type(`Keyboard discard ${RUN}`);
    const toCancel = await pressUntil("Tab", `document.activeElement?.textContent.trim() === 'Cancel'`, 80);
    await key("Enter");
    const asked = await waitFor(discardConfirm, 4000);
    const initial = await ev(`document.activeElement?.textContent.trim()`);
    await key("Tab");
    const second = await ev(`document.activeElement?.textContent.trim()`);
    await key("Enter");
    const closed2 = await waitFor(noDialog, 5000);
    const back2 = await waitFor(onEditButton, 3000);
    const view2 = (await profFacts())["Professional headline"];
    rec("J10 keyboard-only: edit, Tab to Cancel, Enter asks to discard (focus Keep editing), Tab to Discard changes, Enter closes both; focus returns to Edit profile; the saved value is unchanged", toCancel >= 0 && asked && initial === "Keep editing" && second === "Discard changes" && closed2 && back2 && view2 === KB, { toCancel, asked, initial, second, closed2, back2, view2 });
  });
  await storageCheck("active");
  await closePage(A);
}

function privacyChecks() {
  const apiPaths = [...new Set(requests.filter((r) => r.url.startsWith(API)).map(apiPath))];
  const allowed = (p) =>
    ["/sanctum/csrf-cookie", "/api/v1/auth/me", "/api/v1/auth/login", "/api/v1/auth/logout", "/api/v1/profile", "/api/v1/coach", PROFILE_PATH, DASH_PATH, DRAFT_PATH, `${DRAFT_PATH}/discard`, `${DRAFT_PATH}/activate`, PHOTOS].includes(p) || PHOTO_ID.test(p) || PHOTO_DISCARD.test(p) || PARTICIPATION.test(p);
  const unexpected = apiPaths.filter((p) => !allowed(p));
  // Superseded in Increment 3: the profile and dashboard endpoints are now documented paths the pages call.
  rec("Browser called only documented backend paths (Increment 3 adds the profile and dashboard endpoints; the Increment 2 'never the dashboard' check is superseded)", unexpected.length === 0, unexpected.join(", ") || apiPaths.map((p) => p.replace(/photos\/[^/]+/, "photos/{id}")).filter((p, i, a) => a.indexOf(p) === i).join(", "));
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
    ["J6 active and paused", j6ActivePaused],
    ["J6 suspended, ineligible, account not active", j6Restricted],
    ["J7 lifecycle", j7Lifecycle],
    ["J2d J4d real revocation", jRevocation],
    ["J4 profile modal", j4Editor],
    ["J5 profile path, J9, J10", jActive],
  ];
  const only = option("only", "VERIFY_ONLY"); // debugging aid: comma-separated journey names to run (a full run leaves it unset)
  for (const [name, fn] of journeys) {
    if (only && !only.split(",").includes(name)) continue;
    try {
      await fn();
    } catch (e) {
      rec(`HARNESS ERROR in ${name}`, false, e?.stack || String(e));
      for (const c of [...conns]) if (c !== browser) await closePage(c).catch(() => {});
    }
  }
  honestyReport();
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
