import type { ConnectorConfig } from "../config.js";
import { joinName, type MappedOrder } from "../payload.js";
import { asRecord, nested, pick, pickNumber, pickString, type ShopAdapter } from "./types.js";

const ORDER_QUERY = `
query Orders($limit: Int!, $page: Int!) {
  orders(pagination: { limit: $limit, page: $page }, order: { field: id, direction: DESC }) {
    data {
      id
      trackingCode
      customer {
        firstname lastname email phone mobile company
        shippingFirstname shippingLastname shippingAddress shippingAddress2
        shippingCity shippingZip shippingCountry shippingPhone shippingMobile shippingEmail shippingCompany
        address address2 city zip country
      }
      delivery { deliveryMethodId title serviceType }
      orderLines { title productTitle }
    }
  }
}`;

const ORDER_BY_ID = `
query OrderById($id: ID!) {
  orderById(id: $id) {
    id
    trackingCode
    customer {
      firstname lastname email phone mobile company
      shippingFirstname shippingLastname shippingAddress shippingAddress2
      shippingCity shippingZip shippingCountry shippingPhone shippingMobile shippingEmail shippingCompany
      address address2 city zip country
    }
    delivery { deliveryMethodId title serviceType }
    orderLines { title productTitle }
  }
}`;

export function mapGraphqlOrder(body: unknown, platform: MappedOrder["platform"]): MappedOrder | null {
  const order = asRecord(body);
  if (!order) return null;
  const customer = nested(order, ["customer"]) ?? order;
  const delivery = nested(order, ["delivery"]) ?? order;
  const orderId = pickString(order, ["id"]);
  const address = pickString(customer, ["shippingAddress", "address"]);
  const postal = pickString(customer, ["shippingZip", "zip"]);
  if (!orderId || !address || !postal) return null;
  const lines = Array.isArray(pick(order, ["orderLines"])) ? pick(order, ["orderLines"]) as unknown[] : [];
  return {
    platform,
    orderId,
    orderReference: `${platform === "dandomain" ? "DD" : "SW"}-${orderId}`,
    shippingMethodId: pickString(delivery, ["deliveryMethodId", "id"]),
    shippingMethodName: pickString(delivery, ["title", "serviceType"]),
    recipientName: joinName(
      pick(customer, ["shippingFirstname", "firstname"]),
      pick(customer, ["shippingLastname", "lastname"]),
    ),
    recipientPhone: pickString(customer, ["shippingMobile", "shippingPhone", "mobile", "phone"]),
    recipientEmail: pickString(customer, ["shippingEmail", "email"]),
    recipientCompany: pickString(customer, ["shippingCompany", "company"]),
    deliveryAddress: address,
    deliveryAddress2: pickString(customer, ["shippingAddress2", "address2"]),
    deliveryCity: pickString(customer, ["shippingCity", "city"]),
    deliveryPostal: postal,
    country: pickString(customer, ["shippingCountry", "country"]) || "DK",
    weightKg: pickNumber(order, ["totalWeight", "weight"]),
    titles: lines.map((line) => pickString(asRecord(line), ["title", "productTitle"])).filter(Boolean),
    tags: [],
    comments: [pickString(order, ["orderComment", "customerComment"])].filter(Boolean),
    cancelled: false,
    incomplete: false,
  };
}

export function createGraphqlAdapter(
  config: ConnectorConfig,
  fetchImpl: typeof fetch,
  platform: MappedOrder["platform"],
): ShopAdapter {
  let token = "";
  let tokenExpiresAt = 0;

  async function accessToken(now = Date.now()): Promise<string> {
    if (token && now < tokenExpiresAt) return token;
    const body = new URLSearchParams({
      grant_type: "client_credentials",
      client_id: config.graphqlClientId,
      client_secret: config.graphqlClientSecret,
      scope: "",
    });
    const response = await fetchImpl(`https://${config.graphqlTenant}.mywebshop.io/auth/oauth/token`, {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded", Accept: "application/json" },
      body,
    });
    const json = asRecord(await response.json().catch(() => null));
    const access = pickString(json, ["access_token"]);
    if (!response.ok || !access) throw new Error("GraphQL-token kunne ikke hentes");
    token = access;
    const expires = pickNumber(json, ["expires_in"]) ?? 3600;
    tokenExpiresAt = now + Math.max(60, expires - 60) * 1000;
    return token;
  }

  async function graphql(query: string, variables: Record<string, unknown>): Promise<Record<string, unknown> | null> {
    const bearer = await accessToken();
    const response = await fetchImpl(`https://${config.graphqlTenant}.mywebshop.io/api/graphql`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        Authorization: `Bearer ${bearer}`,
      },
      body: JSON.stringify({ query, variables }),
    });
    const json = asRecord(await response.json().catch(() => null));
    if (!response.ok) throw new Error(`GraphQL HTTP ${response.status}`);
    return asRecord(json?.data ?? null);
  }

  return {
    platform,
    async listRecentOrders() {
      const data = await graphql(ORDER_QUERY, { limit: 50, page: 1 });
      const orders = nested(data, ["orders"]);
      const rows = Array.isArray(orders?.data) ? orders.data : [];
      return rows.map((row) => mapGraphqlOrder(row, platform)).filter((row): row is MappedOrder => row !== null);
    },
    async getOrder(orderId) {
      const data = await graphql(ORDER_BY_ID, { id: orderId });
      return mapGraphqlOrder(data?.orderById ?? data?.order ?? null, platform);
    },
    async writeTracking() {
      return { ok: false, error: "GraphQL public schema has no tracking mutation; use SOAP writeback when available" };
    },
  };
}
