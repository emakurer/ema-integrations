import { mkdirSync, readFileSync, renameSync, writeFileSync } from "node:fs";
import { dirname } from "node:path";

export type OrderStatus = "created" | "duplicate" | "ignored" | "error" | "pending";

export interface StoredOrder {
  key: string;
  platform: "dandomain" | "smartweb";
  orderId: string;
  orderReference: string;
  status: OrderStatus;
  reason?: string;
  trackingNumber?: string;
  trackingUrl?: string;
  parcelId?: string;
  labelPath?: string;
  writebackError?: string;
  error?: string;
  promisedEvening?: string;
  createdAt: string;
  updatedAt: string;
}

export interface OrderStore {
  get(key: string): StoredOrder | undefined;
  list(): StoredOrder[];
  save(order: StoredOrder): void;
}

export class MemoryOrderStore implements OrderStore {
  private readonly rows = new Map<string, StoredOrder>();

  get(key: string): StoredOrder | undefined {
    return this.rows.get(key);
  }

  list(): StoredOrder[] {
    return [...this.rows.values()].sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
  }

  save(order: StoredOrder): void {
    this.rows.set(order.key, { ...order });
  }
}

export class FileOrderStore implements OrderStore {
  constructor(private readonly file: string) {}

  get(key: string): StoredOrder | undefined {
    return this.read().orders.find((row) => row.key === key);
  }

  list(): StoredOrder[] {
    return this.read().orders.sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
  }

  save(order: StoredOrder): void {
    const data = this.read();
    data.orders = [order, ...data.orders.filter((row) => row.key !== order.key)];
    this.write(data);
  }

  private read(): { orders: StoredOrder[] } {
    try {
      const parsed: unknown = JSON.parse(readFileSync(this.file, "utf8"));
      if (typeof parsed === "object" && parsed !== null && Array.isArray((parsed as { orders?: unknown }).orders)) {
        return { orders: (parsed as { orders: StoredOrder[] }).orders };
      }
    } catch {
      // First start, or a missing file, is an empty store.
    }
    return { orders: [] };
  }

  private write(data: { orders: StoredOrder[] }): void {
    mkdirSync(dirname(this.file), { recursive: true, mode: 0o700 });
    const tmp = `${this.file}.tmp`;
    writeFileSync(tmp, `${JSON.stringify(data, null, 2)}\n`, { mode: 0o600 });
    renameSync(tmp, this.file);
  }
}

export function alreadyCreated(row: StoredOrder | undefined): boolean {
  return Boolean(row?.trackingNumber);
}
