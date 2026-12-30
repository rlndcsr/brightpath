// BrightPath — Feature 004: service management browser harness (tasks T047, T048; TR-011, TR-012, TR-016, SC-001,
// SC-010, SC-011).
//
// Drives headless Chromium or Edge over the DevTools Protocol, without dependencies, like verify-coach.mjs, and only
// against the isolated browser-test instances:
//
//   backend/scripts/browser-test-backend.ps1 -Reset     (REQUIRED before every run: the journeys change the fixtures)
//   backend/scripts/browser-test-backend.ps1 -Build
//   backend/scripts/browser-test-backend.ps1 -Start -WithoutMailpit     (these journeys send no email)
//   node frontend/scripts/verify-services.mjs --browser "<path to Chrome, Chromium or Edge>" [--width 360|768|1280] [--shots <directory>]
//   backend/scripts/browser-test-backend.ps1 -Stop
//
// Accounts (CoachStateFixtureSeeder): bt.svcnew (US1, US2, US9), bt.svcedit (US3, US4), bt.svcmany (US5, KEYS in a list; 200 services),
// bt.svcpaused, bt.svcold, bt.suspactive, bt.deactivated, bt.ineligible (US6), bt.svcrestr (US7), bt.svcother (US6
// ownership, FLIGHT, KEYS) and bt.none (no Coach profile).
//
// Every journey runs completely at one width (default 1280 px); TR-011 and SC-011 need one run each at 360, 768 and
// 1280, with a -Reset before each. The backend serves one request at a time, so run at most two of these groups, which
// change no common account, at once: `--only us1,us2,us5,flight,keys,keylist` and `--only us3,us4,us6,us7,us8,view`.
//
// `--only prototype-off` and `--only prototype-on` (T049) need `next dev -H 127.0.0.1 -p 3001` in place of the built
// frontend, with NEXT_PUBLIC_API_URL=http://127.0.0.1:8001 and, for "on", BRIGHTPATH_MARKETPLACE_PROTOTYPE=1.
//
// Lost responses, failures and the empty location reference are simulated in the browser's own requests; those records
// say "simulated". Fictional accounts only, and the fixture password is never printed.
// Exit code: 0 = every assertion passed, 1 = at least one failed, 2 = could not start.

import { spawn } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";

const argv = process.argv.slice(2);
function option(name, envName) {
  const i = argv.indexOf(`--${name}`);
  return i >= 0 && argv[i + 1] ? argv[i + 1] : (process.env[envName] ?? "");
}
const BASE = "http://127.0.0.1:3001";
const API = "http://127.0.0.1:8001";
if (argv.includes("--base") || argv.includes("--api") || process.env.VERIFY_BASE_URL || process.env.VERIFY_API_URL) {
  console.error(`Refused: this harness runs only against ${BASE} and ${API}.`);
  process.exit(2);
}
const BROWSER = option("browser", "VERIFY_BROWSER");
const SHOTS = option("shots", "VERIFY_SHOTS");
const WIDTH = Number(option("width", "VERIFY_WIDTH") || 1280);
if (![360, 768, 1280].includes(WIDTH)) {
  console.error("--width is 360, 768 or 1280.");
  process.exit(2);
}
if (!BROWSER || !fs.existsSync(BROWSER)) {
  console.error("Set the browser executable with --browser <path> or VERIFY_BROWSER.");
  process.exit(2);
}
try {
  await fetch(`${BASE}/login`);
  await fetch(`${API}/up`);
} catch {
  console.error(`Start the browser-test frontend (${BASE}) and backend (${API}) first.`);
  process.exit(2);
}

const PASSWORD = "Browser fixture pass 2026"; // fixture value for fictional accounts on the isolated database only
const J = JSON.stringify;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const results = [];
const rec = (id, pass, detail = "") => {
  const text = (typeof detail === "string" ? detail : (J(detail) ?? "")).split(PASSWORD).join("[redacted]").slice(0, 500);
  results.push({ id, pass: !!pass });
  console.log(`${pass ? "PASS" : "FAIL"}  ${id}${pass || !text ? "" : `  ${text}`}`);
};

// ---------------------------------------------------------------- DevTools connection

/** A measured time, printed whether or not its limit is met. */
const time = (id, started, limit, done) => {
  const ms = Date.now() - started;
  rec(`${id}: ${(ms / 1000).toFixed(1)} s, limit ${limit} s`, done && ms < limit * 1000);
};
/** The widest horizontal page overflow seen after any page load, click, key or awaited heading or text, with its page. */
let widest = { px: 0, path: "" };

const PROFILE = fs.mkdtempSync(path.join(os.tmpdir(), "brightpath-verify-services-"));
let port = 0;
let browser;
let cur;
const requests = [];
const consoleErrors = [];

class Conn {
  constructor(url) {
    this.url = url;
    this.pending = new Map();
    this.listeners = new Set();
    this.id = 0;
    this.rule = null;
    this.dialogs = 0;
  }
  async open() {
    this.ws = new WebSocket(this.url);
    await new Promise((resolve, reject) => {
      this.ws.addEventListener("open", resolve, { once: true });
      this.ws.addEventListener("error", reject, { once: true });
    });
    this.ws.addEventListener("message", ({ data }) => {
      const m = JSON.parse(data);
      const p = this.pending.get(m.id);
      if (p) {
        this.pending.delete(m.id);
        clearTimeout(p.timer);
        if (m.error) p.reject(new Error(m.error.message));
        else p.resolve(m.result);
      } else if (m.method) for (const l of [...this.listeners]) l(m);
    });
    return this;
  }
  send(method, params = {}) {
    return new Promise((resolve, reject) => {
      const id = ++this.id;
      const timer = setTimeout(() => reject(new Error(`CDP timeout: ${method}`)), 30_000);
      this.pending.set(id, { resolve, reject, timer });
      this.ws.send(J({ id, method, params }));
    });
  }
}
const send = (method, params) => cur.send(method, params);

async function newPage(contextId) {
  const browserContextId = contextId ?? (await browser.send("Target.createBrowserContext", {})).browserContextId;
  const { targetId } = await browser.send("Target.createTarget", { url: "about:blank", browserContextId });
  const conn = await new Conn(`ws://127.0.0.1:${port}/devtools/page/${targetId}`).open();
  Object.assign(conn, { targetId, contextId: browserContextId });
  const byId = new Map();
  conn.listeners.add(({ method, params: p }) => {
    if (method === "Network.requestWillBeSent" && p.request.url.startsWith(API) && p.request.method !== "OPTIONS") {
      const r = { conn, path: new URL(p.request.url).pathname, method: p.request.method, t: Date.now(), status: 0 };
      requests.push(r);
      byId.set(p.requestId, r);
    } else if (method === "Network.responseReceived" && byId.has(p.requestId)) byId.get(p.requestId).status = p.response.status;
    else if (method === "Runtime.exceptionThrown") consoleErrors.push(p.exceptionDetails.exception?.description ?? p.exceptionDetails.text);
    else if (method === "Runtime.consoleAPICalled" && p.type === "error") consoleErrors.push(p.args.map((a) => a.value ?? a.description ?? "").join(" "));
    else if (method === "Page.javascriptDialogOpening") {
      conn.dialogs += 1;
      conn.send("Page.handleJavaScriptDialog", { accept: true }).catch(() => {});
    } else if (method === "Fetch.requestPaused") void conn.rule?.(p, conn).catch(() => {});
  });
  for (const d of ["Page", "Runtime", "Network", "DOM"]) await conn.send(`${d}.enable`);
  await conn.send("Emulation.setDeviceMetricsOverride", { width: WIDTH, height: 900, deviceScaleFactor: 1, mobile: false });
  cur = conn;
  return conn;
}

const CORS = [
  { name: "Access-Control-Allow-Origin", value: BASE },
  { name: "Access-Control-Allow-Credentials", value: "true" },
  { name: "Content-Type", value: "application/json" },
];
/**
 * Simulates the outcome of matching requests. `refuse`: never sent. `answer`: answered here, never sent. After the server
 * has really processed the request: `lose` drops its response, `break` replaces it with a 500, and `hold` keeps it back
 * until release(), which delivers or loses it.
 */
async function simulate(method, pathname, kind, body) {
  const late = ["lose", "break", "hold"].includes(kind);
  let held;
  cur.release = async (lose = false) => {
    await until2(() => held);
    await (lose ? cur.send("Fetch.failRequest", { requestId: held, errorReason: "ConnectionReset" }) : cur.send("Fetch.continueResponse", { requestId: held }));
    held = null;
  };
  cur.rule = async (p, conn) => {
    const match = p.request.method === method && new URL(p.request.url).pathname === pathname;
    const atResponse = p.responseStatusCode !== undefined;
    if (match && kind === "refuse" && !atResponse) return conn.send("Fetch.failRequest", { requestId: p.requestId, errorReason: "ConnectionRefused" });
    if (match && kind === "lose" && atResponse) return conn.send("Fetch.failRequest", { requestId: p.requestId, errorReason: "ConnectionReset" });
    if (match && kind === "answer" && !atResponse)
      return conn.send("Fetch.fulfillRequest", { requestId: p.requestId, responseCode: body.status, responseHeaders: CORS, body: Buffer.from(J(body.json)).toString("base64") });
    if (match && kind === "break" && atResponse)
      return conn.send("Fetch.fulfillRequest", { requestId: p.requestId, responseCode: 500, responseHeaders: CORS, body: Buffer.from(J({ message: "Server Error" })).toString("base64") });
    if (match && kind === "hold" && atResponse) return void (held = p.requestId);
    return conn.send(atResponse ? "Fetch.continueResponse" : "Fetch.continueRequest", { requestId: p.requestId });
  };
  await send("Fetch.enable", { patterns: [{ urlPattern: `${API}*`, requestStage: late ? "Response" : "Request" }] });
}
async function until2(check, timeout = 25_000) {
  for (const end = Date.now() + timeout; Date.now() < end; await sleep(30)) if (check()) return;
  throw new Error("no matching request was held");
}
async function restore() {
  await send("Fetch.disable");
  cur.rule = null;
}

// ---------------------------------------------------------------- page helpers

