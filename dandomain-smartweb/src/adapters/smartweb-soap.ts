import type { ConnectorConfig } from "../config.js";
import { joinName, type MappedOrder } from "../payload.js";
import { soapEnvelope, soapFault, xmlBlocks, xmlTag } from "../xml.js";
import type { ShopAdapter } from "./types.js";

const ORDER_FIELDS = [
  "Id",
  "Status",
  "TrackingCode",
  "DeliveryId",
  "Customer",
  "Delivery",
  "OrderLines",
  "CustomerComment",
  "OrderComment",
].join(",");

export function mapSmartWebSoapOrder(orderXml: string, deliveryXml = "", customerXml = ""): MappedOrder | null {
  const orderId = xmlTag(orderXml, "Id");
  if (!orderId) return null;
  const customer = customerXml || xmlTag(orderXml, "Customer") || orderXml;
  const delivery = deliveryXml || xmlTag(orderXml, "Delivery") || "";
  const shippingAddress = xmlTag(customer, "ShippingAddress") || xmlTag(customer, "Address");
  const postal = xmlTag(customer, "ShippingZip") || xmlTag(customer, "Zip");
  if (!shippingAddress || !postal) return null;
  const name = joinName(
    xmlTag(customer, "ShippingFirstname") || xmlTag(customer, "Firstname"),
    xmlTag(customer, "ShippingLastname") || xmlTag(customer, "Lastname"),
  );
  const lines = xmlBlocks(orderXml, "OrderLine");
  const titles = lines.map((line) => xmlTag(line, "Title") || xmlTag(line, "ProductTitle")).filter(Boolean);
  const status = xmlTag(orderXml, "Status");
  return {
    platform: "smartweb",
    orderId,
    orderReference: `SW-${orderId}`,
    shippingMethodId: xmlTag(delivery, "DeliveryMethodId") || xmlTag(orderXml, "DeliveryId"),
    shippingMethodName: xmlTag(delivery, "Title"),
    recipientName: name,
    recipientPhone: xmlTag(customer, "ShippingMobile") || xmlTag(customer, "ShippingPhone") || xmlTag(customer, "Mobile") || xmlTag(customer, "Phone"),
    recipientEmail: xmlTag(customer, "ShippingEmail") || xmlTag(customer, "Email"),
    recipientCompany: xmlTag(customer, "ShippingCompany") || xmlTag(customer, "Company"),
    deliveryAddress: shippingAddress,
    deliveryAddress2: xmlTag(customer, "ShippingAddress2") || xmlTag(customer, "Address2"),
    deliveryCity: xmlTag(customer, "ShippingCity") || xmlTag(customer, "City"),
    deliveryPostal: postal,
    country: xmlTag(customer, "ShippingCountry") || xmlTag(customer, "Country") || "DK",
    weightKg: null,
    titles,
    tags: [],
    comments: [xmlTag(orderXml, "CustomerComment"), xmlTag(orderXml, "OrderComment")].filter(Boolean),
    cancelled: status === "5" || status.toLowerCase().includes("cancel"),
    incomplete: status === "0" || status === "99",
  };
}

export function createSmartWebSoapAdapter(config: ConnectorConfig, fetchImpl: typeof fetch): ShopAdapter {
  let cookie = "";

  async function soap(action: string, fields: Record<string, string | number> = {}): Promise<string> {
    const endpoint = config.soapEndpoint || soapEndpointFromWsdl(config.soapWsdl);
    const headers: Record<string, string> = {
      "Content-Type": "text/xml; charset=utf-8",
      SOAPAction: action,
    };
    if (cookie) headers.Cookie = cookie;
    const response = await fetchImpl(endpoint, {
      method: "POST",
      headers,
      body: soapEnvelope(action, fields),
    });
    const setCookie = response.headers.get("set-cookie");
    if (setCookie) cookie = setCookie.split(";")[0] ?? cookie;
    const xml = await response.text();
    const fault = soapFault(xml);
    if (!response.ok || fault) {
      throw new Error(fault || `SmartWeb SOAP HTTP ${response.status}`);
    }
    return xml;
  }

  async function connect(): Promise<void> {
    await soap("Solution_Connect", { Username: config.soapUsername, Password: config.soapPassword });
    await soap("Solution_SetLanguage", { LanguageISO: "DK" });
    await soap("Order_SetFields", { Fields: ORDER_FIELDS });
  }

  async function hydrate(orderXml: string): Promise<MappedOrder | null> {
    let customerXml = xmlTag(orderXml, "Customer");
    let deliveryXml = xmlTag(orderXml, "Delivery");
    const deliveryId = xmlTag(orderXml, "DeliveryId") || xmlTag(deliveryXml, "Id");
    if (!xmlTag(customerXml, "ShippingAddress") && !xmlTag(customerXml, "Address")) {
      const orderId = xmlTag(orderXml, "Id");
      if (orderId) {
        const full = await soap("Order_GetById", { OrderId: Number(orderId) });
        customerXml = xmlTag(full, "Customer") || customerXml;
        deliveryXml = xmlTag(full, "Delivery") || deliveryXml;
        orderXml = full;
      }
    }
    if (!xmlTag(deliveryXml, "Title") && deliveryId) {
      deliveryXml = await soap("Order_GetDelivery", { DeliveryId: Number(deliveryId) });
    }
    return mapSmartWebSoapOrder(orderXml, deliveryXml, customerXml);
  }

  return {
    platform: "smartweb",
    async listRecentOrders(now) {
      await connect();
      const end = formatSoapDate(now);
      const start = formatSoapDate(new Date(now.getTime() - 3 * 24 * 60 * 60 * 1000));
      const xml = await soap("Order_GetByDate", { Start: start, End: end, Status: "1,2,3,4,6,7" });
      const orders = xmlBlocks(xml, "Order");
      const mapped: MappedOrder[] = [];
      for (const orderXml of orders) {
        const row = await hydrate(orderXml);
        if (row) mapped.push(row);
      }
      return mapped;
    },
    async getOrder(orderId) {
      await connect();
      const xml = await soap("Order_GetById", { OrderId: Number(orderId) });
      return hydrate(xml);
    },
    async writeTracking(orderId, trackingNumber) {
      await connect();
      const xml = await soap("Order_UpdateTrackingCode", { OrderId: Number(orderId), TrackingCode: trackingNumber });
      const result = xmlTag(xml, "Order_UpdateTrackingCodeResult") || xmlTag(xml, "return");
      const ok = result === "" || result.toLowerCase() === "true" || result === "1";
      return { ok, error: ok ? "" : "SmartWeb afviste trackingnummeret" };
    },
  };
}

export function soapEndpointFromWsdl(wsdl: string): string {
  return wsdl.replace(/service\.wsdl$/i, "service.php").replace(/\.wsdl$/i, "");
}

function formatSoapDate(now: Date): string {
  return now.toISOString().slice(0, 19).replace("T", " ");
}
