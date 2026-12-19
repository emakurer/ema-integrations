import { hasDandomainRest, hasGraphql, hasSoap, type ConnectorConfig } from "../config.js";
import { createDandomainAdapter } from "./dandomain.js";
import { createGraphqlAdapter } from "./graphql.js";
import { createSmartWebSoapAdapter } from "./smartweb-soap.js";
import type { ShopAdapter } from "./types.js";

export function createAdapters(config: ConnectorConfig, fetchImpl: typeof fetch): ShopAdapter[] {
  const adapters: ShopAdapter[] = [];
  const wantDandomain = config.platform === "dandomain" || config.platform === "both";
  const wantSmartweb = config.platform === "smartweb" || config.platform === "both";

  if (wantDandomain && hasDandomainRest(config)) {
    adapters.push(createDandomainAdapter(config, fetchImpl));
  } else if (wantDandomain && hasGraphql(config)) {
    adapters.push(createGraphqlAdapter(config, fetchImpl, "dandomain"));
  }

  if (wantSmartweb && hasSoap(config)) {
    adapters.push(createSmartWebSoapAdapter(config, fetchImpl));
  } else if (wantSmartweb && hasGraphql(config) && !adapters.some((adapter) => adapter.platform === "smartweb")) {
    adapters.push(createGraphqlAdapter(config, fetchImpl, "smartweb"));
  }

  return adapters;
}

export function adapterFor(adapters: ShopAdapter[], platform: ShopAdapter["platform"]): ShopAdapter | undefined {
  return adapters.find((adapter) => adapter.platform === platform);
}