async function ev(expression) {
  const r = await send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
  if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description ?? r.exceptionDetails.text);
  return r.result.value;
}
async function until(expression, timeout = 25_000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    try {
      if (await ev(expression)) return true;
    } catch {
      // between documents
    }
    await sleep(50);
  }
  return false;
}
async function go(p) {
  const done = new Promise((resolve) => {
    const l = (m) => {
      if (m.method === "Page.loadEventFired") {
        cur.listeners.delete(l);
        resolve();
      }
    };
    cur.listeners.add(l);
  });
  await send("Page.navigate", { url: BASE + p });
  await Promise.race([done, sleep(20_000)]);
  await measureWidth();
}
const main = `(document.querySelector('main')?.innerText ?? '')`;
const text = () => ev(main);
const measured = async (found) => {
  await measureWidth();
  return found;
};
const sees = async (s, timeout) => measured(await until(`${main}.includes(${J(s)})`, timeout));
const heading = async (s, timeout) => measured(await until(`document.querySelector('main h1')?.textContent.trim() === ${J(s)}`, timeout));
const at = async (p, timeout) => measured(await until(`location.pathname === ${J(p)}`, timeout));
const VIS = `(e) => e.getClientRects().length > 0`;
/** The visible control with this accessible text, inside `scope`. Screen-reader-only suffixes are ignored. */
const control = (label, scope = "main") =>
  `[...document.querySelectorAll(${J(`${scope} button, ${scope} a`)})].filter(${VIS}).find(e => { const c = e.cloneNode(true); c.querySelectorAll('.sr-only').forEach(x => x.remove()); return c.textContent.trim() === ${J(label)}; })`;
const has = (label, scope) => ev(`!!${control(label, scope)}`);
/** A real mouse click on the first line of the element: the middle of a link that wraps can miss it. */
async function clickOn(expression, what) {
  if (!(await until(`!!(${expression})`, 8000))) throw new Error(`not found: ${what}`);
  await ev(`(${expression}).scrollIntoView({ block: "center" })`);
  await sleep(60);
  const { x, y } = await ev(`(() => { const r = (${expression}).getClientRects()[0]; return { x: r.x + r.width / 2, y: r.y + r.height / 2 }; })()`);
  for (const t of ["mouseMoved", "mousePressed", "mouseReleased"]) await send("Input.dispatchMouseEvent", { type: t, x, y, button: t === "mouseMoved" ? "none" : "left", clickCount: 1 });
  await sleep(80);
  await measureWidth();
}
async function measureWidth() {
  const now = await ev(`({ px: document.documentElement.scrollWidth - document.documentElement.clientWidth, path: location.pathname })`).catch(() => null);
  if (now && now.px > widest.px) widest = now;
}
const press = (label, scope) => clickOn(control(label, scope), `"${label}"`);
const pill = (label) => clickOn(`[...document.querySelectorAll('main label')].find(e => e.textContent.trim() === ${J(label)})`, `choice "${label}"`);
const card = (title) => `[...document.querySelectorAll('ul[aria-label=Services] > li')].find(li => li.querySelector('h2')?.textContent.trim() === ${J(title)})`;
const cardText = (title) => ev(`(${card(title)})?.innerText ?? ''`);
const cardPress = (title, label) =>
  clickOn(`[...(${card(title)})?.querySelectorAll('button, a') ?? []].find(e => e.textContent.trim().startsWith(${J(label)}))`, `"${label}" on "${title}"`);
async function key(name) {
  const [vk, char] = { Tab: [9, ""], Enter: [13, "\r"], Escape: [27, ""], " ": [32, " "], ArrowRight: [39, ""], ArrowDown: [40, ""] }[name];
  const base = { key: name, code: name === " " ? "Space" : name, windowsVirtualKeyCode: vk };
  await send("Input.dispatchKeyEvent", { type: char ? "keyDown" : "rawKeyDown", ...base, text: char || undefined });
  await send("Input.dispatchKeyEvent", { type: "keyUp", ...base });
  await sleep(40);
  await measureWidth();
}
async function setText(id, value) {
  await clickOn(`document.getElementById(${J(id)})`, `#${id}`);
  await ev(`document.getElementById(${J(id)}).select()`);
  if (value) await send("Input.insertText", { text: value });
  else {
    await send("Input.dispatchKeyEvent", { type: "rawKeyDown", key: "Delete", code: "Delete", windowsVirtualKeyCode: 46 });
    await send("Input.dispatchKeyEvent", { type: "keyUp", key: "Delete", code: "Delete", windowsVirtualKeyCode: 46 });
  }
  await sleep(40);
}
const choose = (id, label) =>
  ev(`(() => { const s = document.getElementById(${J(id)}); const o = [...s.options].find(o => o.textContent.trim() === ${J(label)}); if (!o) return false; Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value').set.call(s, o.value); s.dispatchEvent(new Event('change', { bubbles: true })); return true; })()`);
const value = (id) => ev(`document.getElementById(${J(id)})?.value ?? null`);
async function addSkill(skill) {
  await setText("service-skills", skill);
  await key("Enter");
}
const dialog = () => until(`!!document.querySelector('dialog[open]')`, 5000);
const noDialog = (timeout = 8000) => until(`!document.querySelector('dialog[open]')`, timeout);
const dialogText = () => ev(`document.querySelector('dialog[open]')?.innerText ?? ''`);
const focusInDialog = () => ev(`document.querySelector('dialog[open]')?.contains(document.activeElement) ?? false`);
/** An API call from the signed-in page: a deliberate direct request for the negative tests, or to read saved state. */
const api = (method, p, body) =>
  ev(`(async () => { const x = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]*)/) ?? [])[1] ?? ''); const r = await fetch(${J(API)} + ${J(p)}, { method: ${J(method)}, credentials: 'include', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': x }, body: ${body ? `JSON.stringify(${J(body)})` : "undefined"} }); return { status: r.status, json: await r.json().catch(() => null) }; })()`);
const SERVICES = "/api/v1/coach/services";
const listed = async (query = "") => (await api("GET", `${SERVICES}${query}`)).json;
const idOf = async (title, status = "all") => (await listed(`?status=${status}&search=${encodeURIComponent(title)}`)).data[0]?.id;
const sent = (method, since) => requests.filter((r) => r.conn === cur && r.method === method && r.t >= since && r.path.startsWith(SERVICES));

const logins = [];
async function signIn(name) {
  await newPage();
  while (logins.filter((t) => Date.now() - t < 62_000).length >= 25) await sleep(1000);
  logins.push(Date.now());
  await go("/login");
  await until(`document.querySelector('form button[type=submit]') && !document.querySelector('form button[type=submit]').disabled`);
  const field = (label) => `document.getElementById([...document.querySelectorAll('label')].find(l => l.textContent.trim().startsWith(${J(label)})).htmlFor)`;
  for (const [label, v] of [["Email address", `bt.${name}@browser-test.example`], ["Password", PASSWORD]]) {
    await ev(`${field(label)}.focus()`);
    await send("Input.insertText", { text: v });
  }
  await clickOn(`document.querySelector('form button[type=submit]')`, "Sign In");
  if (!(await at("/home", 25_000))) throw new Error(`sign-in failed: ${name}`);
}
const listReady = () => until(`!!document.querySelector('ul[aria-label=Services], #no-services-heading, section[aria-label="No results"]')`);
async function openList() {
  await go("/coach/services");
  await heading("My Services");
  await listReady();
}
/** The dashboard with its figure and checklist loaded: its headings are there before them. */
const dashboardReady = () => until(`!!document.querySelector('section[aria-labelledby=checklist-heading] li') && !/Loading/.test(document.querySelector('section[aria-label=Overview]')?.innerText ?? 'Loading')`);
async function openDashboard() {
  await go("/coach/dashboard");
  if (!(await dashboardReady())) throw new Error("the dashboard did not load");
}
const editorReady = () => until(`!!document.getElementById('service-title')`);
async function shot(name) {
  if (!SHOTS) return;
  fs.mkdirSync(SHOTS, { recursive: true });
  const { data } = await send("Page.captureScreenshot", { format: "png", captureBeyondViewport: true });
  fs.writeFileSync(path.join(SHOTS, `${name}.png`), Buffer.from(data, "base64"));
}
/** Page-level overflow, unnamed controls, unlabelled fields and small targets on the current page. */
const audit = () =>
  ev(`(() => {
    const vis = ${VIS};
    const name = (e) => (e.getAttribute('aria-label') || document.getElementById(e.getAttribute('aria-labelledby') || '')?.textContent || e.textContent || '').trim();
    const all = [...document.querySelectorAll('main button, main a[href], main input, main select, main textarea')].filter(vis);
    return {
      overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      unnamed: all.filter(e => /^(BUTTON|A)$/.test(e.tagName) && !name(e)).length,
      unlabelled: all.filter(e => /^(INPUT|SELECT|TEXTAREA)$/.test(e.tagName) && !e.labels?.length && !e.getAttribute('aria-label')).map(e => e.id),
      small: all.filter(e => e.tagName === 'BUTTON' && (e.getBoundingClientRect().height < 24 || e.getBoundingClientRect().width < 24)).map(name),
      h1: document.querySelectorAll('main h1').length,
      ids: (() => { const s = [...document.querySelectorAll('[id]')].map(e => e.id); return s.filter((x, i) => s.indexOf(x) !== i); })(),
    };
  })()`);
const clean = (a) => a.overflow <= 0 && a.unnamed === 0 && a.unlabelled.length === 0 && a.small.length === 0 && a.h1 === 1 && a.ids.length === 0;

const DESCRIPTION = "We plan, build and publish one small web page together, with feedback at every step.";
async function fillComplete(title, { price = "1,250.50" } = {}) {
  await setText("service-title", title);
  await choose("service-area", "Technology");
  await setText("service-description", DESCRIPTION);
  await addSkill("React");
  await pill("Beginner");
  await setText("service-outcomes", "Publish a simple web page\nExplain how the page is built");
  await pill("Online");
  await pill("60 minutes");
  await setText("service-price", price);
}

// ---------------------------------------------------------------- journeys

