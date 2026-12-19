import { DEFAULT_EMA_BASE_URL } from "./config.js";
import type { EmaShipmentInput } from "./payload.js";

export interface EmaParcel {
  id: string;
  trackingNumber: string;
  status: string;
  trackingUrl: string | null;
  test?: boolean;
}

export interface EmaClient {
  health(): Promise<{ ok: boolean; status: number; error: string; test: boolean }>;
  createShipment(body: EmaShipmentInput): Promise<{
    ok: boolean;
    status: number;
    error: string;
    parcel: EmaParcel | null;
    duplicate: boolean;
  }>;
  getParcel(trackingNumber: string): Promise<{ ok: boolean; status: number; error: string; parcel: Record<string, unknown> | null }>;
  label(trackingNumber: string, format: "pdf" | "zpl"): Promise<{
    ok: boolean;
    status: number;
    error: string;
    body: Uint8Array;
    contentType: string;
  }>;
}

export function emaBaseUrl(raw: string | undefined): string {
  const trimmed = (raw ?? "").trim().replace(/\/$/, "");
  const base = trimmed.length > 0 ? trimmed : DEFAULT_EMA_BASE_URL;
  return base.replace(/\/api\/v1$/, "");
}

export function createEmaClient(options: { baseUrl: string; apiKey: string; fetchImpl?: typeof fetch }): EmaClient {
  const fetchImpl = options.fetchImpl ?? fetch;
  const root = emaBaseUrl(options.baseUrl);

  async function call(path: string, init: RequestInit = {}): Promise<Response> {
    const headers = new Headers(init.headers);
    headers.set("Accept", "application/json, application/pdf, text/plain");
    headers.set("X-EMA-API-Key", options.apiKey);
    headers.set("User-Agent", "EMA-Kurer-Dandomain-SmartWeb/1.0");
    return fetchImpl(`${root}/api/v1${path}`, { ...init, headers });
  }

  return {
    async health() {
      const response = await call("/health");
      const json = await readJson(response);
      return {
        ok: response.ok,
        status: response.status,
        error: response.ok ? "" : stringField(json, "error") || `HTTP ${response.status}`,
        test: json?.test === true,
      };
    },
    async createShipment(body) {
      const response = await call("/parcels", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body),
      });
      const json = await readJson(response);
      const parcel = isParcel(json?.parcel) ? json.parcel : null;
      return {
        ok: response.ok && parcel !== null,
        status: response.status,
        error: response.ok ? "" : stringField(json, "error") || `EMA Kurer svarede med HTTP ${response.status}`,
        parcel,
        duplicate: json?.duplicate === true,
      };
    },
    async getParcel(trackingNumber) {
      const response = await call(`/parcels/${encodeURIComponent(trackingNumber)}`);
      const json = await readJson(response);
      return {
        ok: response.ok && json !== null,
        status: response.status,
        error: response.ok ? "" : stringField(json, "error") || `HTTP ${response.status}`,
        parcel: json,
      };
    },
    async label(trackingNumber, format) {
      const response = await call(`/parcels/${encodeURIComponent(trackingNumber)}/label.${format}`);
      const bytes = new Uint8Array(await response.arrayBuffer());
      return {
        ok: response.ok && bytes.byteLength > 0,
        status: response.status,
        error: response.ok ? "" : `Label kunne ikke hentes (HTTP ${response.status})`,
        body: bytes,
        contentType: response.headers.get("content-type") ?? (format === "pdf" ? "application/pdf" : "text/plain"),
      };
    },
  };
}

async function readJson(response: Response): Promise<Record<string, unknown> | null> {
  const text = await response.text();
  if (!text) return null;
  try {
    const parsed: unknown = JSON.parse(text);
    return typeof parsed === "object" && parsed !== null ? parsed as Record<string, unknown> : null;
  } catch {
    return null;
  }
}

function stringField(json: Record<string, unknown> | null, key: string): string {
  const value = json?.[key];
  return typeof value === "string" ? value : "";
}

function isParcel(value: unknown): value is EmaParcel {
  if (typeof value !== "object" || value === null) return false;
  const parcel = value as Record<string, unknown>;
  return typeof parcel.trackingNumber === "string" && parcel.trackingNumber.length > 0 && typeof parcel.id === "string";
}
