import type { ConnectorConfig } from "../config.js";
import { joinName, trim, type MappedOrder } from "../payload.js";
import { asRecord, nested, pick, pickNumber, pickString, type ShopAdapter } from "./types.js";

export function mapDandomainOrder(body: unknown): MappedOrder | null {
  const order = asRecord(body);
  if (!order) return null;
  const delivery = nested(order, ["deliveryInfo", "DeliveryInfo", "altDeliveryInfo", "delivery", "shippingAddress"])
    ?? nested(order, ["customerInfo", "CustomerInfo"])
    ?? order;
  const customer = nested(order, ["customerInfo", "CustomerInfo", "customer"]) ?? order;
  const shipping = nested(order, ["shippingInfo", "ShippingInfo", "shipping"]) ?? order;
  const orderId = pickString(order, ["id", "Id", "orderId", "orderNumber", "OrderNumber"]);
  if (!orderId) return null;

  const address = pickString(delivery, ["address", "Address", "address1", "deliveryAddress", "street"]);
  const postal = pickString(delivery, ["zipCode", "ZipCode", "zip", "postal", "postcode", "deliveryZip"]);
  if (!address || !postal) return null;

  const name = pickString(delivery, ["name", "Name", "attention", "Attention", "deliveryName", "recipientName"])
    || joinName(pick(delivery, ["firstName", "firstname"]), pick(delivery, ["lastName", "lastname"]))
    || pickString(customer, ["name", "attention", "Attention"]);

  const lines = Array.isArray(pick(order, ["orderLines", "OrderLines", "lines"]))
    ? pick(order, ["orderLines", "OrderLines", "lines"]) as unknown[]
    : [];
  const titles = lines.map((line) => pickString(asRecord(line), ["productTitle", "title", "name", "ProductTitle"])).filter(Boolean);
  const tags = lines.flatMap((line) => {
    const record = asRecord(line);
    const raw = pick(record, ["tags", "Tags"]);
    if (Array.isArray(raw)) return raw.map((item) => String(item));
    return pickString(record, ["tags", "Tags"]).split(",").map((item) => item.trim()).filter(Boolean);
  });

  const weight = pickNumber(order, ["totalWeight", "TotalWeight", "weight"])
    ?? sumLineWeight(lines);

  return {
    platform: "dandomain",
    orderId,
    orderReference: `DD-${orderId}`,
    shippingMethodId: pickString(shipping, ["shippingMethodId", "ShippingMethodId", "shippingId", "ShippingId", "id"])
      || pickString(order, ["shippingId", "shippingMethodId", "ShippingId"]),
    shippingMethodName: pickString(shipping, ["shippingMethodName", "ShippingMethodName", "title", "Title", "name"])
      || pickString(order, ["shippingMethodName", "deliveryTitle", "DELIVERY_TITLE"]),
    recipientName: name,
    recipientPhone: pickString(delivery, ["phone", "Phone", "mobile", "Mobile"])
      || pickString(customer, ["phone", "Phone", "mobile"]),
    recipientEmail: pickString(delivery, ["email", "Email"]) || pickString(customer, ["email", "Email"]) || pickString(order, ["email"]),
    recipientCompany: pickString(delivery, ["company", "Company", "companyName"]),
    deliveryAddress: address,
    deliveryAddress2: pickString(delivery, ["address2", "Address2", "address_2"]),
    deliveryCity: pickString(delivery, ["city", "City", "deliveryCity"]),
    deliveryPostal: postal,
    country: pickString(delivery, ["country", "Country", "countryCode", "CountryCode"]) || "DK",
    weightKg: weight,
    titles,
    tags,
    comments: [
      pickString(order, ["comment", "Comment", "customerComment", "CustomerComment"]),
    ].filter(Boolean),
    cancelled: isCancelled(order),
    incomplete: pick(order, ["incomplete", "Incomplete"]) === true,
  };
}

