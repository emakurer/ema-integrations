import { createServer } from "node:http";
import { createAdapters } from "./adapters/index.js";
import { loadConfig } from "./config.js";
import { createEmaClient } from "./ema-client.js";
import { pollAdapters } from "./poller.js";
import { createApp } from "./server.js";
import { FileOrderStore } from "./store.js";

const config = loadConfig();
const store = new FileOrderStore(config.dataFile);
const ema = createEmaClient({ baseUrl: config.emaBaseUrl, apiKey: config.emaApiKey });
const adapters = createAdapters(config, fetch);
const app = createApp({
  config,
  store,
  ema,
  adapters,
  fetchImpl: fetch,
  now: () => new Date(),
});

const server = createServer(async (req, res) => {
  try {
    const chunks: Buffer[] = [];
    for await (const chunk of req) chunks.push(Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk));
    const body = Buffer.concat(chunks);
    const headers = new Headers();
    for (const [key, value] of Object.entries(req.headers)) {
      if (typeof value === "string") headers.set(key, value);
      else if (Array.isArray(value)) headers.set(key, value.join(", "));
    }
    const host = req.headers.host ?? `localhost:${config.port}`;
    const request = new Request(`http://${host}${req.url ?? "/"}`, {
      method: req.method,
      headers,
      body: body.length > 0 && req.method !== "GET" && req.method !== "HEAD" ? body : undefined,
    });
    const response = await app(request);
    res.statusCode = response.status;
    response.headers.forEach((value, key) => res.setHeader(key, value));
    res.end(Buffer.from(await response.arrayBuffer()));
  } catch (error) {
    console.error("Unhandled request error", error);
    if (!res.headersSent) {
      res.statusCode = 500;
      res.setHeader("Content-Type", "application/json; charset=utf-8");
      res.end(JSON.stringify({ error: "Intern serverfejl" }));
      return;
    }
    res.end();
  }
});

server.listen(config.port, () => {
  console.log(`EMA Kurer Dandomain/SmartWeb connector listening on ${config.port}`);
});

if (adapters.length > 0 && config.emaApiKey) {
  const tick = () => {
    void pollAdapters({ adapters, config, store, ema, now: new Date() }).then((result) => {
      if (result.errors.length > 0) console.error("Poll errors", result.errors);
    });
  };
  tick();
  setInterval(tick, config.pollIntervalSeconds * 1000);
}
