import { readdirSync, readFileSync, statSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";
import { loadEnv } from "../src/config.js";
import { isEveningPostcode } from "../src/coverage.js";
import { deliveryDayIso, deliverySentence, isBeforeCutoff, isWeekday } from "../src/cutoff.js";
import { createEmaClient, emaBaseUrl } from "../src/ema-client.js";
import { mentionsColdChain } from "../src/goods.js";
import { signShoporamaWebhook, verifyShoporamaWebhook } from "../src/hmac.js";
import { extractOrderId, pollOrders } from "../src/ingest.js";
import {
  destination,
  orderUsesEma,
  shipmentPayload,
  skipReason,
  type ShoporamaOrder,
} from "../src/orders.js";
import { createApp, createIngestDeps } from "../src/server.js";
import { countryLookup } from "../src/shoporama-client.js";
import { MemoryOrderStore } from "../src/store.js";

const noon = new Date("2026-12-08T12:00:00Z");
const afterCutoff = new Date("2026-12-08T15:00:00Z");
const saturday = new Date("2026-12-19T10:23:00Z");
const fridayLate = new Date("2026-12-11T14:01:00Z");

const countries = countryLookup([{ country_id: 57, code: "DK", name: "Danmark" }]);

const zealandOrder: ShoporamaOrder = {
  order_id: 56789,
  webshop_order_id: 4522,
  email: "ordre@example.dk",
  phone: "22334455",
  order_name: "Faktura Navn",
  order_address: "Fakturavej 1",
  order_zipcode: "2100",
  order_city: "København Ø",
  order_country_id: 57,
  del_name: "Modtager Test",
  del_company_name: "Butik ApS",
  del_address: "Østerbrogade 12",
  del_address_2: "2. th",
  del_zipcode: "2100",
  del_city: "København Ø",
  del_country_id: 57,
  shipping_id: 88,
  shipping_name: "EMA Kurer – levering i aften",
  paid: 1,
  status: "new",
  label_weight: 1500,
  products: [{ name: "Uldsweater", amount: 1, shipping_weight: 400 }],
};

function env(overrides: Record<string, string> = {}) {
  return loadEnv({
    SHOPORAMA_SHOP_URL: "https://dinshop.dk",
    SHOPORAMA_API_TOKEN: "shop-token",
    SHOPORAMA_WEBHOOK_SECRET: "hook-secret",
    SHOPORAMA_SHIPPING_ID: "88",
    EMA_API_KEY: "ema_live_example",
    EMA_BASE_URL: "https://api.emakurer.dk",
    CONNECTOR_ADMIN_TOKEN: "admin-token",
    REQUIRE_PAID: "true",
    POLL_INTERVAL_SECONDS: "0",
    ...overrides,
  });
}

describe("coverage, cut-off and dry parcels", () => {
  it("accepts Zealand postcodes and refuses the rest", () => {
    for (const postcode of ["2100", "DK-4600", "3699", "4000", "4780", "4793"]) {
      expect(isEveningPostcode("DK", postcode)).toBe(true);
    }
    for (const postcode of ["3700", "3760", "4244", "4305", "4592", "4800", "8000", "5000"]) {
      expect(isEveningPostcode("DK", postcode)).toBe(false);
    }
    expect(isEveningPostcode("SE", "2100")).toBe(false);
  });

  it("uses Europe/Copenhagen cut-off and weekday evening delivery", () => {
    expect(isBeforeCutoff("15:00", noon)).toBe(true);
    expect(isBeforeCutoff("15:00", afterCutoff)).toBe(false);
    expect(isWeekday(noon)).toBe(true);
    expect(isWeekday(saturday)).toBe(false);
    expect(deliveryDayIso("15:00", noon)).toBe("2026-12-08");
    expect(deliverySentence("15:00", noon)).toBe("Levering i aften kl. 18:15–22:30.");
    expect(deliveryDayIso("15:00", afterCutoff)).toBe("2026-12-09");
    expect(deliverySentence("15:00", afterCutoff)).toBe("Levering onsdag aften kl. 18:15–22:30.");
    expect(deliveryDayIso("15:00", fridayLate)).toBe("2026-12-14");
    expect(deliveryDayIso("15:00", saturday)).toBe("2026-12-21");
    expect(deliverySentence("15:00", saturday)).toBe("Levering mandag aften kl. 18:15–22:30.");
  });

  it("flags chilled and frozen goods", () => {
    expect(mentionsColdChain("Kølevarer 1 kg")).toBe(true);
    expect(mentionsColdChain("Frost pizza")).toBe(true);
    expect(mentionsColdChain("Uldsweater")).toBe(false);
  });
});

describe("Shoporama order mapping", () => {
  const match = { shippingId: "88", shippingNames: ["EMA Kurer – levering i aften"] };

  it("maps delivery address, phone, email and reference to the EMA parcel body", () => {
    expect(orderUsesEma(zealandOrder, match)).toBe(true);
    expect(orderUsesEma({ ...zealandOrder, shipping_id: 1, shipping_name: "GLS PakkeShop" }, match)).toBe(false);
    expect(destination(zealandOrder, countries)).toMatchObject({
      name: "Modtager Test",
      address: "Østerbrogade 12",
      address2: "2. th",
      postal: "2100",
      country: "DK",
    });
    expect(shipmentPayload(zealandOrder, countries)).toEqual({
      orderReference: "SHOPORAMA-4522",
      recipientName: "Modtager Test",
      recipientPhone: "22334455",
      recipientEmail: "ordre@example.dk",
      recipientCompany: "Butik ApS",
      deliveryAddress: "Østerbrogade 12",
      deliveryAddress2: "2. th",
      deliveryCity: "København Ø",
      deliveryPostal: "2100",
      serviceType: "SAME_DAY_EVENING",
      source: "api_v1",
      weightKg: 1.5,
    });
  });

  it("falls back to the billing address and skips non-Zealand or cold-chain orders", () => {
    const billingOnly = { ...zealandOrder, del_name: "", del_address: "", del_zipcode: "", del_city: "" };
    expect(shipmentPayload(billingOnly, countries)?.recipientName).toBe("Faktura Navn");
    expect(skipReason({ ...zealandOrder, del_zipcode: "8000", order_zipcode: "8000" }, { match, requirePaid: true, countries })).toBe("outside_coverage");
    expect(skipReason({ ...zealandOrder, products: [{ name: "Kølevarer ost" }] }, { match, requirePaid: true, countries })).toBe("cold_chain");
    expect(skipReason({ ...zealandOrder, paid: 0 }, { match, requirePaid: true, countries })).toBe("unpaid");
    expect(skipReason({ ...zealandOrder, label_weight: 12000 }, { match, requirePaid: true, countries })).toBe("overweight");
  });

  it("reads order_id from both webhook payload shapes", () => {
    expect(extractOrderId({ event: "order_created", data: { order_id: 56789 } })).toBe("56789");
    expect(extractOrderId({ event: "order", action: "create", data: { order_id: 12 } })).toBe("12");
  });
});

describe("EMA and Shoporama HTTP clients", () => {
  it("calls the customer API with X-EMA-API-Key and treats a duplicate as success", async () => {
    expect(emaBaseUrl("https://api.emakurer.dk/api/v1/")).toBe("https://api.emakurer.dk");
    const calls: Array<{ url: string; init?: RequestInit }> = [];
    const fetchImpl: typeof fetch = async (input, init) => {
      calls.push({ url: String(input), init });
      return new Response(JSON.stringify({
        duplicate: true,
        parcel: { id: "p1", trackingNumber: "EMA1", trackingUrl: "https://portal.emakurer.dk/track/tok" },
      }), { status: 200 });
    };
    const client = createEmaClient({ baseUrl: "https://api.emakurer.dk/api/v1", apiKey: "ema_live_example", fetchImpl });
    const created = await client.createShipment(shipmentPayload(zealandOrder, countries)!);
    expect(created.ok).toBe(true);
    expect(created.duplicate).toBe(true);
    expect(calls[0]?.url).toBe("https://api.emakurer.dk/api/v1/parcels");
    expect(new Headers(calls[0]?.init?.headers).get("X-EMA-API-Key")).toBe("ema_live_example");
  });

  it("verifies the Shoporama HMAC and rejects a changed body", () => {
    const raw = "{\"event\":\"order_created\"}";
    const header = signShoporamaWebhook(raw, "hook-secret");
    expect(verifyShoporamaWebhook(raw, header, "hook-secret")).toBe(true);
    expect(verifyShoporamaWebhook(`${raw} `, header, "hook-secret")).toBe(false);
  });
});

describe("connector HTTP app", () => {
  it("creates one parcel from a signed webhook, writes tracking back, and serves lookup plus label", async () => {
    const store = new MemoryOrderStore();
    const calls: Array<{ url: string; method: string; body?: string; auth?: string | null }> = [];
    const fetchImpl: typeof fetch = async (input, init) => {
      const url = String(input);
      const method = (init?.method ?? "GET").toUpperCase();
      calls.push({
        url,
        method,
        body: typeof init?.body === "string" ? init.body : undefined,
        auth: new Headers(init?.headers).get("Authorization") ?? new Headers(init?.headers).get("X-EMA-API-Key"),
      });
      if (url.endsWith("/REST/country")) {
        return new Response(JSON.stringify([{ country_id: 57, code: "DK" }]), { status: 200 });
      }
      if (url.endsWith("/REST/shipping")) {
        return new Response(JSON.stringify([{ shipping_id: 88, name: "EMA Kurer – levering i aften" }]), { status: 200 });
      }
      if (url.endsWith("/REST/order/56789") && method === "GET") {
        return new Response(JSON.stringify(zealandOrder), { status: 200 });
      }
      if (url.endsWith("/REST/order/56789") && method === "PUT") {
        return new Response(JSON.stringify({ ...zealandOrder, tracking_numbers: ["EMA261208A1B2C3"] }), { status: 200 });
      }
      if (url.endsWith("/api/v1/health")) {
        return new Response(JSON.stringify({ ok: true, test: false }), { status: 200 });
      }
      if (url.endsWith("/api/v1/parcels") && method === "POST") {
        return new Response(JSON.stringify({
          parcel: {
            id: "p1",
            trackingNumber: "EMA261208A1B2C3",
            status: "CREATED",
            trackingUrl: "https://portal.emakurer.dk/track/tok",
          },
        }), { status: 201 });
      }
      if (url.endsWith("/label.pdf")) {
        return new Response(Buffer.from("%PDF-demo"), { status: 200, headers: { "Content-Type": "application/pdf" } });
      }
      return new Response(JSON.stringify({ error: `unexpected ${url}` }), { status: 500 });
    };

    const appEnv = env();
    const ingest = createIngestDeps({ env: appEnv, store, fetchImpl, now: () => noon });
    ingest.countries.current = countries;
    ingest.shippingIds.current = ["88"];
    const app = createApp({ env: appEnv, store, fetchImpl, now: () => noon, ingest });

    const raw = JSON.stringify({
      event: "order_created",
      data: { event: "order_created", order_id: 56789, basket_id: 1 },
    });
    const denied = await app(new Request("https://connector.example/webhooks/shoporama", {
      method: "POST",
      body: raw,
    }));
    expect(denied.status).toBe(401);

    const accepted = await app(new Request("https://connector.example/webhooks/shoporama", {
      method: "POST",
      headers: {
        "X-Webhook-Signature": signShoporamaWebhook(raw, "hook-secret"),
        "X-Webhook-Event": "order_created",
        "Content-Type": "application/json",
      },
      body: raw,
    }));
    expect(accepted.status).toBe(200);
    expect(await accepted.json()).toMatchObject({ ok: true, trackingNumber: "EMA261208A1B2C3" });
    expect(store.get("56789")?.trackingNumber).toBe("EMA261208A1B2C3");
    expect(calls.some((call) => call.method === "PUT" && call.url.endsWith("/REST/order/56789"))).toBe(true);
    const parcelCalls = calls.filter((call) => call.url.endsWith("/api/v1/parcels"));
    expect(parcelCalls).toHaveLength(1);
    expect(JSON.parse(parcelCalls[0]?.body ?? "{}")).toMatchObject({
      orderReference: "SHOPORAMA-4522",
      serviceType: "SAME_DAY_EVENING",
      source: "api_v1",
    });

    const replay = await app(new Request("https://connector.example/webhooks/shoporama", {
      method: "POST",
      headers: {
        "X-Webhook-Signature": signShoporamaWebhook(raw, "hook-secret"),
        "Content-Type": "application/json",
      },
      body: raw,
    }));
    expect(await replay.json()).toMatchObject({ duplicate: true, trackingNumber: "EMA261208A1B2C3" });
    expect(calls.filter((call) => call.url.endsWith("/api/v1/parcels"))).toHaveLength(1);

    const lookupDenied = await app(new Request("https://connector.example/orders/56789"));
    expect(lookupDenied.status).toBe(401);
    const lookup = await app(new Request("https://connector.example/orders/56789?token=admin-token"));
    expect(await lookup.json()).toMatchObject({ trackingNumber: "EMA261208A1B2C3" });

    const page = await app(new Request("https://connector.example/?token=admin-token"));
    expect(await page.text()).toContain("EMA261208A1B2C3");

    const label = await app(new Request("https://connector.example/orders/56789/label.pdf?token=admin-token"));
    expect(label.status).toBe(200);
    expect(Buffer.from(await label.arrayBuffer()).subarray(0, 4).toString()).toBe("%PDF");
  });

  it("polls Shoporama orders and stays idempotent across webhook and poll", async () => {
    const store = new MemoryOrderStore();
    let parcelCreates = 0;
    const fetchImpl: typeof fetch = async (input, init) => {
      const url = String(input);
      const method = (init?.method ?? "GET").toUpperCase();
      if (url.includes("/REST/country")) return new Response(JSON.stringify([{ country_id: 57, code: "DK" }]));
      if (url.endsWith("/REST/shipping")) return new Response(JSON.stringify([{ shipping_id: 88, name: "EMA Kurer – levering i aften" }]));
      if (url.includes("/REST/order?") && method === "GET") {
        return new Response(JSON.stringify({ paging: { total: 1 }, orders: [zealandOrder] }));
      }
      if (url.endsWith("/REST/order/56789") && method === "PUT") return new Response(JSON.stringify(zealandOrder));
      if (url.endsWith("/api/v1/parcels")) {
        parcelCreates += 1;
        return new Response(JSON.stringify({
          parcel: { id: "p1", trackingNumber: "EMA1", status: "CREATED", trackingUrl: "https://portal.emakurer.dk/track/tok" },
        }), { status: parcelCreates === 1 ? 201 : 200 });
      }
      return new Response("{}", { status: 200 });
    };
    const appEnv = env();
    const ingest = createIngestDeps({ env: appEnv, store, fetchImpl, now: () => noon });
    const first = await pollOrders(ingest);
    expect(first.created).toBe(1);
    const second = await pollOrders(ingest);
    expect(second.created).toBe(1);
    expect(parcelCreates).toBe(1);
    expect(store.get("56789")?.orderReference).toBe("SHOPORAMA-4522");
  });

  it("serves /health without the admin token", async () => {
    const store = new MemoryOrderStore();
    const fetchImpl: typeof fetch = async (input) => {
      const url = String(input);
      if (url.endsWith("/api/v1/health")) return new Response(JSON.stringify({ test: true }), { status: 200 });
      if (url.endsWith("/REST/shipping")) return new Response(JSON.stringify([]), { status: 200 });
      return new Response("{}", { status: 200 });
    };
    const appEnv = env();
    const ingest = createIngestDeps({ env: appEnv, store, fetchImpl, now: () => noon });
    const app = createApp({ env: appEnv, store, fetchImpl, now: () => noon, ingest });
    const health = await app(new Request("https://connector.example/health"));
    expect(health.status).toBe(200);
    expect(await health.json()).toMatchObject({ ok: true, service: "ema-kurer-shoporama", ema: { test: true } });
  });
});

describe("brand guard", () => {
  it("omits forbidden brand and personal names from the connector files", () => {
    const root = join(dirname(fileURLToPath(import.meta.url)), "..");
    const forbidden = ["b" + "urd", "f" + "irat"];
    for (const file of listFiles(root)) {
      const text = readFileSync(file, "utf8").toLowerCase();
      for (const token of forbidden) {
        expect(text.includes(token), `${file} contains a forbidden name`).toBe(false);
      }
    }
  });
});

function listFiles(root: string): string[] {
  const out: string[] = [];
  for (const name of readdirSync(root)) {
    if (name === "node_modules" || name === "dist" || name === "data") continue;
    const path = join(root, name);
    if (statSync(path).isDirectory()) out.push(...listFiles(path));
    else if (!name.endsWith(".png")) out.push(path);
  }
  return out;
}
