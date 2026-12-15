import QRCode from 'qrcode';
import type { OmnichannelOrder } from '../services/api/omnichannelService';
import { getStorefrontUrl } from './ecosystem';

export interface ShippingStoreSenderInfo {
  storeName: string;
  storeSlug?: string;
  branchName?: string;
  storeAddress?: string;
  storePhone?: string;
}

export interface ShippingMeta {
  courier?: string;
  trackingNumber?: string;
}

function escapeHtml(raw?: string | null): string {
  return String(raw ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

export function extractShippingMeta(notes?: string | null): ShippingMeta {
  if (!notes) return {};
  const match = String(notes).match(/Pengiriman:\s*([^|(]+?)\s*\(Resi:\s*([^)]+)\)/i);
  if (!match) return {};
  const courier = match[1]?.trim();
  const resi = match[2]?.trim();
  return {
    courier: courier && courier !== '-' ? courier : undefined,
    trackingNumber: resi && resi !== '-' ? resi : undefined,
  };
}

function cleanOrderNotesWithoutShipping(notes?: string | null): string {
  if (!notes) return '';
  return String(notes)
    .split('|')
    .map((p) => p.trim())
    .filter(
      (p) =>
        p &&
        !/^Pengiriman:/i.test(p) &&
        !/^\[?Bukti\s+Bayar\s+Diunggah/i.test(p) &&
        !/^\[?Verifikasi\s+Bukti/i.test(p)
    )
    .join(' | ');
}

export function openShippingLabelsPrintWindow(
  orders: OmnichannelOrder[],
  sender: ShippingStoreSenderInfo,
  layout: 'thermal_100x150' | 'a4_grid' = 'thermal_100x150',
  overrideMeta?: Record<number, ShippingMeta>
): boolean {
  if (!orders || orders.length === 0) return false;
  const win = window.open('', '_blank', 'width=980,height=780');
  if (!win) return false;

  const isThermal = layout === 'thermal_100x150';
  const resolvedSlug =
    sender.storeSlug ||
    orders.find((o) => o.online_store?.slug || o.onlineStore?.slug)?.online_store?.slug ||
    orders.find((o) => o.onlineStore?.slug)?.onlineStore?.slug ||
    '';

  win.document.open();
  win.document.write(
    '<!DOCTYPE html><html lang="id"><body style="font-family:sans-serif;padding:24px;color:#334155;">Menyiapkan label &amp; QR Code resi...</body></html>'
  );
  win.document.close();

  void (async () => {
    const qrMap: Record<number, string> = {};
    await Promise.all(
      orders.map(async (order) => {
        const parsed = extractShippingMeta(order.notes);
        const override = overrideMeta?.[order.id];
        const trackingNumber = override?.trackingNumber || parsed.trackingNumber || '';
        const slugForOrder = order.online_store?.slug || order.onlineStore?.slug || resolvedSlug;
        const qrPayload =
          trackingNumber && slugForOrder
            ? `${getStorefrontUrl(slugForOrder)}?track=${encodeURIComponent(trackingNumber)}`
            : trackingNumber || order.order_number;
        try {
          qrMap[order.id] = await QRCode.toDataURL(qrPayload, {
            width: 112,
            margin: 1,
            color: { dark: '#0f172a', light: '#ffffff' },
          });
        } catch {
          qrMap[order.id] = '';
        }
      })
    );

    const labelCardsHtml = orders
      .map((order) => {
        const parsed = extractShippingMeta(order.notes);
        const override = overrideMeta?.[order.id];
        const courier = override?.courier || parsed.courier || 'Kurir Toko / Siap Kirim';
        const trackingNumber = override?.trackingNumber || parsed.trackingNumber || '-';
        const cleanNote = cleanOrderNotesWithoutShipping(order.notes);
        const isPaid = order.payment_status === 'paid';
        const totalQty = (order.items || []).reduce((sum, it) => sum + Number(it.quantity || 0), 0);
        const channelLabel =
          order.channel_name ||
          order.sales_channel_account?.channel?.name ||
          (order.sales_channel_account_id ? 'Marketplace' : 'Storefront');
        const qrDataUrl = qrMap[order.id] || '';

        const itemsHtml = (order.items || [])
          .map((it) => {
            const name =
              it.product_name && it.product_name !== 'Produk'
                ? it.product_name
                : (it.variant?.product as any)?.product_name ||
                  it.variant?.product?.name ||
                  it.product_name ||
                  `Produk #${it.product_variant_id}`;
            const variant = it.variant_name ? ` (${it.variant_name})` : '';
            return `<tr>
              <td>• ${escapeHtml(name + variant)}</td>
            </tr>`;
          })
          .join('');

        const recipientAddr = order.shipping_address
          ? `${escapeHtml(order.shipping_address)}${order.shipping_city ? `, ${escapeHtml(order.shipping_city)}` : ''}${
              order.shipping_postal_code ? ` ${escapeHtml(order.shipping_postal_code)}` : ''
            }`
          : 'Ambil Langsung di Toko (BOPIS)';

        return `
      <div class="label-card">
        <div class="label-top">
          <div>
            <div class="brand">${escapeHtml(sender.storeName || 'SalamPOS')}</div>
            <div class="sub">${escapeHtml(sender.branchName || 'Gudang Online')}${
          sender.storePhone ? ` • ${escapeHtml(sender.storePhone)}` : ''
        }</div>
            ${sender.storeAddress ? `<div class="sub-addr">${escapeHtml(sender.storeAddress)}</div>` : ''}
          </div>
          <div class="pay-badge ${isPaid ? 'paid' : 'cod'}">${isPaid ? 'LUNAS' : 'COD / BELUM BAYAR'}</div>
        </div>

        <div class="courier-qr-row">
          <div class="courier-strip" style="flex:1;">
            <div>
              <div class="meta-label">EKSPEDISI / KURIR</div>
              <div class="courier-name">${escapeHtml(courier)}</div>
              <div class="meta-label" style="margin-top:4px;">NO. RESI</div>
              <div class="resi-num">${escapeHtml(trackingNumber)}</div>
            </div>
          </div>
          ${
            qrDataUrl
              ? `<div class="qr-box"><img src="${qrDataUrl}" alt="QR Tracking Resi" /><div class="qr-caption">Scan Lacak</div></div>`
              : ''
          }
        </div>

        <div class="order-strip">
          <div>
            <span class="saluran-label">Saluran:</span>
            <span class="channel-badge">${escapeHtml(channelLabel)}</span>
          </div>
          <div class="order-date">${
            order.created_at ? escapeHtml(new Date(order.created_at).toLocaleDateString('id-ID')) : ''
          }</div>
        </div>

        <div class="recipient-box">
          <div class="meta-label">KEPADA (PENERIMA):</div>
          <div class="rec-name">${escapeHtml(order.customer_name || 'Pelanggan Online')}${
          order.customer_phone ? ` <span class="rec-phone">(${escapeHtml(order.customer_phone)})</span>` : ''
        }</div>
          <div class="rec-addr">${recipientAddr}</div>
        </div>

        <div class="items-box">
          <div class="items-head">
            <span>DAFTAR BARANG</span>
          </div>
          <table>
            <tbody>
              ${itemsHtml || '<tr><td style="color:#64748b;">Tidak ada rincian item</td></tr>'}
            </tbody>
          </table>
          ${cleanNote ? `<div class="notes"><strong>Catatan:</strong> ${escapeHtml(cleanNote)}</div>` : ''}
        </div>

        <div class="label-foot">
          <span>Dicetak via SalamPOS</span>
          <span>${orders.length > 1 ? 'Cetak Resi Massal' : 'Label Pengiriman'}</span>
        </div>
      </div>`;
      })
      .join('\n');

  const html = `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <title>Cetak Resi Pengiriman (${orders.length} Order) — SalamPOS</title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 16px;
      font-family: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif;
      background: #f1f5f9;
      color: #0f172a;
    }
    .toolbar {
      max-width: 900px;
      margin: 0 auto 14px auto;
      background: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 12px;
      padding: 10px 14px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }
    .toolbar-title { font-size: 13px; font-weight: 800; color: #0f172a; }
    .toolbar-sub { font-size: 11px; color: #64748b; }
    .btn {
      border: none;
      border-radius: 8px;
      padding: 8px 14px;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
    }
    .btn-primary { background: #0d9488; color: #ffffff; }
    .btn-secondary { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
    .labels-container {
      ${
        isThermal
          ? 'display: flex; flex-direction: column; align-items: center; gap: 14px;'
          : 'max-width: 900px; margin: 0 auto; display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px;'
      }
    }
    .label-card {
      background: #ffffff;
      border: 1.5px solid #0f172a;
      border-radius: 10px;
      padding: 10px 12px;
      ${isThermal ? 'width: 100mm; min-height: 140mm;' : 'width: 100%; break-inside: avoid;'}
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 8px;
    }
    .label-top {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 8px;
      border-bottom: 1.5px dashed #cbd5e1;
      padding-bottom: 6px;
    }
    .brand { font-size: 13px; font-weight: 900; color: #115e59; text-transform: uppercase; }
    .sub { font-size: 10px; font-weight: 700; color: #475569; }
    .sub-addr { font-size: 9px; color: #64748b; line-height: 1.25; margin-top: 2px; }
    .pay-badge {
      font-size: 9px;
      font-weight: 900;
      padding: 3px 7px;
      border-radius: 999px;
      white-space: nowrap;
    }
    .pay-badge.paid { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .pay-badge.cod { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
    .courier-qr-row {
      display: flex;
      align-items: stretch;
      gap: 8px;
    }
    .courier-strip {
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: #f0fdfa;
      border: 1px solid #99f6e4;
      border-radius: 8px;
      padding: 6px 8px;
    }
    .qr-box {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      padding: 3px;
      background: #ffffff;
      shrink: 0;
    }
    .qr-box img { width: 58px; height: 58px; display: block; }
    .qr-caption { font-size: 7.5px; font-weight: 800; color: #475569; margin-top: 1px; text-transform: uppercase; }
    .meta-label { font-size: 8.5px; font-weight: 800; color: #64748b; letter-spacing: 0.04em; }
    .courier-name { font-size: 12px; font-weight: 900; color: #0f766e; }
    .resi-num { font-size: 11px; font-weight: 900; font-family: monospace; color: #0f172a; }
    .order-strip {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 10px;
      border-bottom: 1px solid #e2e8f0;
      padding-bottom: 4px;
    }
    .saluran-label {
      font-size: 10px;
      font-weight: 400;
      color: #64748b;
      text-transform: none;
    }
    .channel-badge {
      display: inline-block;
      background: #f0fdfa;
      color: #0f766e;
      border: 1px solid #99f6e4;
      border-radius: 6px;
      padding: 1px 6px;
      font-size: 10px;
      font-weight: 600;
      margin-left: 4px;
    }
    .order-date { font-size: 10px; color: #64748b; font-variant-numeric: tabular-nums; }
    .recipient-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      padding: 7px 9px;
    }
    .rec-name { font-size: 12px; font-weight: 800; color: #0f172a; margin-top: 2px; }
    .rec-phone { font-weight: 700; color: #0f766e; font-size: 11px; }
    .rec-addr { font-size: 10px; color: #334155; line-height: 1.35; margin-top: 2px; }
    .items-box { flex: 1; }
    .items-head {
      display: flex;
      justify-content: space-between;
      font-size: 9px;
      font-weight: 800;
      color: #475569;
      border-bottom: 1px solid #e2e8f0;
      padding-bottom: 3px;
      margin-bottom: 4px;
    }
    table { width: 100%; border-collapse: collapse; font-size: 10px; }
    td { padding: 2px 0; vertical-align: top; color: #1e293b; }
    td.qty { text-align: right; font-weight: 800; font-variant-numeric: tabular-nums; white-space: nowrap; padding-left: 8px; }
    .notes {
      margin-top: 5px;
      font-size: 9.5px;
      color: #475569;
      background: #fffbeb;
      border: 1px solid #fde68a;
      border-radius: 6px;
      padding: 4px 6px;
    }
    .label-foot {
      display: flex;
      justify-content: space-between;
      font-size: 8.5px;
      color: #94a3b8;
      border-top: 1px dashed #cbd5e1;
      padding-top: 4px;
    }
    @media print {
      body { background: #ffffff; padding: 0; }
      .toolbar { display: none !important; }
      @page {
        size: ${isThermal ? '100mm 150mm' : 'A4 portrait'};
        margin: ${isThermal ? '3mm' : '8mm'};
      }
      .labels-container {
        ${isThermal ? 'display: block;' : 'max-width: 100%; gap: 8px;'}
      }
      .label-card {
        ${isThermal ? 'width: 100%; min-height: auto; page-break-after: always; break-after: page; margin: 0;' : ''}
      }
      .label-card:last-child {
        page-break-after: auto;
        break-after: auto;
      }
    }
  </style>
</head>
<body>
  <div class="toolbar">
    <div>
      <div class="toolbar-title">Preview Cetak Resi Pengiriman (${orders.length} Pesanan)</div>
      <div class="toolbar-sub">Format: ${isThermal ? 'Thermal 100×150 mm (1 Label/Halaman)' : 'A4 Grid (4 Label/Halaman)'}</div>
    </div>
    <div style="display:flex;gap:8px;">
      <button class="btn btn-secondary" onclick="window.close()">Tutup</button>
      <button class="btn btn-primary" onclick="window.print()">Cetak Sekarang</button>
    </div>
  </div>
  <div class="labels-container">
    ${labelCardsHtml}
  </div>
</body>
</html>`;

  win.document.open();
  win.document.write(html);
  win.document.close();
  })();
  return true;
}
