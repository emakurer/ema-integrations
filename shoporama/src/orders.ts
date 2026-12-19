import { MAX_WEIGHT_KG, SERVICE_NAME } from "./config.js";
import { isDenmark, isEveningPostcode, normalizePostcode } from "./coverage.js";
import { orderHasColdChainGoods } from "./goods.js";

export interface ShoporamaProduct {
  name?: string | null;
  amount?: number | string | null;
  shipping_weight?: number | string | null;
  comment?: string | null;
}

export interface ShoporamaOrder {
  order_id?: number | string | null;
  webshop_order_id?: number | string | null;
  email?: string | null;
  phone?: string | null;
  order_name?: string | null;
  order_company_name?: string | null;
  order_address?: string | null;
  order_address_2?: string | null;
  order_zipcode?: string | null;
  order_city?: string | null;
  order_country_id?: number | string | null;
  order_country?: string | null;
  del_name?: string | null;
  del_company_name?: string | null;
  del_address?: string | null;
  del_address_2?: string | null;
  del_zipcode?: string | null;
  del_city?: string | null;
  del_country_id?: number | string | null;
  del_country?: string | null;
  shipping_id?: number | string | null;
  shipping_name?: string | null;
  shipping?: string | { method?: string | null; name?: string | null } | null;
  paid?: boolean | number | string | null;
  status?: string | null;
  comments?: string | null;
  internal_comments?: string | null;
  is_historical?: boolean | null;
  shipping_weight?: number | string | null;
  label_weight?: number | string | null;
  tracking_numbers?: unknown;
  products?: ShoporamaProduct[] | null;
  customer?: { email?: string | null; phone?: string | null; name?: string | null } | null;
  created?: string | null;
  time?: string | number | null;
}

export interface EmaShipmentInput {
  orderReference: string;
  recipientName: string;
  recipientPhone?: string;
  recipientEmail?: string;
  recipientCompany?: string;
  deliveryAddress: string;
  deliveryAddress2?: string;
  deliveryCity: string;
  deliveryPostal: string;
  serviceType: "SAME_DAY_EVENING";
  source: "api_v1";
  weightKg?: number;
}

export interface CountryLookup {
  codeFor(countryId: unknown): string;
}

export interface ShippingMatch {
  shippingId: string;
  shippingNames: string[];
  resolvedIds?: string[];
}

const CANCELLED = new Set(["cancelled", "canceled", "annulleret", "credit", "credited"]);

export function orderIdentity(order: ShoporamaOrder): { id: string; webshopOrderId: string; reference: string } | null {
  if (order.order_id === undefined || order.order_id === null || String(order.order_id).trim() === "") return null;
  const id = String(order.order_id).trim();
  const webshop = order.webshop_order_id !== undefined && order.webshop_order_id !== null
    ? String(order.webshop_order_id).trim()
    : "";
  const reference = webshop && webshop !== "0" ? `SHOPORAMA-${webshop}` : `shoporama-${id}`;
  return { id, webshopOrderId: webshop, reference };
}

export function isPaid(order: ShoporamaOrder): boolean {
  const paid = order.paid;
  return paid === true || paid === 1 || paid === "1" || paid === "true";
}

export function isCancelled(order: ShoporamaOrder): boolean {
  return CANCELLED.has(String(order.status ?? "").trim().toLowerCase());
}

export function shippingName(order: ShoporamaOrder): string {
  if (typeof order.shipping_name === "string" && order.shipping_name.trim()) return order.shipping_name.trim();
  if (typeof order.shipping === "string" && order.shipping.trim()) return order.shipping.trim();
  if (order.shipping && typeof order.shipping === "object") {
    const nested = (order.shipping.method ?? order.shipping.name ?? "").trim();
    if (nested) return nested;
  }
  return "";
}

export function orderUsesEma(order: ShoporamaOrder, match: ShippingMatch): boolean {
  const shippingId = order.shipping_id !== undefined && order.shipping_id !== null ? String(order.shipping_id).trim() : "";
  if (match.shippingId && shippingId === match.shippingId) return true;
  if (shippingId && (match.resolvedIds ?? []).includes(shippingId)) return true;
  const name = shippingName(order).toLowerCase();
  if (!name) return Boolean(match.shippingId && shippingId === match.shippingId);
  return match.shippingNames.some((candidate) => name === candidate.trim().toLowerCase() || name.includes("ema kurer"));
}

