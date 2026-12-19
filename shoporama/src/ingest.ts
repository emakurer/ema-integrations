import type { AppEnv } from "./config.js";
import { deliveryDayIso, deliverySentence } from "./cutoff.js";
import { createEmaClient } from "./ema-client.js";
import {
  orderIdentity,
  shipmentPayload,
  skipReason,
  type CountryLookup,
  type ShoporamaOrder,
} from "./orders.js";
import { countryLookup, resolveShippingIds, type ShoporamaClient } from "./shoporama-client.js";
import type { OrderStore, StoredOrder } from "./store.js";

export interface IngestResult {
  status: number;
  body: Record<string, unknown>;
}

export interface IngestDeps {
  env: AppEnv;
  store: OrderStore;
  shoporama: ShoporamaClient;
  fetchImpl: typeof fetch;
  now: () => Date;
  locks: Map<string, Promise<IngestResult>>;
  countries: { current: CountryLookup };
  shippingIds: { current: string[] };
}

export async function refreshLookups(deps: IngestDeps): Promise<void> {
  const [countries, shipping] = await Promise.all([
    deps.shoporama.listCountries(),
    deps.shoporama.listShipping(),
  ]);
  if (countries.ok) deps.countries.current = countryLookup(countries.countries);
  if (shipping.ok) {
    deps.shippingIds.current = resolveShippingIds(shipping.methods, deps.env.shippingNames, deps.env.shippingId);
  }
}

export async function ingestOrderId(orderId: string, deps: IngestDeps): Promise<IngestResult> {
  const pending = deps.locks.get(orderId);
  if (pending) return pending;
  const work = ingestOrderIdLocked(orderId, deps).finally(() => {
    if (deps.locks.get(orderId) === work) deps.locks.delete(orderId);
  });
  deps.locks.set(orderId, work);
  return work;
}

export async function ingestOrder(order: ShoporamaOrder, deps: IngestDeps): Promise<IngestResult> {
  const identity = orderIdentity(order);
  if (!identity) return { status: 200, body: { ignored: true, reason: "missing_order_id" } };
  const pending = deps.locks.get(identity.id);
  if (pending) return pending;
  const work = ingestLoadedOrder(order, deps).finally(() => {
    if (deps.locks.get(identity.id) === work) deps.locks.delete(identity.id);
  });
  deps.locks.set(identity.id, work);
  return work;
}

async function ingestOrderIdLocked(orderId: string, deps: IngestDeps): Promise<IngestResult> {
  const existing = deps.store.get(orderId);
  if (existing?.trackingNumber) {
    return { status: 200, body: { duplicate: true, trackingNumber: existing.trackingNumber, trackingUrl: existing.trackingUrl ?? null } };
  }
  const fetched = await deps.shoporama.getOrder(orderId);
  if (!fetched.ok || !fetched.order) {
    return { status: fetched.status >= 500 || fetched.status === 0 ? 500 : 200, body: { error: fetched.error || "Ordren kunne ikke hentes fra Shoporama" } };
  }
  return ingestLoadedOrder(fetched.order, deps);
}

async function ingestLoadedOrder(order: ShoporamaOrder, deps: IngestDeps): Promise<IngestResult> {
  const identity = orderIdentity(order);
  if (!identity) return { status: 200, body: { ignored: true, reason: "missing_order_id" } };

  const existing = deps.store.get(identity.id);
  if (existing?.trackingNumber) {
    if (!existing.shoporamaUpdated) await writeTracking(order, existing, deps);
    return { status: 200, body: { duplicate: true, trackingNumber: existing.trackingNumber, trackingUrl: existing.trackingUrl ?? null } };
  }

  const reason = skipReason(order, {
    match: {
      shippingId: deps.env.shippingId,
      shippingNames: deps.env.shippingNames,
      resolvedIds: deps.shippingIds.current,
    },
    requirePaid: deps.env.requirePaid,
    countries: deps.countries.current,
  });
  if (reason) {
    remember(deps, identity, { status: "ignored", reason }, deps.now());
    return { status: 200, body: { ignored: true, reason } };
  }

  const payload = shipmentPayload(order, deps.countries.current);
  if (!payload) {
    remember(deps, identity, { status: "ignored", reason: "incomplete_address" }, deps.now());
    return { status: 200, body: { ignored: true, reason: "incomplete_address" } };
  }

  if (!deps.env.emaApiKey) {
    remember(deps, identity, { status: "error", error: "EMA_API_KEY mangler" }, deps.now());
    return { status: 500, body: { error: "EMA_API_KEY mangler" } };
  }

  const client = createEmaClient({ baseUrl: deps.env.emaBaseUrl, apiKey: deps.env.emaApiKey, fetchImpl: deps.fetchImpl });
  let created: Awaited<ReturnType<typeof client.createShipment>>;
  try {
    created = await client.createShipment(payload);
  } catch (err) {
    const message = err instanceof Error ? err.message : "EMA Kurer svarede ikke";
    remember(deps, identity, { status: "error", error: message }, deps.now());
    return { status: 500, body: { error: message } };
  }
  if (!created.ok || !created.parcel) {
    const transient = created.status === 429 || created.status >= 500 || created.status === 0;
    remember(deps, identity, { status: "error", error: created.error || "Pakken kunne ikke oprettes" }, deps.now());
    return { status: transient ? 500 : 200, body: { error: created.error } };
  }

  const now = deps.now();
  const stored: StoredOrder = {
    shoporamaOrderId: identity.id,
    webshopOrderId: identity.webshopOrderId,
    orderReference: identity.reference,
    trackingNumber: created.parcel.trackingNumber,
    trackingUrl: created.parcel.trackingUrl ?? undefined,
    parcelId: created.parcel.id,
    status: "created",
    deliveryDay: deliveryDayIso(deps.env.cutoffTime, now),
    deliverySentence: deliverySentence(deps.env.cutoffTime, now),
    shoporamaUpdated: false,
    createdAt: existing?.createdAt ?? now.toISOString(),
    updatedAt: now.toISOString(),
  };
  deps.store.save(stored);
  await writeTracking(order, stored, deps);
  const latest = deps.store.get(identity.id) ?? stored;
  return {
    status: 200,
    body: {
      ok: true,
      duplicate: created.duplicate,
      trackingNumber: latest.trackingNumber,
      trackingUrl: latest.trackingUrl ?? null,
      shoporamaUpdated: latest.shoporamaUpdated === true,
    },
  };
}

