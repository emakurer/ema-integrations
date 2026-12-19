import { describe, expect, it } from "vitest";
import { deliveryDay, deliverySentence, isBeforeCutoff, normalizeCutoff } from "../src/cutoff.js";

const tuesdayBefore = new Date("2026-12-08T13:59:00Z"); // 14:59 Copenhagen
const tuesdayAt = new Date("2026-12-08T14:00:00Z"); // 15:00 Copenhagen
const fridayLate = new Date("2026-12-11T15:00:00Z"); // 16:00 Copenhagen
const saturday = new Date("2026-12-12T09:00:00Z");
const sunday = new Date("2026-12-13T09:00:00Z");

describe("Danish evening cut-off", () => {
  it("normalizes invalid cut-off values to 15:00", () => {
    expect(normalizeCutoff("9:05")).toBe("09:05");
    expect(normalizeCutoff("15:00")).toBe("15:00");
    expect(normalizeCutoff("25:00")).toBe("15:00");
    expect(normalizeCutoff("")).toBe("15:00");
  });

  it("treats the cut-off minute as closed", () => {
    expect(isBeforeCutoff("15:00", tuesdayBefore)).toBe(true);
    expect(isBeforeCutoff("15:00", tuesdayAt)).toBe(false);
  });

  it("promises the same evening before cut-off on a weekday", () => {
    expect(deliveryDay("15:00", tuesdayBefore)).toMatchObject({ year: "2026", month: "12", day: "08" });
    expect(deliverySentence("15:00", tuesdayBefore)).toBe("Levering i aften kl. 18:15–22:30.");
  });

  it("rolls Friday after cut-off and the weekend to Monday", () => {
    expect(deliveryDay("15:00", fridayLate)).toMatchObject({ day: "14" });
    expect(deliveryDay("15:00", saturday)).toMatchObject({ day: "14" });
    expect(deliveryDay("15:00", sunday)).toMatchObject({ day: "14" });
    expect(deliverySentence("15:00", saturday)).toBe("Levering mandag aften kl. 18:15–22:30.");
  });
});
