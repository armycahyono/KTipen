import { escapeHtml } from './htmlEscape';

export interface InvoiceA4Payload {
  storeName: string;
  branchName: string;
  storeAddress?: string;
  storePhone?: string;
  invoice_number: string;
  sale_date: string;
  cashier_name?: string;
  customer_name?: string;
  recipient_name?: string;
  recipient_phone?: string;
  recipient_notes?: string;
  order_note?: string;
  payment_method: string;
  payment_status?: string;
  items: Array<{
    product_name: string;
    quantity: number;
    unit_name?: string;
    unit_price: number;
    subtotal: number;
    note?: string;
    notes?: string;
  }>;
  subtotal: number;
  discount?: number;
  tax: number;
  tax_enabled?: boolean;
  tax_label?: string;
  rounding?: number;
  rounding_label?: string;
  grand_total: number;
  paid_amount: number;
  change_amount: number;
  is_tempo?: boolean;
  receivable?: {
    receivable_number?: string;
    issue_date?: string;
    due_date?: string;
    remaining_amount?: number;
  } | null;
}

const fmtRp = (val: number) => `Rp ${Number(val || 0).toLocaleString('id-ID')}`;

/**
 * Membuka tampilan Faktur / Invoice Penjualan resmi ukuran A4 yang siap
 * disimpan sebagai PDF (Save as PDF) atau dicetak langsung.
 */
