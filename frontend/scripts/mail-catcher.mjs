// BrightPath — test-only mail catcher for the isolated browser-test environment (Feature 004 T051; research R14).
//
// It accepts the messages that the browser-test backend really sends over SMTP, keeps them in memory, and shows them to
// verify-email.mjs through the four Mailpit API calls that the harness uses, plus the raw message. Nothing else: no relay,
// no forwarding, no inbox page, no storage on disk. Everything is lost when the process ends.
//
// Started only by backend/scripts/browser-test-backend.ps1 -Start, inside Node's permission sandbox (no file writes, no
// child processes), as `node --permission --no-experimental-sqlite --allow-fs-read=... mail-catcher.mjs --run`. It refuses
// to run otherwise.
//
//   SMTP      127.0.0.1:1026
//   API       127.0.0.1:8026
//     GET    /api/v1/messages?limit=N
//     GET    /api/v1/search?query=to:"address"
//     GET    /api/v1/message/{ID}          GET /api/v1/message/{ID}/raw
//     DELETE /api/v1/messages              {"IDs": ["..."]}
//
// Message content, addresses and links are never logged.

import { randomUUID } from "node:crypto";
import dgram from "node:dgram";
import dns from "node:dns";
import http from "node:http";
import { syncBuiltinESMExports } from "node:module";
import net from "node:net";
import { pathToFileURL } from "node:url";
import PostalMime from "postal-mime";
import { SMTPServer } from "smtp-server";

const HOST = "127.0.0.1";
const SMTP_PORT = 1026;
const HTTP_PORT = 8026;

/** The only sender: the address that the launcher pins. */
const SENDER = "no-reply@brightpath.test";
/** Reserved domains (RFC 2606) of the fictional accounts: the fixtures and verify-email; verify-auth and verify-profile. */
const RECIPIENT = /^[a-z0-9._+-]{1,64}@(browser-test\.example|example\.com)$/i;

export const LIMITS = {
  messageBytes: 256 * 1024,
  messages: 200,
  totalBytes: 16 * 1024 * 1024,
  recipients: 5,
  smtpClients: 10,
  httpClients: 20,
  idleMs: 10_000,
  sessionMs: 60_000,
  requestBytes: 32 * 1024,
};

const refusal = (code, text) => Object.assign(new Error(text), { responseCode: code });

/**
 * The message as the harness reads it. The bodies come only from parts that exist: PostalMime's own `text` and `html`
 * would create a missing part from the other one, and so hide a broken message.
 */
async function parseMessage(raw) {
  const parser = new PostalMime({ maxNestingDepth: 10, maxHeadersSize: 64 * 1024, maxPartCount: 50 });
  const mail = await parser.parse(raw);
  const bodies = { "text/plain": [], "text/html": [] };
  const attachments = [];
  const structure = (node) => {
    const type = node.contentType.parsed.value;
    if (node.contentType.multipart) return { type, parts: node.childNodes.map(structure) };
    const file = node.contentDisposition.parsed.value === "attachment" || !(type in bodies);
    if (file) attachments.push({ ContentType: type, Size: node.content?.byteLength ?? 0 });
    else bodies[type].push(node.getTextContent());
    return { type };
  };
  const tree = structure(parser.root);
  const people = (list) => (list ?? []).flatMap((p) => p.group ?? [p]).map((p) => ({ Name: p.name ?? "", Address: p.address ?? "" }));
  return {
    From: people(mail.from ? [mail.from] : [])[0] ?? null,
    To: people(mail.to),
    Cc: people(mail.cc),
    ReplyTo: people(mail.replyTo),
    Subject: mail.subject ?? "",
    Text: bodies["text/plain"].join("\n"),
    HTML: bodies["text/html"].join("\n"),
    Attachments: attachments,
    Structure: tree,
  };
}

