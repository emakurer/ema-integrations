export const SERVICE_CODE = "ema_kurer_evening";

export const SERVICE_NAME = "EMA Kurer – levering i aften";

export const SERVICE_DESCRIPTION = "Hjemmelevering i aften kl. 18:15–22:30. Kun tørre standardpakker.";

export const DEFAULT_EMA_BASE_URL = "https://api.emakurer.dk";

export const DEFAULT_CUTOFF = "15:00";

export const DEFAULT_SHIPPING_NAMES = [SERVICE_NAME, "EMA Kurer"];

export const MAX_WEIGHT_KG = 11;

export interface AppEnv {
  port: number;
  shopUrl: string;
  shoporamaToken: string;
  webhookSecret: string;
  webhookToken: string;
  shippingId: string;
  shippingNames: string[];
  emaApiKey: string;
  emaBaseUrl: string;
  cutoffTime: string;
  pollIntervalSeconds: number;
  requirePaid: boolean;
  adminToken: string;
  dataFile: string;
}

export function loadEnv(source: NodeJS.ProcessEnv = process.env): AppEnv {
  const port = Number(source.PORT || 3080);
  const poll = Number(source.POLL_INTERVAL_SECONDS ?? 120);
  return {
    port: Number.isFinite(port) && port > 0 ? port : 3080,
    shopUrl: normalizeShopUrl(source.SHOPORAMA_SHOP_URL),
    shoporamaToken: (source.SHOPORAMA_API_TOKEN ?? "").trim(),
    webhookSecret: (source.SHOPORAMA_WEBHOOK_SECRET ?? "").trim(),
    webhookToken: (source.SHOPORAMA_WEBHOOK_TOKEN ?? "").trim(),
    shippingId: (source.SHOPORAMA_SHIPPING_ID ?? "").trim(),
    shippingNames: parseShippingNames(source.SHOPORAMA_SHIPPING_NAMES),
    emaApiKey: (source.EMA_API_KEY ?? "").trim(),
    emaBaseUrl: (source.EMA_BASE_URL ?? "").trim() || DEFAULT_EMA_BASE_URL,
    cutoffTime: (source.CUTOFF_TIME ?? "").trim() || DEFAULT_CUTOFF,
    pollIntervalSeconds: Number.isFinite(poll) && poll > 0 ? poll : 0,
    requirePaid: parseBool(source.REQUIRE_PAID, true),
    adminToken: (source.CONNECTOR_ADMIN_TOKEN ?? "").trim(),
    dataFile: (source.DATA_FILE ?? "").trim() || "data/orders.json",
  };
}

export function normalizeShopUrl(raw: string | undefined): string {
  const trimmed = (raw ?? "").trim().replace(/\/$/, "");
  if (!trimmed) return "";
  if (/^https?:\/\//i.test(trimmed)) return trimmed;
  return `https://${trimmed}`;
}

export function parseShippingNames(raw: string | undefined): string[] {
  const names = (raw ?? "")
    .split(",")
    .map((part) => part.trim())
    .filter(Boolean);
  return names.length > 0 ? names : [...DEFAULT_SHIPPING_NAMES];
}

function parseBool(raw: string | undefined, fallback: boolean): boolean {
  if (raw === undefined || raw.trim() === "") return fallback;
  const value = raw.trim().toLowerCase();
  if (["1", "true", "yes", "on"].includes(value)) return true;
  if (["0", "false", "no", "off"].includes(value)) return false;
  return fallback;
}
