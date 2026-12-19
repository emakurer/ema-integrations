import { mkdtempSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { describe, expect, it } from "vitest";
import { FileOrderStore } from "../src/store.js";

describe("file store", () => {
  it("persists an order so a second process sees the tracking number", () => {
    const file = join(mkdtempSync(join(tmpdir(), "ema-dd-")), "orders.json");
    const store = new FileOrderStore(file);
    store.save({
      key: "dandomain:1",
      platform: "dandomain",
      orderId: "1",
      orderReference: "DD-1",
      status: "created",
      trackingNumber: "EMA1",
      createdAt: "2026-12-08T12:00:00.000Z",
      updatedAt: "2026-12-08T12:00:00.000Z",
    });
    const again = new FileOrderStore(file);
    expect(again.get("dandomain:1")?.trackingNumber).toBe("EMA1");
  });
});
