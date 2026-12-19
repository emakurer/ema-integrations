import type { AppEnv } from "./config.js";
import { createEmaClient } from "./ema-client.js";
import { verifySharedToken, verifyShoporamaWebhook } from "./hmac.js";
import {
  extractOrderId,
  ingestOrderId,
  isOrderWebhookEvent,
  pollOrders,
  webhookEventName,
  type IngestDeps,
} from "./ingest.js";
import { renderLookupPage } from "./lookup-page.js";
import { createShoporamaClient } from "./shoporama-client.js";
import type { OrderStore } from "./store.js";

export interface AppDeps {
  env: AppEnv;
  store: OrderStore;
  fetchImpl: typeof fetch;
  now: () => Date;
  ingest: IngestDeps;
}

export function createApp(deps: AppDeps): (request: Request) => Promise<Response> {
  return (request) => handleRequest(request, deps);
}

export function createIngestDeps(options: {
  env: AppEnv;
  store: OrderStore;
  fetchImpl: typeof fetch;
  now: () => Date;
}): IngestDeps {
  return {
    env: options.env,
    store: options.store,
    shoporama: createShoporamaClient({
      shopUrl: options.env.shopUrl,
      token: options.env.shoporamaToken,
      fetchImpl: options.fetchImpl,
    }),
    fetchImpl: options.fetchImpl,
    now: options.now,
    locks: new Map(),
    countries: { current: { codeFor: () => "" } },
    shippingIds: { current: options.env.shippingId ? [options.env.shippingId] : [] },
  };
}

export async function handleRequest(request: Request, deps: AppDeps): Promise<Response> {
  const url = new URL(request.url);
  const path = url.pathname;
  if (isRead(request) && path === "/health") return maybeHead(request, await health(deps));
  if (request.method === "POST" && path === "/webhooks/shoporama") return webhook(request, url, deps);
  if (request.method === "POST" && path === "/poll") return authorized(request, url, deps) ?? poll(deps);
  if (isRead(request) && (path === "/" || path === "/orders")) {
    const denied = authorized(request, url, deps);
    if (denied) return denied;
    if (path === "/orders" && url.searchParams.get("format") === "json") {
      return json({ orders: deps.store.list(), lastPollAt: deps.store.lastPollAt() ?? null });
    }
    if (path === "/orders") return json({ orders: deps.store.list(), lastPollAt: deps.store.lastPollAt() ?? null });
    const tokenQuery = deps.env.adminToken ? `?token=${encodeURIComponent(url.searchParams.get("token") ?? deps.env.adminToken)}` : "";
    return maybeHead(request, html(renderLookupPage(deps.store.list(), { lastPollAt: deps.store.lastPollAt(), tokenQuery })));
  }

  const order = path.match(/^\/orders\/([^/]+)$/);
  if (isRead(request) && order) {
    const denied = authorized(request, url, deps);
    if (denied) return denied;
    const row = deps.store.get(decodeURIComponent(order[1]));
    if (!row) return json({ error: "Ordren blev ikke fundet" }, 404);
    return json(row);
  }

  const label = path.match(/^\/orders\/([^/]+)\/label\.(pdf|zpl)$/);
  if (isRead(request) && label) {
    const denied = authorized(request, url, deps);
    if (denied) return denied;
    return labelDownload(deps, decodeURIComponent(label[1]), label[2] === "zpl" ? "zpl" : "pdf");
  }

  return json({ error: "Ikke fundet" }, 404);
}

async function health(deps: AppDeps): Promise<Response> {
  const ema = deps.env.emaApiKey
    ? await createEmaClient({ baseUrl: deps.env.emaBaseUrl, apiKey: deps.env.emaApiKey, fetchImpl: deps.fetchImpl }).health()
    : { ok: false, status: 0, error: "EMA_API_KEY mangler", test: false };
  const shoporama = deps.env.shopUrl && deps.env.shoporamaToken
    ? await deps.ingest.shoporama.health()
    : { ok: false, status: 0, error: "Shoporama-token eller shop-URL mangler" };
  return json({
    ok: true,
    service: "ema-kurer-shoporama",
    ema: { ok: ema.ok, test: ema.test, error: ema.error },
    shoporama: { ok: shoporama.ok, error: shoporama.error },
    polling: deps.env.pollIntervalSeconds > 0,
    lastPollAt: deps.store.lastPollAt() ?? null,
  });
}