async function us1and9() {
  await signIn("svcnew");
  await openList();
  rec("US1 without services My Services is honestly empty and offers the first one", (await sees("No services yet")) && (await has("Create your first service")) && !(await ev(`!!document.querySelector('[aria-label="Filter by status"], ul[aria-label=Services]')`)), await text());
  const strip = () => ev(`document.querySelector('section[aria-label=Overview]').innerText.replace(/\\s+/g, ' ')`);
  const item = () => ev(`[...document.querySelectorAll('section[aria-labelledby=checklist-heading] li')].map(li => li.innerText.replace(/\\s+/g, ' '))`);
  // Only an Archived service, made by direct requests; then a new sign-in, so that later request counts start at zero.
  const made = (await api("POST", SERVICES, { creation_key: "6f0f1c56-0000-4000-8000-000000000002", intent: "draft", fields: { title: "Archived at once" } })).json.data;
  const archivedOnly = await api("POST", `${SERVICES}/${made.id}/archive`, { revision: made.revision });
  await openDashboard();
  rec("US9 with only an Archived service the first service is still not done", archivedOnly.status === 200 && (await item()).some((i) => i.startsWith("Create your first service Not done yet")) && /Published Services 0/.test(await strip()), await item());
  await signIn("svcnew");
  await openDashboard();
  rec("US9 Published Services shows an actual 0 and other figures stay Coming soon", /Published Services 0 Upcoming Sessions Coming soon Booking Requests Coming soon Total Earnings Coming soon/.test(await strip()), await strip());
  const items = await item();
  rec("US9 identity and availability stay Coming soon", ["Verify your identity", "Set your availability"].every((label) => items.some((i) => i.startsWith(label) && i.endsWith("Coming soon"))), items);
  // The sidebar from 1024 px, the drawer below it.
  const drawer = WIDTH < 1024;
  if (drawer) {
    await clickOn(`document.querySelector('header button[aria-label="Open navigation"]')`, "Open navigation");
    await dialog();
    await sleep(500);
  }
  await press("My Services", drawer ? "dialog[open]" : "#workspace-sidebar");
  rec(`US8 My Services opens from the ${drawer ? "navigation drawer" : "sidebar"}`, (await at("/coach/services")) && (await heading("My Services")) && (await noDialog()));
  await openDashboard();

  await press("Create a Service");
  rec("US9 Create a Service opens the editor", (await at("/coach/services/new")) && (await heading("Create a service")) && (await ev("document.title")) === "Create a service · BrightPath", await ev("document.title"));
  await editorReady();
  rec("US1 opening the editor creates nothing", (await listed()).meta.counts.all === 0 && sent("POST", 0).length === 0);
  rec("US1 the editor states one-on-one sessions and has four sections", (await sees("one-on-one session with one fixed duration")) && (await ev(`[...document.querySelectorAll('main form section h2')].map(h => h.textContent).join('|')`)) === "Basic information|Learning experience|Session details|Pricing");

  await setText("service-title", "Four");
  await press("Save Draft");
  rec("US1 a 4-character title is refused at the field, focus moves to the summary and input is kept",
    (await until(`document.activeElement?.getAttribute('role') === 'alert'`)) && (await ev(`document.getElementById('service-title-error')?.textContent ?? ''`)).includes("5 to 80") && (await value("service-title")) === "Four" && sent("POST", 0).length === 0);

  await setText("service-title", "Web pages for beginners");
  await addSkill("React");
  await addSkill(" react ");
  rec("US1 a duplicate skill is refused ignoring case", (await sees("Each skill or topic can be added once.")) && (await ev(`document.querySelectorAll('ul[aria-label="Added skills and topics"] li').length`)) === 1);
  await setText("service-skills", "");
  await setText("service-price", "10.555");
  await press("Save Draft");
  rec("US1 a price with three decimals is refused, not rounded", (await sees("Use at most two decimal places.")) && (await value("service-price")) === "10.555" && sent("POST", 0).length === 0);
  await setText("service-price", "");
  await setText("service-description", "Too short.");

  await simulate("POST", SERVICES, "lose");
  await press("Save Draft");
  const unconfirmed = await sees("We couldn't confirm whether your service was saved.");
  const kept = await value("service-title");
  await restore();
  await press("Save Draft");
  const saved = await until(`/^\\/coach\\/services\\/[^/]+\\/edit$/.test(location.pathname)`);
  await editorReady();
  const list = await listed();
  rec("US1 after a lost response (simulated) the retry creates exactly one service", unconfirmed && kept === "Web pages for beginners" && saved && list.meta.counts.draft === 1 && list.meta.counts.all === 1, { unconfirmed, kept, saved, counts: list.meta?.counts });
  rec("US1 the save is confirmed and the short description is shown as needed for publishing", (await sees("Draft saved.")) && (await sees("Use 40 to 2,000 characters for the description.")));
  await go(await ev("location.pathname"));
  await editorReady();
  rec("US1 saved values survive a refresh", (await value("service-title")) === "Web pages for beginners" && (await value("service-description")) === "Too short." && (await ev("document.title")) === "Edit service · BrightPath");
  const draftPage = await ev("location.pathname");
  await clickOn(`document.querySelector('button[aria-label="Account menu"]')`, "Account menu");
  await press("Sign Out", "header");
  const signedOut = await until(`!location.pathname.startsWith('/coach')`);
  await signIn("svcnew");
  await go(draftPage);
  await editorReady();
  rec("US1 saved values survive signing out and in again", signedOut && (await value("service-title")) === "Web pages for beginners" && (await value("service-description")) === "Too short.");

  await openDashboard();
  rec("US9 one draft completes the checklist item and the figure stays 0", (await item()).some((i) => i.startsWith("Create your first service Complete")) && /Published Services 0/.test(await strip()));
  await simulate("GET", "/api/v1/coach/dashboard", "answer", { status: 500, json: { message: "Server Error" } });
  await go("/coach/dashboard");
  await until(`!!document.querySelector('main [role=alert]')`);
  rec("US9 a failure (simulated) shows no number", /Published Services Not available/.test(await strip()), await strip());
  await restore();
}

async function us2() {
  // Continues as bt.svcnew.
  await go("/coach/services/new");
  await editorReady();
  await setText("service-title", "Preview me first");
  const before = Date.now();
  await press("Preview");
  const preview = (await heading("Preview of your changes")) && (await text());
  rec("US2 the editor preview shows unsaved input, marks missing items and saves nothing",
    preview.includes("Preview me first") && preview.includes("Price not added yet") && preview.includes("Description not added yet") && preview.includes("Uma Valdez") && preview.includes("Web development coach") && sent("POST", before).length === 0, preview);
  rec("US2 the preview has no email address, rating or booking action", !/@|\brating|\breviews?\b|request a session|book now/i.test(preview) && !(await ev(`[...document.querySelectorAll('article button, article a')].length`)));
  await press("Back to editing");
  await editorReady();
  rec("US2 returning to the editor keeps the input", (await value("service-title")) === "Preview me first");

  // Text typed into the skill field but not added.
  await setText("service-skills", "Not added yet");
  await press("Preview");
  await heading("Preview of your changes");
  await press("Back to editing");
  await editorReady();
  const typedKept = await value("service-skills");
  const skillError = () => until(`(() => { const f = document.getElementById('service-skills'); return f.getAttribute('aria-invalid') === 'true' && f.getAttribute('aria-describedby').split(' ').some(i => document.getElementById(i)?.textContent.includes("You typed “Not added yet” but haven't added it.")); })()`);
  await press("Save Draft");
  const refusedSave = await skillError();
  await press("Publish");
  rec("US2 a typed skill that was not added survives the preview and is neither dropped nor saved silently",
    typedKept === "Not added yet" && refusedSave && (await skillError()) && (await value("service-skills")) === "Not added yet" && sent("POST", before).length === 0, { typedKept, refusedSave });
  await setText("service-title", "");
  await press("Cancel");
  const asked = await dialog();
  await press("Stay", "dialog[open]");
  rec("US2 a typed skill alone counts as an unsaved change", asked && (await noDialog()) && (await value("service-skills")) === "Not added yet");
  await setText("service-skills", "");
  rec("US2 clearing the skill field clears its message", await until(`document.getElementById('service-skills').getAttribute('aria-invalid') !== 'true'`));
  await setText("service-title", "Preview me first");

  await press("Publish");
  rec("US2 an incomplete service is refused with every problem linked to its field",
    (await sees("This service can't be published yet. Nothing was saved.")) && (await ev(`document.querySelectorAll('main form [role=alert] li a').length`)) === 8 && sent("POST", before).length === 0, await ev(`document.querySelectorAll('main form [role=alert] li a').length`));

  await fillComplete("Web pages, published directly");
  await shot(`editor-${WIDTH}`);
  await press("Publish");
  await dialog();
  const copy = await dialogText();
  rec("US2 publishing asks for confirmation with the consequences, focus inside the dialog", copy.includes("Learners can't find or book services on BrightPath yet.") && copy.includes("doesn't allow paid bookings") && (await focusInDialog()), copy);
  await press("Cancel", "dialog[open]");
  rec("US2 cancelling the confirmation changes nothing", (await noDialog()) && sent("POST", before).length === 0 && (await value("service-title")) === "Web pages, published directly");
  await press("Publish");
  await dialog();
  await press("Publish", "dialog[open]");
  const opened = await heading("Service preview");
  await sees("Service published.");
  const page = await text();
  rec("US2 a new service is published directly, with an honest confirmation", opened && page.includes("Service published. Learners can't find or book services on BrightPath yet.") && page.includes("₱1,250.50"), page);
  const list = await listed("?status=published");
  rec("US2 exactly one Published service exists", list.meta.total === 1 && list.data[0].fields.price === "1250.50" && list.data[0].availability.ready === true, list.meta);
  await shot(`published-preview-${WIDTH}`);
  await go("/coach/dashboard");
  rec("US9 the figure counts the Published service", await until(`/Published Services\\s*1/.test(document.querySelector('section[aria-label=Overview]')?.innerText ?? '')`));

  await go("/coach/services/new");
  await editorReady();
  await fillComplete("Saved first, published later");
  await press("Save Draft");
  await until(`/\\/edit$/.test(location.pathname)`);
  await sees("Draft saved.");
  const stored = (await listed("?search=Saved%20first")).data[0];
  await press("Publish");
  await dialog();
  await press("Publish", "dialog[open]");
  const now = (await heading("Service preview")) && (await sees("Service published.")) && (await listed("?search=Saved%20first")).data;
  rec("US2 a complete saved Draft is published as the same service", stored.status === "draft" && now.length === 1 && now[0].id === stored.id && now[0].status === "published", now);
}