export function createDandomainAdapter(config: ConnectorConfig, fetchImpl: typeof fetch): ShopAdapter {
  const auth = dandomainAuthHeader(config.dandomainApiKey);

  async function request(path: string, init: RequestInit = {}): Promise<Response> {
    const headers = new Headers(init.headers);
    headers.set("Accept", "application/json");
    headers.set("Authorization", auth);
    return fetchImpl(`${config.dandomainShopUrl}${path}`, { ...init, headers });
  }

  return {
    platform: "dandomain",
    async listRecentOrders(now) {
      const end = now.toISOString();
      const start = new Date(now.getTime() - 3 * 24 * 60 * 60 * 1000).toISOString();
      if (config.dandomainApiVersion === "v1") {
        const response = await fetchImpl(
          `${config.dandomainShopUrl}/admin/webapi/Endpoints/v1_0/OrderService/${encodeURIComponent(config.dandomainApiKey)}/GetByDateInterval?start=${encodeURIComponent(start.slice(0, 10))}&end=${encodeURIComponent(end.slice(0, 10))}`,
          { headers: { Accept: "application/json" } },
        );
        return mapOrderList(await readJson(response));
      }
      const response = await request(`/admin/WEBAPI/v2/orders?start=${encodeURIComponent(start)}&end=${encodeURIComponent(end)}`);
      return mapOrderList(await readJson(response));
    },
    async getOrder(orderId) {
      if (config.dandomainApiVersion === "v1") {
        const response = await fetchImpl(
          `${config.dandomainShopUrl}/admin/webapi/Endpoints/v1_0/OrderService/${encodeURIComponent(config.dandomainApiKey)}/${encodeURIComponent(orderId)}`,
          { headers: { Accept: "application/json" } },
        );
        return mapDandomainOrder(await readJson(response));
      }
      const response = await request(`/admin/WEBAPI/v2/orders/${encodeURIComponent(orderId)}`);
      const json = await readJson(response);
      return mapDandomainOrder(unwrapOrder(json));
    },
    async writeTracking(orderId, trackingNumber) {
      if (config.dandomainApiVersion === "v1") {
        const response = await fetchImpl(
          `${config.dandomainShopUrl}/admin/webapi/Endpoints/v1_0/OrderService/${encodeURIComponent(config.dandomainApiKey)}/SetTrackNumber/${encodeURIComponent(orderId)}?trackNumber=${encodeURIComponent(trackingNumber)}`,
          { method: "PUT", headers: { "Content-Length": "0" } },
        );
        return { ok: response.ok, error: response.ok ? "" : `Dandomain tracking HTTP ${response.status}` };
      }
      const response = await request(`/admin/WEBAPI/v2/orders/${encodeURIComponent(orderId)}/trackNumber`, {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ trackNumber: trackingNumber }),
      });
      return { ok: response.ok, error: response.ok ? "" : `Dandomain tracking HTTP ${response.status}` };
    },
  };
}

export function dandomainAuthHeader(apiKey: string): string {
  return `Basic ${Buffer.from(`:${apiKey}`, "utf8").toString("base64")}`;
}

function mapOrderList(json: unknown): MappedOrder[] {
  const rows = Array.isArray(json)
    ? json
    : Array.isArray(asRecord(json)?.orders)
      ? asRecord(json)?.orders as unknown[]
      : Array.isArray(asRecord(json)?.items)
        ? asRecord(json)?.items as unknown[]
        : [];
  return rows.map(mapDandomainOrder).filter((row): row is MappedOrder => row !== null);
}

function unwrapOrder(json: unknown): unknown {
  const record = asRecord(json);
  if (!record) return json;
  return record.order ?? record.data ?? json;
}

async function readJson(response: Response): Promise<unknown> {
  const text = await response.text();
  if (!text) return null;
  try {
    return JSON.parse(text) as unknown;
  } catch {
    return null;
  }
}

function sumLineWeight(lines: unknown[]): number | null {
  let total = 0;
  let found = false;
  for (const line of lines) {
    const record = asRecord(line);
    const weight = pickNumber(record, ["weight", "Weight", "totalWeight"]);
    const qty = pickNumber(record, ["quantity", "Quantity", "amount"]) ?? 1;
    if (weight !== null && weight > 0) {
      total += weight * qty;
      found = true;
    }
  }
  return found ? total : null;
}

function isCancelled(order: Record<string, unknown>): boolean {
  const state = pickString(order, ["orderState", "state", "status", "Status"]).toLowerCase();
  return state.includes("cancel") || state.includes("annull");
}

export function webhookOrderId(body: unknown): string {
  const record = asRecord(body);
  if (!record) return "";
  return trim(pick(record, ["id", "Id", "orderId", "orderNumber"]));
}
