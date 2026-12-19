export const COPENHAGEN = "Europe/Copenhagen";

const WEEKDAY_DA = ["søndag", "mandag", "tirsdag", "onsdag", "torsdag", "fredag", "lørdag"] as const;
const WEEKDAY_EN = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"] as const;

export function normalizeCutoff(raw: unknown): string {
  const value = typeof raw === "string" ? raw.trim() : "";
  const match = value.match(/^(\d{1,2}):(\d{2})$/);
  if (!match) return "15:00";
  const hour = Number(match[1]);
  const minute = Number(match[2]);
  if (hour < 0 || hour > 23 || minute < 0 || minute > 59) return "15:00";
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
  return {
    year: pick("year"),
    month: pick("month"),
    day: pick("day"),
    hour: Number(pick("hour")),
    minute: Number(pick("minute")),
    weekday: weekdayIndex(pick("weekday")),
  };
}

const WEEKDAY_SHORT: Record<string, number> = {
  Sun: 0,
  Mon: 1,
  Tue: 2,
  Wed: 3,
  Thu: 4,
  Fri: 5,
  Sat: 6,
};

/** Monday–Friday in Europe/Copenhagen. Saturday and Sunday are not delivery days. */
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
  let cursor = utcDate(local.year, local.month, local.day);
  if (!(isWeekday(now) && isBeforeCutoff(cutoff, now))) {
    cursor = addUtcDays(cursor, 1);
  }
  while (cursor.getUTCDay() === 0 || cursor.getUTCDay() === 6) {
    cursor = addUtcDays(cursor, 1);
  }
  return {
    year: String(cursor.getUTCFullYear()),
    month: String(cursor.getUTCMonth() + 1).padStart(2, "0"),
    day: String(cursor.getUTCDate()).padStart(2, "0"),
    weekday: cursor.getUTCDay(),
  };
}

export function deliveryDayIso(cutoff: unknown, now: Date): string {
  const day = deliveryDay(cutoff, now);
  return `${day.year}-${day.month}-${day.day}`;
}

export function deliverySentence(cutoff: unknown, now: Date, lang: "da" | "en" = "da"): string {
  const local = copenhagenParts(now);
  const promised = deliveryDay(cutoff, now);
  const sameDay = promised.year === local.year && promised.month === local.month && promised.day === local.day;
  if (sameDay) {
    return lang === "en" ? "Evening delivery 18:15–22:30." : "Levering i aften kl. 18:15–22:30.";
  }
  if (lang === "en") return `Delivery ${WEEKDAY_EN[promised.weekday]} evening 18:15–22:30.`;
  return `Levering ${WEEKDAY_DA[promised.weekday]} aften kl. 18:15–22:30.`;
}

function weekdayIndex(shortName: string): number {
  return WEEKDAY_SHORT[shortName] ?? 0;
}

function utcDate(year: string, month: string, day: string): Date {
  return new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
}

function addUtcDays(date: Date, days: number): Date {
  return new Date(date.getTime() + days * 86_400_000);
}
