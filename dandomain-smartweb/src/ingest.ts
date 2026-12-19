import type { ConnectorConfig } from "./config.js";
import { isEveningPostcode } from "./coverage.js";
import { deliverySentence } from "./cutoff.js";
import { blockedGoodsKeywords, orderHasBlockedGoods, weightIsAllowed } from "./goods.js";
import type { EmaClient } from "./ema-client.js";
import { matchesShippingMethod, orderKey, shipmentPayload, type MappedOrder } from "./payload.js";
import { alreadyCreated, type OrderStore, type StoredOrder } from "./store.js";
import type { ShopAdapter } from "./adapters/types.js";

export interface IngestResult {
  status: number;
  body: Record<string, unknown>;
}

export async function ingestMappedOrder(options: {
  order: MappedOrder;
  config: ConnectorConfig;
  store: OrderStore;
  ema: EmaClient;
  adapter?: ShopAdapter;
  now: Date;
}): Promise<IngestResult> {
  const { order, config, store, ema, now } = options;
  const key = orderKey(order.platform, order.orderId);
  const existing = store.get(key);
  if (alreadyCreated(existing)) {
    return { status: 200, body: { duplicate: true, trackingNumber: existing?.trackingNumber, trackingUrl: existing?.trackingUrl ?? null } };
  }

  const skip = qualificationReason(order, config);
  if (skip) {
    remember(store, order, now, { status: "ignored", reason: skip });
    return { status: 200, body: { ignored: true, reason: skip } };
  }

  const payload = shipmentPayload(order);
  if (!payload) {
    remember(store, order, now, { status: "ignored", reason: "incomplete_address" });
    return { status: 200, body: { ignored: true, reason: "incomplete_address" } };
  }

  let created: Awaited<ReturnType<EmaClient["createShipment"]>>;
  try {
    created = await ema.createShipment(payload);
  } catch (error) {
    const message = error instanceof Error ? error.message : "EMA Kurer svarede ikke";
    remember(store, order, now, { status: "error", error: message });
    return { status: 500, body: { error: message } };
  }

  if (!created.ok || !created.parcel) {
    const transient = created.status === 429 || created.status >= 500 || created.status === 0;
    remember(store, order, now, { status: "error", error: created.error || "Pakken kunne ikke oprettes" });
    return { status: transient ? 500 : 200, body: { error: created.error } };
  }

  let writebackError = "";
  if (options.adapter) {
    try {
      const written = await options.adapter.writeTracking(order.orderId, created.parcel.trackingNumber, created.parcel.trackingUrl);
      if (!written.ok) writebackError = written.error;
    } catch (error) {
      writebackError = error instanceof Error ? error.message : "Tracking kunne ikke skrives tilbage";
    }
  }

  remember(store, order, now, {
    status: created.duplicate ? "duplicate" : "created",
    trackingNumber: created.parcel.trackingNumber,
    trackingUrl: created.parcel.trackingUrl ?? undefined,
    parcelId: created.parcel.id,
    writebackError: writebackError || undefined,
    promisedEvening: deliverySentence(config.cutoff, now, "da"),
  });

  return {
    status: 200,
    body: {
      ok: true,
      duplicate: created.duplicate,
      trackingNumber: created.parcel.trackingNumber,
      trackingUrl: created.parcel.trackingUrl,
      writebackError: writebackError || null,
    },
  };
}

export function qualificationReason(order: MappedOrder, config: ConnectorConfig): string | null {
  if (order.cancelled) return "cancelled";
  if (order.incomplete) return "incomplete";
  if (!matchesShippingMethod(order, config.shippingMethodId, config.shippingMethodName)) return "not_ema";
  if (!isEveningPostcode(order.country, order.deliveryPostal)) return "outside_coverage";
  if (!weightIsAllowed(order.weightKg)) return "weight";
  if (orderHasBlockedGoods({
    titles: order.titles,
    tags: order.tags,
    comments: order.comments,
    shippingTitle: order.shippingMethodName,
  }, blockedGoodsKeywords(config.goodsBlockKeywords))) {
    return "temperature_controlled";
  }
  return null;
}

function remember(
  store: OrderStore,
  order: MappedOrder,
  now: Date,
  patch: Partial<StoredOrder> & { status: StoredOrder["status"] },
): void {
  const key = orderKey(order.platform, order.orderId);
  const current = store.get(key);
  store.save({
    key,
    platform: order.platform,
    orderId: order.orderId,
    orderReference: order.orderReference,
    createdAt: current?.createdAt ?? now.toISOString(),
    updatedAt: now.toISOString(),
    ...current,
    ...patch,
  });
}
