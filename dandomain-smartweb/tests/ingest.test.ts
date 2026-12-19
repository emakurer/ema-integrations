import { describe, expect, it } from "vitest";
import { loadConfig } from "../src/config.js";
import { createEmaClient } from "../src/ema-client.js";
import { ingestMappedOrder, qualificationReason } from "../src/ingest.js";
import type { MappedOrder } from "../src/payload.js";
import { MemoryOrderStore } from "../src/store.js";
import type { ShopAdapter } from "../src/adapters/types.js";

const now = new Date("2026-12-08T12:00:00Z");

const zealand: MappedOrder = {
  platform: "dandomain",
  orderId: "1422",
  orderReference: "DD-1422",
  shippingMethodId: "48",
  shippingMethodName: "EMA Kurer – levering i aften",
  recipientName: "Anna Jensen",
  recipientPhone: "22334455",
  recipientEmail: "anna@example.dk",
  recipientCompany: "",
  deliveryAddress: "Østerbrogade 12",
  deliveryAddress2: "2. th",
  deliveryCity: "København Ø",
  deliveryPostal: "2100",
  country: "DK",
  weightKg: 1.2,
  titles: ["Uldtrøje"],
  tags: [],
  comments: [],
  cancelled: false,
  incomplete: false,
};

function config() {
  return loadConfig({
    EMA_API_KEY: "ema_test_example",
    SHIPPING_METHOD_NAME: "EMA Kurer – levering i aften",
    SHIPPING_METHOD_ID: "48",
  });
}

describe("ingest, qualification and idempotency", () => {
  it("creates a parcel once and writes tracking back", async () => {
    const calls: Array<{ url: string; init?: RequestInit }> = [];
    const fetchImpl: typeof fetch = async (input, init) => {
      calls.push({ url: String(input), init });
      return new Response(JSON.stringify({
        parcel: { id: "p1", trackingNumber: "EMA261208A1B2C3", status: "CREATED", trackingUrl: "https://portal.emakurer.dk/track/tok" },
      }), { status: 201 });
    };
    const store = new MemoryOrderStore();
    const writes: string[] = [];
    const adapter: ShopAdapter = {
      platform: "dandomain",
      listRecentOrders: async () => [],
      getOrder: async () => zealand,
      writeTracking: async (_id, tracking) => {
        writes.push(tracking);
        return { ok: true, error: "" };
      },
    };
    const ema = createEmaClient({ baseUrl: "https://api.emakurer.dk", apiKey: "ema_test_example", fetchImpl });
    const first = await ingestMappedOrder({ order: zealand, config: config(), store, ema, adapter, now });
    const second = await ingestMappedOrder({ order: zealand, config: config(), store, ema, adapter, now });
    expect(first.body).toMatchObject({ ok: true, trackingNumber: "EMA261208A1B2C3" });
    expect(second.body).toMatchObject({ duplicate: true, trackingNumber: "EMA261208A1B2C3" });
    expect(calls).toHaveLength(1);
    expect(calls[0]?.url).toBe("https://api.emakurer.dk/api/v1/parcels");
    expect(new Headers(calls[0]?.init?.headers).get("X-EMA-API-Key")).toBe("ema_test_example");
    expect(JSON.parse(String(calls[0]?.init?.body))).toMatchObject({
      orderReference: "DD-1422",
      serviceType: "SAME_DAY_EVENING",
      source: "api_v1",
    });
    expect(writes).toEqual(["EMA261208A1B2C3"]);
  });

  it("treats an EMA duplicate response as success without creating a second parcel", async () => {
    const fetchImpl: typeof fetch = async () => new Response(JSON.stringify({
      duplicate: true,
      parcel: { id: "p1", trackingNumber: "EMA1", trackingUrl: "https://portal.emakurer.dk/track/tok" },
    }), { status: 200 });
    const store = new MemoryOrderStore();
    const ema = createEmaClient({ baseUrl: "https://api.emakurer.dk/api/v1", apiKey: "ema_test_example", fetchImpl });
    const result = await ingestMappedOrder({ order: zealand, config: config(), store, ema, now });
    expect(result.body).toMatchObject({ ok: true, duplicate: true, trackingNumber: "EMA1" });
    expect(store.get("dandomain:1422")?.status).toBe("duplicate");
  });

  it("ignores orders outside Zealand, other shipping methods, and chilled goods", () => {
    expect(qualificationReason({ ...zealand, deliveryPostal: "8000" }, config())).toBe("outside_coverage");
    expect(qualificationReason({ ...zealand, shippingMethodId: "1", shippingMethodName: "GLS" }, config())).toBe("not_ema");
    expect(qualificationReason({ ...zealand, titles: ["Kølevarer ost"] }, config())).toBe("temperature_controlled");
    expect(qualificationReason({ ...zealand, country: "SE" }, config())).toBe("outside_coverage");
  });
});
