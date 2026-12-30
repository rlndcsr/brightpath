// Tests of the test-only mail catcher, with Node's own test runner (no framework). From frontend/:
//
//   node --test scripts/mail-catcher.test.mjs
//
// Most tests use free ports. The process tests need 1026 and 8026, so stop the browser-test environment first.

import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import http from "node:http";
import net from "node:net";
import path from "node:path";
import { after, before, describe, test } from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";
import { LIMITS, startMailCatcher, startRefusal } from "./mail-catcher.mjs";

const SCRIPT = path.join(path.dirname(fileURLToPath(import.meta.url)), "mail-catcher.mjs");
const MODULES = path.join(path.dirname(SCRIPT), "..", "node_modules");
const FROM = "no-reply@brightpath.test";
const TO = "ana@browser-test.example";

/** A plain SMTP client: sends one command at a time and returns each reply. */
async function connect(port) {
  const socket = net.connect({ host: "127.0.0.1", port });
  let buffer = "";
  let closed = false;
  const waiting = [];
  const settle = () => {
    const end = /^\d{3} .*\r\n/m.exec(buffer);
    if (end && waiting.length) {
      const reply = buffer.slice(0, end.index + end[0].length);
      buffer = buffer.slice(end.index + end[0].length);
      waiting.shift()(reply);
    } else if (closed) while (waiting.length) waiting.shift()("closed");
  };
  socket.on("data", (d) => ((buffer += d), settle()));
  socket.on("error", () => {});
  socket.on("close", () => ((closed = true), settle()));
  const reply = () => new Promise((resolve) => (waiting.push(resolve), settle()));
  const say = (line) => (socket.write(`${line}\r\n`), reply());
  return { socket, say, reply, greeting: await reply() };
}
async function deliver(port, raw, { from = FROM, to = [TO] } = {}) {
  const c = await connect(port);
  await c.say("EHLO test");
  const replies = [await c.say(`MAIL FROM:<${from}>`)];
  for (const address of to) replies.push(await c.say(`RCPT TO:<${address}>`));
  replies.push(await c.say("DATA"));
  if (replies.at(-1).startsWith("354")) replies.push(await c.say(`${raw.replace(/^\./gm, "..")}\r\n.`));
  c.socket.destroy();
  return replies;
}
const head = (type) => `From: BrightPath <${FROM}>\r\nTo: Ana <${TO}>\r\nSubject: =?utf-8?Q?Verify_your_email_address_|_BrightPath?=\r\nMIME-Version: 1.0\r\nContent-Type: ${type}\r\n`;
const LINK = `http://127.0.0.1:3001/verify-email#token=${"Ab3_-".repeat(8)}xyz`;
const QP = LINK.replace("=", "=3D").replace("verify-email", "verify-=\r\nemail");
const MULTIPART = `${head('multipart/alternative; boundary="b"')}\r\n--b\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nMabuhay, Pe=C3=B1a\r\n${QP}\r\n.\r\n--b\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n${Buffer.from(`<p>Peña <a href="${LINK}">Verify</a></p>`).toString("base64")}\r\n--b--`;
const PLAIN = `${head("text/plain; charset=utf-8")}\r\nHello`;

const api = (port, target, init) => fetch(`http://127.0.0.1:${port}${target}`, init);
const search = async (port, address = TO) => (await (await api(port, `/api/v1/search?query=${encodeURIComponent(`to:"${address}"`)}&limit=200`)).json()).messages;
const read = async (port, id) => (await api(port, `/api/v1/message/${id}`)).json();
const remove = (port, ids) => api(port, "/api/v1/messages", { method: "DELETE", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ IDs: ids }) });
/** Runs `body` with an own catcher, always stopped afterwards. */
async function withCatcher(limits, body) {
  const catcher = await startMailCatcher({ smtpPort: 0, httpPort: 0, limits });
  try {
    await body(catcher);
  } finally {
    await catcher.stop();
  }
}
const refusesConnection = (host, port) =>
  new Promise((resolve) => {
    const s = net.connect({ host, port, timeout: 1500 });
    const done = (refused) => (s.destroy(), resolve(refused));
    s.once("connect", () => done(false)).once("error", () => done(true)).once("timeout", () => done(true));
  });

