import { describe, expect, it } from "vitest";
import { isDenmark, isEveningPostcode, isSjaelland, normalizePostcode } from "../src/coverage.js";

describe("Zealand postcode coverage", () => {
  it("normalizes DK prefixes and spaces", () => {
    expect(normalizePostcode("2100")).toBe(2100);
    expect(normalizePostcode("DK-4600")).toBe(4600);
    expect(normalizePostcode(" 4000 ")).toBe(4000);
    expect(normalizePostcode("")).toBeNull();
    expect(normalizePostcode("SE-11122")).toBeNull();
  });

  it("accepts road-connected Zealand postcodes", () => {
    for (const postcode of [1000, 2100, 3699, 4000, 4600, 4780, 4793]) {
      expect(isSjaelland(postcode)).toBe(true);
      expect(isEveningPostcode("DK", String(postcode))).toBe(true);
    }
  });

  it("rejects Bornholm, ferry islands, Lolland-Falster, Funen and Jutland", () => {
    for (const postcode of [3700, 3760, 3800, 3900, 4244, 4245, 4305, 4592, 4800, 5000, 8000]) {
      expect(isSjaelland(postcode)).toBe(false);
      expect(isEveningPostcode("DK", String(postcode))).toBe(false);
    }
  });

  it("rejects non-Danish destinations", () => {
    expect(isDenmark("SE")).toBe(false);
    expect(isEveningPostcode("SE", "2100")).toBe(false);
    expect(isDenmark("Danmark")).toBe(true);
    expect(isDenmark("")).toBe(true);
  });
});
