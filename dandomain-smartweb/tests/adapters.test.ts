import { describe, expect, it } from "vitest";
import { loadConfig } from "../src/config.js";
import { createDandomainAdapter, dandomainAuthHeader } from "../src/adapters/dandomain.js";
import { createGraphqlAdapter } from "../src/adapters/graphql.js";
import { createSmartWebSoapAdapter, soapEndpointFromWsdl } from "../src/adapters/smartweb-soap.js";
import { emaBaseUrl, createEmaClient } from "../src/ema-client.js";
import { signDandomainWebhook, verifyDandomainWebhook } from "../src/hmac.js";

describe("shop adapters and EMA client", () => {
  it("calls Dandomain REST v2 with Basic auth and writes the track number", async () => {
    const calls: Array<{ url: string; init?: RequestInit }> = [];
    const fetchImpl: typeof fetch = async (input, init) => {
      calls.push({ url: String(input), init });
      if (String(input).includes("/trackNumber")) return new Response("true", { status: 200 });
      return new Response(JSON.stringify({
        id: 1422,
        deliveryInfo: { name: "Anna Jensen", address: "Algade 1", zipCode: "4000", city: "Roskilde", country: "DK" },
        shippingInfo: { shippingMethodId: 48, shippingMethodName: "EMA Kurer – levering i aften" },
      }), { status: 200, headers: { "Content-Type": "application/json" } });
    };
    const adapter = createDandomainAdapter(loadConfig({
      DANDOMAIN_SHOP_URL: "https://myshop.dk",
      DANDOMAIN_API_KEY: "shop-key",
    }), fetchImpl);
    const order = await adapter.getOrder("1422");
    expect(order?.orderReference).toBe("DD-1422");
    expect(calls[0]?.url).toBe("https://myshop.dk/admin/WEBAPI/v2/orders/1422");
    expect(new Headers(calls[0]?.init?.headers).get("Authorization")).toBe(dandomainAuthHeader("shop-key"));
    const written = await adapter.writeTracking("1422", "EMA1", null);
    expect(written.ok).toBe(true);
    expect(calls[1]?.url).toBe("https://myshop.dk/admin/WEBAPI/v2/orders/1422/trackNumber");
  });

  it("polls SmartWeb SOAP and updates the tracking code", async () => {
    const actions: string[] = [];
    const fetchImpl: typeof fetch = async (_input, init) => {
      const body = String(init?.body ?? "");
      const action = body.match(/<(Solution_Connect|Solution_SetLanguage|Order_SetFields|Order_GetByDate|Order_GetById|Order_GetDelivery|Order_UpdateTrackingCode)/)?.[1] ?? "";
      actions.push(action);
      const xml = action === "Order_GetByDate" || action === "Order_GetById"
        ? `<Order><Id>77</Id><Status>1</Status><DeliveryId>9</DeliveryId>
            <Customer><ShippingFirstname>Anna</ShippingFirstname><ShippingLastname>Jensen</ShippingLastname>
            <ShippingAddress>Algade 1</ShippingAddress><ShippingZip>4000</ShippingZip><ShippingCity>Roskilde</ShippingCity><ShippingCountry>DK</ShippingCountry></Customer>
            <Delivery><DeliveryMethodId>12</DeliveryMethodId><Title>EMA Kurer – levering i aften</Title></Delivery></Order>`
        : action === "Order_UpdateTrackingCode"
          ? `<Order_UpdateTrackingCodeResult>true</Order_UpdateTrackingCodeResult>`
          : `<ok>true</ok>`;
      return new Response(xml, { status: 200, headers: { "set-cookie": "SOAPSESS=abc" } });
    };
    const adapter = createSmartWebSoapAdapter(loadConfig({
      SMARTWEB_SOAP_USERNAME: "api-user",
      SMARTWEB_SOAP_PASSWORD: "secret",
    }), fetchImpl);
    const orders = await adapter.listRecentOrders(new Date("2026-12-08T12:00:00Z"));
    expect(orders[0]).toMatchObject({ orderReference: "SW-77", deliveryPostal: "4000" });
    expect(soapEndpointFromWsdl("https://api.hostedshop.io/service.wsdl")).toBe("https://api.hostedshop.io/service.php");
    const written = await adapter.writeTracking("77", "EMA1", null);
    expect(written.ok).toBe(true);
    expect(actions).toContain("Solution_Connect");
    expect(actions).toContain("Order_UpdateTrackingCode");
  });

  it("authenticates GraphQL with client credentials and lists orders", async () => {
    const fetchImpl: typeof fetch = async (input) => {
      if (String(input).includes("/auth/oauth/token")) {
        return new Response(JSON.stringify({ access_token: "tok", expires_in: 3600 }), { status: 200 });
      }
      return new Response(JSON.stringify({
        data: {
          orders: {
            data: [{
              id: "88",
              customer: {
                shippingFirstname: "Bo",
                shippingLastname: "Hansen",
                shippingAddress: "Hovedgaden 2",
                shippingZip: "4600",
                shippingCity: "Køge",
                shippingCountry: "DK",
              },
              delivery: { deliveryMethodId: "3", title: "EMA Kurer – levering i aften" },
            }],
          },
        },
      }), { status: 200 });
    };
    const adapter = createGraphqlAdapter(loadConfig({
      GRAPHQL_TENANT: "shop99999",
      GRAPHQL_CLIENT_ID: "id",
      GRAPHQL_CLIENT_SECRET: "secret",
    }), fetchImpl, "smartweb");
    const orders = await adapter.listRecentOrders(new Date());
    expect(orders[0]?.orderReference).toBe("SW-88");
  });

  it("verifies Dandomain webhook HMAC and talks to the EMA health endpoint", async () => {
    const payload = "{\"id\":\"1422\"}";
    const header = signDandomainWebhook(payload, "token");
    expect(verifyDandomainWebhook(payload, header, "token")).toBe(true);
    expect(verifyDandomainWebhook(payload, "nope", "token")).toBe(false);
    expect(emaBaseUrl("https://api.emakurer.dk/api/v1/")).toBe("https://api.emakurer.dk");
    const fetchImpl: typeof fetch = async (input, init) => {
      expect(String(input)).toBe("https://api.emakurer.dk/api/v1/health");
      expect(new Headers(init?.headers).get("X-EMA-API-Key")).toBe("ema_test_example");
      return new Response(JSON.stringify({ ok: true, test: true }), { status: 200 });
    };
    const health = await createEmaClient({ baseUrl: "https://api.emakurer.dk", apiKey: "ema_test_example", fetchImpl }).health();
    expect(health).toMatchObject({ ok: true, test: true });
  });
});