async function webhook(request: Request, url: URL, deps: AppDeps): Promise<Response> {
  const raw = await request.text();
  if (!verifyWebhookRequest(request, url, raw, deps.env)) {
    return json({ error: "Ugyldig webhook-signatur" }, 401);
  }
  let body: unknown = {};
  try {
    body = raw ? JSON.parse(raw) : {};
  } catch {
    return json({ error: "Ugyldig JSON" }, 400);
  }
  const event = webhookEventName(body, request.headers.get("x-webhook-event"));
  if (event === "test.ping") return json({ ok: true, event });
  if (event && !isOrderWebhookEvent(event)) return json({ ignored: true, reason: "event" });
  const orderId = extractOrderId(body);
  if (!orderId) return json({ ignored: true, reason: "missing_order_id" });
  const result = await ingestOrderId(orderId, deps.ingest);
  return json(result.body, result.status);
}

async function poll(deps: AppDeps): Promise<Response> {
  const summary = await pollOrders(deps.ingest);
  return json({ ok: true, ...summary, lastPollAt: deps.store.lastPollAt() ?? null });
}

async function labelDownload(deps: AppDeps, orderId: string, format: "pdf" | "zpl"): Promise<Response> {
  const order = deps.store.get(orderId);
  if (!order?.trackingNumber) return json({ error: "Ordren har endnu ikke en EMA Kurer-pakke" }, 404);
  const client = createEmaClient({ baseUrl: deps.env.emaBaseUrl, apiKey: deps.env.emaApiKey, fetchImpl: deps.fetchImpl });
  const label = await client.label(order.trackingNumber, format);
  if (!label.ok) return json({ error: label.error }, label.status || 502);
  return new Response(Buffer.from(label.body), {
    headers: {
      "Content-Type": format === "pdf" ? "application/pdf" : "text/plain; charset=utf-8",
      "Content-Disposition": `attachment; filename="ema-kurer-${order.trackingNumber}.${format}"`,
    },
  });
}

function verifyWebhookRequest(request: Request, url: URL, raw: string, env: AppEnv): boolean {
  const signatureOk = env.webhookSecret
    ? verifyShoporamaWebhook(raw, request.headers.get("x-webhook-signature"), env.webhookSecret)
    : false;
  const token = request.headers.get("x-webhook-token")
    ?? bearer(request.headers.get("authorization"))
    ?? url.searchParams.get("token");
  const tokenOk = env.webhookToken ? verifySharedToken(token, env.webhookToken) : false;
  if (env.webhookSecret && env.webhookToken) return signatureOk && tokenOk;
  if (env.webhookSecret) return signatureOk;
  if (env.webhookToken) return tokenOk;
  return false;
}

function authorized(request: Request, url: URL, deps: AppDeps): Response | null {
  if (!deps.env.adminToken) return null;
  const token = url.searchParams.get("token")
    ?? request.headers.get("x-connector-token")
    ?? bearer(request.headers.get("authorization"));
  if (verifySharedToken(token, deps.env.adminToken)) return null;
  return json({ error: "Ikke autoriseret" }, 401);
}

function bearer(header: string | null): string | null {
  if (!header) return null;
  return header.toLowerCase().startsWith("bearer ") ? header.slice(7).trim() : header.trim();
}

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json; charset=utf-8" },
  });
}

function html(body: string): Response {
  return new Response(body, { headers: { "Content-Type": "text/html; charset=utf-8" } });
}

function isRead(request: Request): boolean {
  return request.method === "GET" || request.method === "HEAD";
}

function maybeHead(request: Request, response: Response): Response {
  if (request.method !== "HEAD") return response;
  return new Response(null, { status: response.status, headers: response.headers });
}
