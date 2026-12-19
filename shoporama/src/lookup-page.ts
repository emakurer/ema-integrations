import type { StoredOrder } from "./store.js";

export function renderLookupPage(orders: StoredOrder[], options: { lastPollAt?: string; tokenQuery: string }): string {
  const rows = orders.map((order) => {
    const tracking = order.trackingNumber
      ? `<a href="${escapeHtml(order.trackingUrl ?? "#")}">${escapeHtml(order.trackingNumber)}</a>`
      : "—";
    const label = order.trackingNumber
      ? `<a href="/orders/${encodeURIComponent(order.shoporamaOrderId)}/label.pdf${options.tokenQuery}">PDF</a>
         · <a href="/orders/${encodeURIComponent(order.shoporamaOrderId)}/label.zpl${options.tokenQuery}">ZPL</a>`
      : "—";
    return `<tr>
      <td>${escapeHtml(order.webshopOrderId || order.shoporamaOrderId)}</td>
      <td>${escapeHtml(order.orderReference)}</td>
      <td>${escapeHtml(order.status)}</td>
      <td>${tracking}</td>
      <td>${escapeHtml(order.deliverySentence ?? order.reason ?? order.error ?? "")}</td>
      <td>${label}</td>
    </tr>`;
  }).join("");

  return `<!doctype html>
<html lang="da">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>EMA Kurer Shoporama</title>
  <style>
    body { margin: 0; font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: #f4f1ea; color: #1f1f1f; }
    main { max-width: 72rem; margin: 2rem auto; background: #fff; border: 1px solid #e4ddd0; border-radius: 12px; padding: 1.25rem 1.5rem; }
    h1 { font-size: 1.4rem; margin: 0 0 0.5rem; }
    p { margin: 0 0 1rem; color: #444; }
    table { width: 100%; border-collapse: collapse; font-size: 0.95rem; }
    th, td { text-align: left; padding: 0.55rem 0.4rem; border-bottom: 1px solid #eee; vertical-align: top; }
    a { color: #1f1f1f; }
  </style>
</head>
<body>
  <main>
    <h1>EMA Kurer · Shoporama</h1>
    <p>Aftenlevering 18:15–22:30 på Sjælland. Kun tørre standardpakker. Sidste polling: ${escapeHtml(options.lastPollAt ?? "ikke kørt")}.</p>
    <table>
      <thead>
        <tr><th>Ordre</th><th>Reference</th><th>Status</th><th>Tracking</th><th>Levering / note</th><th>Label</th></tr>
      </thead>
      <tbody>
        ${rows || `<tr><td colspan="6">Ingen ordrer endnu.</td></tr>`}
      </tbody>
    </table>
    <p>EMA Kurer ApS · <a href="https://emakurer.dk">emakurer.dk</a> · <a href="mailto:kontakt@emakurer.dk">kontakt@emakurer.dk</a></p>
  </main>
</body>
</html>`;
}

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}
