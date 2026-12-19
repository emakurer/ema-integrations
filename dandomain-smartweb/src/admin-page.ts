import type { ConnectorConfig } from "./config.js";
import { deliverySentence } from "./cutoff.js";
import type { StoredOrder } from "./store.js";

export function renderAdminPage(options: {
  config: ConnectorConfig;
  orders: StoredOrder[];
  now: Date;
  emaHealth: { ok: boolean; test: boolean; error: string } | null;
}): string {
  const rows = options.orders.map((order) => {
    const tracking = order.trackingNumber
      ? `<a href="${escapeHtml(order.trackingUrl || "#")}">${escapeHtml(order.trackingNumber)}</a>`
      : "—";
    const labels = order.trackingNumber
      ? `<a href="/admin/orders/${encodeURIComponent(order.key)}/label.pdf">PDF</a> · <a href="/admin/orders/${encodeURIComponent(order.key)}/label.zpl">ZPL</a>`
      : "—";
    return `<tr>
      <td>${escapeHtml(order.platform)}</td>
      <td>${escapeHtml(order.orderReference)}</td>
      <td>${escapeHtml(order.status)}</td>
      <td>${tracking}</td>
      <td>${labels}</td>
      <td>${escapeHtml(order.reason || order.error || order.writebackError || "")}</td>
    </tr>`;
  }).join("");

  return `<!doctype html>
<html lang="da">
<head>
  <meta charset="utf-8">
  <title>EMA Kurer connector</title>
  <style>
    body { font-family: sans-serif; margin: 2rem; color: #1b1b1b; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border-bottom: 1px solid #ddd; padding: 0.5rem; text-align: left; }
    .ok { color: #0b6b2c; }
    .bad { color: #8a1f11; }
  </style>
</head>
<body>
  <h1>EMA Kurer – Dandomain &amp; SmartWeb</h1>
  <p>EMA Kurer ApS · <a href="https://emakurer.dk">emakurer.dk</a> · <a href="mailto:kontakt@emakurer.dk">kontakt@emakurer.dk</a></p>
  <p>${escapeHtml(deliverySentence(options.config.cutoff, options.now, "da"))} Tørre standardpakker. Cut-off ${escapeHtml(options.config.cutoff)} Europe/Copenhagen.</p>
  <p>EMA API: <span class="${options.emaHealth?.ok ? "ok" : "bad"}">${options.emaHealth ? (options.emaHealth.ok ? (options.emaHealth.test ? "testnøgle OK" : "live-nøgle OK") : escapeHtml(options.emaHealth.error || "fejl")) : "ikke tjekket"}</span></p>
  <p><a href="/health">/health</a> · <a href="/admin/orders.json">JSON</a></p>
  <table>
    <thead><tr><th>Platform</th><th>Ordre</th><th>Status</th><th>Tracking</th><th>Label</th><th>Note</th></tr></thead>
    <tbody>${rows || `<tr><td colspan="6">Ingen ordrer endnu.</td></tr>`}</tbody>
  </table>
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
