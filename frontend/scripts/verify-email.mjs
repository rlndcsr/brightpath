// BrightPath — Feature 003: email verification browser harness (task T037; quickstart section D; R16, R18, TC-3).
//
// Drives headless Microsoft Edge over the DevTools Protocol with Node's built-in WebSocket and fetch (Node 22 or later;
// no dependencies) against the isolated browser-test instances (research R16/R17), with the test mail service: the mail
// catcher (scripts/mail-catcher.mjs; Feature 004 research R14), or optionally the approved Mailpit, which has the same API:
//
//   backend/scripts/browser-test-backend.ps1 -Reset
//   backend/scripts/browser-test-backend.ps1 -Build
//   backend/scripts/browser-test-backend.ps1 -Start
//   node frontend/scripts/verify-email.mjs --browser "<msedge.exe>"
//   backend/scripts/browser-test-backend.ps1 -Stop
//
// Options (no environment alternatives except as a refusal guard):
//   --browser <path>        VERIFY_BROWSER   browser executable (required)
//   --mailpit-path <path>   VERIFY_MAILPIT_PATH  mailpit.exe, only if the launcher was started with it (V2 / M1 restart it)
//   --base <url>      only http://127.0.0.1:3001   (a different value or VERIFY_BASE_URL is refused, exit 2)
//   --api <url>       only http://127.0.0.1:8001   (VERIFY_API_URL likewise)
//   --mailpit <url>   only http://127.0.0.1:8026   (VERIFY_MAILPIT_URL likewise)
//   --screenshots <dir>  optional; never of a mailbox and never while the address carries a fragment
//   --standard-activation on|off  VERIFY_STANDARD_ACTIVATION  must match the launcher (-Start -StandardActivation = on;
//                        default off); selects V13 + V14 unverified (on) or V14 setting off (off)
//   --only <steps>       VERIFY_ONLY  comma-separated step names, e.g. "Coach V13 V14"
//
// Journeys: V1 (registration email and notice), V2 and V8 second half (delivery failure, launcher -StopMail and
// -StartMail), V3, V4 (with the SC-003 timing), V5 (generic invalid, identical responses), V6 (cooldown, hourly limit),
// V8 first half, V11, V16, V17, V18 (the token is nowhere it must not be), the verification states at 320, 768 and 1280
// px, and at a GENUINE 200 % browser zoom (second Edge instance with a default zoom preference; no device-metrics
// override there), keyboard and focus checks.
//
// Safety (R18): fictional accounts on browser-test.example only; the mail service and the backend are loopback only; message
// bodies are read in memory, the link never leaves memory and is printed as "[link redacted]"; every output passes
// redact() (links, 43-character base64url strings, the run's recipient addresses, the password); only messages the
// harness itself read are deleted; temporary browser profiles are removed on exit; the Playwright MCP is not involved.
// Exit code: 0 = every assertion passed, 1 = at least one failed, 2 = could not start (or refused).

import { spawn } from "node:child_process";
import { randomBytes } from "node:crypto";
import fs from "node:fs";
import net from "node:net";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";

// ---------------------------------------------------------------- configuration (fail closed)

const argv = process.argv.slice(2);
function option(name, envName, fallback = "") {
  const i = argv.indexOf(`--${name}`);
  if (i >= 0 && argv[i + 1]) return argv[i + 1];
  return (envName && process.env[envName]) || fallback;
}
const ISOLATED_BASE = "http://127.0.0.1:3001";
const ISOLATED_API = "http://127.0.0.1:8001";
const ISOLATED_MAILPIT = "http://127.0.0.1:8026";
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
const MAILPIT = isolatedEndpoint("mailpit", "VERIFY_MAILPIT_URL", ISOLATED_MAILPIT);
const SMTP_PORT = 1026; // the test mail service's SMTP listener (launcher-controlled)
const BROWSER = option("browser", "VERIFY_BROWSER");
const MAILPIT_PATH = option("mailpit-path", "VERIFY_MAILPIT_PATH");
const SHOT_DIR = option("screenshots", "");
const LAUNCHER = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..", "..", "backend", "scripts", "browser-test-backend.ps1");

if (!BROWSER || !fs.existsSync(BROWSER)) {
  console.error("Set the browser executable with --browser <path to msedge.exe> or VERIFY_BROWSER.");
  process.exit(2);
}
if (MAILPIT_PATH && !fs.existsSync(MAILPIT_PATH)) {
  console.error("--mailpit-path does not point to an existing file.");
  process.exit(2);
}
try {
  await fetch(`${BASE}/login`);
  await fetch(`${API}/up`);
  const r = await fetch(`${MAILPIT}/api/v1/messages?limit=1`);
  if (!r.ok) throw new Error("mailpit");
} catch {
  console.error(`Start the browser-test frontend (${BASE}), backend (${API}) and mail service (${MAILPIT}) first (browser-test-backend.ps1 -Start).`);
  process.exit(2);
}

// ---------------------------------------------------------------- run data and redaction

const RUN = `${Date.now().toString(36)}${randomBytes(2).toString("hex")}`;
const PASSWORD = `Fixture-${RUN}-Pass!7`;
const NAMES = ["Alba", "Berto", "Cleo", "Dante", "Elsa", "Fidel", "Gina", "Hugo", "Iris", "Jomar", "Kara", "Lito", "Mina", "Nando", "Olga", "Pio", "Rica", "Sol", "Tito", "Una"];
const accounts = [];
function newAccount(key) {
  // The email derives from the key, so a reused key would register a duplicate address and fail the later journey.
  if (accounts.some((x) => x.key === key)) throw new Error(`newAccount: duplicate account key '${key}'`);
  const a = { key, email: `ev-${RUN}-${key}@browser-test.example`, first: NAMES[accounts.length % NAMES.length], last: "Tester", token: "", seen: new Set() };
  accounts.push(a);
  secrets.add(a.email);
  return a;
}
const secrets = new Set([PASSWORD]);
const tokens = new Set();
const LINK_RE = /https?:\/\/127\.0\.0\.1:\d+\/verify-email#token=\S*/g;
const TOKEN_RE = /[A-Za-z0-9_-]{43}/g;
const ADDRESS_RE = /[A-Za-z0-9._+-]+@browser-test\.example/g;
function redact(text) {
  let out = String(text).replace(LINK_RE, "[link redacted]");
  for (const t of tokens) out = out.split(t).join("[link redacted]");
  out = out.replace(TOKEN_RE, "[token redacted]").replace(ADDRESS_RE, "[address redacted]");
  for (const s of secrets) if (s && s.length >= 6) out = out.split(s).join("[redacted]");
  return out;
}
const results = [];
const notRun = [];
const fmt = (detail) => redact(typeof detail === "string" ? detail : JSON.stringify(detail)).slice(0, 500);
function rec(id, pass, detail = "") {
  results.push({ id: redact(id), pass: !!pass, detail: fmt(detail) });
}
function skip(text) {
  notRun.push(redact(text));
}
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const J = JSON.stringify;

const slots = { login: [], register: [] };
/** Pace against the throttles (login 30/min, register 5/min per IP). */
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

// ---------------------------------------------------------------- test mail service (in memory only)