export function openDownloadableInvoiceA4(data: InvoiceA4Payload): void {
  const recipientDisplay = (() => {
    const name = (data.recipient_name || '').trim();
    if (!name) return '';
    let out = name;
    if (data.recipient_phone && data.recipient_phone.trim()) {
      out += ` (${data.recipient_phone.trim()})`;
    }
    if (data.recipient_notes && data.recipient_notes.trim()) {
      out += ` - ${data.recipient_notes.trim()}`;
    }
    return out;
  })();
  const cleanNote = (data.order_note || '').trim();
  const shouldShowTax =
    data.tax_enabled !== undefined
      ? data.tax_enabled || Number(data.tax || 0) > 0
      : Number(data.tax || 0) > 0;
  const isTempo =
    Boolean(data.is_tempo) ||
    Boolean(data.receivable) ||
    data.payment_status === 'unpaid' ||
    data.payment_status === 'partially_paid';

  const remainingDebt = Number(
    data.receivable?.remaining_amount ?? Math.max(0, data.grand_total - (data.paid_amount || 0))
  );

  const saleDateFormatted = (() => {
    const d = new Date(data.sale_date);
    return Number.isNaN(d.getTime()) ? data.sale_date : d.toLocaleString('id-ID');
  })();

  const dueDateFormatted = data.receivable?.due_date
    ? new Date(data.receivable.due_date).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
      })
    : '-';

  const win = window.open('', '_blank', 'width=900,height=750');
  if (!win) {
    alert('Popup diblokir browser. Izinkan popup untuk mengunduh/mencetak Faktur A4.');
    return;
  }

  win.document.write(`
    <!doctype html>
    <html lang="id">
      <head>
        <meta charset="utf-8" />
        <title>Faktur ${escapeHtml(data.invoice_number)} - ${escapeHtml(data.storeName)}</title>
        <style>
          @page { size: A4; margin: 16mm; }
          * { box-sizing: border-box; }
          body { font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif; color: #0f172a; margin: 0; padding: 24px; font-size: 12px; }
          .toolbar { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 16px; }
          .btn { padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; font-weight: 700; font-size: 12px; cursor: pointer; }
          .btn-primary { background: #0d9488; color: #fff; border-color: #0d9488; }
          @media print { .toolbar { display: none; } body { padding: 0; } }
          .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f766e; padding-bottom: 14px; margin-bottom: 18px; }
          .brand { font-size: 20px; font-weight: 900; color: #115e59; }
          .sub { font-size: 11px; color: #475569; margin-top: 3px; }
          .doc-title { text-align: right; }
          .doc-title h1 { margin: 0; font-size: 18px; letter-spacing: 0.5px; color: #0f172a; }
          .badge { display: inline-block; margin-top: 6px; padding: 3px 10px; border-radius: 999px; font-size: 10px; font-weight: 800; }
          .badge-paid { background: #d1fae5; color: #065f46; }
          .badge-tempo { background: #fef3c7; color: #92400e; }
          .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 18px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; }
          .meta p { margin: 3px 0; }
          table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
          th { background: #f1f5f9; color: #334155; font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; text-align: left; padding: 9px 10px; border-bottom: 1px solid #cbd5e1; }
          td { padding: 9px 10px; border-bottom: 1px solid #e2e8f0; }
          .num { text-align: right; font-variant-numeric: tabular-nums; }
          .summary-wrap { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; }
          .tempo-box { flex: 1; border: 1px solid #f59e0b; background: #fffbeb; border-radius: 10px; padding: 12px 14px; }
          .tempo-box h3 { margin: 0 0 6px; font-size: 12px; color: #92400e; text-transform: uppercase; }
          .summary { width: 290px; margin-left: auto; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; }
          .sum-row { display: flex; justify-content: space-between; margin: 5px 0; font-variant-numeric: tabular-nums; }
          .sum-total { border-top: 2px solid #cbd5e1; padding-top: 8px; margin-top: 8px; font-size: 14px; font-weight: 900; color: #0f766e; }
          .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 48px; margin-top: 38px; text-align: center; }
          .sig-line { border-bottom: 1px solid #64748b; height: 56px; margin-bottom: 6px; }
          .footer { margin-top: 24px; text-align: center; font-size: 10px; color: #64748b; }
        </style>
      </head>
      <body>
        <div class="toolbar">
          <button class="btn" onclick="window.close()">Tutup</button>
          <button class="btn btn-primary" onclick="window.print()">Simpan PDF / Cetak A4</button>
        </div>

        <div class="header">
          <div>
            <div class="brand">${escapeHtml(data.storeName)}</div>
            <div class="sub">${escapeHtml(data.branchName)}${data.storeAddress ? ` • ${escapeHtml(data.storeAddress)}` : ''}</div>
            ${data.storePhone ? `<div class="sub">Telp/WA: ${escapeHtml(data.storePhone)}</div>` : ''}
          </div>
          <div class="doc-title">
            <h1>${isTempo ? 'FAKTUR PENJUALAN KREDIT' : 'FAKTUR PENJUALAN'}</h1>
            <div class="sub">No. Faktur: <strong>${escapeHtml(data.invoice_number)}</strong></div>
            <span class="badge ${isTempo ? 'badge-tempo' : 'badge-paid'}">
              ${isTempo ? (data.paid_amount > 0 ? 'BAYAR SEBAGIAN (DP)' : 'BELUM LUNAS / TEMPO') : 'LUNAS'}
            </span>
          </div>
        </div>

        <div class="meta">
          <div>
            <p><strong>Kepada / Pelanggan:</strong> ${escapeHtml(data.customer_name || 'Pelanggan Umum')}</p>
            ${recipientDisplay ? `<p><strong>Penerima Barang:</strong> <span style="color:#0f766e;font-weight:700;">${escapeHtml(recipientDisplay)}</span></p>` : ''}
            <p><strong>Metode Pembayaran:</strong> ${escapeHtml(data.payment_method)}</p>
          </div>
          <div>
            <p><strong>Tanggal Faktur:</strong> ${escapeHtml(saleDateFormatted)}</p>
            <p><strong>Kasir / Petugas:</strong> ${escapeHtml(data.cashier_name || 'Kasir Utama')}</p>
            ${cleanNote ? `<p><strong>Catatan:</strong> ${escapeHtml(cleanNote)}</p>` : ''}
          </div>
        </div>

        <table>
          <thead>
            <tr>
              <th style="width: 36px;">No</th>
              <th>Nama Barang / Produk</th>
              <th class="num" style="width: 80px;">Qty</th>
              <th class="num" style="width: 130px;">Harga Satuan</th>
              <th class="num" style="width: 140px;">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            ${data.items
              .map((item, idx) => {
                const itemNote = (item.note || item.notes || '').trim();
                return `
              <tr>
                <td>${idx + 1}</td>
                <td>
                  <strong>${escapeHtml(item.product_name)}</strong>
                  ${itemNote ? `<div style="font-size:11px;color:#475569;font-style:italic;margin-top:2px;">Catatan: ${escapeHtml(itemNote)}</div>` : ''}
                </td>
                <td class="num">${Number(item.quantity).toLocaleString('id-ID')} ${escapeHtml(item.unit_name || 'Pcs')}</td>
                <td class="num">${fmtRp(item.unit_price)}</td>
                <td class="num"><strong>${fmtRp(item.subtotal)}</strong></td>
              </tr>
            `;
              })
              .join('')}
          </tbody>
        </table>

        <div class="summary-wrap">
          ${
            isTempo
              ? `<div class="tempo-box">
                  <h3>Surat Pengakuan Hutang &amp; Jatuh Tempo</h3>
                  <p style="margin:3px 0;"><strong>No. Surat Hutang:</strong> ${escapeHtml(data.receivable?.receivable_number || '-')}</p>
                  <p style="margin:3px 0;"><strong>Jatuh Tempo:</strong> <span style="color:#be123c;font-weight:800;">${escapeHtml(dueDateFormatted)}</span></p>
                  <p style="margin:3px 0;"><strong>Sisa Hutang:</strong> <strong>${fmtRp(remainingDebt)}</strong></p>
                  <p style="margin:8px 0 0;font-size:10px;color:#78350f;line-height:1.45;">
                    Barang diterima dalam kondisi baik dan diakui sebagai hutang dagang yang wajib dilunasi paling lambat pada tanggal jatuh tempo di atas.
                  </p>
                </div>`
              : '<div></div>'
          }

          <div class="summary">
            <div class="sum-row"><span>Subtotal</span><span>${fmtRp(data.subtotal)}</span></div>
            ${data.discount && data.discount > 0 ? `<div class="sum-row" style="color:#be123c;"><span>Diskon</span><span>-${fmtRp(data.discount)}</span></div>` : ''}
            ${shouldShowTax ? `<div class="sum-row"><span>${escapeHtml(data.tax_label || 'PPN')}</span><span>${fmtRp(data.tax)}</span></div>` : ''}
            ${
              data.rounding && data.rounding !== 0
                ? `<div class="sum-row"><span>${escapeHtml(data.rounding_label || 'Pembulatan')}</span><span>${data.rounding < 0 ? '-' : ''}${fmtRp(Math.abs(data.rounding))}</span></div>`
                : ''
            }
            <div class="sum-row sum-total"><span>GRAND TOTAL</span><span>${fmtRp(data.grand_total)}</span></div>
            <div class="sum-row"><span>Dibayar</span><span>${fmtRp(data.paid_amount)}</span></div>
            ${data.change_amount > 0 ? `<div class="sum-row"><span>Kembali</span><span>${fmtRp(data.change_amount)}</span></div>` : ''}
          </div>
        </div>

        <div class="signatures">
          <div>
            <div class="sig-line"></div>
            <div>Penerima / Pelanggan</div>
          </div>
          <div>
            <div class="sig-line"></div>
            <div>Hormat Kami (${escapeHtml(data.storeName)})</div>
          </div>
        </div>

        <div class="footer">
          Dokumen Faktur Resmi SalamPOS • Dicetak pada ${new Date().toLocaleString('id-ID')}
        </div>
        <script>
          setTimeout(() => { window.focus(); window.print(); }, 250);
        </script>
      </body>
    </html>
  `);
  win.document.close();
}