describe("capture and API", () => {
  let c;
  before(async () => (c = await startMailCatcher({ smtpPort: 0, httpPort: 0 })));
  after(() => c.stop());

  test("a multipart message is captured whole and decoded", async () => {
    assert.match((await deliver(c.smtpPort, MULTIPART)).at(-1), /^250/);
    const [found] = await search(c.httpPort);
    const m = await read(c.httpPort, found.ID);
    assert.deepEqual(m.From, { Name: "BrightPath", Address: FROM });
    assert.deepEqual(m.To, [{ Name: "Ana", Address: TO }]);
    assert.equal(m.Subject, "Verify your email address | BrightPath");
    assert.ok(m.Text.includes("Mabuhay, Peña") && m.Text.includes(LINK) && m.Text.includes("\n."), "decoded text, soft line break, dot line");
    assert.ok(m.HTML.includes(`href="${LINK}"`) && m.HTML.includes("Peña"));
    assert.deepEqual(m.Structure, { type: "multipart/alternative", parts: [{ type: "text/plain" }, { type: "text/html" }] });
    assert.deepEqual([m.Attachments, m.Cc, m.Bcc], [[], [], []]);
    const raw = await (await api(c.httpPort, `/api/v1/message/${found.ID}/raw`)).text();
    assert.ok(raw.endsWith(MULTIPART + "\r\n") || raw.endsWith(MULTIPART), "the raw message is byte for byte what was sent");
    assert.equal((await (await remove(c.httpPort, [found.ID])).json()).deleted, 1);
    assert.equal((await search(c.httpPort)).length, 0);
    assert.equal((await api(c.httpPort, `/api/v1/message/${found.ID}`)).status, 404);
  });

  test("a missing part is never invented from the other one", async () => {
    await deliver(c.smtpPort, `${head('multipart/alternative; boundary="b"')}\r\n--b\r\nContent-Type: text/html\r\n\r\n<p>Only HTML</p>\r\n--b--`);
    await deliver(c.smtpPort, PLAIN);
    const [plain, html] = await Promise.all((await search(c.httpPort)).map((m) => read(c.httpPort, m.ID)));
    assert.equal(html.Text, "");
    assert.ok(html.HTML.includes("Only HTML"));
    assert.equal(plain.HTML, "");
    await remove(c.httpPort, [plain.ID, html.ID]);
  });

  test("attachments and hidden recipients are reported", async () => {
    await deliver(c.smtpPort, `${head('multipart/mixed; boundary="b"')}\r\n--b\r\nContent-Type: text/plain\r\n\r\nHi\r\n--b\r\nContent-Type: text/plain\r\nContent-Disposition: attachment\r\n\r\nfile\r\n--b--`, { to: [TO, "hidden@browser-test.example"] });
    const [found] = await search(c.httpPort, "hidden@browser-test.example");
    const m = await read(c.httpPort, found.ID);
    assert.equal(m.Attachments.length, 1);
    assert.ok(!m.Text.includes("file"));
    assert.deepEqual(m.Bcc, [{ Name: "", Address: "hidden@browser-test.example" }]);
    await remove(c.httpPort, [m.ID]);
  });

  test("copy recipients, inline files and the second fictional domain are reported", async () => {
    const other = "ben@example.com";
    const raw = `${head('multipart/related; boundary="b"').replace("Subject:", `Cc: <${other}>\r\nSubject:`)}\r\n--b\r\nContent-Type: text/html\r\n\r\n<p>Hi</p>\r\n--b\r\nContent-Type: image/png\r\nContent-Disposition: inline\r\nContent-Transfer-Encoding: base64\r\n\r\niVBORw0K\r\n--b--`;
    assert.match((await deliver(c.smtpPort, raw, { to: [TO, other] })).at(-1), /^250/);
    const [found] = await search(c.httpPort, other);
    const m = await read(c.httpPort, found.ID);
    assert.deepEqual(m.Cc, [{ Name: "", Address: other }]);
    assert.deepEqual(m.Bcc, []);
    assert.deepEqual(m.Attachments.map((a) => a.ContentType), ["image/png"]);
    await remove(c.httpPort, [m.ID]);
  });

  test("search is exact, newest first, and messages have distinct times", async () => {
    for (const to of [TO, TO, `x${TO}`]) await deliver(c.smtpPort, PLAIN.replace(`<${TO}>`, `<${to}>`), { to: [to] });
    const mine = await search(c.httpPort, TO.toUpperCase());
    assert.equal(mine.length, 2);
    assert.ok(new Date(mine[0].Created) > new Date(mine[1].Created));
    const newest = (await (await api(c.httpPort, "/api/v1/messages?limit=1")).json()).messages;
    assert.equal(newest.length, 1);
    assert.deepEqual(newest[0].To.map((p) => p.Address), [`x${TO}`], "the limit keeps the newest message");
    await remove(c.httpPort, [...mine, ...(await search(c.httpPort, `x${TO}`))].map((m) => m.ID));
  });

  test("other senders and every recipient outside the fictional domains are refused", async () => {
    assert.match((await deliver(c.smtpPort, PLAIN, { from: "someone@brightpath.test" }))[0], /^550/);
    for (const to of ["ana@gmail.com", "ana@browser-test.example.com", "ana@sub.browser-test.example", "ana@localhost", "a%b@browser-test.example", '"a b"@browser-test.example']) {
      assert.match((await deliver(c.smtpPort, PLAIN, { to: [to] }))[1], /^5\d\d/, to);
    }
    assert.equal((await (await api(c.httpPort, "/api/v1/messages?limit=200")).json()).total, 0);
  });

  test("AUTH, STARTTLS and relay extensions are not available", async () => {
    const s = await connect(c.smtpPort);
    assert.doesNotMatch(await s.say("EHLO test"), /AUTH|STARTTLS|XCLIENT|XFORWARD/);
    for (const line of ["AUTH PLAIN AGEAYg==", "STARTTLS", "XCLIENT ADDR=10.0.0.1", "VRFY ana", "ETRN example.com"]) assert.match(await s.say(line), /^(5\d\d|252)/, line);
    s.socket.destroy();
  });

  test("web pages, other host names and unknown requests are refused", async () => {
    const raw = (headers, method = "GET", target = "/api/v1/messages") =>
      new Promise((resolve, reject) => {
        http.request({ host: "127.0.0.1", port: c.httpPort, path: target, method, headers }, (r) => (r.resume(), resolve(r))).once("error", reject).end();
      });
    assert.equal((await raw({ Host: `rebind.example:${c.httpPort}` })).statusCode, 403);
    assert.equal((await raw({ Origin: "http://127.0.0.1:3001" })).statusCode, 403);
    assert.equal((await raw({ "Sec-Fetch-Site": "cross-site" })).statusCode, 403);
    const ok = await raw({});
    assert.equal(ok.statusCode, 200);
    assert.equal(ok.headers["access-control-allow-origin"], undefined);
    for (const [method, target, status] of [["POST", "/api/v1/send", 404], ["GET", "/", 404], ["GET", "/api/v1/search?query=is:unread", 400], ["GET", "/api/v1/messages?limit=x", 400], ["DELETE", "/api/v1/messages", 400]]) {
      assert.equal((await raw({}, method, target)).statusCode, status, `${method} ${target}`);
    }
    assert.equal((await remove(c.httpPort, [])).status, 400, "an empty list does not delete everything");
    assert.ok([400, 413].includes(await remove(c.httpPort, ["x".repeat(LIMITS.requestBytes)]).then((r) => r.status, () => 413)));
  });

  test("both listeners are on 127.0.0.1 only", async () => {
    for (const port of [c.smtpPort, c.httpPort]) {
      assert.equal(await refusesConnection("127.0.0.1", port), false);
      for (const host of ["::1", "127.0.0.2"]) assert.equal(await refusesConnection(host, port), true, host);
    }
  });
});

