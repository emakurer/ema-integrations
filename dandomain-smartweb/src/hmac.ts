import { createHmac, timingSafeEqual } from "node:crypto";

export function signDandomainWebhook(payload: string, secret: string): string {
  return createHmac("sha256", secret).update(payload, "utf8").digest("base64");
}

export function verifyDandomainWebhook(payload: string, header: string | null, secret: string): boolean {
  if (!secret) return true;
  if (!header) return false;
  const expected = Buffer.from(signDandomainWebhook(payload, secret));
  const received = Buffer.from(header);
  if (expected.length !== received.length) return false;
  return timingSafeEqual(expected, received);
}

export function verifyAdminToken(header: string | null, queryToken: string | null, expected: string): boolean {
  if (!expected) return true;
  const bearer = header?.startsWith("Bearer ") ? header.slice(7).trim() : "";
  const provided = bearer || (queryToken ?? "").trim();
  if (!provided) return false;
  const a = Buffer.from(provided);
  const b = Buffer.from(expected);
  if (a.length !== b.length) return false;
  return timingSafeEqual(a, b);
}
