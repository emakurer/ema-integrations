import { readdirSync, readFileSync, statSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const forbidden = ["b" + "urd", "f" + "irat"];

describe("brand guard", () => {
  it("omits forbidden brand and personal names from connector files", () => {
    const files = walk(root).filter((file) => !file.includes("/node_modules/") && !file.includes("/dist/") && !file.endsWith("package-lock.json"));
    expect(files.length).toBeGreaterThan(10);
    for (const file of files) {
      const text = readFileSync(file, "utf8").toLowerCase();
      for (const token of forbidden) {
        expect(text, file).not.toContain(token);
      }
    }
  });
});

function walk(dir: string): string[] {
  const out: string[] = [];
  for (const name of readdirSync(dir)) {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) out.push(...walk(path));
    else out.push(path);
  }
  return out;
}