/** Starts both listeners. The ports are parameters for the tests only; the command line always uses 1026 and 8026. */
export async function startMailCatcher({ smtpPort, httpPort, limits: changed = {} }) {
  const limits = { ...LIMITS, ...changed };
  const messages = new Map();
  let totalBytes = 0;
  let last = 0;

  const full = () => messages.size >= limits.messages || totalBytes >= limits.totalBytes;
  function store(raw, parsed, envelope) {
    // Strictly increasing, so that the order of two messages is never in doubt.
    last = Math.max(Date.now(), last + 1);
    const ID = randomUUID();
    const listed = new Set([...parsed.To, ...parsed.Cc].map((p) => p.Address.toLowerCase()));
    // As in Mailpit: recipients of the envelope that no header names.
    const Bcc = envelope.to.filter((a) => !listed.has(a.toLowerCase())).map((Address) => ({ Name: "", Address }));
    messages.set(ID, { raw, envelope, view: { ID, Created: new Date(last).toISOString(), Size: raw.length, ...parsed, Bcc, Envelope: { From: envelope.from, To: envelope.to } } });
    totalBytes += raw.length;
  }
  function remove(id) {
    const message = messages.get(id);
    if (!message) return 0;
    messages.delete(id);
    totalBytes -= message.raw.length;
    return 1;
  }

  // ---------------------------------------------------------------- SMTP

  const sockets = new Map();
  const smtp = new SMTPServer({
    name: "mail-catcher.test",
    banner: "BrightPath test mail catcher",
    logger: false,
    authOptional: true,
    disabledCommands: ["AUTH", "STARTTLS"],
    disableReverseLookup: true,
    size: limits.messageBytes,
    maxRecipients: limits.recipients,
    maxClients: limits.smtpClients,
    socketTimeout: limits.idleMs,
    closeTimeout: 500,
    onConnect: (session, done) => done(session.remoteAddress === HOST ? null : refusal(554, "Loopback only")),
    onMailFrom({ address }, _session, done) {
      if (address.toLowerCase() !== SENDER) return done(refusal(550, "Sender not allowed"));
      done(full() ? refusal(452, "Mailbox full") : null);
    },
    onRcptTo: ({ address }, _session, done) => done(RECIPIENT.test(address) ? null : refusal(550, "Recipient not allowed")),
    onData(stream, session, done) {
      let chunks = [];
      let received = 0;
      stream.on("data", (chunk) => {
        received += chunk.length;
        if (received <= limits.messageBytes) chunks.push(chunk);
        else {
          chunks = [];
          // A client that ignores the announced size is cut off, not read to the end.
          if (received > limits.messageBytes * 2) sockets.get(session.remotePort)?.destroy();
        }
      });
      stream.on("end", async () => {
        if (received > limits.messageBytes) return done(refusal(552, "Message too large"));
        const raw = Buffer.concat(chunks);
        const envelope = { from: session.envelope.mailFrom.address, to: session.envelope.rcptTo.map((r) => r.address) };
        try {
          const parsed = await parseMessage(raw);
          if (full() || totalBytes + raw.length > limits.totalBytes) return done(refusal(452, "Mailbox full"));
          store(raw, parsed, envelope);
          done(null, "Captured");
        } catch {
          done(refusal(554, "Message not understood"));
        }
      });
    },
  });
  smtp.on("error", () => {}); // a failing client connection; its session is already closed
  smtp.server.on("connection", (socket) => {
    const port = socket.remotePort;
    sockets.set(port, socket);
    const timer = setTimeout(() => socket.destroy(), limits.sessionMs);
    socket.once("close", () => {
      clearTimeout(timer);
      sockets.delete(port);
    });
  });

  // ---------------------------------------------------------------- API

  const api = http.createServer({ headersTimeout: 5000, requestTimeout: 10_000, keepAliveTimeout: 1000, maxHeaderSize: 8192, connectionsCheckingInterval: 1000 }, async (request, response) => {
    const answer = (status, body, type = "application/json") => {
      response.writeHead(status, { "Content-Type": type, "Cache-Control": "no-store", "X-Content-Type-Options": "nosniff" });
      response.end(type === "application/json" ? JSON.stringify(body) : body);
    };
    try {
      // The exact Host stops DNS rebinding. Browsers add Origin or Sec-Fetch-Site; no web page may read messages.
      if (request.socket.remoteAddress !== HOST || request.headers.host !== `${HOST}:${api.address().port}` || request.headers.origin || request.headers["sec-fetch-site"]) {
        return answer(403, { error: "Refused" });
      }
      const url = new URL(request.url, `http://${HOST}`);
      const views = [...messages.values()].map((m) => m.view);
      const summary = (list) => ({ total: views.length, messages: list.map(({ ID, Created, Size, From, To, Subject }) => ({ ID, Created, Size, From, To, Subject })).reverse() });

      if (request.method === "GET" && url.pathname === "/api/v1/messages") {
        const limit = Number(url.searchParams.get("limit") ?? 50);
        if (!Number.isInteger(limit) || limit < 1) return answer(400, { error: "Bad limit" });
        return answer(200, summary(views.slice(-limit)));
      }
      if (request.method === "GET" && url.pathname === "/api/v1/search") {
        const wanted = /^to:"([^"\s]{3,254})"$/.exec(url.searchParams.get("query") ?? "")?.[1].toLowerCase();
        if (!wanted) return answer(400, { error: 'Only to:"address" is supported' });
        return answer(200, summary(views.filter((v) => [...v.To, ...v.Cc, ...v.Bcc].some((p) => p.Address.toLowerCase() === wanted))));
      }
      const one = /^\/api\/v1\/message\/([0-9a-f-]{36})(\/raw)?$/.exec(url.pathname);
      if (request.method === "GET" && one) {
        const message = messages.get(one[1]);
        if (!message) return answer(404, { error: "Not found" });
        return one[2] ? answer(200, message.raw, "text/plain") : answer(200, message.view);
      }
      if (request.method === "DELETE" && url.pathname === "/api/v1/messages") {
        const chunks = [];
        let size = 0;
        for await (const chunk of request) {
          size += chunk.length;
          if (size > limits.requestBytes) {
            answer(413, { error: "Too large" });
            return void request.destroy();
          }
          chunks.push(chunk);
        }
        let ids = null;
        try {
          ids = JSON.parse(Buffer.concat(chunks).toString("utf8"))?.IDs;
        } catch {
          // answered below
        }
        // Mailpit deletes everything for an empty list; here only named messages can be deleted.
        if (!Array.isArray(ids) || ids.length === 0 || !ids.every((id) => typeof id === "string")) return answer(400, { error: "IDs are required" });
        return answer(200, { deleted: ids.reduce((n, id) => n + remove(id), 0) });
      }
      answer(404, { error: "Not found" });
    } catch {
      if (!response.headersSent) answer(400, { error: "Bad request" });
      else response.destroy();
    }
  });
  api.maxConnections = limits.httpClients;

  // ---------------------------------------------------------------- start and stop

  const listen = (server, port) =>
    new Promise((resolve, reject) => {
      server.once("error", reject);
      server.listen({ host: HOST, port, exclusive: true }, () => {
        server.removeListener("error", reject);
        resolve();
      });
    });
  const stop = async () => {
    for (const socket of sockets.values()) socket.destroy();
    api.closeAllConnections();
    await Promise.all([new Promise((resolve) => (smtp.server.listening ? smtp.close(resolve) : resolve())), new Promise((resolve) => (api.listening ? api.close(resolve) : resolve()))]);
    messages.clear();
    totalBytes = 0;
  };
  try {
    await listen(smtp.server, smtpPort);
    await listen(api, httpPort);
  } catch (error) {
    await stop();
    throw error;
  }
  return { smtpPort: smtp.server.address().port, httpPort: api.address().port, stop };
}

