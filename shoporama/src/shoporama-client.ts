import { normalizeShopUrl } from "./config.js";
import type { CountryLookup, ShoporamaOrder } from "./orders.js";

export interface ShoporamaShipping {
  shipping_id?: number | string;
  name?: string;
}

export interface ShoporamaCountry {
  country_id?: number | string;
  code?: string;
  name?: string;
}

export interface ShoporamaClient {
  health(): Promise<{ ok: boolean; status: number; error: string }>;
  getOrder(orderId: string): Promise<{ ok: boolean; status: number; error: string; order: ShoporamaOrder | null }>;
  listOrders(query: Record<string, string>): Promise<{ ok: boolean; status: number; error: string; orders: ShoporamaOrder[]; total: number }>;
  listShipping(): Promise<{ ok: boolean; status: number; error: string; methods: ShoporamaShipping[] }>;
  listCountries(): Promise<{ ok: boolean; status: number; error: string; countries: ShoporamaCountry[] }>;
  updateOrder(orderId: string, body: Record<string, unknown>): Promise<{ ok: boolean; status: number; error: string }>;
}

export function shoporamaAuthHeader(token: string): string {
  return token.trim();
}

export function createShoporamaClient(options: {
  shopUrl: string;
  token: string;
  fetchImpl?: typeof fetch;
}): ShoporamaClient {
  const fetchImpl = options.fetchImpl ?? fetch;
  const root = `${normalizeShopUrl(options.shopUrl)}/REST`;

  async function call(path: string, init: RequestInit = {}): Promise<Response> {
    const headers = new Headers(init.headers);
    headers.set("Accept", "application/json");
    headers.set("Authorization", shoporamaAuthHeader(options.token));
    headers.set("User-Agent", "EMA-Kurer-Shoporama/1.0");
    return fetchImpl(`${root}${path}`, { ...init, headers });
  }

  return {
    async health() {
      const response = await call("/shipping");
      return { ok: response.ok, status: response.status, error: response.ok ? "" : await errorText(response) };
    },
    async getOrder(orderId) {
      const response = await call(`/order/${encodeURIComponent(orderId)}`);
      const json = await readJson(response);
      const order = asOrder(json);
      return {
        ok: response.ok && order !== null,
        status: response.status,
        error: response.ok ? "" : errorFrom(json, response.status),
        order,
      };
    },
    async listOrders(query) {
      const params = new URLSearchParams(query);
      const response = await call(`/order?${params.toString()}`);
      const json = await readJson(response);
      const orders = Array.isArray(json?.orders) ? json.orders.map(asOrder).filter((row): row is ShoporamaOrder => row !== null) : [];
      const paging = json && typeof json.paging === "object" && json.paging !== null ? json.paging as Record<string, unknown> : {};
      const total = typeof paging.total === "number" ? paging.total : orders.length;
      return {
        ok: response.ok,
        status: response.status,
        error: response.ok ? "" : errorFrom(json, response.status),
        orders,
        total,
      };
    },
    async listShipping() {
      const response = await call("/shipping");
      const json = await readUnknown(response);
      const methods = Array.isArray(json) ? json as ShoporamaShipping[] : [];
      return {
        ok: response.ok,
        status: response.status,
        error: response.ok ? "" : `HTTP ${response.status}`,
        methods,
      };
    },
    async listCountries() {
      const response = await call("/country");
      const json = await readUnknown(response);
      const countries = Array.isArray(json)
        ? json as ShoporamaCountry[]
        : json && typeof json === "object" && Array.isArray((json as { countries?: unknown }).countries)
          ? (json as { countries: ShoporamaCountry[] }).countries
          : [];
      return {
        ok: response.ok,
        status: response.status,
        error: response.ok ? "" : `HTTP ${response.status}`,
        countries,
      };
    },
    async updateOrder(orderId, body) {
      const response = await call(`/order/${encodeURIComponent(orderId)}`, {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body),
      });
      const json = await readJson(response);
      return {
        ok: response.ok,
        status: response.status,
        error: response.ok ? "" : errorFrom(json, response.status),
      };
    },
  };
}

export function countryLookup(countries: ShoporamaCountry[]): CountryLookup {
  const map = new Map<string, string>();
  for (const country of countries) {
    if (country.country_id === undefined || country.country_id === null) continue;
    const code = String(country.code ?? "").trim().toUpperCase();
    if (code) map.set(String(country.country_id), code);
  }
  return {
    codeFor(countryId: unknown): string {
      if (countryId === undefined || countryId === null || String(countryId).trim() === "") return "";
      return map.get(String(countryId)) ?? "";
    },
  };
}

export function resolveShippingIds(methods: ShoporamaShipping[], names: string[], configuredId: string): string[] {
  const ids = new Set<string>();
  if (configuredId) ids.add(configuredId);
  const wanted = names.map((name) => name.trim().toLowerCase()).filter(Boolean);
  for (const method of methods) {
    const name = String(method.name ?? "").trim().toLowerCase();
    if (!name) continue;
    if (wanted.includes(name) || name.includes("ema kurer")) {
      if (method.shipping_id !== undefined && method.shipping_id !== null) ids.add(String(method.shipping_id));
    }
  }
  return [...ids];
}

async function readJson(response: Response): Promise<Record<string, unknown> | null> {
  const parsed = await readUnknown(response);
  return parsed && typeof parsed === "object" && !Array.isArray(parsed) ? parsed as Record<string, unknown> : null;
}

async function readUnknown(response: Response): Promise<unknown> {
  const text = await response.text();
  if (!text) return null;
  try {
    return JSON.parse(text) as unknown;
  } catch {
    return null;
  }
}

async function errorText(response: Response): Promise<string> {
  const json = await readJson(response);
  return errorFrom(json, response.status);
}

function errorFrom(json: Record<string, unknown> | null, status: number): string {
  const error = json?.error;
  if (typeof error === "string" && error.trim()) return error;
  const message = json?.message;
  if (typeof message === "string" && message.trim()) return message;
  return `HTTP ${status}`;
}

function asOrder(value: unknown): ShoporamaOrder | null {
  if (!value || typeof value !== "object" || Array.isArray(value)) return null;
  return value as ShoporamaOrder;
}