describe("limits", () => {
  test("too large a message is refused, announced or not, and an endless one is cut off", () =>
    withCatcher({ messageBytes: 4096 }, async (c) => {
      const s = await connect(c.smtpPort);
      await s.say("EHLO test");
      assert.match(await s.say(`MAIL FROM:<${FROM}> SIZE=5000`), /^552/);
      s.socket.destroy();
      const lines = (bytes) => `${PLAIN}\r\n${`${"x".repeat(70)}\r\n`.repeat(bytes / 72)}`;
      assert.match((await deliver(c.smtpPort, lines(5000))).at(-1), /^552/);
      assert.equal((await deliver(c.smtpPort, lines(500_000))).at(-1), "closed");
      assert.equal((await search(c.httpPort)).length, 0);
      assert.match((await deliver(c.smtpPort, PLAIN)).at(-1), /^250/, "it still works afterwards");
    }));

  test("message count, total size and recipients are bounded, and deleting makes room", async () => {
    await withCatcher({ messages: 2, recipients: 2 }, async (c) => {
      for (let i = 0; i < 2; i++) await deliver(c.smtpPort, PLAIN);
      assert.match((await deliver(c.smtpPort, PLAIN))[0], /^452/);
      await remove(c.httpPort, [(await search(c.httpPort))[0].ID]);
      assert.match((await deliver(c.smtpPort, PLAIN)).at(-1), /^250/);
      await remove(c.httpPort, [(await search(c.httpPort))[0].ID]);
      assert.match((await deliver(c.smtpPort, PLAIN, { to: ["a", "b", "c"].map((n) => `${n}@browser-test.example`) }))[3], /^452/);
    });
    await withCatcher({ totalBytes: PLAIN.length + 10 }, async (c) => {
      assert.match((await deliver(c.smtpPort, PLAIN)).at(-1), /^250/);
      assert.match((await deliver(c.smtpPort, PLAIN)).at(-1), /^452/);
      assert.equal((await search(c.httpPort)).length, 1);
    });
  });

  test("connections, idle time, session time and command length are bounded", () =>
    withCatcher({ smtpClients: 2, idleMs: 700, sessionMs: 1500 }, async (c) => {
      const open = [await connect(c.smtpPort), await connect(c.smtpPort)];
      assert.match((await connect(c.smtpPort)).greeting, /^421/);
      const opened = Date.now();
      assert.match(await open[0].reply(), /^421|closed/, "idle");
      assert.ok(Date.now() - opened < 1200, "ended by the idle limit, before the session limit");
      const started = Date.now();
      const busy = await connect(c.smtpPort);
      while ((await busy.say("NOOP")) !== "closed" && Date.now() - started < 5000) await new Promise((r) => setTimeout(r, 200));
      assert.ok(Date.now() - started < 3000, "a busy session ends too");
      const long = await connect(c.smtpPort);
      long.socket.write("x".repeat(100_000));
      assert.match(await long.reply(), /^421 .*too long/i); // the text, as the idle limit also answers 421
      open[1].socket.destroy();
    }));

  test("too deeply nested parts and too large headers are refused", () =>
    withCatcher({}, async (c) => {
      let nested = "Content-Type: text/plain\r\n\r\nx";
      for (let i = 0; i < 15; i++) nested = `Content-Type: multipart/mixed; boundary="n${i}"\r\n\r\n--n${i}\r\n${nested}\r\n--n${i}--`;
      assert.match((await deliver(c.smtpPort, `From: <${FROM}>\r\n${nested}`)).at(-1), /^554/);
      const headers = `X-Filler: ${"y".repeat(900)}\r\n`.repeat(80);
      assert.match((await deliver(c.smtpPort, `${headers}${PLAIN}`)).at(-1), /^554/);
      assert.equal((await search(c.httpPort)).length, 0);
    }));

  test("a message with too many parts is refused", () =>
    withCatcher({}, async (c) => {
      const parts = "--b\r\nContent-Type: text/plain\r\n\r\nx\r\n".repeat(80);
      assert.match((await deliver(c.smtpPort, `${head('multipart/mixed; boundary="b"')}\r\n${parts}--b--`)).at(-1), /^554/);
      assert.equal((await search(c.httpPort)).length, 0);
    }));
});

