/**
 * EMA Kurer evening delivery accepts standard dry parcels only.
 * Chilled and frozen goods are refused before a parcel is created.
 */

const COLD_CHAIN = /\b(køl|køle|kølevar(?:e|er)?|frost|frostvare(?:r)?|frossen|frosne|frozen|chilled|kølekæde|frysevarer?)\b/i;

export function mentionsColdChain(text: unknown): boolean {
  return COLD_CHAIN.test(String(text ?? ""));
}

export function orderHasColdChainGoods(parts: unknown[]): boolean {
  return parts.some((part) => mentionsColdChain(part));
}
