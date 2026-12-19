import { describe, expect, it } from "vitest";
import { mapDandomainOrder } from "../src/adapters/dandomain.js";
import { mapGraphqlOrder } from "../src/adapters/graphql.js";
import { mapSmartWebSoapOrder } from "../src/adapters/smartweb-soap.js";
import { parseWebhook } from "../src/adapters/webhook.js";
import { matchesShippingMethod, shipmentPayload } from "../src/payload.js";
import { orderHasBlockedGoods, weightIsAllowed } from "../src/goods.js";

const dandomainOrder = {
  id: 1422,
  totalWeight: 1.2,
  incomplete: false,
  deliveryInfo: {
    name: "Anna Jensen",
    address: "Østerbrogade 12",
    address2: "2. th",
    city: "København Ø",
    zipCode: "2100",
    country: "Danmark",
    phone: "22334455",
    email: "anna@example.dk",
  },
  shippingInfo: {
    shippingMethodId: 48,
    shippingMethodName: "EMA Kurer – levering i aften",
  },
  orderLines: [{ productTitle: "Uldtrøje", quantity: 1, weight: 1.2 }],
};

describe("order mapping", () => {
  it("maps a Dandomain REST order to an EMA evening parcel", () => {
    const mapped = mapDandomainOrder(dandomainOrder);
    expect(mapped).toMatchObject({
      platform: "dandomain",
      orderId: "1422",
      orderReference: "DD-1422",
      shippingMethodId: "48",
      recipientName: "Anna Jensen",
      deliveryPostal: "2100",
    });
    expect(matchesShippingMethod(mapped!, "48", "EMA Kurer – levering i aften")).toBe(true);
    expect(shipmentPayload(mapped!)).toMatchObject({
      orderReference: "DD-1422",
      recipientName: "Anna Jensen",
      deliveryAddress: "Østerbrogade 12 2. th",
      deliveryPostal: "2100",
      serviceType: "SAME_DAY_EVENING",
      source: "api_v1",
      weightKg: 1.2,
    });
  });

  it("maps a SmartWeb SOAP order and GraphQL order", () => {
    const soap = mapSmartWebSoapOrder(`
      <Order>
        <Id>77</Id>
        <Status>1</Status>
        <DeliveryId>9</DeliveryId>
        <Customer>
          <ShippingFirstname>Anna</ShippingFirstname>
          <ShippingLastname>Jensen</ShippingLastname>
          <ShippingAddress>Algade 1</ShippingAddress>
          <ShippingZip>4000</ShippingZip>
          <ShippingCity>Roskilde</ShippingCity>
          <ShippingCountry>DK</ShippingCountry>
          <Email>anna@example.dk</Email>
        </Customer>
        <Delivery>
          <DeliveryMethodId>12</DeliveryMethodId>
          <Title>EMA Kurer – levering i aften</Title>
        </Delivery>
      </Order>
    `);
    expect(soap).toMatchObject({ orderReference: "SW-77", deliveryPostal: "4000", shippingMethodId: "12" });

    const graphql = mapGraphqlOrder({
      id: "88",
      customer: {
        shippingFirstname: "Bo",
        shippingLastname: "Hansen",
        shippingAddress: "Hovedgaden 2",
        shippingZip: "4600",
        shippingCity: "Køge",
        shippingCountry: "DK",
        email: "bo@example.dk",
      },
      delivery: { deliveryMethodId: "3", title: "EMA Kurer – levering i aften" },
    }, "smartweb");
    expect(graphql).toMatchObject({ orderReference: "SW-88", recipientName: "Bo Hansen", deliveryPostal: "4600" });
  });

  it("reads a Dandomain webhook that only contains the order id", () => {
    const notice = parseWebhook("dandomain", { id: "1422" }, "orders/created");
    expect(notice).toMatchObject({ platform: "dandomain", orderId: "1422", topic: "orders/created" });
  });

  it("refuses chilled or frozen goods and overweight parcels", () => {
    expect(orderHasBlockedGoods({ titles: ["Frossen pizza"] })).toBe(true);
    expect(orderHasBlockedGoods({ titles: ["Uldtrøje"] })).toBe(false);
    expect(weightIsAllowed(11)).toBe(true);
    expect(weightIsAllowed(11.1)).toBe(false);
  });
});