/** From now on this process can't open a connection or look up a name: a second barrier, as nothing here tries to. */
export function blockOutbound() {
  const refuse = () => {
    throw new Error("Outbound connections are blocked in the mail catcher");
  };
  net.Socket.prototype.connect = refuse;
  dgram.createSocket = refuse;
  dgram.Socket.prototype.send = refuse;
  dgram.Socket.prototype.connect = refuse;
  for (const target of [dns, dns.promises, dns.Resolver.prototype, dns.promises.Resolver.prototype]) {
    for (const name of Object.getOwnPropertyNames(target)) if (/^(lookup|resolve|reverse)/.test(name)) target[name] = refuse;
  }
  syncBuiltinESMExports();
}

/** Why this process may not run, or null. Every condition is set by the launcher. */
export function startRefusal(argv, env, permission, sqlite = !!process.getBuiltinModule("node:sqlite")) {
  if (argv.length !== 1 || argv[0] !== "--run") return "the only argument is --run";
  if (env.BRIGHTPATH_BROWSER_TEST !== "true") return "BRIGHTPATH_BROWSER_TEST is not true";
  if ((env.NODE_ENV ?? "").toLowerCase() === "production" || (env.APP_ENV ?? "local") !== "local") return "the environment is not local";
  if (env.NODE_OPTIONS || env.DB_PASSWORD || env.APP_KEY) return "the environment holds NODE_OPTIONS or a secret that this process must not get";
  if (!permission || ["fs.write", "child", "worker"].some((scope) => permission.has(scope))) return "Node's permission sandbox is not active";
  // The built-in SQLite module ignores the sandbox, and old Mailpit inboxes are SQLite files.
  if (sqlite) return "node:sqlite is available (--no-experimental-sqlite is missing)";
  return null;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const stopWith = (text) => {
    console.error(`mail catcher: ${text}`);
    process.exit(1);
  };
  // Never the message of an unexpected error: it could quote an email.
  process.on("uncaughtException", (error) => stopWith(`stopped (${error?.code ?? error?.name ?? "error"})`));
  const refused = startRefusal(process.argv.slice(2), process.env, process.permission);
  if (refused) stopWith(`refused, ${refused}`);
  await startMailCatcher({ smtpPort: SMTP_PORT, httpPort: HTTP_PORT }).catch((error) => stopWith(`could not listen (${error?.code ?? "error"})`));
  blockOutbound();
  console.log(`mail catcher: ${HOST}:${SMTP_PORT} (SMTP) and ${HOST}:${HTTP_PORT} (API), memory only`);
}
