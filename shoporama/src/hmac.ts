import { createHmac, timingSafeEqual } from "node:crypto";

function safeEqual(left: string, right: string): boolean {
  const a = Buffer.from(left);
  const b = Buffer.from(right);
  if (a.length !== b.length) return false;
  return timingSafeEqual(a, b);
}

export function signShoporamaWebhook(rawBody: string, secret: string): string {
  return `sha256=${createHmac("sha256", secret).update(rawBody, "utf8").digest("hex")}`;
}

export function verifyShoporamaWebhook(rawBody: string, header: string | null | undefined, secret: string): boolean {
  if (!secret || !header) return false;
  const expected = signShoporamaWebhook(rawBody, secret);
  const received = header.trim();
  if (safeEqual(expected, received)) return true;
  const hex = expected.slice("sha256=".length);
  return safeEqual(hex, received);
}

export function verifySharedToken(provided: string | null | undefined, expected: string): boolean {
  if (!expected) return true;
  if (!provided) return false;
  return safeEqual(provided.trim(), expected);
}