async function us3() {
  await signIn("svcedit");
  await openList();
  const id = await idOf("Published web basics");
  const edit = `/coach/services/${id}/edit`;
  await go(edit);
  await editorReady();
  rec("US3 a Published service has Save Changes and no Publish", (await has("Save Changes")) && !(await has("Publish")) && !(await has("Republish")));
  await press("Cancel");
  rec("US3 without changes, Cancel asks nothing", await at("/coach/services"));

  await go(edit);
  await editorReady();
  await setText("service-price", "800");
  await press("Save Changes");
  await sees("Changes saved.");
  const read = async () => (await api("GET", `${SERVICES}/${id}`)).json.data;
  rec("US3 a valid change applies at once and the status stays Published", (await read()).fields.price === "800.00" && (await read()).status === "published");
  rec("US3 the result is announced", await ev(`[...document.querySelectorAll('[role=status], [aria-live=polite]')].some(e => e.textContent.includes('Changes saved.'))`));
  rec("US3 focus moves to the result", await ev(`document.activeElement?.textContent.includes('Changes saved.')`));

  await setText("service-description", "");
  await setText("service-title", "Must not be saved");
  await press("Save Changes");
  rec("US3 removing mandatory information is refused and unpublishing first is explained", (await sees("unpublish it first")) && (await sees("Write a description.")) && (await read()).fields.title === "Published web basics");

  // Unsaved changes and in-application navigation.
  await press("Cancel");
  await dialog();
  const guard = await dialogText();
  rec("US3 refusals are announced and linked to their fields", await ev(`(() => { const d = document.getElementById('service-description'); return [...document.querySelectorAll('main [role=alert]')].some(e => e.textContent.includes('Write a description.')) && d.getAttribute('aria-invalid') === 'true' && d.getAttribute('aria-describedby').split(' ').some(i => document.getElementById(i)?.textContent.includes('Write a description.')); })()`));
  await press("Stay", "dialog[open]");
  rec("US3 Cancel with unsaved changes asks first, and Stay keeps the input", (await noDialog()) && guard.includes("You have unsaved changes") && (await value("service-title")) === "Must not be saved");
  await press("Cancel");
  await dialog();
  await press("Leave without saving", "dialog[open]");
  rec("US3 leaving without saving keeps the saved version", (await at("/coach/services")) && (await read()).fields.title === "Published web basics");

  await go(edit);
  await editorReady();
  await setText("service-price", "820");
  await press("Cancel");
  await dialog();
  await press("Save and exit", "dialog[open]");
  rec("US3 Save and exit saves, then leaves", (await at("/coach/services")) && (await read()).fields.price === "820.00");

  // A conflict between two tabs.
  await go(edit);
  await editorReady();
  const first = cur;
  const second = await newPage(first.contextId);
  await go(edit);
  await editorReady();
  await setText("service-title", "Saved in the second tab");
  await press("Save Changes");
  await sees("Changes saved.");
  await browser.send("Target.closeTarget", { targetId: second.targetId });
  cur = first;
  await browser.send("Target.activateTarget", { targetId: first.targetId });
  await setText("service-title", "Older tab input");
  await press("Save Changes");
  rec("US3 the older tab is refused, keeps its input and overwrites nothing", (await sees("This service was changed somewhere else.")) && (await value("service-title")) === "Older tab input" && (await read()).fields.title === "Saved in the second tab");
  await press("Load latest version");
  await dialog();
  await press("Keep my changes", "dialog[open]");
  rec("US3 loading the latest version asks before discarding, and the input can be kept", (await noDialog()) && (await value("service-title")) === "Older tab input");
  await press("Load latest version");
  await dialog();
  await press("Discard and load", "dialog[open]");
  await sees("The latest saved version is loaded.");
  rec("US3 the latest version can be loaded", (await value("service-title")) === "Saved in the second tab");

  // Best-effort protection outside the application (F002 FR-108). The harness accepts the browser's own prompt.
  await setText("service-title", "Lost on reload");
  let prompts = cur.dialogs;
  await send("Page.reload");
  await until(`document.getElementById('service-title')?.value === 'Saved in the second tab'`);
  rec("US3 a reload with unsaved changes prompts, and the saved version is intact", cur.dialogs === prompts + 1 && (await value("service-title")) === "Saved in the second tab" && (await read()).fields.title === "Saved in the second tab");
  await go("/coach/services");
  await go(edit);
  await editorReady();
  await setText("service-title", "Lost on Back");
  prompts = cur.dialogs;
  await ev(`history.back()`);
  await at("/coach/services");
  rec("US3 Back with unsaved changes prompts, and the saved version is intact", cur.dialogs === prompts + 1 && (await read()).fields.title === "Saved in the second tab");
  // Back between pages of the application is not intercepted (accepted limit, F002 D-TECH.11): nothing is saved by it.
  await cardPress("Saved in the second tab", "Edit");
  await editorReady();
  await setText("service-title", "Lost on client-side Back");
  await ev(`history.back()`);
  rec("US3 client-side Back is not intercepted, and the saved version is intact", (await at("/coach/services")) && (await read()).fields.title === "Saved in the second tab");
  await go(edit);
  await editorReady();

  // Failures keep the input.
  await setText("service-title", "Kept after a failure");
  await simulate("PATCH", `${SERVICES}/${id}`, "refuse");
  await press("Save Changes");
  const offline = (await sees("We couldn't confirm whether your service was saved.")) && (await value("service-title")) === "Kept after a failure";
  await restore();
  await press("Save Changes");
  rec("US3 after a connection failure (simulated) the input is kept and the retry saves", offline && (await sees("Changes saved.")) && (await read()).fields.title === "Kept after a failure");
  await setText("service-title", "Saved without an answer");
  await simulate("PATCH", `${SERVICES}/${id}`, "break");
  const patched = Date.now();
  await press("Save Changes");
  const honest = (await sees("We couldn't confirm whether your service was saved.")) && !(await text()).includes("nothing was changed");
  await sleep(500);
  const once = sent("PATCH", patched).length === 1;
  await restore();
  rec("US3 a server error (simulated) after the save claims nothing and is not repeated automatically", honest && once && (await read()).fields.title === "Saved without an answer", { honest, once });
  await setText("service-title", "Entered after no answer");
  await press("Save Changes");
  rec("US3 the next save says that the last attempt may have been saved", (await sees("This service has changed since you opened it.")) && (await sees("Your last attempt may have been saved after all.")) && (await value("service-title")) === "Entered after no answer");
  await press("Load latest version");
  await dialog();
  await press("Discard and load", "dialog[open]");
  await sees("The latest saved version is loaded.");
  await setText("service-title", "Kept after a failure");
  await press("Save Changes");
  await sees("Changes saved.");
  const dialogs = cur.dialogs;
  await go("/coach/services");
  rec("US3 after a save, leaving prompts nothing", cur.dialogs === dialogs);

  // Face-to-face to Online.
  await go(edit);
  await editorReady();
  await until(`document.getElementById('service-location-city')?.value === 'TEST-C1'`);
  await pill("Online");
  rec("US3 the editor says that saving Online removes the location", await sees("Saving this change removes the saved one."));
  await press("Preview");
  await heading("Preview of your changes");
  rec("US3 a preview does not change the saved location", (await read()).fields.location?.city?.name === "Sample City");
  await press("Back to editing");
  await editorReady();
  await press("Save Changes");
  await sees("Changes saved.");
  rec("US3 saving Online removes the location", (await read()).fields.location === null);
  await pill("Both");
  await until(`document.getElementById('service-location') && !document.getElementById('service-location').disabled`);
  await press("Save Changes");
  rec("US3 a Published service needs a location for Both", (await sees("Choose a province or area, and a city or municipality.")) && (await read()).fields.delivery_format === "online");
  await choose("service-location", "Mock Capital Region");
  await choose("service-location-city", "Placeholder City");
  await press("Save Changes");
  await sees("Changes saved.");
  rec("US3 the province and city are saved together", (await read()).fields.location?.city?.name === "Placeholder City" && (await read()).fields.location?.area?.name === "Mock Capital Region");

  // The shipped reference has no places yet.
  await simulate("GET", "/api/v1/coach/service-locations", "answer", { status: 200, json: { data: { edition: null, areas: [] } } });
  await go("/coach/services/new");
  await editorReady();
  await fillComplete("No places to choose from");
  await pill("Face-to-face");
  const none = "Locations can't be chosen yet. Choose Online, or keep this service unpublished until locations are available.";
  rec("US3 with no installed locations (simulated) the editor says what can be done", (await sees(none)) && (await sees("You can save a draft without a location.")));
  await press("Publish");
  await sees("This service can't be published yet. Nothing was saved.");
  const problem = `[...document.querySelectorAll('main form [role=alert] li a')].find(a => a.textContent === ${J(none)})`;
  await clickOn(problem, "the location problem");
  rec("US3 the problem is actionable and leads to the format, not to a disabled list", await until(`document.activeElement?.id === 'service-format' && document.getElementById('service-location').disabled`, 2000), await ev(`document.activeElement?.outerHTML.slice(0, 200) + ' | ' + ${main}.slice(0, 200)`));
  await pill("Online");
  await press("Publish");
  rec("US3 choosing Online then makes the service publishable", await dialog());
  await press("Cancel", "dialog[open]");
  await noDialog();
  await restore();

  await simulate("GET", "/api/v1/coach/service-locations", "answer", { status: 503, json: { message: "Locations can't be loaded right now. Please try again later." } });
  await go("/coach/services/new");
  await editorReady();
  await fillComplete("Places failed to load");
  await pill("Both");
  const unavailable = (await sees("We couldn't load the locations.")) && !(await text()).includes("Locations can't be chosen yet.");
  await press("Publish");
  await clickOn(`[...document.querySelectorAll('main form [role=alert] li a')].find(a => a.textContent.startsWith("Locations can't be checked right now."))`, "the location problem");
  const retryFocused = await ev(`document.activeElement?.textContent === 'Try again'`);
  await restore();
  await key("Enter");
  rec("US3 an unavailable location list (simulated) is not shown as empty, and can be loaded again", unavailable && retryFocused && (await until(`document.getElementById('service-location')?.disabled === false`)) && (await choose("service-location", "Testland Province")));
}

