import { describe, expect, it } from "vitest";
import { loadConfig } from "../src/config.js";
import { createEmaClient } from "../src/ema-client.js";
import { signDandomainWebhook } from "../src/hmac.js";
import { createApp } from "../src/server.js";
import { MemoryOrderStore } from "../src/store.js";
import type { ShopAdapter } from "../src/adapters/types.js";
import type { MappedOrder } from "../src/payload.js";

const order: MappedOrder = {
  platform: "dandomain",
  orderId: "1422",
  orderReference: "DD-1422",
  shippingMethodId: "48",
  shippingMethodName: "EMA Kurer – levering i aften",
  recipientName: "Anna Jensen",
  recipientPhone: "",
  recipientEmail: "anna@example.dk",
  recipientCompany: "",
  deliveryAddress: "Østerbrogade 12",
  deliveryAddress2: "",
  deliveryCity: "København Ø",
  deliveryPostal: "2100",
  country: "DK",
  weightKg: 1,
  titles: ["Uldtrøje"],
  tags: [],
  comments: [],
  cancelled: false,
  incomplete: false,
};

describe("HTTP server", () => {
  it("exposes /health and creates a parcel from a signed Dandomain webhook", async () => {
    const store = new MemoryOrderStore();
    const fetchImpl: typeof fetch = async (input) => {
      if (String(input).includes("/health")) {
        return new Response(JSON.stringify({ ok: true, test: true }), { status: 200 });
      }
      return new Response(JSON.stringify({
        parcel: { id: "p1", trackingNumber: "EMA1", status: "CREATED", trackingUrl: "https://portal.emakurer.dk/track/tok" },
      }), { status: 201 });
    };
    const adapter: ShopAdapter = {
      platform: "dandomain",
      listRecentOrders: async () => [order],
      getOrder: async () => order,
      writeTracking: async () => ({ ok: true, error: "" }),
    };
    const config = loadConfig({
      EMA_API_KEY: "ema_test_example",
      DANDOMAIN_WEBHOOK_TOKEN: "hook-secret",
      ADMIN_TOKEN: "admin",
      SHIPPING_METHOD_ID: "48",
    });
    const app = createApp({
      config,
      store,
      ema: createEmaClient({ baseUrl: config.emaBaseUrl, apiKey: config.emaApiKey, fetchImpl }),
      adapters: [adapter],
      fetchImpl,
      now: () => new Date("2026-12-08T12:00:00Z"),
    });

    const health = await app(new Request("http://localhost/health"));
    expect(health.status).toBe(200);
    expect(await health.json()).toMatchObject({ ok: true, service: "ema-kurer-dandomain-smartweb" });

    const payload = JSON.stringify({ id: "1422" });
    const webhook = await app(new Request("http://localhost/webhooks/dandomain", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-Hmac-Sha256": signDandomainWebhook(payload, "hook-secret"),
        "X-Webhook-Topic": "orders/created",
      },
      body: payload,
    }));
    expect(webhook.status).toBe(200);
    expect(await webhook.json()).toMatchObject({ ok: true, trackingNumber: "EMA1" });

    const denied = await app(new Request("http://localhost/admin"));
    expect(denied.status).toBe(401);
    const admin = await app(new Request("http://localhost/admin?token=admin"));
    expect(admin.status).toBe(200);
    expect(await admin.text()).toContain("EMA1");
  });
});
