import { adapterFor } from "./adapters/index.js";
import { parseWebhook, webhookShouldIngest } from "./adapters/webhook.js";
import type { ShopAdapter } from "./adapters/types.js";
import { renderAdminPage } from "./admin-page.js";
import type { ConnectorConfig } from "./config.js";
import type { EmaClient } from "./ema-client.js";
import { verifyAdminToken, verifyDandomainWebhook } from "./hmac.js";
import { ingestMappedOrder } from "./ingest.js";
import { pollAdapters } from "./poller.js";
import type { OrderStore } from "./store.js";

export interface AppDeps {
  config: ConnectorConfig;
  store: OrderStore;
  ema: EmaClient;
  adapters: ShopAdapter[];
  fetchImpl: typeof fetch;
  now: () => Date;
}

export function createApp(deps: AppDeps): (request: Request) => Promise<Response> {
  return (request) => handleRequest(request, deps);
}

export async function handleRequest(request: Request, deps: AppDeps): Promise<Response> {
  const url = new URL(request.url);
  const path = url.pathname;

  if ((request.method === "GET" || request.method === "HEAD") && path === "/health") {
    const ema = deps.config.emaApiKey ? await deps.ema.health().catch(() => ({ ok: false, status: 0, error: "EMA Kurer svarede ikke", test: false })) : null;
    return json({
      ok: true,
      service: "ema-kurer-dandomain-smartweb",
      platform: deps.config.platform,
      adapters: deps.adapters.map((adapter) => adapter.platform),
      ema: ema ? { ok: ema.ok, test: ema.test } : { configured: false },
    });
  }

  if (request.method === "POST" && path === "/webhooks/dandomain") {
    return dandomainWebhook(request, deps);
  }
  if (request.method === "POST" && (path === "/webhooks/smartweb" || path === "/webhooks/orders")) {
    return genericWebhook(request, deps, path === "/webhooks/smartweb" ? "smartweb" : inferPlatform(deps));
  }
  if (request.method === "POST" && path === "/admin/poll") {
    if (!adminAllowed(request, url, deps)) return json({ error: "Unauthorized" }, 401);
    const result = await pollAdapters({ adapters: deps.adapters, config: deps.config, store: deps.store, ema: deps.ema, now: deps.now() });
    return json(result);
  }

  if ((request.method === "GET" || request.method === "HEAD") && (path === "/" || path === "/admin")) {
    if (!adminAllowed(request, url, deps)) return json({ error: "Unauthorized" }, 401);
    const emaHealth = deps.config.emaApiKey ? await deps.ema.health().catch(() => ({ ok: false, status: 0, error: "EMA Kurer svarede ikke", test: false })) : null;
    return html(renderAdminPage({ config: deps.config, orders: deps.store.list(), now: deps.now(), emaHealth }));
  }
  if (request.method === "GET" && path === "/admin/orders.json") {
    if (!adminAllowed(request, url, deps)) return json({ error: "Unauthorized" }, 401);
    return json({ orders: deps.store.list() });
  }

  const label = path.match(/^\/admin\/orders\/([^/]+)\/label\.(pdf|zpl)$/);
  if (request.method === "GET" && label) {
    if (!adminAllowed(request, url, deps)) return json({ error: "Unauthorized" }, 401);
    const key = decodeURIComponent(label[1]);
    const order = deps.store.get(key);
    if (!order?.trackingNumber) return json({ error: "Pakken findes ikke" }, 404);
    const format = label[2] === "zpl" ? "zpl" : "pdf";
    const file = await deps.ema.label(order.trackingNumber, format);
    if (!file.ok) return json({ error: file.error }, file.status || 502);
    return new Response(Buffer.from(file.body), {
      status: 200,
      headers: {
        "Content-Type": file.contentType,
        "Content-Disposition": `attachment; filename="ema-kurer-${order.trackingNumber}.${format}"`,
      },
    });
  }

  return json({ error: "Ikke fundet" }, 404);
}

async function dandomainWebhook(request: Request, deps: AppDeps): Promise<Response> {
  const raw = await request.text();
  const hmac = request.headers.get("X-Hmac-Sha256") ?? request.headers.get("x-hmac-sha256");
  if (!verifyDandomainWebhook(raw, hmac, deps.config.dandomainWebhookToken)) {
    return json({ error: "Ugyldig webhook-signatur" }, 401);
  }
  const topic = request.headers.get("X-Webhook-Topic") ?? request.headers.get("x-webhook-topic") ?? "";
  return ingestWebhook("dandomain", raw, topic, deps);
}

async function genericWebhook(
  request: Request,
  deps: AppDeps,
  platform: "dandomain" | "smartweb",
): Promise<Response> {
  const raw = await request.text();
  return ingestWebhook(platform, raw, request.headers.get("X-Webhook-Topic") ?? "", deps);
}

async function ingestWebhook(
  platform: "dandomain" | "smartweb",
  raw: string,
  topic: string,
  deps: AppDeps,
): Promise<Response> {
  let body: unknown = null;
  try {
    body = raw ? JSON.parse(raw) as unknown : null;
  } catch {
    return json({ error: "Ugyldig JSON" }, 400);
  }
  const notice = parseWebhook(platform, body, topic);
  if (!notice) return json({ ignored: true, reason: "missing_order_id" }, 200);
  if (!webhookShouldIngest(notice.topic)) return json({ ignored: true, reason: "topic" }, 200);

  const adapter = adapterFor(deps.adapters, platform);
  let order = notice.embedded;
  if (adapter) {
    try {
      order = await adapter.getOrder(notice.orderId) ?? order;
    } catch (error) {
      if (!order) {
        return json({ error: error instanceof Error ? error.message : "Ordren kunne ikke hentes" }, 500);
      }
    }
  }
  if (!order) return json({ ignored: true, reason: "order_not_found" }, 200);
  const result = await ingestMappedOrder({
    order,
    config: deps.config,
    store: deps.store,
    ema: deps.ema,
    adapter,
    now: deps.now(),
  });
  return json(result.body, result.status);
}

function adminAllowed(request: Request, url: URL, deps: AppDeps): boolean {
  return verifyAdminToken(request.headers.get("authorization"), url.searchParams.get("token"), deps.config.adminToken);
}

function inferPlatform(deps: AppDeps): "dandomain" | "smartweb" {
  return deps.config.platform === "smartweb" ? "smartweb" : "dandomain";
}

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json; charset=utf-8" },
  });
}

function html(body: string, status = 200): Response {
  return new Response(body, {
    status,
    headers: { "Content-Type": "text/html; charset=utf-8" },
  });
}