export function destination(order: ShoporamaOrder, countries: CountryLookup): {
  name: string;
  company: string;
  address: string;
  address2: string;
  city: string;
  postal: string;
  country: string;
} {
  const useDelivery = Boolean(trim(order.del_address) || trim(order.del_name) || trim(order.del_zipcode));
  const name = useDelivery
    ? trim(order.del_name) || trim(order.order_name) || trim(order.customer?.name)
    : trim(order.order_name) || trim(order.customer?.name);
  const company = useDelivery ? trim(order.del_company_name) || trim(order.order_company_name) : trim(order.order_company_name);
  const address = useDelivery ? trim(order.del_address) || trim(order.order_address) : trim(order.order_address);
  const address2 = useDelivery ? trim(order.del_address_2) || trim(order.order_address_2) : trim(order.order_address_2);
  const city = useDelivery ? trim(order.del_city) || trim(order.order_city) : trim(order.order_city);
  const postal = useDelivery ? trim(order.del_zipcode) || trim(order.order_zipcode) : trim(order.order_zipcode);
  const countryId = useDelivery ? order.del_country_id ?? order.order_country_id : order.order_country_id;
  const explicit = useDelivery ? trim(order.del_country) || trim(order.order_country) : trim(order.order_country);
  const country = explicit || countries.codeFor(countryId) || (normalizePostcode(postal) !== null ? "DK" : "");
  return { name, company, address, address2, city, postal, country };
}

export function orderWeightKg(order: ShoporamaOrder): number | undefined {
  const grams = firstPositiveNumber(order.label_weight, order.shipping_weight) ?? productWeightGrams(order.products);
  if (grams === undefined) return undefined;
  const kg = Math.round((grams / 1000) * 1000) / 1000;
  if (kg <= 0 || kg > MAX_WEIGHT_KG) return kg;
  return kg;
}

export function coldChainTexts(order: ShoporamaOrder): string[] {
  const texts = [shippingName(order), trim(order.comments), trim(order.internal_comments)];
  for (const product of order.products ?? []) {
    texts.push(trim(product.name), trim(product.comment));
  }
  return texts.filter(Boolean);
}

export function shipmentPayload(order: ShoporamaOrder, countries: CountryLookup): EmaShipmentInput | null {
  const identity = orderIdentity(order);
  const dest = destination(order, countries);
  if (!identity || !dest.name || !dest.address || !dest.postal) return null;
  const payload: EmaShipmentInput = {
    orderReference: identity.reference,
    recipientName: dest.name,
    deliveryAddress: dest.address,
    deliveryCity: dest.city,
    deliveryPostal: dest.postal,
    serviceType: "SAME_DAY_EVENING",
    source: "api_v1",
  };
  const phone = trim(order.phone) || trim(order.customer?.phone);
  if (phone) payload.recipientPhone = phone;
  const email = trim(order.email) || trim(order.customer?.email);
  if (email) payload.recipientEmail = email;
  if (dest.company) payload.recipientCompany = dest.company;
  if (dest.address2) payload.deliveryAddress2 = dest.address2;
  const weight = orderWeightKg(order);
  if (weight !== undefined && weight > 0 && weight <= MAX_WEIGHT_KG) payload.weightKg = weight;
  return payload;
}

export type SkipReason =
  | "not_ema"
  | "unpaid"
  | "cancelled"
  | "historical"
  | "incomplete_address"
  | "outside_coverage"
  | "invalid_postcode"
  | "cold_chain"
  | "overweight";

export function skipReason(
  order: ShoporamaOrder,
  options: { match: ShippingMatch; requirePaid: boolean; countries: CountryLookup },
): SkipReason | null {
  if (order.is_historical === true) return "historical";
  if (isCancelled(order)) return "cancelled";
  if (!orderUsesEma(order, options.match)) return "not_ema";
  if (options.requirePaid && !isPaid(order)) return "unpaid";
  if (orderHasColdChainGoods(coldChainTexts(order))) return "cold_chain";
  const dest = destination(order, options.countries);
  if (!dest.name || !dest.address || !dest.postal) return "incomplete_address";
  if (normalizePostcode(dest.postal) === null) return "invalid_postcode";
  const country = dest.country || "DK";
  if (!isDenmark(country) || !isEveningPostcode(country, dest.postal)) return "outside_coverage";
  const weight = orderWeightKg(order);
  if (weight !== undefined && weight > MAX_WEIGHT_KG) return "overweight";
  return null;
}

export function defaultShippingNames(): string[] {
  return [SERVICE_NAME, "EMA Kurer"];
}

function productWeightGrams(products: ShoporamaProduct[] | null | undefined): number | undefined {
  if (!products || products.length === 0) return undefined;
  let total = 0;
  let any = false;
  for (const product of products) {
    const grams = firstPositiveNumber(product.shipping_weight);
    const qty = firstPositiveNumber(product.amount) ?? 1;
    if (grams !== undefined) {
      total += grams * qty;
      any = true;
    }
  }
  return any ? total : undefined;
}

function firstPositiveNumber(...values: unknown[]): number | undefined {
  for (const value of values) {
    if (value === null || value === undefined || value === "") continue;
    const number = typeof value === "number" ? value : Number(String(value).replace(",", "."));
    if (Number.isFinite(number) && number > 0) return number;
  }
  return undefined;
}

function trim(value: unknown): string {
  return String(value ?? "").trim();
}