async function us4() {
  // Continues as bt.svcedit.
  const title = "Kept after a failure";
  await openList();
  rec("US4 a Published service offers Unpublish, not Archive", /Unpublish/.test(await cardText(title)) && !/Archive/.test(await cardText(title)), await cardText(title));
  await cardPress(title, "Preview");
  const explained = (await heading("Service preview")) && (await sees("To archive this service, unpublish it first.")) && !(await has("Archive"));
  const live = (await listed("?status=published")).data[0];
  const early = await api("POST", `${SERVICES}/${live.id}/archive`, { revision: live.revision });
  rec("US4 archiving a Published service is explained as not possible, and a direct request is refused", explained && early.status === 409 && (await listed("?status=published")).data[0].status === "published", { explained, early });
  await openList();
  await cardPress(title, "Unpublish");
  await dialog();
  rec("US4 unpublishing states its consequences", (await dialogText()).includes("The service and its details are kept."));
  await key("Escape");
  rec("US4 Escape cancels", (await noDialog()) && /Status:\s*Published|Published/.test(await cardText(title)) && (await listed("?status=published")).meta.total === 1);
  const unpublishing = await idOf(title);
  await cardPress(title, "Unpublish");
  await dialog();
  await simulate("POST", `${SERVICES}/${unpublishing}/unpublish`, "break");
  const posted = Date.now();
  await press("Unpublish", "dialog[open]");
  const unsure = (await sees("We couldn't confirm whether the service was unpublished. Check its status here before you try again.")) && !(await text()).includes("nothing was changed");
  rec("US4 a server error (simulated) after the change claims nothing, shows the real status and repeats nothing",
    unsure && (await until(`/Republish/.test((${card(title)})?.innerText ?? '')`)) && sent("POST", posted).length === 1, { unsure, posts: sent("POST", posted).length });
  await restore();
  await cardPress(title, "Republish");
  await dialog();
  await press("Republish", "dialog[open]");
  await sees("Service published.");
  await until(`/Unpublish/.test((${card(title)})?.innerText ?? '')`);
  await cardPress(title, "Unpublish");
  await dialog();
  await press("Unpublish", "dialog[open]");
  await sees("Service unpublished.");
  await until(`/Republish/.test((${card(title)})?.innerText ?? '')`);
  rec("US4 the service is Unpublished and can be republished or archived", /Unpublished/.test(await cardText(title)) && /Archive/.test(await cardText(title)));
  const id = await idOf(title);
  await go(`/coach/services/${id}/edit`);
  await editorReady();
  await setText("service-title", "Republished with changes");
  await press("Republish");
  await dialog();
  await press("Republish", "dialog[open]");
  await heading("Service preview");
  const after = (await api("GET", `${SERVICES}/${id}`)).json.data;
  rec("US4 republishing saves the changes and the status together", after.status === "published" && after.fields.title === "Republished with changes", after.status);

  await openList();
  await cardPress("Unpublished PHP practice", "Archive");
  await dialog();
  const warning = await dialogText();
  await press("Archive", "dialog[open]");
  await sees("Service archived.");
  rec("US4 archiving warns that it cannot be undone and removes the service from All", warning.includes("This can't be undone.") && (await until(`!(${card("Unpublished PHP practice")})`)));
  await clickOn(`[...document.querySelectorAll('[aria-label="Filter by status"] button')].find(b => b.textContent.startsWith('Archived'))`, "Archived filter");
  await until(`!!(${card("Unpublished PHP practice")})`);
  const archived = await cardText("Unpublished PHP practice");
  rec("US4 an Archived service offers only its preview", /Preview/.test(archived) && !/Edit|Publish\b|Republish|Archive\b/.test(archived.replace("Archived and read-only", "").replace(/^Archived$/gm, "")), archived);
  const gone = await idOf("Unpublished PHP practice", "archived");
  await go(`/coach/services/${gone}/edit`);
  rec("US4 an Archived service has no editor", await heading("This service is archived"));
  const { json } = await api("GET", `${SERVICES}/${gone}`);
  const direct = {
    edit: (await api("PATCH", `${SERVICES}/${gone}`, { revision: json.data.revision, fields: { title: "Changed after archiving" } })).status,
    publish: (await api("POST", `${SERVICES}/${gone}/publish`, { revision: json.data.revision })).status,
    unpublish: (await api("POST", `${SERVICES}/${gone}/unpublish`, { revision: json.data.revision })).status,
    archive: (await api("POST", `${SERVICES}/${gone}/archive`, { revision: json.data.revision })).status,
  };
  rec("US4 a direct edit, publication, unpublication and repeated archiving of an Archived service are refused, and it is unchanged",
    Object.values(direct).every((s) => s === 409) && J((await api("GET", `${SERVICES}/${gone}`)).json.data) === J(json.data), direct);

  await go("/coach/services");
  await listReady();
  rec("US4 an incomplete draft explains what is missing instead of offering Publish", /Some details needed for publishing are missing/.test(await cardText("Unfinished draft idea")) && !/\bPublish\b/.test(await cardText("Unfinished draft idea")));

  // Archived in another tab while being edited (a direct request stands for the other tab).
  const draft = await idOf("Unfinished draft idea");
  await go(`/coach/services/${draft}/edit`);
  await editorReady();
  await setText("service-title", "Edited after archiving");
  await press("Publish");
  rec("US4 the missing skills are linked to their field", await ev(`(() => { const f = document.getElementById('service-skills'); return f.getAttribute('aria-invalid') === 'true' && f.getAttribute('aria-describedby').split(' ').some(i => document.getElementById(i)?.textContent.includes('Add at least one skill or topic.')); })()`));
  await api("POST", `${SERVICES}/${draft}/archive`, { revision: 1 });
  await press("Save Draft");
  rec("US4 a service archived elsewhere is refused as read-only", (await sees("This service is archived, so it can't be changed.")) && (await sees("The service is now read-only")) && (await has("View the service")) && (await value("service-title")) === "Edited after archiving");

  // The Coach loses management while the editor is open: a real deactivation from another tab.
  await go(`/coach/services/${id}/edit`);
  await editorReady();
  await setText("service-title", "Kept after deactivation");
  const off = await api("POST", "/api/v1/coach/participation/deactivate", {});
  await press("Save Changes");
  rec("US6 a Coach deactivated while editing is refused, told why, and keeps the input", off.status === 200 && (await sees("Your Coach profile is deactivated.")) && (await sees("This isn't available for your Coach profile right now.")) && (await value("service-title")) === "Kept after deactivation" && (await api("GET", `${SERVICES}/${id}`)).json.data.fields.title === "Republished with changes", off);
}

async function us5() {
  await signIn("svcmany");
  const started = Date.now();
  await openList();
  rec("US5 200 services: the first page appears (SC-010)", (await ev(`document.querySelectorAll('ul[aria-label=Services] > li').length`)) === 12);
  time("SC-010 opening My Services with 200 services", started, 30, true);
  const filters = () => ev(`[...document.querySelectorAll('[aria-label="Filter by status"] button')].map(b => b.textContent.trim()).join(' ')`);
  const expected = "All (160) Draft (40) Published (80) Unpublished (40) Archived (40)";
  rec("US5 status counts come from the saved data", (await filters()) === expected, await filters());
  rec("US5 the number of matches is separate", await sees("160 services"));
  await shot(`many-services-${WIDTH}`);

  await setText("service-search", "GUITAR");
  const cards = `[...document.querySelectorAll('ul[aria-label=Services] > li')]`;
  rec("US5 search ignores case, and the counts stay the same", (await sees("80 services matching “GUITAR”")) && (await ev(`${cards}.length`)) === 12 && (await filters()) === expected && (await ev(`[...document.querySelectorAll('ul[aria-label=Services] h2')].every(h => h.textContent.startsWith('Guitar'))`)));
  await clickOn(`[...document.querySelectorAll('[aria-label="Filter by status"] button')].find(b => b.textContent.startsWith('Published'))`, "Published filter");
  rec("US5 a search stays within the chosen status", (await sees("40 services in Published matching “GUITAR”")) && (await ev(`${cards}.length === 12 && ${cards}.every(c => /^Guitar/.test(c.querySelector('h2').textContent) && /\\bPublished\\b/.test(c.innerText))`)) && (await filters()) === expected, await ev(`document.querySelector('main p[role=status]')?.textContent`));
  // The last of 200, found by its title from a fresh page and opened.
  const last = (await listed("?page=14")).data.at(-1).fields.title;
  const looking = Date.now();
  await openList();
  await setText("service-search", last);
  const found = await until(`document.querySelectorAll('ul[aria-label=Services] > li').length === 1 && !!(${card(last)})`);
  await cardPress(last, "Preview");
  const openedLast = found && (await heading("Service preview")) && (await sees(last));
  rec("US5 one service of 200 is found by its title and opened", openedLast, last);
  time("SC-010 finding and opening one of 200 services by title", looking, 30, openedLast);
  await openList();

  await setText("service-search", "no such title");
  await sees("No service title matches");
  await press("Clear search");
  rec("US5 no result is distinct from no services, and the search can be cleared", (await sees("160 services")) && (await ev(`document.activeElement?.id`)) === "service-search");

  const seen = [];
  for (let p = 1; p <= 14; p++) {
    await until(`${main}.includes('Page ${p} of 14')`);
    seen.push(...(await ev(`[...document.querySelectorAll('ul[aria-label=Services] h2')].map(h => h.textContent)`)));
    if (p < 14) await press("Next");
  }
  rec("US5 paging through equal update times repeats and skips nothing", seen.length === 160 && new Set(seen).size === 160, `${seen.length}/${new Set(seen).size}`);

  await simulate("GET", SERVICES, "answer", { status: 500, json: { message: "Server Error" } });
  await go("/coach/services");
  await sees("We couldn't load your services.");
  rec("US5 a failure (simulated) shows an error and no number or empty list", !/\(\d+\)|\d+ service|No services/.test(await text()) && (await has("Try again")), await text());
  await restore();
  await press("Try again");
  rec("US5 the retry loads the list", await sees("160 services"));
}

