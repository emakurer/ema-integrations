export const COPENHAGEN = "Europe/Copenhagen";
export const DEFAULT_CUTOFF = "15:00";
export const EVENING_START = "18:15";
export const EVENING_END = "22:30";

const WEEKDAY_DA = ["søndag", "mandag", "tirsdag", "onsdag", "torsdag", "fredag", "lørdag"] as const;
const WEEKDAY_EN = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"] as const;

export function normalizeCutoff(raw: unknown): string {
  const value = typeof raw === "string" ? raw.trim() : "";
  const match = value.match(/^(\d{1,2}):(\d{2})$/);
  if (!match) return DEFAULT_CUTOFF;
  const hour = Number(match[1]);
  const minute = Number(match[2]);
  if (hour < 0 || hour > 23 || minute < 0 || minute > 59) return DEFAULT_CUTOFF;
  return `${String(hour).padStart(2, "0")}:${String(minute).padStart(2, "0")}`;
}

export function copenhagenParts(now: Date): {
  year: string;
  month: string;
  day: string;
  hour: number;
  minute: number;
  weekday: number;
} {
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: COPENHAGEN,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    weekday: "short",
    hourCycle: "h23",
  }).formatToParts(now);
  const pick = (type: Intl.DateTimeFormatPartTypes) => parts.find((part) => part.type === type)?.value ?? "";
  const weekdayName = pick("weekday");
  const weekday = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"].indexOf(weekdayName);
  return {
    year: pick("year"),
    month: pick("month"),
    day: pick("day"),
    hour: Number(pick("hour")),
    minute: Number(pick("minute")),
    weekday: weekday >= 0 ? weekday : 0,
  };
}

export function isWeekday(now: Date): boolean {
  const weekday = copenhagenParts(now).weekday;
  return weekday >= 1 && weekday <= 5;
}

/** True only while Copenhagen time is strictly before the cut-off. */
export function isBeforeCutoff(cutoff: unknown, now: Date): boolean {
  const limit = normalizeCutoff(cutoff);
  const [hour, minute] = limit.split(":").map((part) => Number(part));
  const local = copenhagenParts(now);
  return local.hour * 60 + local.minute < hour * 60 + minute;
}

/**
 * Evening delivery day in Copenhagen.
 * A weekday order before cut-off is delivered the same evening.
 * After cut-off, and on Saturday or Sunday, delivery moves to the next weekday evening.
 */
export function deliveryDay(cutoff: unknown, now: Date): { year: string; month: string; day: string; weekday: number } {
  const local = copenhagenParts(now);
  const start = new Date(Date.UTC(Number(local.year), Number(local.month) - 1, Number(local.day), 12, 0, 0));
  let cursor = start;
  const sameDay = isWeekday(now) && isBeforeCutoff(cutoff, now);
  if (!sameDay) {
    cursor = new Date(cursor.getTime() + 24 * 60 * 60 * 1000);
    while (!isWeekday(cursor)) {
      cursor = new Date(cursor.getTime() + 24 * 60 * 60 * 1000);
    }
  }
  const promised = copenhagenParts(cursor);
  return { year: promised.year, month: promised.month, day: promised.day, weekday: promised.weekday };
}

export function deliverySentence(cutoff: unknown, now: Date, lang: "da" | "en" = "da"): string {
  const local = copenhagenParts(now);
  const promised = deliveryDay(cutoff, now);
  const sameDay = promised.year === local.year && promised.month === local.month && promised.day === local.day;
  if (sameDay) {
    return lang === "en" ? "Evening delivery 18:15–22:30." : "Levering i aften kl. 18:15–22:30.";
  }
  if (lang === "en") {
    return `Delivery ${WEEKDAY_EN[promised.weekday]} evening 18:15–22:30.`;
  }
  return `Levering ${WEEKDAY_DA[promised.weekday]} aften kl. 18:15–22:30.`;
}
