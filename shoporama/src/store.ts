import { mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { dirname } from "node:path";

export type OrderStatus = "created" | "ignored" | "error";

export interface StoredOrder {
  shoporamaOrderId: string;
  webshopOrderId: string;
  orderReference: string;
  trackingNumber?: string;
  trackingUrl?: string;
  parcelId?: string;
  status: OrderStatus;
  reason?: string;
  error?: string;
  deliveryDay?: string;
  deliverySentence?: string;
  shoporamaUpdated?: boolean;
  createdAt: string;
  updatedAt: string;
}

export interface ConnectorState {
  orders: StoredOrder[];
  lastPollAt?: string;
}

export interface OrderStore {
  get(orderId: string): StoredOrder | undefined;
  list(): StoredOrder[];
  save(order: StoredOrder): void;
  lastPollAt(): string | undefined;
  setLastPollAt(value: string): void;
}

export class MemoryOrderStore implements OrderStore {
  private readonly orders = new Map<string, StoredOrder>();
  private polledAt: string | undefined;

  get(orderId: string): StoredOrder | undefined {
    const row = this.orders.get(orderId);
    return row ? { ...row } : undefined;
  }

  list(): StoredOrder[] {
    return [...this.orders.values()].map((row) => ({ ...row })).sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
  }

  save(order: StoredOrder): void {
    this.orders.set(order.shoporamaOrderId, { ...order });
  }

  lastPollAt(): string | undefined {
    return this.polledAt;
  }

  setLastPollAt(value: string): void {
    this.polledAt = value;
  }
}

export class FileOrderStore implements OrderStore {
  constructor(private readonly file: string) {}

  get(orderId: string): StoredOrder | undefined {
    return this.read().orders.find((row) => row.shoporamaOrderId === orderId);
  }

  list(): StoredOrder[] {
    return this.read().orders.slice().sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
  }

  save(order: StoredOrder): void {
    const state = this.read();
    state.orders = [order, ...state.orders.filter((row) => row.shoporamaOrderId !== order.shoporamaOrderId)];
    this.write(state);
  }

  lastPollAt(): string | undefined {
    return this.read().lastPollAt;
  }

  setLastPollAt(value: string): void {
    const state = this.read();
    state.lastPollAt = value;
    this.write(state);
  }

  private read(): ConnectorState {
    try {
      const parsed: unknown = JSON.parse(readFileSync(this.file, "utf8"));
      if (!parsed || typeof parsed !== "object") return { orders: [] };
      const state = parsed as ConnectorState;
      return {
        orders: Array.isArray(state.orders) ? state.orders : [],
        lastPollAt: typeof state.lastPollAt === "string" ? state.lastPollAt : undefined,
      };
    } catch {
      return { orders: [] };
    }
  }

  private write(state: ConnectorState): void {
    mkdirSync(dirname(this.file), { recursive: true });
    writeFileSync(this.file, JSON.stringify(state, null, 2), { mode: 0o600 });
  }
}
