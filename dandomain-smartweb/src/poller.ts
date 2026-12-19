import type { ConnectorConfig } from "./config.js";
import type { EmaClient } from "./ema-client.js";
import { ingestMappedOrder } from "./ingest.js";
import type { OrderStore } from "./store.js";
import type { ShopAdapter } from "./adapters/types.js";

export async function pollAdapters(options: {
  adapters: ShopAdapter[];
  config: ConnectorConfig;
  store: OrderStore;
  ema: EmaClient;
  now: Date;
}): Promise<{ scanned: number; created: number; errors: string[] }> {
  let scanned = 0;
  let created = 0;
  const errors: string[] = [];
  for (const adapter of options.adapters) {
    try {
      const orders = await adapter.listRecentOrders(options.now);
      for (const order of orders) {
        scanned += 1;
        const result = await ingestMappedOrder({
          order,
          config: options.config,
          store: options.store,
          ema: options.ema,
          adapter,
          now: options.now,
        });
        if (result.body.ok === true && result.body.duplicate !== true) created += 1;
        if (typeof result.body.error === "string") errors.push(`${order.orderReference}: ${result.body.error}`);
      }
    } catch (error) {
      errors.push(error instanceof Error ? error.message : "Poll fejlede");
    }
  }
  return { scanned, created, errors };
}