const readIds = new Set();
const mp = {
  async search(address) {
    const r = await fetch(`${MAILPIT}/api/v1/search?query=${encodeURIComponent(`to:"${address}"`)}&limit=200`);
    if (!r.ok) throw new Error(`mailpit search ${r.status}`);
    return (await r.json()).messages ?? [];
  },
  async get(id) {
    const r = await fetch(`${MAILPIT}/api/v1/message/${encodeURIComponent(id)}`);
    if (!r.ok) throw new Error(`mailpit message ${r.status}`);
    readIds.add(id);
    return r.json();
  },
  /** The media types of the message and its parts, in order, from the raw message. */
  async types(id) {
    const r = await fetch(`${MAILPIT}/api/v1/message/${encodeURIComponent(id)}/raw`);
    if (!r.ok) throw new Error(`mailpit raw ${r.status}`);
    return [...(await r.text()).matchAll(/^Content-Type:\s*([\w.+-]+\/[\w.+-]+)/gim)].map((m) => m[1].toLowerCase());
  },
  async del(ids) {
    if (ids.length === 0) return;
    await fetch(`${MAILPIT}/api/v1/messages`, { method: "DELETE", headers: { "Content-Type": "application/json" }, body: J({ IDs: ids }) });
  },
};
const LINK_IN_TEXT = /http:\/\/127\.0\.0\.1:3001\/verify-email#token=([A-Za-z0-9_-]{43})/g;
/** Waits for a message to the account that was not seen yet; returns the newest, with its link token. */
async function nextMail(acct, timeout = 20_000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    let fresh = [];
    try {
      fresh = (await mp.search(acct.email)).filter((m) => !acct.seen.has(m.ID));
    } catch {
      // retry
    }
    if (fresh.length) {
      await sleep(1200); // a duplicate delivery would show up now
      const all = (await mp.search(acct.email)).filter((m) => !acct.seen.has(m.ID)).sort((a, b) => new Date(a.Created) - new Date(b.Created));
      for (const m of all) acct.seen.add(m.ID);
      const message = await mp.get(all[all.length - 1].ID);
      const text = message.Text ?? "";
      const found = [...text.matchAll(LINK_IN_TEXT)].map((m) => m[1]);
      const token = found[0] ?? "";
      if (token) tokens.add(token);
      const types = await mp.types(all[all.length - 1].ID);
      return { count: all.length, message, types, token, textLinks: found.length, sameLinks: found.every((t) => t === token) };
    }
    await sleep(400);
  }
  return null;
}
function checkMail(label, acct, mail) {
  const m = mail.message;
  const html = m.HTML ?? "";
  const text = m.Text ?? "";
  rec(`${label}: exactly one message captured for the account`, mail.count === 1, `count=${mail.count}`);
  rec(`${label}: envelope From "BrightPath" <no-reply@brightpath.test>, To the account, subject "Verify your email address | BrightPath"`, m.From?.Address === "no-reply@brightpath.test" && m.From?.Name === "BrightPath" && m.To?.length === 1 && m.To[0].Address === acct.email && m.Subject === "Verify your email address | BrightPath", { from: m.From?.Address, name: m.From?.Name, to: m.To?.length, subject: m.Subject });
  rec(`${label}: both a text and an HTML part are present`, text.length > 0 && html.length > 0, `text=${text.length > 0} html=${html.length > 0}`);
  rec(`${label}: the raw message is multipart/alternative with exactly a text and an HTML part, no attachment and no other recipient`, J(mail.types) === J(["multipart/alternative", "text/plain", "text/html"]) && [m.Attachments, m.Cc, m.Bcc].every((list) => Array.isArray(list) && list.length === 0), { types: mail.types, attachments: m.Attachments?.length, cc: m.Cc?.length, bcc: m.Bcc?.length });
  const copy = [`Hi ${acct.first},`, "Welcome to BrightPath!", "Please verify your email address to confirm your account", "If the button doesn't work, copy and paste this link into your browser:", "This verification link expires in 60 minutes.", "If you didn't create a BrightPath account or request this email, you can safely ignore this message."];
  rec(`${label}: approved copy in the text part`, copy.every((c) => text.includes(c)), copy.filter((c) => !text.includes(c)).length + " missing");
  rec(`${label}: approved copy in the HTML part (button "Verify email address", expiry, ignore notice)`, html.includes("Verify email address") && html.includes("expires in 60 minutes") && html.includes("you can safely ignore this message") && html.includes(`Hi ${acct.first},`), "");
  const htmlLinks = [...html.matchAll(/http:\/\/127\.0\.0\.1:3001\/verify-email#token=([A-Za-z0-9_-]{43})/g)].map((x) => x[1]);
  rec(`${label}: the link targets ${BASE}/verify-email#token=<43 characters> (text and HTML carry the same token)`, mail.textLinks === 2 && mail.sameLinks && htmlLinks.length >= 2 && htmlLinks.every((t) => t === mail.token), `textLinks=${mail.textLinks} htmlLinks=${htmlLinks.length}`);
}
/** Reads, then deletes, every remaining message to the run's accounts (only messages this harness read). */
async function cleanMailbox() {
  for (const a of accounts) {
    try {
      for (const m of await mp.search(a.email)) await mp.get(m.ID);
    } catch {
      // mail service unreachable: nothing to delete
    }
  }
  try {
    await mp.del([...readIds]);
  } catch {
    // ignore
  }
}

// ---------------------------------------------------------------- launcher (mail service stop / start) and TCP

const tcpOpen = (port) =>
  new Promise((resolve) => {
    const s = net.connect({ host: "127.0.0.1", port });
    const done = (v) => {
      s.destroy();
      resolve(v);
    };
    s.setTimeout(1500, () => done(false));
    s.once("connect", () => done(true));
    s.once("error", () => done(false));
  });
function launcher(args) {
  return new Promise((resolve) => {
    const child = spawn("powershell", ["-NoProfile", "-ExecutionPolicy", "Bypass", "-File", LAUNCHER, ...args], { stdio: "ignore", windowsHide: true });
    const timer = setTimeout(() => child.kill(), 120_000);
    child.once("exit", (code) => {
      clearTimeout(timer);
      resolve(code);
    });
    child.once("error", () => {
      clearTimeout(timer);
      resolve(-1);
    });
  });
}
const startMail = () => launcher(["-StartMail", ...(MAILPIT_PATH ? ["-MailpitPath", MAILPIT_PATH] : [])]);
let mailStoppedByUs = false;

// ---------------------------------------------------------------- browsers (Edge over CDP)

const profiles = [];
const instances = [];
const conns = new Set();
let cur = null;
const send = (method, params) => cur.send(method, params);

class Conn {
  constructor(url, name) {
    this.url = url;
    this.name = name;
    this.pending = new Map();
    this.listeners = new Set();
    this.msgId = 0;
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

async function launch(label, { zoom = false } = {}) {
  const profile = fs.mkdtempSync(path.join(os.tmpdir(), `brightpath-verify-email-${label}-`));
  profiles.push(profile);
  if (zoom) {
    // Genuine browser zoom: a default zoom level of 200 % (1.2 ** level = 2) in the fresh profile.
    fs.mkdirSync(path.join(profile, "Default"), { recursive: true });
    fs.writeFileSync(path.join(profile, "Default", "Preferences"), J({ partition: { default_zoom_level: { x: Math.log(2) / Math.log(1.2) } } }));
  }
  const proc = spawn(BROWSER, ["--headless=new", "--remote-debugging-port=0", `--user-data-dir=${profile}`, "--window-size=1280,900", "--no-first-run", "--no-default-browser-check", "--disable-extensions", "--disable-sync", "--disable-background-networking", "about:blank"], { stdio: "ignore" });
  let port = 0;
  for (let i = 0; i < 80 && !port; i++) {
    try {
      port = Number(fs.readFileSync(path.join(profile, "DevToolsActivePort"), "utf8").split("\n")[0]);
    } catch {
      // not written yet
    }
    if (!port) await sleep(250);
  }
  if (!port) throw new Error(`The ${label} browser did not start a DevTools endpoint.`);
  const version = await (await fetch(`http://127.0.0.1:${port}/json/version`)).json();
  const browser = await new Conn(version.webSocketDebuggerUrl, `browser-${label}`).open();
  const inst = { label, proc, profile, port, browser, version: version.Browser };
  instances.push(inst);
  return inst;
}

// Network, console and error capture (every page of every instance).
const requests = [];
const consoleApi = [];
const pageErrors = [];
function capture(conn) {
  const byId = new Map();
  conn.listeners.add((m) => {
    const p = m.params;
    if (m.method === "Network.requestWillBeSent") {
      const r = { page: conn.name, conn, id: p.requestId, url: p.request.url, frag: p.request.urlFragment || "", method: p.request.method, type: p.type || "", post: p.request.postData || "", headers: p.request.headers || {}, t: Date.now(), status: 0, failed: "", finished: false };
      requests.push(r);
      byId.set(p.requestId, r);
    } else if (m.method === "Network.responseReceived") {
      const r = byId.get(p.requestId);
      if (r) r.status = p.response.status;
    } else if (m.method === "Network.loadingFinished") {
      const r = byId.get(p.requestId);
      if (r) r.finished = true;
    } else if (m.method === "Network.loadingFailed") {
      const r = byId.get(p.requestId);
      if (r) r.failed = p.errorText;
    } else if (m.method === "Runtime.consoleAPICalled") {
      consoleApi.push(p.args.map((a) => a.value ?? a.description ?? "").join(" "));
    } else if (m.method === "Runtime.exceptionThrown") {
      pageErrors.push(p.exceptionDetails.exception?.description || p.exceptionDetails.text);
    }
  });
}

/**
 * A new page. Without `contextId` it opens a new browser context (own cookies). `override: false` leaves the
 * device metrics alone (the 100 % control and the genuine-zoom instance never call setDeviceMetricsOverride).
 */
async function newPage(inst, name, { contextId, width = 1280, override = true, defaultContext = false } = {}) {
  let browserContextId = contextId;
  if (!browserContextId && !defaultContext) browserContextId = (await inst.browser.send("Target.createBrowserContext", {})).browserContextId;
  const { targetId } = await inst.browser.send("Target.createTarget", browserContextId ? { url: "about:blank", browserContextId } : { url: "about:blank" });
  const conn = await new Conn(`ws://127.0.0.1:${inst.port}/devtools/page/${targetId}`, name).open();
  conn.inst = inst;
  conn.targetId = targetId;
  conn.contextId = browserContextId;
  conn.ownsContext = !contextId && !defaultContext;
  capture(conn);
  for (const d of ["Page", "Runtime", "Network"]) await conn.send(`${d}.enable`);
  if (override) await conn.send("Emulation.setDeviceMetricsOverride", { width, height: 900, deviceScaleFactor: 1, mobile: false });
  cur = conn;
  return conn;
}
async function closePage(conn) {
  conn.close();
  await conn.inst.browser.send("Target.closeTarget", { targetId: conn.targetId }).catch(() => {});
  if (conn.ownsContext) await conn.inst.browser.send("Target.disposeBrowserContext", { browserContextId: conn.contextId }).catch(() => {});
}
const focusPage = (conn) => {
  cur = conn;
  return conn;
};

let cleaned = false;
async function cleanup() {
  if (cleaned) return;
  cleaned = true;
  // Edge can relaunch itself, so that inst.proc is no longer the browser: ask the browser itself to close first.
  for (const inst of instances) await Promise.race([inst.browser.send("Browser.close").catch(() => {}), sleep(5000)]);
  for (const c of [...conns]) c.close();
  for (const inst of instances) {
    if (inst.proc.exitCode === null) {
      const exited = new Promise((resolve) => inst.proc.once("exit", resolve));
      inst.proc.kill();
      await Promise.race([exited, sleep(5000)]);
    }
  }
  for (const dir of profiles) {
    for (let i = 0; i < 20 && fs.existsSync(dir); i++) {
      if (i) await sleep(500); // the closing browser can still hold files
      try {
        fs.rmSync(dir, { recursive: true, force: true });
      } catch {
        // tried again, then reported below
      }
    }
    if (fs.existsSync(dir)) console.error("Could not remove a temporary browser profile directory.");
  }
}
process.on("SIGINT", () => {
  void cleanup().then(() => process.exit(130));
});

// ---------------------------------------------------------------- page helpers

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
  const conn = cur;
  const done = new Promise((resolve) => {
    const l = (m) => {
      if (m.method === "Page.loadEventFired") {
        conn.listeners.delete(l);
        resolve();
      }
    };
    conn.listeners.add(l);
  });
  await action();
  await Promise.race([done, sleep(20_000)]);
  await sleep(150);
}
const go = (p) => loaded(() => send("Page.navigate", { url: BASE + p }));
const reload = () => loaded(() => send("Page.reload"));
async function key(k, { shift = false } = {}) {
  const map = { Tab: [9, "Tab", ""], Enter: [13, "Enter", "\r"], Escape: [27, "Escape", ""] };
  const [vk, code, text] = map[k];
  const base = { key: k, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk, modifiers: shift ? 8 : 0 };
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
const clickStarts = async (selector, text) => mouse(await centre(visible(selector, `e.textContent.trim().startsWith(${J(text)})`), `${selector} "${text}"`));
const inputByLabel = (label) => `(() => { const l = [...document.querySelectorAll('label')].find(l => l.textContent.trim().startsWith(${J(label)})); return l ? document.getElementById(l.htmlFor) : null; })()`;
async function fill(label, text) {
  await ev(`${inputByLabel(label)}.focus()`);
  await ev(`${inputByLabel(label)}.select()`);
  await type(text);
}
const bodyText = () => ev(`document.body?.innerText ?? ''`);
const mainText = () => ev(`document.querySelector('main')?.innerText ?? ''`);
const statusTexts = () => ev(`[...document.querySelectorAll('[role=status],[role=alert]')].map(s => s.textContent.trim().replace(/\\s+/g, ' ')).filter(Boolean)`);
const noticeText = () => ev(`document.querySelector('section[aria-label="Email verification"]')?.innerText.replace(/\\s+/g, ' ').trim() ?? ''`);
const HOME_READY = `location.pathname === '/home' && /^Welcome, /.test(document.querySelector('main h1')?.textContent ?? '')`;
const headingIs = (text) => `document.querySelector('#verify-heading')?.textContent.trim() === ${J(text)}`;
const H = {
  confirm: "Verify your email address",
  signIn: "Sign in to verify your email address.",
  verified: "Email verified",
  already: "Already verified",
  invalid: "Unable to verify your email",
  expired: "This link has expired",
  error: "We couldn't verify your email",
};
const hasVerifyButton = `!![...document.querySelectorAll('main button')].find(b => b.textContent.trim() === 'Verify my email')`;
const confirmReady = `${headingIs(H.confirm)} && ${hasVerifyButton}`;
const missingReady = `${headingIs(H.confirm)} && !${hasVerifyButton}`;
const apiReq = (suffix, since = 0, method) => requests.filter((r) => r.t >= since && r.url.startsWith(API) && r.method !== "OPTIONS" && new URL(r.url).pathname.endsWith(suffix) && (!method || r.method === method));
const CONFIRM = "/email-verification/confirm";
const SEND = "/api/v1/auth/email-verification";
const sendReqs = (since) => requests.filter((r) => r.t >= since && r.method === "POST" && r.url.startsWith(API) && new URL(r.url).pathname === SEND);
async function bodyOf(r) {
  const end = Date.now() + 10_000;
  while (!r.finished && !r.failed && Date.now() < end) await sleep(50);
  try {
    const { body, base64Encoded } = await r.conn.send("Network.getResponseBody", { requestId: r.id });
    return base64Encoded ? Buffer.from(body, "base64").toString("utf8") : body;
  } catch {
    return "";
  }
}
const parse = (text) => {
  try {
    return JSON.parse(text);
  } catch {
    return null;
  }
};
const me = () => ev(`fetch(${J(API + "/api/v1/auth/me")}, { credentials: 'include', headers: { Accept: 'application/json' } }).then(async r => ({ status: r.status, verified: r.ok ? (await r.json()).data.email_verified_at !== null : null }))`);
async function shot(name) {
  if (!SHOT_DIR) return;
  const href = await ev("location.href");
  if (href.includes("token=") || (await ev("location.hash")) !== "") return;
  fs.mkdirSync(SHOT_DIR, { recursive: true });
  const { data } = await send("Page.captureScreenshot", { format: "png" });
  fs.writeFileSync(path.join(SHOT_DIR, `${name.replace(/[^A-Za-z0-9._-]+/g, "_")}.png`), Buffer.from(data, "base64"));
}

// Account flows through the real UI.
async function registerUi(acct) {
  await slot("register", 4);
  await go("/signup");
  await waitFor(`!!document.querySelector('form button[type=submit]') && !document.querySelector('form button[type=submit]').disabled`);
  await fill("First name", acct.first);
  await fill("Last name", acct.last);
  await fill("Email address", acct.email);
  await fill("Password", PASSWORD);
  await fill("Confirm password", PASSWORD);
  await click("form input[type=checkbox]");
  const since = Date.now();
  await click("form button[type=submit]");
  const ok = await waitFor(HOME_READY, 30_000);
  const r = apiReq("/auth/register", since, "POST")[0];
  return { ok, status: r?.status ?? 0, request: r };
}
async function signInUi(acct, path_ = "/login") {
  if (path_) {
    await go(path_);
  }
  await waitFor(`!!document.querySelector('form button[type=submit]') && !document.querySelector('form button[type=submit]').disabled`);
  await fill("Email address", acct.email);
  await fill("Password", acct.password ?? PASSWORD);
  await slot("login", 25);
  await click("form button[type=submit]");
}
const AVATAR = 'header button[aria-label="Account menu"]';
async function signOutUi() {
  await click(AVATAR);
  await waitFor(`document.querySelector(${J(AVATAR)})?.getAttribute('aria-expanded') === 'true'`);
  await clickText("header button", "Sign Out");
  return waitFor(`location.pathname !== '/home'`, 15_000);
}
/** Sign-out through the page's own cookies (used where the menu is not the subject). */
const signOutApi = () =>
  ev(`(async () => { const t = decodeURIComponent((document.cookie.match(/(?:^|;\\s*)XSRF-TOKEN=([^;]*)/) || [])[1] || ''); const r = await fetch(${J(API + "/api/v1/auth/logout")}, { method: 'POST', credentials: 'include', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': t } }); return r.status; })()`);
/** Opens the link as a fresh navigation (a same-document hash change would not re-read the fragment). */
async function openLink(token) {
  await loaded(() => send("Page.navigate", { url: "about:blank" }));
  await loaded(() => send("Page.navigate", { url: `${BASE}/verify-email#token=${token}` }));
  return waitFor(`location.hash === '' && !!document.querySelector('#verify-heading, [aria-busy=true]')`, 20_000);
}
const pressVerify = () => clickText("main button", "Verify my email");
async function tabTo(test, max = 40) {
  for (let i = 0; i < max; i++) {
    await key("Tab");
    if (await ev(`(${test})(document.activeElement)`)) return true;
  }
  return false;
}
const randomToken = () => randomBytes(32).toString("base64url");
const waitCooldownOver = (timeout = 90_000) => waitFor(`(() => { const b = document.querySelector('section[aria-label="Email verification"] button'); return !!b && !b.textContent.trim().startsWith('Try again in') && b.getAttribute('aria-disabled') !== 'true'; })()`, timeout);
const noticeButton = `document.querySelector('section[aria-label="Email verification"] button')`;

// ---------------------------------------------------------------- V18 collectors

const leaks = [];
async function scanPage(label) {
  try {
    const origin = await ev("location.origin");
    if (origin === BASE) {
      const r = await ev(`(async () => { const toks = ${J([...tokens])}; const hit = (s) => toks.some(t => s.includes(t)); let idb = []; try { idb = (await indexedDB.databases()).map(d => d.name || ''); } catch {} return { ls: hit(JSON.stringify({ ...localStorage })), ss: hit(JSON.stringify({ ...sessionStorage })), idb: hit(idb.join('|')), cookie: hit(document.cookie), href: hit(location.href) || location.href.includes('token=') || location.hash !== '' }; })()`);
      for (const k of ["ls", "ss", "idb", "cookie", "href"]) if (r[k]) leaks.push(`${label}: token or fragment in ${k}`);
    }
    const history = await send("Page.getNavigationHistory");
    if (history.entries.some((e) => [...tokens].some((t) => e.url.includes(t)) || e.url.includes("token="))) leaks.push(`${label}: token in navigation history`);
    const { cookies } = await send("Network.getAllCookies");
    const dump = J(cookies);
    if ([...tokens].some((t) => dump.includes(t))) leaks.push(`${label}: token in a cookie`);
    for (const c of cookies) if (c.value.length >= 6) secrets.add(c.value);
  } catch (e) {
    leaks.push(`${label}: scan could not run (${String(e.message).slice(0, 80)})`);
  }
}
async function finishPage(conn, label) {
  focusPage(conn);
  await scanPage(label);
  await closePage(conn);
}

// ---------------------------------------------------------------- layout checks

const TARGETS = ["Verify my email", "Cancel", "Switch account", "Send verification email", "Send another email", "Try again", "Request a new verification email", "Go to Home", "Sign In"];
async function layout(id, minControls = 1) {
  const r = await ev(`(() => { const de = document.documentElement; const vw = window.innerWidth; const h = document.querySelector('#verify-heading, main h1'); const hr = h && h.getBoundingClientRect(); const names = ${J(TARGETS)}; const c = [...document.querySelectorAll('main button, main a')].filter(e => e.offsetParent && names.some(n => e.textContent.trim().startsWith(n))); return { sw: de.scrollWidth, bw: document.body.scrollWidth, vw, h: !!h && hr.width > 0 && hr.height > 0 && hr.left >= -1 && hr.right <= vw + 1, ctrls: c.map(e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height >= 43.5 && r.left >= -1 && r.right <= vw + 1; }) }; })()`);
  rec(id, r.sw <= r.vw && r.bw <= r.vw && r.h && r.ctrls.length >= minControls && r.ctrls.every(Boolean), { scrollWidth: r.sw, innerWidth: r.vw, heading: r.h, controls: r.ctrls.length, allVisible44: r.ctrls.every(Boolean) });
}

/**
 * One pass over the verification states and the registration notice at the current viewport or zoom:
 * notice and prompt, missing link, confirm, invalid with actions, sign-in required, verified.
 */
async function statesPass(label, inst, opts) {
  const acct = newAccount(`s${accounts.length}`);
  const page = await newPage(inst, `states-${label}`, opts);
  const reg = await registerUi(acct);
  rec(`${label}: registration through the UI succeeded (201) and reached Home`, reg.ok && reg.status === 201, `status=${reg.status}`);
  if (!reg.ok) return finishPage(page, label);
  const mail = await nextMail(acct);
  rec(`${label}: the registration email was captured`, !!mail && !!mail.token, "");
  const text = await waitFor(`!!document.querySelector('section[aria-label="Email verification"] button')`, 10_000);
  rec(`${label}: registration notice and send prompt present`, text && (await noticeText()).includes("We've sent a verification link"), "");
  await layout(`${label}: registration notice and prompt fit (no horizontal scroll, controls visible, 44px)`);
  await shot(`${label}-notice`);

  await go("/verify-email");
  rec(`${label}: missing link state shows the instruction`, await waitFor(missingReady, 15_000) && (await mainText()).includes("To verify, open the link in your most recent email again."), "");
  await layout(`${label}: missing link state fits`);

  // Invalid state with its actions (an unknown, well-formed token).
  await openLink(randomToken());
  rec(`${label}: confirm state reached with a token (no request yet)`, (await waitFor(confirmReady, 15_000)) && apiReq(CONFIRM, 0).filter((r) => r.page === page.name && r.t > Date.now() - 20_000).length === 0, "");
  await pressVerify();
  rec(`${label}: unknown token -> "Unable to verify your email" with actions`, await waitFor(headingIs(H.invalid), 15_000), "");
  await layout(`${label}: invalid state with actions fits`, 2);
  await shot(`${label}-invalid`);

  // Sign-in required (signed out, real token held).
  await go("/home");
  await signOutApi();
  await openLink(mail.token);
  rec(`${label}: signed out with a token -> inline sign-in on the page`, (await waitFor(headingIs(H.signIn), 15_000)) && (await ev("location.pathname")) === "/verify-email", "");
  await layout(`${label}: sign-in required state fits`);
  await signInUi(acct, "");
  rec(`${label}: after inline sign-in the confirm state shows (still on /verify-email)`, (await waitFor(confirmReady, 20_000)) && (await ev("location.pathname")) === "/verify-email", "");
  await layout(`${label}: confirm state fits`, 2);
  await shot(`${label}-confirm`);
  await pressVerify();
  rec(`${label}: verification succeeds`, await waitFor(headingIs(H.verified), 20_000), "");
  await layout(`${label}: verified state fits`, 1);
  await shot(`${label}-verified`);
  await finishPage(page, label);
}

// ---------------------------------------------------------------- journeys

let main = null; // the viewport-controlled Edge instance
let zoomInst = null; // the genuine 200 % zoom instance

async function v1() {
  const B = newAccount("b");
  const A = newAccount("a");
  // B first (its link serves V5); its notice is spent in this context.
  const pb = await newPage(main, "v1-b");
  const regB = await registerUi(B);
  const mailB = await nextMail(B);
  rec("V1: second account registered (201)", regB.ok && regB.status === 201 && !!mailB?.token, `status=${regB.status}`);
  B.token = mailB?.token ?? "";
  await finishPage(pb, "v1-b");

  const pa = await newPage(main, "v1-a");
  const reg = await registerUi(A);
  rec("V1: registration -> 201 and signed in on /home", reg.ok && reg.status === 201, `status=${reg.status}`);
  const meta = parse(await bodyOf(reg.request))?.meta?.verification_email;
  rec("V1: 201 carries meta.verification_email delivery=sent, expires_in_minutes=60, retry_after", meta?.delivery === "sent" && meta?.expires_in_minutes === 60 && typeof meta?.retry_after === "number", { delivery: meta?.delivery });
  const mail = await nextMail(A);
  rec("V1: the verification email arrived over SMTP in the test mail service", !!mail && !!mail.token, "");
  if (mail) {
    A.token = mail.token;
    checkMail("V1", A, mail);
  }
  const notice = await noticeText();
  rec("V1: /home notice 'We've sent a verification link to <own email>. It expires in 60 minutes.'", notice.includes(`We've sent a verification link to ${A.email}. It expires in 60 minutes.`), "");
  rec("V1: notice never claims receipt or suggests registration failed", !/received|delivered|failed|wasn't created/i.test(notice), "");
  rec("V1: the prompt shows a cooldown countdown, button not usable", await ev(`/^Try again in \\d+s$/.test(${noticeButton}?.textContent.trim() ?? '')`), "");
  await reload();
  await waitFor(HOME_READY, 20_000);
  const after = await noticeText();
  rec("V1: after a reload the registration notice is gone (generic unverified notice only)", !after.includes("We've sent a verification link") && after.includes("isn't verified yet"), "");
  const signedOut = await signOutUi();
  rec("V1: Sign Out through the account menu", signedOut, "");
  await signInUi(B);
  await waitFor(HOME_READY, 25_000);
  const other = await noticeText();
  rec("V1: signed in as another account -> no registration notice", !other.includes("We've sent a verification link") && !other.includes(A.email), "");
  skip("V1 Coach notices unaffected ('Draft saved.' after Save and exit): needs a completed onboarding step flow; covered by verify-coach.mjs (V15) and the Coach notice code is unchanged.");
  await finishPage(pa, "v1-a");
}

async function v3() {
  const E = newAccount("e");
  const page = await newPage(main, "v3");
  const reg = await registerUi(E);
  const mail = await nextMail(E);
  E.token = mail?.token ?? "";
  rec("V3: account registered with a captured link", reg.ok && !!E.token, "");
  await go("/dashboard");
  await waitFor(`!![...document.querySelectorAll('dt')].find(d => d.textContent.trim() === 'Email verification')`, 15_000);
  const row = () => ev(`[...document.querySelectorAll('dt')].find(d => d.textContent.trim() === 'Email verification')?.nextElementSibling?.innerText.replace(/\\s+/g, ' ').trim() ?? ''`);
  const before = await row();
  rec("V3: dashboard shows 'Not verified' with the send prompt, without the old preview note", before.startsWith("Not verified") && before.includes("Send verification email") && !(await mainText()).includes("isn't available yet in this preview"), before);

  const since = Date.now();
  const opened = await openLink(E.token);
  rec("V3: opening the link -> confirm state; the address bar is /verify-email without a fragment", opened && (await waitFor(confirmReady, 15_000)) && (await ev("location.href")) === `${BASE}/verify-email`, "");
  rec("V3: the signed-in email is shown on the confirm state", (await mainText()).includes(E.email), "");
  rec("V3: no confirm request and the account is still unverified on open (no mutation on open)", apiReq(CONFIRM, since).length === 0 && (await me()).verified === false, "");
  const reached = await tabTo(`(e) => e?.textContent?.trim() === 'Verify my email'`);
  rec("V3 keyboard: Tab reaches 'Verify my email'", reached, "");
  await key("Enter");
  rec("V3 keyboard: Enter confirms -> Verified state", await waitFor(headingIs(H.verified), 20_000), "");
  rec("V3 focus: focus moved to the outcome heading", await ev(`document.activeElement?.id === 'verify-heading'`), "");
  rec("V3 status: the outcome text is inside a status region", (await statusTexts()).includes("Your email address is verified."), "");
  const confirms = apiReq(CONFIRM, since, "POST");
  rec("V3: exactly one confirm request, 200", confirms.length === 1 && confirms[0].status === 200, `count=${confirms.length}`);
  rec("V3: backend says the account is verified", (await me()).verified === true, "");
  await go("/dashboard");
  await waitFor(`!![...document.querySelectorAll('dt')].find(d => d.textContent.trim() === 'Email verification')`, 15_000);
  const verified = await row();
  rec("V3: dashboard now shows 'Verified' and no prompt", verified === "Verified", verified);
  await go("/home");
  await waitFor(HOME_READY, 20_000);
  rec("V3: /home shows no unverified notice for a verified account", (await noticeText()) === "", "");
  await finishPage(page, "v3");
}

/**
 * V3 Coach Review step (FR-036): the fixture bt.ready (CoachStateFixtureSeeder; unverified, draft complete, so the
 * wizard resumes at "Review and preview"). Checks "Not verified" with the prompt, sends from the Review prompt,
 * confirms the link, then "Verified" without the prompt. It verifies bt.ready, so reset the isolated database
 * (launcher -Reset) before running verify-coach.mjs against the same fixtures.
 */
const FIXTURE_PASSWORD = "Browser fixture pass 2026"; // CoachStateFixtureSeeder::PASSWORD; fictional, isolated database only
async function v3Review() {
  const R = { key: "ready", email: "bt.ready@browser-test.example", first: "Dino", last: "Garcia", token: "", seen: new Set(), password: FIXTURE_PASSWORD };
  accounts.push(R);
  secrets.add(FIXTURE_PASSWORD);
  const page = await newPage(main, "v3-review");
  await signInUi(R);
  await waitFor(HOME_READY, 20_000);
  const toReview = async () => {
    await go("/home");
    await waitFor(HOME_READY, 20_000);
    await waitFor(`!![...document.querySelectorAll('section[aria-labelledby=coach-heading] a')].find(e => e.offsetParent && e.textContent.trim() === 'Continue Coach setup')`, 20_000);
    await clickText("section[aria-labelledby=coach-heading] a", "Continue Coach setup");
    return waitFor(`document.querySelector('#step-heading')?.textContent.trim() === 'Review and preview' && !document.querySelector('main [aria-busy=true]')`, 20_000);
  };
  const emailRow = () => ev(`[...document.querySelectorAll('section[aria-labelledby=co-email-heading] dt')].find(d => d.textContent.trim() === 'Email address')?.nextElementSibling?.textContent.trim() ?? ''`);
  const promptButton = `[...document.querySelectorAll('section[aria-labelledby=co-email-heading] button')].find(b => b.textContent.trim() === 'Send verification email')`;
  const reached = await toReview();
  rec("V3 Coach Review: the fixture's draft opens at 'Review and preview'", reached, "");
  if (!reached) return finishPage(page, "v3-review");
  rec("V3 Coach Review: 'Email address: Not verified' with the send prompt", (await emailRow()) === "Not verified" && (await ev(`!!${promptButton}`)), await emailRow());
  const since = Date.now();
  await mouse(await centre(promptButton, "Review send button"));
  const sent = await waitFor(`(document.querySelector('section[aria-labelledby=co-email-heading]')?.innerText ?? '').includes("We've sent a verification link")`, 20_000);
  const rs = sendReqs(since);
  rec("V3 Coach Review: the Review prompt sends (one 200) and announces it", sent && rs.length === 1 && rs[0].status === 200, { status: rs[0]?.status, count: rs.length });
  const mail = await nextMail(R);
  rec("V3 Coach Review: one email captured for the fixture", !!mail?.token && mail.count === 1, `count=${mail?.count}`);
  if (!mail?.token) return finishPage(page, "v3-review");
  await openLink(mail.token);
  await waitFor(confirmReady, 15_000);
  await pressVerify();
  rec("V3 Coach Review: the link verifies", await waitFor(headingIs(H.verified), 20_000), "");
  rec("V3 Coach Review: the verified state offers 'Continue Coach onboarding' (a draft exists)", await waitFor(`!![...document.querySelectorAll('main a, main button')].find(e => e.textContent.trim() === 'Continue Coach onboarding')`, 10_000), "");
  await toReview();
  rec("V3 Coach Review: 'Email address: Verified' and no prompt; the draft is unchanged (still at Review)", (await emailRow()) === "Verified" && !(await ev(`!!${promptButton}`)), await emailRow());
  await finishPage(page, "v3-review");
}

async function v4() {
  const F = newAccount("f");
  const page = await newPage(main, "v4");
  const reg = await registerUi(F);
  const mail = await nextMail(F);
  F.token = mail?.token ?? "";
  rec("V4: account registered with a captured link", reg.ok && !!F.token, "");
  await signOutUi();
  const historyBefore = (await send("Page.getNavigationHistory")).entries.length;
  const t0 = Date.now();
  const since = Date.now();
  await openLink(F.token);
  rec("V4: signed out -> inline sign-in on the same page, no navigation to /login", (await waitFor(headingIs(H.signIn), 15_000)) && (await ev("location.pathname")) === "/verify-email", "");
  await signInUi(F, "");
  rec("V4: after sign-in the confirm button shows, still on /verify-email", (await waitFor(confirmReady, 20_000)) && (await ev("location.pathname")) === "/verify-email", "");
  await pressVerify();
  const done = await waitFor(headingIs(H.verified), 20_000);
  const seconds = (Date.now() - t0) / 1000;
  rec("V4: verification succeeds", done, "");
  rec(`SC-003 (controlled automated timing, not real-user usability): link opened to Verified in ${seconds.toFixed(1)} s against the 120 s target`, done && seconds <= 120, `${seconds.toFixed(1)} s`);
  // Document navigations only: the header's "Sign In" link lets Next.js prefetch /login (an RSC fetch, not a navigation).
  const journey = requests.filter((r) => r.t >= since && r.page === page.name);
  const documents = journey.filter((r) => r.type === "Document").map((r) => new URL(r.url).pathname);
  const history = (await send("Page.getNavigationHistory")).entries.slice(historyBefore).map((e) => new URL(e.url).pathname);
  rec("V4: no /login navigation (documents and history) and no query string carrying a token during the journey", !documents.includes("/login") && !history.includes("/login") && !journey.some((r) => new URL(r.url).search.includes("token")), { documents, history, prefetchesOfLogin: journey.filter((r) => r.type !== "Document" && new URL(r.url).pathname === "/login").length });
  await finishPage(page, "v4");
}

async function v5() {
  const G = newAccount("g");
  const Hh = newAccount("h");
  const pg = await newPage(main, "v5-g");
  const regG = await registerUi(G);
  G.token = (await nextMail(G))?.token ?? "";
  await finishPage(pg, "v5-g");
  const page = await newPage(main, "v5-h");
  const regH = await registerUi(Hh);
  await nextMail(Hh);
  rec("V5: two accounts registered", regG.ok && regH.ok && !!G.token, "");

  const since = Date.now();
  await openLink(G.token);
  await waitFor(confirmReady, 15_000);
  await pressVerify();
  const invalidShown = await waitFor(headingIs(H.invalid), 15_000);
  rec("V5: another account's link while signed in -> 'Unable to verify your email'", invalidShown, "");
  const alerts = (await ev(`[...document.querySelectorAll('[role=alert]')].map(a => a.textContent.trim().replace(/\\s+/g, ' ')).join(' | ')`));
  rec("V5: the two approved sentences are announced in an alert", alerts.includes("This verification link may be invalid, expired, or associated with a different account.") && alerts.includes("Make sure you're signed in to the account that requested the verification email, or request a new link."), "");
  const text = await bodyText();
  rec("V5: nothing about the other account is shown (no email, name or cause)", !text.includes(G.email) && !text.includes(G.first) && !/wrong account|belongs to|another user/i.test(text), "");
  rec("V5: actions 'Switch account' and 'Request a new verification email' are offered", text.includes("Switch account") && text.includes("Request a new verification email"), "");
  const first = apiReq(CONFIRM, since, "POST")[0];
  // Read the body before navigating again: Chromium discards response bodies of a page that navigated away.
  const bodyA = first ? await bodyOf(first) : "";

  const since2 = Date.now();
  await openLink(randomToken());
  await waitFor(confirmReady, 15_000);
  await pressVerify();
  await waitFor(headingIs(H.invalid), 15_000);
  const second = apiReq(CONFIRM, since2, "POST")[0];
  const bodyU = second ? await bodyOf(second) : "";
  const ja = parse(bodyA);
  const ju = parse(bodyU);
  rec("V5: the confirm response for the other account's token is identical to an unknown well-formed token (status, code, body)", !!first && !!second && first.status === 422 && second.status === 422 && ja?.code === "invalid" && ju?.code === "invalid" && bodyA === bodyU && J(Object.keys(ja ?? {}).sort()) === J(Object.keys(ju ?? {}).sort()), { status: [first?.status, second?.status], code: ja?.code, sameBody: bodyA === bodyU });
  rec("V5: neither attempt verified the signed-in account", (await me()).verified === false, "");

  // Switch account: sign in as the link's owner and confirm.
  await openLink(G.token);
  await waitFor(confirmReady, 15_000);
  await clickText("main button", "Switch account");
  rec("V5: 'Switch account' signs out and shows the inline sign-in with the token kept", await waitFor(headingIs(H.signIn), 15_000), "");
  await signInUi(G, "");
  rec("V5: signed in as the link's owner -> confirm state (token kept)", await waitFor(confirmReady, 20_000), "");
  await pressVerify();
  rec("V5: the owner's link verifies after switching account", await waitFor(headingIs(H.verified), 20_000) && (await me()).verified === true, "");
  await finishPage(page, "v5-h");
}

async function v11v16() {
  const K = newAccount("k");
  const page = await newPage(main, "v11");
  const reg = await registerUi(K);
  K.token = (await nextMail(K))?.token ?? "";
  rec("V11: account registered with a captured link", reg.ok && !!K.token, "");
  const since = Date.now();
  let res = null;
  let html = "";
  try {
    res = await fetch(`${BASE}/verify-email#token=${K.token}`);
    html = await res.text();
  } catch {
    // reported below
  }
  rec("V11: fetching the link without JavaScript returns the static page (200 HTML), the fragment is not sent and not in the body", !!res && res.status === 200 && /html/.test(res.headers.get("content-type") ?? "") && !html.includes(K.token), `status=${res?.status}`);
  rec("V11: no confirm request was made and the account stays unverified", apiReq(CONFIRM, since).length === 0 && (await me()).verified === false, "");

  // V16: open in the browser (strips the fragment), then reload.
  await openLink(K.token);
  rec("V16: link opened -> confirm state, fragment stripped", await waitFor(confirmReady, 15_000), "");
  await reload();
  rec("V16: after a reload the page asks to open the link in the most recent email again", (await waitFor(missingReady, 15_000)) && (await mainText()).includes("To verify, open the link in your most recent email again."), "");
  rec("V16: nothing was verified and no confirm request was sent", apiReq(CONFIRM, since).length === 0 && (await me()).verified === false, "");
  await finishPage(page, "v11");
}

async function v17() {
  const L = newAccount("l");
  const page = await newPage(main, "v17");
  const reg = await registerUi(L);
  L.token = (await nextMail(L))?.token ?? "";
  rec("V17: account registered with a captured link", reg.ok && !!L.token, "");
  await openLink(L.token);
  await waitFor(confirmReady, 15_000);
  // Second tab, same browser context: sign the session out.
  const other = await newPage(main, "v17-tab2", { contextId: page.contextId });
  await go("/home");
  await waitFor(HOME_READY, 20_000);
  const status = await signOutApi();
  rec("V17: the session was signed out in another tab (logout 200)", status === 200, `status=${status}`);
  await closePage(other);
  focusPage(page);
  const since = Date.now();
  await pressVerify();
  const confirms = () => apiReq(CONFIRM, since, "POST");
  rec("V17: pressing Verify after sign-out -> 401 -> inline sign-in with the token kept", (await waitFor(headingIs(H.signIn), 20_000)) && confirms().some((r) => r.status === 401), `statuses=${confirms().map((r) => r.status)}`);
  await signInUi(L, "");
  rec("V17: after signing in again the confirm state shows (token kept)", await waitFor(confirmReady, 20_000), "");
  await pressVerify();
  rec("V17: confirming now succeeds", (await waitFor(headingIs(H.verified), 20_000)) && (await me()).verified === true, "");
  await finishPage(page, "v17");
}

async function v6v8a() {
  const I = newAccount("i");
  const page = await newPage(main, "v6");
  const reg = await registerUi(I);
  const mail1 = await nextMail(I);
  I.token = mail1?.token ?? "";
  rec("V6: account registered (the registration email counts as send 1)", reg.ok && !!I.token, "");
  const btnText = () => ev(`${noticeButton}?.textContent.trim() ?? ''`);

  // Within the cooldown: a press is refused with a countdown; a second press sends nothing.
  await waitFor(`!!${noticeButton}`, 10_000);
  await waitFor(`/^Try again in \\d+s$/.test(${noticeButton}?.textContent.trim() ?? '')`, 5000);
  const since = Date.now();
  await clickStarts("section[aria-label='Email verification'] button", "Try again in");
  await sleep(400);
  await clickStarts("section[aria-label='Email verification'] button", "Try again in");
  await sleep(400);
  rec("V6: pressing during the post-registration cooldown sends nothing and keeps the countdown (button not usable)", sendReqs(since).length === 0 && /^Try again in \d+s$/.test(await btnText()), `requests=${sendReqs(since).length}`);

  // Wait the cooldown out, send 2 (V6 and V8 first half).
  await waitCooldownOver();
  const s2 = Date.now();
  await clickText("section[aria-label='Email verification'] button", await btnText());
  await waitFor(`/^Try again in \\d+s$/.test(${noticeButton}?.textContent.trim() ?? '')`, 15_000);
  const r2 = sendReqs(s2);
  rec("V6: the first resend after the cooldown is accepted (200) and a new cooldown starts", r2.length === 1 && r2[0].status === 200, `status=${r2[0]?.status}`);
  const mail2 = await nextMail(I);
  rec("V8: the resend produced a second email with a new link", !!mail2?.token && mail2.token !== I.token, "");

  // An immediate press is still within the cooldown: the server answers 429 cooldown when asked (bypassing the disabled button via the API).
  const cooldownProbe = await ev(`(async () => { const t = decodeURIComponent((document.cookie.match(/(?:^|;\\s*)XSRF-TOKEN=([^;]*)/) || [])[1] || ''); const r = await fetch(${J(API + SEND)}, { method: 'POST', credentials: 'include', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': t }, body: '{}' }); const b = await r.json().catch(() => ({})); return { status: r.status, reason: b.reason, retry: b.retry_after }; })()`);
  rec("V6: a request within 60 s -> 429 reason cooldown with retry_after seconds", cooldownProbe.status === 429 && cooldownProbe.reason === "cooldown" && cooldownProbe.retry > 0 && cooldownProbe.retry <= 60, cooldownProbe);

  // V8 first half: the older link after the newer successful send is invalid (second page, same context).
  const older = await newPage(main, "v8-old", { contextId: page.contextId });
  await openLink(I.token);
  await waitFor(confirmReady, 15_000);
  await pressVerify();
  rec("V8: the older link after a newer successful send -> 'Unable to verify your email'", await waitFor(headingIs(H.invalid), 15_000) && (await me()).verified === false, "");
  await finishPage(older, "v8-old");
  focusPage(page);

  // Sends 3 to 5 succeed, the sixth request of the hour is refused (registration + 4 resends = 5).
  for (let n = 3; n <= 5; n++) {
    await waitCooldownOver();
    const s = Date.now();
    await clickText("section[aria-label='Email verification'] button", await btnText());
    await waitFor(`/^Try again in \\d+s$/.test(${noticeButton}?.textContent.trim() ?? '')`, 15_000);
    const r = sendReqs(s);
    rec(`V6: send ${n} within the hour is accepted (200)`, r.length === 1 && r[0].status === 200, `status=${r[0]?.status}`);
  }
  await waitCooldownOver();
  const s6 = Date.now();
  await clickText("section[aria-label='Email verification'] button", await btnText());
  await waitFor(`(document.querySelector('section[aria-label="Email verification"]')?.innerText ?? '').includes('several emails')`, 15_000);
  const r6 = sendReqs(s6);
  const body6 = r6[0] ? parse(await bodyOf(r6[0])) : null;
  rec("V6: the sixth send of the hour -> 429 reason hourly_limit, announced in the prompt", r6.length === 1 && r6[0].status === 429 && body6?.reason === "hourly_limit" && body6?.retry_after > 0, { status: r6[0]?.status, reason: body6?.reason });
  rec("V6: the hourly-limit message is shown in a status region and the button counts down", (await statusTexts()).some((t) => t.includes("several emails")) && /^Try again in /.test(await btnText()), "");
  await finishPage(page, "v6");
}

async function v2m1() {
  const C = newAccount("c");
  const D = newAccount("d");
  const pc = await newPage(main, "v2-c");
  const regC = await registerUi(C);
  const mailC = await nextMail(C);
  C.token = mailC?.token ?? "";
  rec("V2: account C registered; link A kept in memory", regC.ok && !!C.token, "");

  const stopCode = await launcher(["-StopMail"]);
  mailStoppedByUs = stopCode === 0;
  const closed = !(await tcpOpen(SMTP_PORT));
  rec(`V2: launcher -StopMail ran and port ${SMTP_PORT} is closed (the failure condition really occurred)`, stopCode === 0 && closed, `exit=${stopCode} closed=${closed}`);

  // D registers while delivery is down.
  const pd = await newPage(main, "v2-d");
  const regD = await registerUi(D);
  rec("V2: registration while the mail service is down -> 201 and signed in", regD.ok && regD.status === 201, `status=${regD.status}`);
  const meta = parse(await bodyOf(regD.request))?.meta?.verification_email;
  rec("V2: 201 carries delivery=unconfirmed with retry_after", meta?.delivery === "unconfirmed" && meta?.retry_after > 0, { delivery: meta?.delivery });
  const nd = await noticeText();
  rec("V2: notice 'Your account is ready. We couldn't confirm that your verification email was sent…' with a countdown and no failure claim", nd.includes("Your account is ready. We couldn't confirm that your verification email was sent. If it doesn't arrive, you can request another") && !/registration failed|wasn't created/i.test(nd) && (await ev(`/^Try again in \\d+s$/.test(${noticeButton}?.textContent.trim() ?? '')`)), "");
  await finishPage(pd, "v2-d");

  // C: a resend while down answers 503 unconfirmed.
  focusPage(pc);
  await waitCooldownOver(100_000);
  const since = Date.now();
  await clickStarts("section[aria-label='Email verification'] button", "Send");
  await waitFor(`(document.querySelector('section[aria-label="Email verification"]')?.innerText ?? '').includes("couldn't confirm that your verification email was sent")`, 20_000);
  const rs = sendReqs(since);
  const bodyS = rs[0] ? parse(await bodyOf(rs[0])) : null;
  rec("V2: a resend while the mail service is down -> 503 delivery=unconfirmed", rs.length === 1 && rs[0].status === 503 && bodyS?.data?.delivery === "unconfirmed", { status: rs[0]?.status });
  rec("V2: the prompt shows the unconfirmed wording and a countdown", (await statusTexts()).some((t) => t.includes("We couldn't confirm that your verification email was sent")) && /^Try again in /.test(await ev(`${noticeButton}?.textContent.trim() ?? ''`)), "");

  const startCode = await startMail();
  let back = false;
  for (let i = 0; i < 40 && !back; i++) {
    back = (await tcpOpen(SMTP_PORT)) && (await fetch(`${MAILPIT}/api/v1/messages?limit=1`).then((r) => r.ok, () => false));
    if (!back) await sleep(500);
  }
  if (back) mailStoppedByUs = false;
  rec(`V2: launcher -StartMail ran and the listener on ${SMTP_PORT} and the API are back`, startCode === 0 && back, `exit=${startCode} back=${back}`);

  // V8 second half: link A (older than the failed send) still verifies.
  await openLink(C.token);
  await waitFor(confirmReady, 15_000);
  await pressVerify();
  rec("V8: the older link after a newer FAILED send still verifies", (await waitFor(headingIs(H.verified), 20_000)) && (await me()).verified === true, "");
  await finishPage(pc, "v2-c");
}

async function zoomProof() {
  const control = await newPage(main, "control-100", { override: false });
  await go("/login");
  const c = await ev(`({ outer: outerWidth, inner: innerWidth, dpr: devicePixelRatio, scale: visualViewport.scale })`);
  rec("100% control (no preference, no override): innerWidth > 1200, devicePixelRatio 1", c.inner > 1200 && c.dpr === 1, c);
  await finishPage(control, "control");
  return true;
}

async function zoomPass() {
  const zoomPage = await newPage(zoomInst, "zoom", { override: false, defaultContext: true });
  await go("/login");
  const z = await ev(`({ outer: outerWidth, inner: innerWidth, dpr: devicePixelRatio, scale: visualViewport.scale })`);
  const proven = z.outer === 1280 && z.inner >= 600 && z.inner <= 660 && z.dpr === 2 && z.scale === 1;
  rec("200% zoom is genuine browser zoom: outerWidth 1280, innerWidth 600-660, devicePixelRatio 2, visualViewport.scale 1 (no metrics override)", proven, z);
  if (!proven) {
    await closePage(zoomPage);
    return;
  }
  await closePage(zoomPage);
  await statesPass("200% zoom", zoomInst, { override: false, defaultContext: true });
}

/**
 * FR-021 outcomes not covered by V1 to V18 (TR-011): already verified (no request, and the backend's
 * `already_verified` answer from a second tab), an unexpected error (the confirm request failed at the network layer,
 * then Retry), and the confirm-failure limit (429 too_many_attempts). Plus the L1 regression: a verified account
 * holding another account's link switches to that account, and the verified page reflects the new account's Coach
 * draft. Uses the fixture bt.draft (unverified, Coach draft); reset the database before verify-coach.mjs afterwards.
 */
async function fr021() {
  // Already verified: verify K, then a second tab still on the confirm state presses Verify.
  const K = newAccount("fr021k"); // unique key: V11 uses "k" (the same key gave the same email; F003 Inc4 T060)
  const t1 = await newPage(main, "fr021-k1");
  await registerUi(K);
  K.token = (await nextMail(K))?.token ?? "";
  rec("FR-021: account K registered with a captured link", !!K.token, "");
  await openLink(K.token);
  await waitFor(confirmReady, 15_000);
  const t2 = await newPage(main, "fr021-k2", { contextId: t1.contextId });
  await openLink(K.token);
  await waitFor(confirmReady, 15_000);
  await pressVerify();
  rec("FR-021: tab 2 verifies K", await waitFor(headingIs(H.verified), 20_000), "");
  focusPage(t1);
  let since = Date.now();
  await pressVerify();
  const already = await waitFor(headingIs(H.already), 20_000);
  const c1 = apiReq(CONFIRM, since, "POST")[0];
  const b1 = c1 ? parse(await bodyOf(c1)) : null;
  rec("FR-021 already verified: a stale tab's Verify -> backend 200 already_verified -> 'Already verified'", already && c1?.status === 200 && b1?.data?.status === "already_verified", { status: c1?.status, outcome: b1?.data?.status });
  rec("FR-021 already verified: the outcome is announced in a status region and focus is on the heading", (await statusTexts()).some((t) => /already verified/i.test(t)) && (await ev(`document.activeElement?.id === 'verify-heading'`)), (await statusTexts()).join(" | "));
  since = Date.now();
  await openLink(K.token);
  rec("FR-021 already verified: opening the link again while verified shows 'Already verified' and sends no request", (await waitFor(headingIs(H.already), 15_000)) && apiReq(CONFIRM, since).length === 0, "");
  await finishPage(t2, "fr021-k2");
  await finishPage(t1, "fr021-k1");

  // Unexpected error: the confirm request fails at the network layer; Retry then succeeds.
  const N = newAccount("n");
  const pn = await newPage(main, "fr021-n");
  await registerUi(N);
  N.token = (await nextMail(N))?.token ?? "";
  await openLink(N.token);
  await waitFor(confirmReady, 15_000);
  let blocked = 0;
  const onPaused = (m) => {
    if (m.method !== "Fetch.requestPaused") return;
    blocked++;
    void pn.send("Fetch.failRequest", { requestId: m.params.requestId, errorReason: "Failed" }).catch(() => {});
  };
  pn.listeners.add(onPaused);
  await pn.send("Fetch.enable", { patterns: [{ urlPattern: "*/api/v1/auth/email-verification/confirm*", requestStage: "Request" }] });
  await pressVerify();
  const errShown = await waitFor(headingIs(H.error), 20_000);
  rec("FR-021 unexpected error: a failed confirm request -> 'We couldn't verify your email', announced, nothing claimed", errShown && blocked > 0 && (await statusTexts()).includes("Something went wrong.") && (await me()).verified === false, `blocked=${blocked}`);
  await pn.send("Fetch.disable");
  pn.listeners.delete(onPaused);
  await clickText("main button", "Retry");
  rec("FR-021 unexpected error: Retry keeps the token and then verifies", (await waitFor(headingIs(H.verified), 20_000)) && (await me()).verified === true, "");
  await finishPage(pn, "fr021-n");

  // Confirm-failure limit: 10 failed confirms per 15 minutes, then 429 too_many_attempts.
  const Q = newAccount("q");
  const pq = await newPage(main, "fr021-q");
  await registerUi(Q);
  await nextMail(Q);
  const statuses = [];
  for (let i = 0; i < 11; i++) {
    await openLink(randomToken());
    await waitFor(confirmReady, 15_000);
    const t = Date.now();
    await pressVerify();
    await waitFor(`${headingIs(H.invalid)} || ${headingIs("Too many attempts")}`, 15_000);
    statuses.push(apiReq(CONFIRM, t, "POST")[0]?.status ?? 0);
  }
  const last = apiReq(CONFIRM, Date.now() - 20_000, "POST").at(-1);
  const lb = last ? parse(await bodyOf(last)) : null;
  rec("FR-021 rate-limited: after 10 failed confirms the 11th -> 429 too_many_attempts -> 'Too many attempts' with a countdown", statuses.slice(0, 10).every((x) => x === 422) && statuses[10] === 429 && lb?.code === "too_many_attempts" && (await ev(headingIs("Too many attempts"))) && (await statusTexts()).some((x) => /^Too many verification attempts\. Try again in /.test(x)), { statuses });
  rec("FR-021 rate-limited: the account stays unverified", (await me()).verified === false, "");
  await layout("FR-021 rate-limited state fits at 1280 px", 1);
  await finishPage(pq, "fr021-q");

  skip("FR-021 expired: needs the 60-minute link lifetime to pass (no clock control in the isolated browser environment); covered by the backend clock-controlled tests (V9) and the expired view code.");
  skip("FR-021 account not active (403): no endpoint or fixture changes an account's status during a session (as verify-coach J2d); covered by the backend tests.");

  // L1: verified P holds bt.draft's link, switches to bt.draft; the verified page reflects bt.draft's draft.
  const D = { key: "draft", email: "bt.draft@browser-test.example", first: "Carla", last: "Santos", token: "", seen: new Set(), password: FIXTURE_PASSWORD };
  accounts.push(D);
  secrets.add(FIXTURE_PASSWORD);
  const pd = await newPage(main, "l1-draft");
  await signInUi(D);
  await waitFor(HOME_READY, 20_000);
  await waitFor(`!!${noticeButton}`, 15_000);
  await clickStarts("section[aria-label='Email verification'] button", "Send");
  D.token = (await nextMail(D))?.token ?? "";
  rec("L1: the fixture bt.draft (Coach draft) requested a link from Home", !!D.token, "");
  await finishPage(pd, "l1-draft");
  const P = newAccount("p");
  const pp = await newPage(main, "l1-p");
  await registerUi(P);
  P.token = (await nextMail(P))?.token ?? "";
  await openLink(P.token);
  await waitFor(confirmReady, 15_000);
  await pressVerify();
  await waitFor(headingIs(H.verified), 20_000);
  await openLink(D.token);
  const alreadyP = await waitFor(headingIs(H.already), 15_000);
  await sleep(1500); // the Coach status of P has been read
  const offeredForP = await ev(`!![...document.querySelectorAll('main a, main button')].find(e => e.textContent.trim() === 'Continue Coach onboarding')`);
  rec("L1: verified P with bt.draft's link -> 'Already verified', no Coach onboarding offered (P has no draft)", alreadyP && !offeredForP, "");
  await clickText("main button", "Switch account");
  await waitFor(headingIs(H.signIn), 15_000);
  await signInUi(D, "");
  await waitFor(confirmReady, 20_000);
  await pressVerify();
  const verifiedD = await waitFor(headingIs(H.verified), 20_000);
  rec("L1: after Switch account and confirming as bt.draft, the verified page offers 'Continue Coach onboarding' (state re-read for the new account)", verifiedD && (await waitFor(`!![...document.querySelectorAll('main a, main button')].find(e => e.textContent.trim() === 'Continue Coach onboarding')`, 10_000)), "");
  await finishPage(pp, "l1-p");
}

// ---------------------------------------------------------------- Feature 003 Increment 3: Coach journeys (T049)

/**
 * quickstart V13 (with the launcher's -StandardActivation) and V14 (setting off, and an unverified account with the
 * setting on). `--standard-activation on|off` must match how the environment was started. Accounts are registered by
 * the harness (never designated), so the fictional-account pathway cannot admit them; the draft is filled through the
 * Coach API from the page (the onboarding steps are not the subject here) and activation goes through the Review UI.
 * The basis itself is never returned to users: the lead reads it with the launcher's read-only -ActivationBasisReport.
 */
const STANDARD = option("standard-activation", "VERIFY_STANDARD_ACTIVATION", "off");
if (!["on", "off"].includes(STANDARD)) {
  console.error("Refused: --standard-activation must be on or off.");
  process.exit(2);
}
const pageApi = (method, path_, body) =>
  ev(`(async () => { const t = decodeURIComponent((document.cookie.match(/(?:^|;\\s*)XSRF-TOKEN=([^;]*)/) || [])[1] || ''); const r = await fetch(${J(API)} + ${J(path_)}, { method: ${J(method)}, credentials: 'include', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': t }, body: ${body === undefined ? "undefined" : J(J(body))} }); let j = null; try { j = await r.json(); } catch {} return { status: r.status, body: j }; })()`);
const DRAFT_API = "/api/v1/coach/onboarding-draft";
const REVIEW_READY = `document.querySelector('#step-heading')?.textContent.trim() === 'Review and preview' && !document.querySelector('main [aria-busy=true]')`;
const activateButton = `[...document.querySelectorAll('main button')].find(b => b.textContent.trim() === 'Activate Coach profile')`;
const ACTIVATION_NOTE = "Coach activation isn't available yet. Your draft is saved and you can keep editing it.";
const REQUIREMENT = "A verified email address is one of the requirements for Coach activation. Verifying it doesn't make activation available on its own.";

/** A complete draft through the existing Coach API (steps 1 to 3 with advance, so it resumes at Review). */
async function completeDraftViaApi(label) {
  const created = await pageApi("POST", DRAFT_API, {});
  let tokens = { draft_id: created.body?.data?.draft?.draft_id, revision: created.body?.data?.draft?.revision };
  const steps = [
    [1, { headline: "Laravel and web development coach", introduction: "I help beginners build real web projects step by step, at their own pace.", languages: ["fil", "en"] }],
    [2, { learning_areas: ["technology"], skills: ["Laravel", "Web design"] }],
    [3, {}],
  ];
  let ok = created.status === 201 && !!tokens.draft_id;
  for (const [step, fields] of steps) {
    const r = await pageApi("PATCH", DRAFT_API, { ...tokens, step, advance: true, fields });
    ok = ok && r.status === 200;
    tokens = { draft_id: r.body?.data?.draft?.draft_id ?? tokens.draft_id, revision: r.body?.data?.draft?.revision ?? tokens.revision };
  }
  rec(`${label}: a complete Coach draft was saved through the existing Coach API`, ok, { created: created.status });
  return tokens;
}

async function openReview() {
  await go("/coach/onboarding");
  return waitFor(REVIEW_READY, 20_000);
}

async function registerAndVerify(acct) {
  await registerUi(acct);
  acct.token = (await nextMail(acct))?.token ?? "";
  await openLink(acct.token);
  await waitFor(confirmReady, 15_000);
  await pressVerify();
  return waitFor(headingIs(H.verified), 20_000);
}

/** Activation denied: Review offers no enabled Activate, explains why, the backend refuses, the draft is kept. */
async function assertActivationDenied(label, tokens, { verified }) {
  rec(`${label}: Review is reached`, await openReview(), "");
  const ui = await ev(`(() => { const b = ${activateButton}; const t = document.querySelector('main')?.innerText ?? ''; return { button: !!b, disabled: b?.getAttribute('aria-disabled') === 'true', note: t.includes(${J(ACTIVATION_NOTE)}), describedBy: b?.getAttribute('aria-describedby'), requirement: t.includes(${J(REQUIREMENT)}), email: [...document.querySelectorAll('section[aria-labelledby=co-email-heading] dt')].find(d => d.textContent.trim() === 'Email address')?.nextElementSibling?.textContent.trim() ?? '', prompt: !![...document.querySelectorAll('section[aria-labelledby=co-email-heading] button')].find(x => x.textContent.trim() === 'Send verification email') }; })()`);
  rec(`${label}: Activate is shown disabled with the activation note linked to it`, ui.button && ui.disabled && ui.note && ui.describedBy === "co-activate-note", ui);
  rec(`${label}: the email line shows ${verified ? "Verified" : "Not verified, with the requirement and a path to verify"}`, verified ? ui.email === "Verified" && !ui.requirement && !ui.prompt : ui.email === "Not verified" && ui.requirement && ui.prompt, ui);
  const before = await pageApi("GET", DRAFT_API);
  await mouse(await centre(activateButton, "Activate (disabled)"));
  await sleep(600);
  rec(`${label}: pressing the disabled Activate sends nothing and stays on Review`, (await ev(REVIEW_READY)) && apiReq("/onboarding-draft/activate", Date.now() - 1500, "POST").length === 0, "");
  const direct = await pageApi("POST", `${DRAFT_API}/activate`, tokens);
  rec(`${label}: a direct activation request is refused by the backend (403, activation unavailable)`, direct.status === 403 && direct.body?.message === "Coach activation isn't available yet. Your draft is saved.", { status: direct.status });
  const after = await pageApi("GET", DRAFT_API);
  const coach = await pageApi("GET", "/api/v1/coach");
  rec(`${label}: the draft is kept unchanged and no Coach profile exists`, after.status === 200 && J(after.body?.data?.draft) === J(before.body?.data?.draft) && coach.body?.data?.state === "draft" && coach.body?.data?.activation?.available === false, { draft: after.status, state: coach.body?.data?.state });
}

async function coachJourneys() {
  skip("V14 non-local environment with both settings on: the isolated environment is always local (APP_ENV=local); covered by LocalStandardActivationTest (testing, staging, production) and CoachEligibilityTest.");
  if (STANDARD === "on") {
    // V13: verified, non-designated, setting on -> activation from Review.
    const S = newAccount("std");
    const ps = await newPage(main, "v13");
    rec("V13: account registered and verified through the link journey", await registerAndVerify(S), "");
    const tokens = await completeDraftViaApi("V13");
    const before = await pageApi("GET", "/api/v1/coach");
    rec("V13: GET /coach reports the draft with activation available (backend-authoritative)", before.body?.data?.state === "draft" && before.body?.data?.activation?.available === true, { state: before.body?.data?.state, available: before.body?.data?.activation?.available });
    rec("V13: Review is reached", await openReview(), "");
    const ui = await ev(`(() => { const b = ${activateButton}; const t = document.querySelector('main')?.innerText ?? ''; return { enabled: !!b && b.getAttribute('aria-disabled') !== 'true', note: t.includes(${J(ACTIVATION_NOTE)}), requirement: t.includes(${J(REQUIREMENT)}), email: [...document.querySelectorAll('section[aria-labelledby=co-email-heading] dt')].find(d => d.textContent.trim() === 'Email address')?.nextElementSibling?.textContent.trim() ?? '' }; })()`);
    rec("V13: Review shows an enabled Activate, no unavailable note, Email address: Verified", ui.enabled && !ui.note && !ui.requirement && ui.email === "Verified", ui);
    await layout("V13: Review fits at 1280 px (no horizontal overflow; heading present)", 0);
    const since = Date.now();
    await mouse(await centre(activateButton, "Activate"));
    const dash = await waitFor(`location.pathname === '/coach/dashboard' && /^Welcome, /.test(document.querySelector('main h1')?.textContent ?? '')`, 25_000);
    const act = apiReq("/onboarding-draft/activate", since, "POST");
    rec("V13: exactly one activation request, 201, then the Coach Dashboard", dash && act.length === 1 && act[0].status === 201, { requests: act.length, status: act[0]?.status });
    const after = await pageApi("GET", "/api/v1/coach");
    rec("V13: GET /coach reports an active Coach and never the basis", after.body?.data?.state === "active" && !J(after.body).includes("activation_basis") && !J(after.body).includes("local_standard"), { state: after.body?.data?.state });
    const again = await pageApi("POST", `${DRAFT_API}/activate`, tokens);
    rec("V13: a repeated activation is refused and creates nothing (409)", again.status === 409, { status: again.status });
    rec("V13: the dashboard and profile are available", (await pageApi("GET", "/api/v1/coach/dashboard")).status === 200 && (await pageApi("GET", "/api/v1/coach/profile")).status === 200, "");
    await finishPage(ps, "v13");

    // V14 (unverified, setting on): denied, draft kept, the requirement and a path to verify shown.
    const U = newAccount("unv");
    const pu = await newPage(main, "v14-unverified");
    await registerUi(U);
    await nextMail(U);
    const tu = await completeDraftViaApi("V14 unverified");
    await assertActivationDenied("V14 unverified (setting on)", tu, { verified: false });
    await finishPage(pu, "v14-unverified");
  } else {
    // V14 (setting off): a verified, non-designated account is denied, draft kept.
    const V = newAccount("off");
    const pv = await newPage(main, "v14-off");
    rec("V14 setting off: account registered and verified through the link journey", await registerAndVerify(V), "");
    const tv = await completeDraftViaApi("V14 setting off");
    await assertActivationDenied("V14 setting off", tv, { verified: true });
    await finishPage(pv, "v14-off");
  }
}

function v18() {
  const list = [...tokens];
  const hasToken = (s) => list.some((t) => s.includes(t));
  rec("V18: no token or fragment in storage, IndexedDB, cookies, the address bar or navigation history on any page checked", leaks.length === 0, leaks.slice(0, 5).join(" | ") || "clean");
  const confirms = requests.filter((r) => r.method === "POST" && r.url.startsWith(API) && new URL(r.url).pathname.endsWith(CONFIRM));
  const bad = requests.filter((r) => {
    const confirmPost = confirms.includes(r);
    return hasToken(r.url) || hasToken(J(r.headers)) || (!confirmPost && hasToken(r.post)) || r.url.includes("token=");
  });
  rec("V18: the token appears in no request URL or header, and in no request body except the confirm POST", bad.length === 0, `violations=${bad.length}`);
  rec("V18: every confirm POST carried the token only in its JSON body", confirms.length > 0 && confirms.every((r) => /^\{"token":"[A-Za-z0-9_-]{43}"\}$/.test(r.post)), `confirm requests=${confirms.length}`);
  rec("V18: no token in any console message or page error", !consoleApi.some(hasToken) && !pageErrors.some(hasToken), `console=${consoleApi.length} errors=${pageErrors.length}`);
  rec("V18: the application wrote nothing to the console and threw no page errors", consoleApi.length === 0 && pageErrors.length === 0, `console=${consoleApi.length} errors=${pageErrors.length}`);
  const hosts = new Set();
  for (const r of requests) {
    if (/^(data|blob|about|chrome|devtools):/.test(r.url)) continue;
    hosts.add(new URL(r.url).host);
  }
  const foreign = [...hosts].filter((h) => h !== "127.0.0.1:3001" && h !== "127.0.0.1:8001");
  rec("V18: every request went to 127.0.0.1:3001 or 127.0.0.1:8001 (no third-party requests)", foreign.length === 0, foreign.join(", ") || [...hosts].join(", "));
}

// ---------------------------------------------------------------- run

const started = Date.now();
try {
  main = await launch("main");
  console.log(`BrightPath verify-email — run ${RUN}\nFrontend ${BASE} · Backend ${API} · Mail service ${MAILPIT}\nBrowser ${main.version}\nNeeds the isolated environment with registration enabled and the test mail service running.\n`);
  const steps = [
    ["V1", v1],
    ["V3", v3],
    ["V3 Review", v3Review],
    ["Coach V13 V14", coachJourneys],
    ["FR-021 L1", fr021],
    ["V4", v4],
    ["V5", v5],
    ["V11 V16", v11v16],
    ["V17", v17],
    ["V6 V8", v6v8a],
    ["V2 M1", v2m1],
    ["100% control", zoomProof],
    ["320 px", () => statesPass("320 px", main, { width: 320 })],
    ["768 px", () => statesPass("768 px", main, { width: 768 })],
    ["1280 px", () => statesPass("1280 px", main, { width: 1280 })],
    [
      "200% zoom",
      async () => {
        zoomInst = await launch("zoom", { zoom: true });
        await zoomPass();
      },
    ],
  ];
  const only = option("only", "VERIFY_ONLY");
  for (const [name, fn] of steps) {
    if (only && !only.split(",").includes(name)) continue;
    try {
      await fn();
    } catch (e) {
      rec(`HARNESS ERROR in ${name}`, false, e?.stack || String(e));
      for (const c of [...conns]) if (!c.name.startsWith("browser-")) await closePage(c).catch(() => {});
    }
  }
  v18();
} catch (e) {
  rec("HARNESS ERROR", false, e?.stack || String(e));
} finally {
  if (mailStoppedByUs) {
    const code = await startMail();
    rec("Cleanup: the test mail service was restarted after an interrupted delivery-failure journey", code === 0, `exit=${code}`);
  }
  await cleanMailbox();
  for (const r of results) console.log(`${r.pass ? "PASS" : "FAIL"}  ${r.id}\n      ${r.detail}`);
  for (const n of notRun) console.log(`NOT RUN  ${n}`);
  const failed = results.filter((r) => !r.pass);
  console.log(`\nSUMMARY: ${results.length - failed.length}/${results.length} passed, ${notRun.length} not run, in ${Math.round((Date.now() - started) / 1000)} s (run ${RUN})`);
  if (failed.length) console.log(`FAILED: ${failed.map((r) => r.id).join("; ")}`);
  await cleanup();
  process.exitCode = failed.length ? 1 : 0;
}
