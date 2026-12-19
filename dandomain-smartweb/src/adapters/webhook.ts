import { mapDandomainOrder, webhookOrderId } from "./dandomain.js";
import { mapGraphqlOrder } from "./graphql.js";
import { asRecord } from "./types.js";
import type { MappedOrder } from "../payload.js";

export interface WebhookNotice {
  platform: MappedOrder["platform"];
  orderId: string;
  topic: string;
  embedded: MappedOrder | null;
}

export function parseWebhook(platform: MappedOrder["platform"], body: unknown, topic = ""): WebhookNotice | null {
  const record = asRecord(body);
  if (!record) return null;
  const embedded = platform === "dandomain"
    ? mapDandomainOrder(record.order ?? record)
    : mapGraphqlOrder(record.order ?? record, "smartweb") ?? mapDandomainOrder(record);
  const orderId = webhookOrderId(record) || embedded?.orderId || "";
  if (!orderId) return null;
  return {
    platform,
    orderId,
    topic: topic || String(record.topic ?? record.event ?? ""),
    embedded: embedded && embedded.orderId === orderId ? embedded : embedded,
  };
}

export function webhookShouldIngest(topic: string): boolean {
  const value = topic.trim().toLowerCase();
  if (!value) return true;
  return value === "orders/created" || value === "orders/updated" || value === "order.created" || value === "order.updated";
}