async function writeTracking(order: ShoporamaOrder, stored: StoredOrder, deps: IngestDeps): Promise<void> {
  if (!stored.trackingNumber) return;
  const trackingUrl = stored.trackingUrl ?? "";
  const note = trackingUrl
    ? `EMA Kurer ${stored.trackingNumber} ${trackingUrl}`
    : `EMA Kurer ${stored.trackingNumber}`;
  const attempts: Array<Record<string, unknown>> = [
    { tracking_number: stored.trackingNumber, tt_data: trackingUrl || stored.trackingNumber, add_note: note },
    { add_note: note },
  ];
  let updated = false;
  for (const body of attempts) {
    const result = await deps.shoporama.updateOrder(String(order.order_id), body);
    if (result.ok) {
      updated = true;
      break;
    }
  }
  deps.store.save({
    ...stored,
    shoporamaUpdated: updated,
    error: updated ? undefined : stored.error,
    updatedAt: deps.now().toISOString(),
  });
}

function remember(
  deps: IngestDeps,
  identity: { id: string; webshopOrderId: string; reference: string },
  patch: { status: StoredOrder["status"]; reason?: string; error?: string },
  now: Date,
): void {
  const current = deps.store.get(identity.id);
  deps.store.save({
    shoporamaOrderId: identity.id,
    webshopOrderId: identity.webshopOrderId,
    orderReference: identity.reference,
    trackingNumber: current?.trackingNumber,
    trackingUrl: current?.trackingUrl,
    parcelId: current?.parcelId,
    deliveryDay: current?.deliveryDay,
    deliverySentence: current?.deliverySentence,
    shoporamaUpdated: current?.shoporamaUpdated,
    createdAt: current?.createdAt ?? now.toISOString(),
    updatedAt: now.toISOString(),
    ...patch,
  });
}

export async function pollOrders(deps: IngestDeps): Promise<{ scanned: number; created: number; ignored: number; errors: number }> {
  await refreshLookups(deps);
  const summary = { scanned: 0, created: 0, ignored: 0, errors: 0 };
  const shippingIds = deps.shippingIds.current.length > 0
    ? deps.shippingIds.current
    : deps.env.shippingId
      ? [deps.env.shippingId]
      : [""];

  for (const shippingId of shippingIds) {
    let offset = 0;
    for (;;) {
      const query: Record<string, string> = {
        limit: "50",
        offset: String(offset),
        sort: "order_id",
        sort_order: "desc",
      };
      if (shippingId) query.shipping_id = shippingId;
      if (deps.env.requirePaid) query.paid = "1";
      const page = await deps.shoporama.listOrders(query);
      if (!page.ok) {
        summary.errors += 1;
        break;
      }
      for (const order of page.orders) {
        summary.scanned += 1;
        const result = await ingestOrder(order, deps);
        if (result.body.ok === true || result.body.duplicate === true) summary.created += 1;
        else if (result.body.ignored === true) summary.ignored += 1;
        else summary.errors += 1;
      }
      if (page.orders.length < 50) break;
      offset += page.orders.length;
      if (offset > 500) break;
    }
  }
  deps.store.setLastPollAt(formatShoporamaTime(deps.now()));
  return summary;
}

export function extractOrderId(payload: unknown): string | null {
  if (!payload || typeof payload !== "object") return null;
  const body = payload as Record<string, unknown>;
  const direct = idValue(body.order_id);
  if (direct) return direct;
  const data = body.data;
  if (data && typeof data === "object") {
    const nested = data as Record<string, unknown>;
    const fromData = idValue(nested.order_id);
    if (fromData) return fromData;
    if (nested.order && typeof nested.order === "object") {
      const fromOrder = idValue((nested.order as Record<string, unknown>).order_id);
      if (fromOrder) return fromOrder;
    }
  }
  return null;
}

export function webhookEventName(payload: unknown, header: string | null): string {
  if (header && header.trim()) return header.trim();
  if (payload && typeof payload === "object" && typeof (payload as { event?: unknown }).event === "string") {
    return (payload as { event: string }).event;
  }
  return "";
}

export function isOrderWebhookEvent(event: string): boolean {
  const name = event.trim().toLowerCase();
  return name === "order_created"
    || name === "paid"
    || name === "order"
    || name === "new_status"
    || name === "test.ping";
}

function idValue(value: unknown): string | null {
  if (typeof value === "number" && Number.isFinite(value)) return String(value);
  if (typeof value === "string" && value.trim()) return value.trim();
  return null;
}

function formatShoporamaTime(now: Date): string {
  return now.toISOString().replace("T", " ").slice(0, 19);
}