describe("process", () => {
  const ENV = { SystemRoot: process.env.SystemRoot ?? "", BRIGHTPATH_BROWSER_TEST: "true" };
  const FLAGS = ["--permission", "--no-experimental-sqlite", `--allow-fs-read=${SCRIPT}`, `--allow-fs-read=${path.resolve(MODULES)}`];
  function run(args, env = ENV) {
    const child = spawn(process.execPath, args, { env, windowsHide: true });
    let output = "";
    for (const s of [child.stdout, child.stderr]) s.on("data", (d) => (output += d));
    const exit = new Promise((resolve) => child.once("exit", resolve));
    const ready = Promise.race([exit, new Promise((resolve) => child.stdout.once("data", () => resolve("ready")))]);
    return { child, exit, ready, output: () => output };
  }

  test("every start condition is needed", () => {
    const sandbox = { has: () => false };
    const good = { BRIGHTPATH_BROWSER_TEST: "true" };
    assert.equal(startRefusal(["--run"], good, sandbox, false), null);
    assert.match(startRefusal(["--run"], good, sandbox, true), /sqlite/);
    for (const [argv, env, permission] of [
      [[], good, sandbox],
      [["--run", "--port=25"], good, sandbox],
      [["--run"], {}, sandbox],
      [["--run"], { ...good, NODE_ENV: "production" }, sandbox],
      [["--run"], { ...good, APP_ENV: "production" }, sandbox],
      [["--run"], { ...good, DB_PASSWORD: "x" }, sandbox],
      [["--run"], { ...good, APP_KEY: "x" }, sandbox],
      [["--run"], { ...good, NODE_OPTIONS: "--inspect" }, sandbox],
      [["--run"], good, undefined],
      [["--run"], good, { has: (scope) => scope === "fs.write" }],
      [["--run"], good, { has: (scope) => scope === "child" }],
      [["--run"], good, { has: (scope) => scope === "worker" }],
    ]) assert.equal(typeof startRefusal(argv, env, permission, false), "string", JSON.stringify([argv, env]));
  });

  test("outside the sandbox the process refuses to start", async () => {
    const p = run([SCRIPT, "--run"]);
    assert.equal(await p.exit, 1);
    assert.match(p.output(), /sandbox is not active/);
  });

  test("it serves the fixed ports, logs no content, refuses a second copy, and leaves nothing behind", async () => {
    for (const port of [1026, 8026]) assert.equal(await refusesConnection("127.0.0.1", port), true, `port ${port} must be free: stop the browser-test environment`);
    const p = run([...FLAGS, SCRIPT, "--run"]);
    try {
      assert.equal(await p.ready, "ready", p.output());
      assert.match((await deliver(1026, MULTIPART)).at(-1), /^250/);
      await deliver(1026, PLAIN, { to: ["someone@gmail.com"] });
      const second = run([...FLAGS, SCRIPT, "--run"]);
      assert.equal(await second.exit, 1);
      assert.match(second.output(), /could not listen \(EADDRINUSE\)/);
      assert.equal((await search(8026)).length, 1, "the first copy is unaffected");
    } finally {
      p.child.kill();
      await p.exit;
    }
    assert.equal(p.output().trim().split("\n").length, 1, "one line of output");
    assert.doesNotMatch(p.output(), /token|browser-test\.example|gmail/);
    for (const port of [1026, 8026]) assert.equal(await refusesConnection("127.0.0.1", port), true, "the port is closed, so delivery fails");
  });

  test("the outbound barrier stops TCP, HTTP, UDP and name lookups", async () => {
    const code = `
      import { blockOutbound } from ${JSON.stringify(pathToFileURL(SCRIPT).href)};
      import net, { connect } from "node:net"; import dns, { lookup } from "node:dns"; import dgram from "node:dgram"; import http from "node:http"; import tls from "node:tls";
      const target = net.createServer().listen(0, "127.0.0.1", async () => {
        const port = target.address().port; blockOutbound();
        const tries = { net: () => net.connect(port, "127.0.0.1"), named: () => connect(port, "127.0.0.1"), tls: () => tls.connect(port, "127.0.0.1"), http: () => new Promise((ok, no) => http.get({ host: "127.0.0.1", port }, ok).on("error", no)),
          fetch: () => fetch("http://127.0.0.1:" + port), lookup: () => lookup("example.com", () => {}), mx: () => dns.promises.resolveMx("example.com"), resolver: () => new dns.Resolver().resolve4("example.com", () => {}), udp: () => dgram.createSocket("udp4") };
        for (const [name, attempt] of Object.entries(tries)) { let open = true; try { await attempt(); } catch { open = false; } if (open) console.log("OPEN " + name); }
        console.log("checked " + Object.keys(tries).length); process.exit(0);
      });`;
    const p = run(["--input-type=module", "-e", code]);
    assert.equal(await p.exit, 0, p.output());
    assert.equal(p.output().trim(), "checked 9");
  });
});
