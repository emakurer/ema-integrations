import { DEFAULT_CUTOFF, normalizeCutoff } from "./cutoff.js";
import { SERVICE_NAME } from "./payload.js";

export const DEFAULT_EMA_BASE_URL = "https://api.emakurer.dk";
export const DEFAULT_PORT = 3080;
export const DEFAULT_POLL_SECONDS = 120;
export const DEFAULT_SOAP_WSDL = "https://api.hostedshop.io/service.wsdl";

export type PlatformMode = "dandomain" | "smartweb" | "both";

export interface ConnectorConfig {
  port: number;
  platform: PlatformMode;
  emaApiKey: string;
  emaBaseUrl: string;
  shippingMethodName: string;
  shippingMethodId: string;
  cutoff: string;
  adminToken: string;
  dataFile: string;
  pollIntervalSeconds: number;
  goodsBlockKeywords: string[];
  dandomainShopUrl: string;
  dandomainApiKey: string;
  dandomainWebhookToken: string;
  dandomainApiVersion: "v1" | "v2";
  graphqlTenant: string;
  graphqlClientId: string;
  graphqlClientSecret: string;
  soapUsername: string;
  soapPassword: string;
  soapWsdl: string;
  soapEndpoint: string;
}

export function loadConfig(source: NodeJS.ProcessEnv = process.env): ConnectorConfig {
  const platform = parsePlatform(source.PLATFORM);
  const poll = Number(source.POLL_INTERVAL_SECONDS || DEFAULT_POLL_SECONDS);
  const port = Number(source.PORT || DEFAULT_PORT);
  const version = (source.DANDOMAIN_API_VERSION ?? "v2").trim().toLowerCase() === "v1" ? "v1" : "v2";
  return {
    port: Number.isFinite(port) && port > 0 ? port : DEFAULT_PORT,
    platform,
    emaApiKey: trim(source.EMA_API_KEY),
    emaBaseUrl: trim(source.EMA_BASE_URL) || DEFAULT_EMA_BASE_URL,
    shippingMethodName: trim(source.SHIPPING_METHOD_NAME) || SERVICE_NAME,
    shippingMethodId: trim(source.SHIPPING_METHOD_ID),
    cutoff: normalizeCutoff(source.CUTOFF || DEFAULT_CUTOFF),
    adminToken: trim(source.ADMIN_TOKEN),
    dataFile: trim(source.DATA_FILE) || "data/orders.json",
    pollIntervalSeconds: Number.isFinite(poll) && poll >= 15 ? poll : DEFAULT_POLL_SECONDS,
    goodsBlockKeywords: splitList(source.GOODS_BLOCK_KEYWORDS),
    dandomainShopUrl: stripSlash(trim(source.DANDOMAIN_SHOP_URL)),
    dandomainApiKey: trim(source.DANDOMAIN_API_KEY),
    dandomainWebhookToken: trim(source.DANDOMAIN_WEBHOOK_TOKEN),
    dandomainApiVersion: version,
    graphqlTenant: trim(source.GRAPHQL_TENANT),
    graphqlClientId: trim(source.GRAPHQL_CLIENT_ID),
    graphqlClientSecret: trim(source.GRAPHQL_CLIENT_SECRET),
    soapUsername: trim(source.SMARTWEB_SOAP_USERNAME),
    soapPassword: trim(source.SMARTWEB_SOAP_PASSWORD),
    soapWsdl: trim(source.SMARTWEB_SOAP_WSDL) || DEFAULT_SOAP_WSDL,
    soapEndpoint: trim(source.SMARTWEB_SOAP_ENDPOINT),
  };
}

export function hasDandomainRest(config: ConnectorConfig): boolean {
  return Boolean(config.dandomainShopUrl && config.dandomainApiKey);
}

export function hasGraphql(config: ConnectorConfig): boolean {
  return Boolean(config.graphqlTenant && config.graphqlClientId && config.graphqlClientSecret);
}

export function hasSoap(config: ConnectorConfig): boolean {
  return Boolean(config.soapUsername && config.soapPassword);
}

function parsePlatform(raw: string | undefined): PlatformMode {
  const value = (raw ?? "both").trim().toLowerCase();
  if (value === "dandomain" || value === "smartweb" || value === "both") return value;
  return "both";
}

function trim(value: string | undefined): string {
  return (value ?? "").trim();
}

function stripSlash(value: string): string {
  return value.replace(/\/$/, "");
}

function splitList(raw: string | undefined): string[] {
  return (raw ?? "")
    .split(",")
    .map((item) => item.trim())
    .filter(Boolean);
}
