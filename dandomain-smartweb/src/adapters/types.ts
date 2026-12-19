import type { MappedOrder } from "../payload.js";

export interface ShopAdapter {
  platform: MappedOrder["platform"];
  listRecentOrders(now: Date): Promise<MappedOrder[]>;
  getOrder(orderId: string): Promise<MappedOrder | null>;
  writeTracking(orderId: string, trackingNumber: string, trackingUrl: string | null): Promise<{ ok: boolean; error: string }>;
}

export function asRecord(value: unknown): Record<string, unknown> | null {
  return typeof value === "object" && value !== null ? value as Record<string, unknown> : null;
}

export function pick(record: Record<string, unknown> | null, keys: string[]): unknown {
  if (!record) return undefined;
  for (const key of keys) {
    if (record[key] !== undefined && record[key] !== null && String(record[key]).trim() !== "") {
      return record[key];
    }
    const lower = key.toLowerCase();
    for (const [actual, value] of Object.entries(record)) {
      if (actual.toLowerCase() === lower && value !== undefined && value !== null && String(value).trim() !== "") {
        return value;
      }
    }
  }
  return undefined;
}

export function pickString(record: Record<string, unknown> | null, keys: string[]): string {
  const value = pick(record, keys);
  return value === undefined ? "" : String(value).trim();
}

export function pickNumber(record: Record<string, unknown> | null, keys: string[]): number | null {
  const value = pick(record, keys);
  if (value === undefined) return null;
  const number = Number(value);
  return Number.isFinite(number) ? number : null;
}

export function nested(record: Record<string, unknown> | null, keys: string[]): Record<string, unknown> | null {
  return asRecord(pick(record, keys) ?? null);
}