async function us6() {
  await signIn("svcother");
  const foreign = await idOf("Service of another Coach");
  await signIn("svcpaused");
  await openList();
  const published = await cardText("Paused published service");
  rec("US6 Paused: the status stays Published and the reason is separate", /Published/.test(published) && /Your Coach participation is paused\./.test(published));
  rec("US6 Paused: no Publish or Republish, with the reason", !/Republish/.test(await cardText("Paused unpublished service")) && (await sees("you can't publish them while it is paused")));
  await cardPress("Paused published service", "Edit");
  await editorReady();
  await setText("service-price", "640");
  await press("Save Changes");
  await sees("Changes saved.");
  const changed = (await listed("?search=Paused%20published")).data[0];
  rec("US3 a Paused Coach can save changes to a Published service, which stays Published", changed.fields.price === "640.00" && changed.status === "published" && changed.availability.ready === false, changed);
  await go("/coach/dashboard");
  rec("US9 a Paused Coach's Published service is still counted", await until(`/Published Services\\s*1/.test(document.querySelector('section[aria-label=Overview]')?.innerText ?? '')`));
  const unpublished = await idOf("Paused unpublished service");
  const refused = await api("POST", `${SERVICES}/${unpublished}/publish`, { revision: 1 });
  rec("US6 Paused: a direct publish request is refused with the reason", refused.status === 403 && /paused/.test(refused.json.message), refused);
  await go("/coach/services/new");
  await editorReady();
  await setText("service-title", "Draft while paused");
  await press("Save Draft");
  rec("US6 Paused: saving a draft works", (await sees("Draft saved.")) && !(await has("Publish")));

  await go(`/coach/services/${foreign}`);
  const notFound = await heading("Service not found");
  const title = await ev("document.title");
  const foreignText = await text();
  await go("/coach/services/01hzzzzzzzzzzzzzzzzzzzzzzz/edit");
  await heading("Service not found");
  rec("US6 US8 another Coach's service looks the same as a missing one, with an accurate title", notFound && title === "Service not found · BrightPath" && foreignText === (await text()) && !/prototype|sample|another Coach/i.test(foreignText), { title, foreignText });

  await signIn("svcold");
  await openList();
  rec("US6 an undeclared learning area is explained and the status stays Published", /Published/.test(await cardText("Undeclared area service")) && /no longer on your Coach profile/.test(await cardText("Undeclared area service")));
  rec("US6 an unsupported place is explained", /no longer supported/.test(await cardText("Unsupported place service")));
  rec("US6 a renamed place is not outdated", /Ready to offer/.test(await cardText("Renamed place service")), await cardText("Renamed place service"));
  // An Unpublished service with an undeclared area: neither the editor nor a direct request can republish it.
  const language = "Unpublished language lessons";
  const old = (await listed(`?search=${encodeURIComponent(language)}`)).data[0];
  const noOffer = !/Republish/.test(await cardText(language));
  await cardPress(language, "Edit");
  await editorReady();
  await setText("service-title", "Changed together with republishing");
  await press("Preview");
  rec("US6 the editor preview flags the undeclared area", (await heading("Preview of your changes")) && (await until(`!!document.querySelector('main article') && !document.querySelector('main form') && ${main}.includes('no longer on your Coach profile')`, 8000)), await text());
  await press("Back to editing");
  await editorReady();
  await press("Republish");
  const why = await until(`(document.querySelector('main form [role=alert]')?.innerText ?? '').includes('no longer on your Coach profile')`);
  const forced = await api("POST", `${SERVICES}/${old.id}/publish`, { revision: old.revision, fields: { title: "Changed together with republishing" } });
  const untouched = (await api("GET", `${SERVICES}/${old.id}`)).json.data;
  rec("US2 US4 republishing with an undeclared learning area is refused with the reason, and the saved details and status are unchanged",
    noOffer && why && (await value("service-title")) === "Changed together with republishing" && forced.status === 422 && untouched.status === "unpublished" && untouched.fields.title === language && untouched.revision === old.revision, { noOffer, why, forced });
  const asks = cur.dialogs;
  await go("/coach/services");
  rec("US3 leaving the page with the refused input still prompts", cur.dialogs === asks + 1);
  await listReady();

  await cardPress("Undeclared area service", "Edit");
  await editorReady();
  await setText("service-price", "900");
  await press("Save Changes");
  rec("US6 a Published service with an outdated area can't be saved unchanged", await until(`(document.querySelector('main form [role=alert]')?.innerText ?? '').includes('no longer on your Coach profile')`));
  await choose("service-area", "Technology");
  await press("Save Changes");
  await sees("Changes saved.");
  rec("US6 correcting the area makes the service ready without republishing", (await listed("?search=Undeclared")).data[0].availability.ready === true);
  await go("/coach/services");
  await listReady();
  await cardPress("Unsupported place service", "Edit");
  await editorReady();
  await sees("no longer supported");
  await setText("service-price", "950");
  await press("Save Draft");
  rec("US6 a draft keeps an outdated place with a warning", (await sees("Draft saved.")) && (await sees("This location is no longer supported.")) && (await listed("?search=Unsupported")).data[0].fields.price === "950.00");
  await press("Preview");
  rec("US6 the editor preview flags the outdated place", (await heading("Preview of your changes")) && (await until(`!!document.querySelector('main article') && !document.querySelector('main form') && ${main}.includes('This location is no longer supported.')`, 8000)), await text());

  for (const [name, words] of [["suspactive", "You can view your services, but you can't create or change them."], ["deactivated", "Your Coach profile is deactivated."], ["ineligible", "Coach features are currently unavailable."]]) {
    await signIn(name);
    await openList();
    const page = await text();
    const id = await idOf("Read-only service");
    const attempts = [await api("POST", SERVICES, { creation_key: "6f0f1c56-0000-4000-8000-000000000001", intent: "draft", fields: { title: "Refused" } }), await api("POST", `${SERVICES}/${id}/unpublish`, { revision: 1 })];
    rec(`US6 ${name}: services are readable with an explanation and no change is offered or accepted`,
      page.includes("Read-only service") && page.includes(words) && !(await has("Create Service")) && !(await has("Edit")) && !(await has("Unpublish")) && attempts.every((a) => a.status === 403), { page, attempts: attempts.map((a) => a.status) });
    await go(`/coach/services/${id}/edit`);
    rec(`US6 ${name}: the editor is an explanation`, await heading("You can't edit this service"));
  }

  await signIn("none");
  await go("/coach/services");
  rec("US6 an account without a Coach profile goes to onboarding and reads nothing", (await at("/coach/onboarding")) && (await api("GET", SERVICES)).status === 404);
  await newPage();
  await go("/coach/services");
  rec("US6 a guest goes to sign-in", await until(`location.pathname === '/login'`));
}

async function us7() {
  await signIn("svcrestr");
  await openList();
  const notice = "This service is restricted and currently unavailable.";
  const explanation = "Please remove the phone number from the description.";
  const withText = await cardText("Restricted with explanation");
  const without = await cardText("Restricted without explanation");
  rec("US7 the generic notice is shown, with the explanation only when authorized", withText.includes(notice) && withText.includes(explanation) && without.includes(notice) && !without.includes(explanation), { withText, without });
  rec("US7 other services are unaffected", /Ready to offer/.test(await cardText("Unrestricted neighbour")));
  const page = await text();
  const raw = J(await listed());
  rec("US7 no reason, actor or evidence reaches the page or the response", !/policy|evidence|actor|reason_category|restricted_at/i.test(page + raw.replace(/"reasons"/g, "")));
  rec("US7 Republish is not offered while restricted", !/Republish/.test(without));
  await go("/coach/dashboard");
  rec("US9 a restricted Published service is still counted", await until(`/Published Services\\s*2/.test(document.querySelector('section[aria-label=Overview]')?.innerText ?? '')`));
  const id = await idOf("Restricted without explanation");
  await go(`/coach/services/${id}/edit`);
  await editorReady();
  rec("US7 the editor explains that saving does not lift the restriction", (await sees("Saving changes doesn't remove the restriction.")) && !(await has("Republish")));
  await setText("service-title", "Corrected but restricted");
  await press("Save Changes");
  await sees("Changes saved.");
  const read = (await api("GET", `${SERVICES}/${id}`)).json.data;
  const refused = await api("POST", `${SERVICES}/${id}/publish`, { revision: read.revision });
  rec("US7 a corrected service is still restricted and a direct republish is refused", read.restriction !== null && refused.status === 403, refused.status);
  await go("/coach/services");
  await listReady();
  await cardPress("Corrected but restricted", "Archive");
  await dialog();
  await press("Archive", "dialog[open]");
  rec("US7 a restricted service can be archived", await sees("Service archived."));
}

const PROTOTYPE_ROUTES = ["/discover/coaches/andrea-villanueva", "/discover/coaches/andrea-villanueva/request", "/bookings", "/coach/bookings"];
const gone = `/404|not found|could not be found/i.test(document.body.innerText)`;

async function us8() {
  // As bt.svcrestr, on the production build: no prototype route or wording.
  for (const p of PROTOTYPE_ROUTES) {
    const since = Date.now();
    await go(p);
    // The streamed page, then the session check, then the result: read it once the signed-in shell is there.
    await until(`!!document.querySelector('nav[aria-label="Switch workspace"]')`);
    const absent = (await until(gone)) && ((await sleep(500)), await ev(gone));
    const shown = await ev(`document.body.innerText`);
    rec(`US8 ${p} is not available in a production build and reads no service`, absent && !/Andrea|Villanueva/.test(shown) && sent("GET", since).length === 0, shown.slice(0, 200).replaceAll("\n", " | "));
  }
  await openList();
  const own = await idOf("Unrestricted neighbour");
  const indexed = [];
  for (const p of ["/coach/services", "/coach/services/new", `/coach/services/${own}`, `/coach/services/${own}/edit`]) {
    await go(p);
    if (!(await until(`/noindex/.test(document.querySelector('meta[name=robots]')?.content ?? '')`, 3000))) indexed.push(p);
  }
  rec("US8 none of the four service pages is indexed", indexed.length === 0, indexed);
  rec("US8 nothing is written to browser storage", await ev(`localStorage.length === 0 && sessionStorage.length === 0`));
}

/** T049, on a development server only (see the header): the prototype setting off or on never changes the real services. */
async function prototypeSetting(on) {
  const name = on ? "PROTOTYPE ON" : "PROTOTYPE OFF";
  await signIn("svcedit");
  await openList();
  const nav = await ev(`[...document.querySelectorAll('aside a, nav a')].map(a => a.getAttribute('href'))`);
  const titles = (await listed()).data.map((s) => s.fields.title);
  const shown = await text();
  rec(`${name} My Services shows exactly the saved services`, titles.length === 3 && titles.every((t) => shown.includes(t)) && (await ev(`document.querySelectorAll('ul[aria-label=Services] > li').length`)) === 3, { titles });
  rec(`${name} the sidebar links My Services${on ? " and the prototype bookings" : " and no prototype"}`, nav.includes("/coach/services") && nav.includes("/coach/bookings") === on, nav);
  for (const p of ["/discover", ...PROTOTYPE_ROUTES]) {
    const since = Date.now();
    await go(p);
    const wanted = on || p === "/discover";
    await until(`!!document.querySelector('nav[aria-label="Switch workspace"]')`, 30_000);
    const settledPage = await until(wanted ? `!!document.querySelector('main h1')` : gone, 30_000);
    await sleep(500);
    const calls = requests.filter((r) => r.conn === cur && r.t >= since);
    const body = await ev(`document.body.innerText`);
    const state = { gone: await ev(gone), calls: calls.map((r) => `${r.method} ${r.path}`), leaked: titles.filter((t) => body.includes(t)) };
    rec(`${name} ${p} ${wanted ? "opens" : "does not exist"}, reads no service, sends no change and shows no saved service`,
      settledPage && state.gone === !wanted && !state.leaked.length && !calls.some((r) => r.method !== "GET" || r.path.startsWith(SERVICES)), state);
  }
  await go("/coach/services/new");
  rec(`${name} the real editor opens`, await editorReady());
}

