import { createServer } from "node:http";
import { loadEnv } from "./config.js";
import { pollOrders, refreshLookups } from "./ingest.js";
import { createApp, createIngestDeps } from "./server.js";
import { FileOrderStore } from "./store.js";

const env = loadEnv();
const store = new FileOrderStore(env.dataFile);
const ingest = createIngestDeps({
  env,
  store,
  fetchImpl: fetch,
  now: () => new Date(),
});
const app = createApp({
  env,
  store,
  fetchImpl: fetch,
  now: () => new Date(),
  ingest,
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
    const host = req.headers.host ?? `localhost:${env.port}`;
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

server.listen(env.port, () => {
  console.log(`EMA Kurer Shoporama connector listening on ${env.port}`);
});

if (env.shopUrl && env.shoporamaToken) {
  refreshLookups(ingest).catch((error: unknown) => {
    console.error("Could not refresh Shoporama lookups", error);
  });
}

if (env.pollIntervalSeconds > 0) {
  const tick = () => {
    pollOrders(ingest).catch((error: unknown) => {
      console.error("Shoporama poll failed", error);
    });
  };
  setInterval(tick, env.pollIntervalSeconds * 1000);
}