async function view() {
  await signIn("svcold");
  const id = await idOf("Renamed place service");
  for (const width of [WIDTH]) {
    for (const [name, p, ready] of [
      ["list", "/coach/services", listReady],
      ["editor", `/coach/services/${id}/edit`, () => until(`document.getElementById('service-location')?.disabled === false`)],
      ["saved preview", `/coach/services/${id}`, () => heading("Service preview")],
      ["dashboard", "/coach/dashboard", dashboardReady],
    ]) {
      await go(p);
      await ready();
      await sleep(200);
      const a = await audit();
      rec(`VIEW ${width}px ${name}: no page overflow, named controls, labelled fields, one h1, unique ids`, clean(a), a);
      await shot(`${name.replace(" ", "-")}-${width}`);
    }
    await go("/coach/services/new");
    await editorReady();
    await press("Publish");
    await sleep(150);
    const a = await audit();
    rec(`VIEW ${width}px editor with errors`, clean(a), a);
    await shot(`editor-errors-${width}`);
  }
  // Motion: the control run proves that the measurement sees movement where it is allowed.
  const motion = async (setting) => {
    await send("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: setting }] });
    const seen = {};
    const during = async (name, steps) => {
      await ev(`(() => { window.__moving = []; window.__watch = true; (function look() { for (const a of document.getAnimations()) if (a.playState === 'running') { const w = (a.transitionProperty ?? a.animationName) + ' on ' + (a.effect?.target?.textContent ?? '').trim().slice(0, 24); if (!window.__moving.includes(w)) window.__moving.push(w); } if (window.__watch) requestAnimationFrame(look); })(); })()`);
      await steps();
      await sleep(400);
      seen[name] = await ev(`(window.__watch = false, window.__moving)`);
    };
    const hover = async (selector) => {
      for (const [x, y] of await ev(`[...document.querySelectorAll(${J(selector)})].filter(${VIS}).slice(0, 5).map(b => { const r = b.getBoundingClientRect(); return [r.x + r.width / 2, r.y + r.height / 2]; }).filter(([, y]) => y > 70 && y < 890)`)) {
        await send("Input.dispatchMouseEvent", { type: "mouseMoved", x, y });
        await sleep(100);
      }
    };
    await openList();
    await during("dialog", async () => {
      await cardPress("Renamed place service", "Unpublish");
      await dialog();
      await key("Escape");
      await noDialog();
    });
    await ev(`window.scrollTo(0, 0)`);
    await during("list", async () => {
      await hover('[aria-label="Filter by status"] button');
      await clickOn(`document.querySelectorAll('[aria-label="Filter by status"] button')[1]`, "Draft filter");
      await listReady();
    });
    await go(`/coach/services/${id}/edit`);
    await until(`document.getElementById('service-location')?.disabled === false`);
    await during("editor", async () => {
      await pill("Beginner");
      await hover("main form label");
      await setText("service-price", "960");
    });
    await openDashboard();
    await during("dashboard", () => hover("main a, main button"));
    return seen;
  };
  const allowed = await motion("no-preference");
  const reduced = await motion("reduce");
  rec("VIEW nothing animates with reduced motion in the list, a dialog, the editor and the dashboard, while the same steps animate without the setting",
    allowed.list.length > 0 && allowed.editor.length > 0 && Object.values(reduced).every((m) => m.length === 0), { reduced, allowed });
}

/** Leaving, staying and typing while a save is in flight. Each answer is held back after the server has processed the request. */
async function flight() {
  await signIn("svcother");
  const start = async (title) => {
    await openList();
    await press("Create Service");
    await at("/coach/services/new");
    await editorReady();
    await setText("service-title", title);
    await simulate("POST", SERVICES, "hold");
    await press("Save Draft");
  };
  const count = async (title) => (await listed(`?search=${encodeURIComponent(title)}`)).meta.total;
  const settled = async (p) => (await at(p)) && ((await sleep(1200)), await ev(`location.pathname === ${J(p)}`));

  await start("Saved, then left");
  await press("Cancel");
  await dialog();
  const words = await dialogText();
  rec("FLIGHT leaving during a save explains it and offers neither to discard nor to save again",
    words.includes("Your changes are being saved") && words.includes("the save may still go through") && words.includes("Leave now") && !/Leave without saving|Save and exit/.test(words) && (await ev(`document.activeElement?.textContent.trim()`)) === "Stay", words);
  await cur.release();
  rec("FLIGHT the navigation continues when the save finishes, and the editor never comes back", (await settled("/coach/services")) && (await noDialog()) && (await count("Saved, then left")) === 1, await ev("location.pathname"));
  await restore();

  await start("Left before the answer");
  await press("Cancel");
  await dialog();
  await press("Leave now", "dialog[open]");
  const leftAtOnce = await at("/coach/services");
  await cur.release();
  rec("FLIGHT Leave now leaves at once, and the late answer does not bring the Coach back", leftAtOnce && (await settled("/coach/services")) && (await count("Left before the answer")) === 1, await ev("location.pathname"));
  await restore();

  await start("Stayed for the answer");
  await press("Cancel");
  await dialog();
  await press("Stay", "dialog[open]");
  await noDialog();
  await ev(`(() => { window.__locked = false; new MutationObserver(() => { window.__locked ||= !!document.getElementById('service-title')?.closest('[inert]'); }).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['inert'] }); })()`);
  await cur.release();
  const locked = await until(`window.__locked === true`);
  rec("FLIGHT Stay keeps the editor, which locks its fields while it opens the saved draft", locked && (await until(`/\\/edit$/.test(location.pathname)`)) && (await sees("Draft saved.")) && (await count("Stayed for the answer")) === 1);
  await restore();

  await start("Typed before the answer");
  await setText("service-title", "Typed during the save");
  await setText("service-skills", "Half a skill");
  await cur.release();
  const newer = (await sees("What you entered while it was saving isn't saved yet.")) && (await value("service-title")) === "Typed during the save" && (await value("service-skills")) === "Half a skill";
  await restore();
  await setText("service-skills", "");
  await press("Save Draft");
  const reopened = await until(`/\\/edit$/.test(location.pathname)`);
  rec("FLIGHT input typed during the first save is kept, marked unsaved, and saved into the same service",
    newer && reopened && (await count("Typed before the answer")) === 0 && (await count("Typed during the save")) === 1, { newer, reopened });

  await start("Back during the save");
  await ev(`history.back()`);
  const back = await at("/coach/services");
  await cur.release();
  rec("FLIGHT browser Back during a save is not undone by the late answer", back && (await settled("/coach/services")) && (await count("Back during the save")) === 1, await ev("location.pathname"));
  await restore();

  await start("Back while the dialog waits");
  await press("Cancel");
  await dialog();
  await ev(`history.back()`);
  const dialogGone = (await at("/coach/services")) && (await noDialog());
  await cur.release();
  rec("FLIGHT browser Back while the dialog waits closes it, and the late answer navigates nowhere", dialogGone && (await settled("/coach/services")) && (await count("Back while the dialog waits")) === 1, { dialogGone });
  await restore();

  await start("No answer at all");
  await press("Cancel");
  await dialog();
  await cur.release(true);
  rec("FLIGHT when the save has no answer (simulated) the Coach stays, with the input and focus on the explanation",
    (await noDialog()) && (await sees("We couldn't confirm whether your service was saved.")) && (await until(`document.activeElement?.textContent.includes("We couldn't confirm")`)) && (await ev("location.pathname")) === "/coach/services/new" && (await value("service-title")) === "No answer at all");
  await restore();
  await press("Save Draft");
  rec("FLIGHT the retry after it finds the service that was already created", (await until(`/\\/edit$/.test(location.pathname)`)) && (await count("No answer at all")) === 1);

  // The same for an existing service.
  const id = await idOf("Stayed for the answer");
  const saved = async () => (await api("GET", `${SERVICES}/${id}`)).json.data;
  const edit = async (title) => {
    await go(`/coach/services/${id}/edit`);
    await editorReady();
    await setText("service-title", title);
    await simulate("PATCH", `${SERVICES}/${id}`, "hold");
    await press("Save Draft");
  };
  await edit("Edited, then left");
  await press("Cancel");
  await dialog();
  await cur.release();
  rec("FLIGHT leaving during an edit continues when it is saved", (await settled("/coach/services")) && (await saved()).fields.title === "Edited, then left");
  await restore();
  await edit("Edited, first part");
  await setText("service-title", "Edited, second part");
  await press("Cancel");
  await dialog();
  const newerWords = await dialogText();
  rec("FLIGHT with newer input the dialog says that it is not saved and would be lost", newerWords.includes("Your earlier changes are being saved") && newerWords.includes("isn't saved yet") && newerWords.includes("If you leave now, it is lost"), newerWords);
  await cur.release();
  const asks = await until(`document.querySelector('dialog[open]')?.innerText.includes('You have unsaved changes')`);
  rec("FLIGHT newer input turns the wait into the usual question", asks && (await saved()).fields.title === "Edited, first part" && (await value("service-title")) === "Edited, second part");
  await restore();
  await press("Save and exit", "dialog[open]");
  rec("FLIGHT which then saves the rest and leaves", (await at("/coach/services")) && (await saved()).fields.title === "Edited, second part");
}

/**
 * Keyboard-only controls (SC-011): no click, script focus or script value. Every control that Tab reaches is compared with
 * how it looked just before it had focus.
 */
function keyboard() {
  const hidden = [];
  let reached = 0;
  const look = `(e) => { const c = getComputedStyle(e.type === 'radio' ? e.closest('label') : e); const clear = c.outlineStyle === 'none' || c.outlineWidth === '0px' || /, 0\\)$|transparent/.test(c.outlineColor); return JSON.stringify([clear ? 'none' : [c.outlineWidth, c.outlineColor], c.boxShadow, c.borderColor]); }`;
  const tabTo = async (match, what, limit = 110) => {
    for (let i = 0; i < limit; i++) {
      await ev(`(() => { const look = ${look}; window.__before = new Map([...document.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')].filter(e => e !== document.activeElement && e.getClientRects().length).map(e => [e, look(e)])); })()`);
      await key("Tab");
      const s = await ev(`(() => {
        const look = ${look}; const e = document.activeElement; const before = window.__before?.get(e);
        return { compared: before !== undefined, same: before !== undefined && before === look(e) ? (e.id || e.textContent.trim().slice(0, 40) || e.tagName) : null, hit: !!(${match})(e) };
      })()`);
      if (s.compared) reached += 1;
      if (s.same) hidden.push(s.same);
      if (s.hit) return;
    }
    throw new Error(`not reachable with Tab: ${what}`);
  };
  const plain = `const t = (() => { const c = e.cloneNode(true); c.querySelectorAll?.('.sr-only').forEach(x => x.remove()); return c.textContent.trim(); })();`;
  const toButton = (label) => tabTo(`(e) => { ${plain} return /^(A|BUTTON)$/.test(e.tagName) && t === ${J(label)}; }`, label);
  const toField = (id) => tabTo(`(e) => e.id === ${J(id)}`, id);
  const onCard = (title, label) => tabTo(`(e) => { ${plain} return e.closest('li')?.querySelector('h2')?.textContent.trim() === ${J(title)} && t.startsWith(${J(label)}); }`, `${label} on the card`);
  const type = async (words) => {
    for (const c of words) await send("Input.dispatchKeyEvent", { type: "char", text: c });
    await sleep(40);
  };
  const typeahead = async (letter) => {
    await send("Input.dispatchKeyEvent", { type: "keyDown", key: letter, text: letter });
    await send("Input.dispatchKeyEvent", { type: "keyUp", key: letter });
    await sleep(60);
  };
  const radio = async (name, moves) => {
    await tabTo(`(e) => e.type === 'radio' && e.name === ${J(name)}`, name);
    await key(" ");
    for (let i = 0; i < moves; i++) await key("ArrowRight");
  };
  const confirm = async (label) => {
    await dialog();
    const inside = await focusInDialog();
    await toButton(label);
    await key("Enter");
    return inside;
  };
  const visible = (name) => rec(`${name} every control reached with Tab looks different with focus than just before`, reached > 0 && hidden.length === 0, { reached, hidden: [...new Set(hidden)] });
  return { tabTo, toButton, toField, onCard, type, typeahead, radio, confirm, visible };
}

/** Creating, previewing, publishing, editing and the lifecycle, unsaved changes, locations and a conflict, by keyboard. */
async function keys() {
  await signIn("svcother");
  await openList();
  const { toButton, toField, onCard, type, typeahead, radio, confirm, visible } = keyboard();

  const started = Date.now();
  await toButton("Create Service");
  await key("Enter");
  await at("/coach/services/new");
  await editorReady();
  await toField("service-title");
  await type("Made with the keyboard");
  await toField("service-area");
  await typeahead("t");
  const area = await ev(`document.getElementById('service-area').selectedOptions[0].textContent.trim()`);
  await toField("service-description");
  await type(DESCRIPTION);
  await toField("service-skills");
  await type("React");
  await key("Enter");
  await radio("service-level", 1);
  await toField("service-outcomes");
  await type("Publish a simple web page");
  await radio("service-format", 0);
  await radio("service-duration", 2);
  await toField("service-price");
  await type("1250.50");
  await toButton("Preview");
  await key("Enter");
  const previewed = (await heading("Preview of your changes")) && (await ev(`document.activeElement?.tagName`)) === "H1" && (await sees("Made with the keyboard"));
  rec("KEYS a complete service is entered and previewed with the keyboard alone, and focus moves to the preview", area === "Technology" && previewed, { area, previewed });
  await toButton("Publish");
  await key("Enter");
  const inside = await confirm("Publish");
  const published = (await heading("Service preview")) && (await sees("Service published."));
  rec("KEYS it is published through its confirmation, and focus moves to the result", inside && published && (await ev(`document.activeElement?.textContent.includes('Service published.')`)));
  time("SC-001 creating, previewing and publishing a complete service in one visit (prepared content, typed by the harness)", started, 600, published);

  const id = await ev(`location.pathname.split('/').pop()`);
  const read = async () => (await api("GET", `${SERVICES}/${id}`)).json.data;
  await toButton("Edit service");
  await key("Enter");
  await editorReady();
  await toField("service-title");
  await key("ArrowRight");
  await type(" only");
  await toButton("Save Changes");
  await key("Enter");
  await sees("Changes saved.");
  rec("KEYS it is edited with the keyboard", (await read()).fields.title.includes(" only") && (await read()).revision === 2, (await read()).fields.title);

  await toField("service-price");
  await type("0");
  await toButton("Cancel");
  await key("Enter");
  await dialog();
  await key("Escape");
  const stayed = (await noDialog()) && (await ev(`document.activeElement?.textContent.trim()`)) === "Cancel";
  await key("Enter");
  await confirm("Leave without saving");
  rec("KEYS the unsaved-changes question is answered with the keyboard, and focus returns after Escape", stayed && (await at("/coach/services")) && (await read()).revision === 2);

  await listReady();
  const title = (await read()).fields.title;
  await onCard(title, "Unpublish");
  await key("Enter");
  await confirm("Unpublish");
  const unpublished = (await sees("Service unpublished.")) && (await read()).status === "unpublished";
  await until(`/Republish/.test((${card(title)})?.innerText ?? '')`);
  await onCard(title, "Republish");
  await key("Enter");
  await confirm("Republish");
  const republished = (await sees("Service published.")) && (await read()).status === "published";
  await until(`/Unpublish/.test((${card(title)})?.innerText ?? '')`);
  await onCard(title, "Unpublish");
  await key("Enter");
  await confirm("Unpublish");
  await sees("Service unpublished.");
  await until(`/Archive/.test((${card(title)})?.innerText ?? '')`);
  await onCard(title, "Archive");
  await key("Enter");
  await confirm("Archive");
  rec("KEYS it is unpublished, republished and archived from the list with the keyboard", unpublished && republished && (await sees("Service archived.")) && (await read()).status === "archived", { unpublished, republished });

  // Both formats: the province and city lists.
  await toButton("Create Service");
  await key("Enter");
  await editorReady();
  await toField("service-title");
  await type("Keyboard, both formats");
  await radio("service-format", 2);
  await until(`document.getElementById('service-location')?.disabled === false`);
  await toField("service-location");
  await typeahead("t");
  await toField("service-location-city");
  await typeahead("s");
  await toButton("Save Draft");
  await key("Enter");
  await until(`/\\/edit$/.test(location.pathname)`);
  await sees("Draft saved.");
  const both = await idOf("Keyboard, both formats");
  const saved = async () => (await api("GET", `${SERVICES}/${both}`)).json.data;
  const place = (await saved()).fields;
  rec("KEYS a province and city are chosen and saved with the keyboard", place.delivery_format === "both" && place.location?.area?.name === "Testland Province" && place.location?.city?.name === "Sample City", place);

  // Stay, then Save and exit.
  await toField("service-title");
  await key("ArrowRight");
  await type(" kept");
  await toButton("Cancel");
  await key("Enter");
  await confirm("Stay");
  const still = (await noDialog()) && (await value("service-title")) === "Keyboard, both formats kept" && (await ev(`document.activeElement?.textContent.trim()`)) === "Cancel";
  await key("Enter");
  await confirm("Save and exit");
  rec("KEYS Stay returns to the input, and Save and exit saves and leaves, with the keyboard", still && (await at("/coach/services")) && (await saved()).fields.title === "Keyboard, both formats kept", { still });

  // A conflict: a direct request stands for the other tab.
  await listReady();
  await onCard("Keyboard, both formats kept", "Edit");
  await key("Enter");
  await editorReady();
  const other = await api("PATCH", `${SERVICES}/${both}`, { revision: (await saved()).revision, fields: { title: "Changed elsewhere" } });
  await toField("service-title");
  await key("ArrowRight");
  await type(" here");
  await toButton("Save Draft");
  await key("Enter");
  const conflict = await sees("This service was changed somewhere else.");
  await toButton("Load latest version");
  await key("Enter");
  await confirm("Keep my changes");
  const mine = (await noDialog()) && (await value("service-title")) === "Keyboard, both formats kept here";
  await toButton("Load latest version");
  await key("Enter");
  await confirm("Discard and load");
  rec("KEYS a conflict is resolved with the keyboard, keeping the input until it is discarded", other.status === 200 && conflict && mine && (await sees("The latest saved version is loaded.")) && (await value("service-title")) === "Changed elsewhere", { conflict, mine });
  visible("KEYS");
}

/** Searching, filtering and paging a long list with the keyboard alone. Reads only. */
async function keylist() {
  await signIn("svcmany");
  await openList();
  const { tabTo, toButton, toField, type, visible } = keyboard();
  await tabTo(`(e) => e.tagName === 'BUTTON' && e.textContent.startsWith('Published')`, "Published filter");
  await key("Enter");
  const filtered = (await sees("80 services in Published")) && (await ev(`document.activeElement?.getAttribute('aria-pressed')`)) === "true";
  await toButton("Next");
  await key("Enter");
  const second = (await sees("Page 2 of 7")) && (await ev(`document.activeElement?.tagName`)) === "H1";
  await toButton("Previous");
  await key("Enter");
  rec("KEYS a long list is filtered and paged with the keyboard, and focus moves to the top of the new page", filtered && second && (await sees("Page 1 of 7")), { filtered, second });
  await toField("service-search");
  await type("no such title");
  const none = await sees("No service title matches");
  await toButton("Clear search");
  await key("Enter");
  const cleared = (await sees("80 services in Published")) && (await ev(`document.activeElement?.id`)) === "service-search";
  await type("guitar");
  rec("KEYS a list is searched, and the search cleared, with the keyboard", none && cleared && (await sees("40 services in Published matching “guitar”")), { none, cleared });
  visible("KEYS in a list");
}

// ---------------------------------------------------------------- run

const edge = spawn(BROWSER, ["--headless=new", "--remote-debugging-port=0", `--user-data-dir=${PROFILE}`, "--no-first-run", "--no-default-browser-check", "--disable-extensions", "--disable-sync", "--disable-background-networking", "about:blank"], { stdio: "ignore" });
let failed = false;
try {
  const file = path.join(PROFILE, "DevToolsActivePort");
  for (let i = 0; i < 200 && !fs.existsSync(file); i++) await sleep(100);
  await sleep(200);
  const [p, wsPath] = fs.readFileSync(file, "utf8").trim().split("\n");
  port = Number(p);
  browser = await new Conn(`ws://127.0.0.1:${port}${wsPath.trim()}`).open();
  const only = option("only", "VERIFY_ONLY").split(",").filter(Boolean);
  const journeys = { us1: us1and9, us2, us3, us4, us5, us6, us7, us8, view, flight, keys, keylist, "prototype-off": () => prototypeSetting(false), "prototype-on": () => prototypeSetting(true) };
  const unknown = only.filter((name) => !(name in journeys));
  if (unknown.length) throw new Error(`unknown journey: ${unknown.join(", ")}`);
  for (const [name, journey] of Object.entries(journeys)) {
    if (only.length ? !only.includes(name) : name.startsWith("prototype")) continue;
    try {
      await journey();
    } catch (error) {
      rec(`${name.toUpperCase()} journey completed`, false, `${error.message} at ${await ev("location.pathname").catch(() => "?")}`);
      if (SHOTS) await shot(`error-${name}`).catch(() => {});
    }
  }
  rec(`ALL no page was wider than ${WIDTH} px after any step`, widest.px <= 0, widest);
  const unexpected = consoleErrors.filter((e) => !/Failed to load resource|net::ERR/.test(e));
  rec("ALL no page errors or console errors", unexpected.length === 0, unexpected.slice(0, 3));
} catch (error) {
  console.error(`Could not run: ${error.message}`);
  failed = true;
} finally {
  const exited = new Promise((resolve) => edge.once("exit", resolve));
  await browser?.send("Browser.close").catch(() => {});
  await Promise.race([exited, sleep(5000)]);
  if (edge.exitCode === null) edge.kill();
  await sleep(300);
  try {
    fs.rmSync(PROFILE, { recursive: true, force: true, maxRetries: 10, retryDelay: 300 });
  } catch {
    console.error(`The temporary browser profile is still in use and was left behind: ${PROFILE}`);
  }
}
const bad = results.filter((r) => !r.pass).length;
console.log(`\n${results.length - bad} passed, ${bad} failed, ${results.length} assertions.`);
process.exit(failed ? 2 : bad ? 1 : 0);
