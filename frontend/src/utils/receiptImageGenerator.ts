import { toWaDigits } from './phoneNumber';

export interface ReceiptImagePayload {
  storeName: string;
  branchName: string;
  slogan?: string;
  storeAddress?: string;
  storePhone?: string;
  receiptFooter?: string;
  isReprint?: boolean;
  invoice_number: string;
  sale_date: string;
  cashier_name?: string;
  customer_name?: string;
  recipient_name?: string;
  recipient_phone?: string;
  recipient_notes?: string;
  order_note?: string;
  order_type?: string;
  table_number?: string;
  payment_method: string;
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
  points_discount?: number;
  points_redeemed?: number;
  tax: number;
  tax_enabled?: boolean;
  tax_label?: string;
  rounding?: number;
  rounding_label?: string;
  grand_total: number;
  paid_amount: number;
  change_amount: number;
  split_details?: Array<{ method: string; amount: number }>;
  is_tempo?: boolean;
  tempo_debt_amount?: number;
  receivable?: {
    receivable_number?: string;
    issue_date?: string;
    due_date?: string;
    remaining_amount?: number;
  } | null;
}

function formatRp(amount: number): string {
  return `Rp ${Number(amount || 0).toLocaleString('id-ID')}`;
}

function formatSaleDate(rawDate: string): string {
  const d = new Date(rawDate);
  return Number.isNaN(d.getTime()) ? rawDate : d.toLocaleString('id-ID');
}

function formatRecipientDisplay(data: {
  recipient_name?: string;
  recipient_phone?: string;
  recipient_notes?: string;
}): string {
  const name = (data.recipient_name || '').trim();
  if (!name) return '';
  let text = name;
  if (data.recipient_phone && data.recipient_phone.trim()) {
    text += ` (${data.recipient_phone.trim()})`;
  }
  if (data.recipient_notes && data.recipient_notes.trim()) {
    text += ` - ${data.recipient_notes.trim()}`;
  }
  return text;
}

export function extractCleanOrderNote(rawNotes?: string | null): string {
  if (!rawNotes) return '';
  const parts = String(rawNotes)
    .split('|')
    .map((p) => p.trim())
    .filter(Boolean);
  const cleaned: string[] = [];
  for (let part of parts) {
    if (
      part.startsWith('Transaksi POS -') ||
      part.startsWith('Dine-In ') ||
      part.startsWith('Penerima:')
    ) {
      continue;
    }
    if (part.startsWith('Catatan:')) {
      part = part.slice('Catatan:'.length).trim();
    }
    if (part) {
      cleaned.push(part);
    }
  }
  return cleaned.join(' | ');
}

function wrapText(
  ctx: CanvasRenderingContext2D,
  text: string,
  maxWidth: number
): string[] {
  const words = String(text || '').split(/\s+/);
  const lines: string[] = [];
  let currentLine = '';

  for (const word of words) {
    const testLine = currentLine ? `${currentLine} ${word}` : word;
    if (ctx.measureText(testLine).width > maxWidth && currentLine) {
      lines.push(currentLine);
      currentLine = word;
    } else {
      currentLine = testLine;
    }
  }
  if (currentLine) lines.push(currentLine);
  return lines.length > 0 ? lines : [''];
}

/**
 * Susun teks WhatsApp struk digital dengan model, urutan, dan isi
 * yang sama persis dengan struk thermal yang dicetak (#printable-receipt).
 */
export function formatWhatsAppReceiptText(data: ReceiptImagePayload): string {
  const saleDateStr = formatSaleDate(data.sale_date);
  const recipientDisplay = formatRecipientDisplay(data);
  const extraDiscount = Math.max(0, (data.discount || 0) - (data.points_discount || 0));
  const hasTempo = Boolean(data.is_tempo || data.receivable);
  const shouldShowTax =
    data.tax_enabled !== undefined
      ? data.tax_enabled || Number(data.tax || 0) > 0
      : Number(data.tax || 0) > 0;

  const lines: string[] = [];

  // Store Header
  lines.push(`*${(data.storeName || 'KTipen').toUpperCase()}*`);
  if (data.branchName) lines.push(data.branchName);
  if (data.slogan) lines.push(`_${data.slogan}_`);
  if (data.storeAddress) lines.push(data.storeAddress);
  if (data.storePhone) lines.push(`Telp/WA: ${data.storePhone}`);
  if (data.isReprint) lines.push('CETAK ULANG NOTA (REPRINT)');

  lines.push('--------------------------------');

  // Receipt Meta
  lines.push(`No. Faktur : *${data.invoice_number}*`);
  lines.push(`Waktu      : ${saleDateStr}`);
  lines.push(`Kasir      : ${data.cashier_name || 'Kasir'}`);
  lines.push(`Metode     : *${data.payment_method}*`);
  if (data.customer_name && data.customer_name !== 'Pelanggan Umum') {
    lines.push(`Pelanggan  : *${data.customer_name}*`);
  }
  if (recipientDisplay) {
    lines.push(`Penerima   : *${recipientDisplay}*`);
  }
  if (data.order_note && data.order_note.trim()) {
    lines.push(`Catatan    : ${data.order_note.trim()}`);
  }
  if (data.table_number) {
    lines.push(`Tipe / Meja: *Dine-In (${data.table_number})*`);
  } else if (data.order_type === 'takeaway') {
    lines.push(`Tipe       : *Takeaway (Bawa Pulang)*`);
  }

  lines.push('--------------------------------');

  // Items
  for (const item of data.items) {
    lines.push(`*${item.product_name}*`);
    const itemNote = (item.note || item.notes || '').trim();
    if (itemNote) {
      lines.push(`  _Catatan: ${itemNote}_`);
    }
    lines.push(
      `${Number(item.quantity).toLocaleString('id-ID')} ${item.unit_name || 'Pcs'} x ${formatRp(item.unit_price)} = ${formatRp(item.subtotal)}`
    );
  }

  lines.push('--------------------------------');

  // Financial Summary
  lines.push(`Subtotal   : ${formatRp(data.subtotal)}`);
  if (data.points_discount && data.points_discount > 0) {
    lines.push(`Poin (${data.points_redeemed || 0} pt) : -${formatRp(data.points_discount)}`);
  }
  if (extraDiscount > 0) {
    lines.push(`Diskon Tambahan : -${formatRp(extraDiscount)}`);
  }
  if (shouldShowTax) {
    lines.push(`${data.tax_label || 'PPN'} : ${formatRp(data.tax)}`);
  }
  if (Number(data.rounding || 0) !== 0) {
    const r = Number(data.rounding || 0);
    lines.push(`${data.rounding_label || 'Pembulatan'} : ${r < 0 ? '-' : ''}${formatRp(Math.abs(r))}`);
  }
  lines.push(`*GRAND TOTAL: ${formatRp(data.grand_total)}*`);

  if (data.split_details && data.split_details.length > 0) {
    lines.push('*Pembayaran (Split):*');
    for (const sp of data.split_details) {
      lines.push(`  ${sp.method}: ${formatRp(sp.amount)}`);
    }
  } else {
    lines.push(`Bayar      : ${formatRp(data.paid_amount)}`);
    lines.push(`Kembali    : ${formatRp(data.change_amount)}`);
  }

  // Tempo Block
  if (hasTempo) {
    const ar = data.receivable;
    const remainingDebt = Number(
      ar?.remaining_amount ??
        data.tempo_debt_amount ??
        Math.max(0, data.grand_total - (data.paid_amount || 0))
    );
    const paidDp = Number(data.paid_amount || 0);
    const dueDateFormatted = ar?.due_date
      ? new Date(ar.due_date).toLocaleDateString('id-ID', {
          day: '2-digit',
          month: 'short',
          year: 'numeric',
        })
      : 'Sesuai Syarat Tempo';
    const issueDateFormatted = ar?.issue_date
      ? new Date(ar.issue_date).toLocaleDateString('id-ID', {
          day: '2-digit',
          month: 'short',
          year: 'numeric',
        })
      : new Date(data.sale_date).toLocaleDateString('id-ID', {
          day: '2-digit',
          month: 'short',
          year: 'numeric',
        });

    lines.push('--------------------------------');
    lines.push('*SURAT PENGAKUAN HUTANG (TEMPO)*');
    lines.push(`STATUS : *${paidDp > 0 ? 'BAYAR SEBAGIAN (DP)' : 'BELUM LUNAS'}*`);
    lines.push(`No. Surat Hutang : *${ar?.receivable_number || 'Menunggu Sinkronisasi'}*`);
    lines.push(`Reseller / Debitur : ${data.customer_name || '-'}`);
    lines.push(`Tgl Terbit : ${issueDateFormatted}`);
    lines.push(`Jatuh Tempo : *${dueDateFormatted}*`);
    if (paidDp > 0) {
      lines.push(`Uang Muka (DP) : ${formatRp(paidDp)}`);
    }
    lines.push(`*SISA HUTANG: ${formatRp(remainingDebt)}*`);
    lines.push(
      '_Barang diterima dalam kondisi baik. Penerima mengakui hutang dagang sebesar sisa tagihan di atas dan wajib melunasi paling lambat pada tanggal jatuh tempo._'
    );
  }

  lines.push('--------------------------------');
  lines.push(data.receiptFooter || 'Terima kasih telah berbelanja!');
  lines.push('_Powered by KTipen_');

  return lines.join('\n');
}

/**
 * Render struk transaksi menjadi gambar PNG dengan model & susunan
 * yang sama persis dengan struk thermal yang dicetak (#printable-receipt).
 */
export async function generateReceiptImageBlob(data: ReceiptImagePayload): Promise<Blob> {
  const width = 560;
  const padX = 34;
  const contentWidth = width - padX * 2;
  const monoFont = '"Courier New", ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace';

  const measureCanvas = document.createElement('canvas');
  const mCtx = measureCanvas.getContext('2d')!;

  const saleDateStr = formatSaleDate(data.sale_date);
  const recipientDisplay = formatRecipientDisplay(data);
  const extraDiscount = Math.max(0, (data.discount || 0) - (data.points_discount || 0));
  const hasTempo = Boolean(data.is_tempo || data.receivable);
  const shouldShowTax =
    data.tax_enabled !== undefined
      ? data.tax_enabled || Number(data.tax || 0) > 0
      : Number(data.tax || 0) > 0;

  // Measure Header
  let headerHeight = 32 + 28 + 20; // top pad + storeName + branchName
  if (data.slogan) headerHeight += 20;
  mCtx.font = `400 13px ${monoFont}`;
  const addressLines = data.storeAddress ? wrapText(mCtx, data.storeAddress, contentWidth) : [];
  headerHeight += addressLines.length * 18;
  if (data.storePhone) headerHeight += 18;
  if (data.isReprint) headerHeight += 20;
  headerHeight += 18; // bottom pad before dashed line

  // Measure Meta Rows (with wrapped values for long fields like Penerima / Catatan)
  type MetaEntry = { label: string; valueLines: string[]; color?: string; boldValue?: boolean };
  const metaEntries: MetaEntry[] = [];
  const pushMeta = (label: string, value: string, boldValue = false, color = '#1E293B') => {
    mCtx.font = `${boldValue ? '700' : '500'} 14px ${monoFont}`;
    const labelW = mCtx.measureText(label).width + 14;
    const maxValW = Math.max(160, contentWidth - labelW);
    const valueLines = wrapText(mCtx, value, maxValW);
    metaEntries.push({ label, valueLines, color, boldValue });
  };

  pushMeta('No. Faktur:', data.invoice_number, true);
  pushMeta('Waktu:', saleDateStr);
  pushMeta('Kasir:', data.cashier_name || 'Kasir');
  pushMeta('Metode:', data.payment_method, true);
  if (data.customer_name && data.customer_name !== 'Pelanggan Umum') {
    pushMeta('Pelanggan:', data.customer_name, true);
  }
  if (recipientDisplay) {
    pushMeta('Penerima:', recipientDisplay, true, '#115E59');
  }
  if (data.order_note && data.order_note.trim()) {
    pushMeta('Catatan:', data.order_note.trim(), false, '#475569');
  }
  if (data.table_number) {
    pushMeta('Tipe / Meja:', `Dine-In (${data.table_number})`, true, '#115E59');
  } else if (data.order_type === 'takeaway') {
    pushMeta('Tipe:', 'Takeaway (Bawa Pulang)', true, '#92400E');
  }

  let metaHeight = 24;
  for (const m of metaEntries) {
    metaHeight += m.valueLines.length * 20 + 4;
  }

  // Measure Items
  let itemsHeight = 22;
  const wrappedItems = data.items.map((item) => {
    mCtx.font = `700 15px ${monoFont}`;
    const lines = wrapText(mCtx, item.product_name, contentWidth);
    const rawItemNote = (item.note || item.notes || '').trim();
    mCtx.font = `italic 12px ${monoFont}`;
    const noteLines = rawItemNote ? wrapText(mCtx, `Catatan: ${rawItemNote}`, contentWidth) : [];
    itemsHeight += lines.length * 20 + noteLines.length * 16 + 24;
    return { item, lines, noteLines };
  });

  // Measure Financial Summary
  let summaryRowsCount = shouldShowTax ? 3 : 2; // Subtotal, optional Tax, GRAND TOTAL
  if (data.points_discount && data.points_discount > 0) summaryRowsCount++;
  if (extraDiscount > 0) summaryRowsCount++;
  if (Number(data.rounding || 0) !== 0) summaryRowsCount++;
  if (data.split_details && data.split_details.length > 0) {
    summaryRowsCount += 1 + data.split_details.length;
  } else {
    summaryRowsCount += 2; // Bayar, Kembali
  }
  const summaryHeight = 28 + summaryRowsCount * 24 + 14;

  // Measure Tempo block
  let tempoHeight = 0;
  let clauseLines: string[] = [];
  if (hasTempo) {
    mCtx.font = `400 12px ${monoFont}`;
    clauseLines = wrapText(
      mCtx,
      'Barang diterima dalam kondisi baik. Penerima mengakui hutang dagang sebesar sisa tagihan di atas dan wajib melunasi paling lambat pada tanggal jatuh tempo.',
      contentWidth
    );
    const dpRow = data.paid_amount > 0 ? 22 : 0;
    tempoHeight = 24 + 58 + 20 + 5 * 22 + dpRow + 28 + clauseLines.length * 17 + 84;
  }

  // Measure Footer
  mCtx.font = `400 14px ${monoFont}`;
  const footerLines = wrapText(
    mCtx,
    data.receiptFooter || 'Terima kasih telah berbelanja!',
    contentWidth
  );
  const footerHeight = 26 + footerLines.length * 20 + 38;

  const totalHeight =
    headerHeight + metaHeight + itemsHeight + summaryHeight + tempoHeight + footerHeight + 24;

  const scale = 3;
  const canvas = document.createElement('canvas');
  canvas.width = width * scale;
  canvas.height = totalHeight * scale;
  const ctx = canvas.getContext('2d')!;
  ctx.scale(scale, scale);
  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = 'high';

  // White Thermal Paper Background + Border
  ctx.fillStyle = '#FFFFFF';
  ctx.fillRect(0, 0, width, totalHeight);
  ctx.strokeStyle = '#E2E8F0';
  ctx.lineWidth = 2;
  ctx.strokeRect(1, 1, width - 2, totalHeight - 2);

  let y = 34;

  const drawDashedDivider = () => {
    ctx.strokeStyle = '#CBD5E1';
    ctx.lineWidth = 1.5;
    ctx.setLineDash([5, 5]);
    ctx.beginPath();
    ctx.moveTo(padX, y);
    ctx.lineTo(width - padX, y);
    ctx.stroke();
    ctx.setLineDash([]);
    y += 20;
  };

  // 1. Store Header (Centered, matches #printable-receipt)
  ctx.textAlign = 'center';
  ctx.fillStyle = '#0F172A';
  ctx.font = `700 20px ${monoFont}`;
  ctx.fillText((data.storeName || 'KTIPEN').toUpperCase(), width / 2, y);
  y += 22;

  ctx.fillStyle = '#64748B';
  ctx.font = `500 14px ${monoFont}`;
  ctx.fillText(data.branchName || 'Cabang Utama', width / 2, y);
  y += 18;

  if (data.slogan) {
    ctx.font = `italic 14px ${monoFont}`;
    ctx.fillText(data.slogan, width / 2, y);
    y += 18;
  }
  for (const addrLine of addressLines) {
    ctx.font = `400 13px ${monoFont}`;
    ctx.fillText(addrLine, width / 2, y);
    y += 17;
  }
  if (data.storePhone) {
    ctx.font = `400 13px ${monoFont}`;
    ctx.fillText(`Telp/WA: ${data.storePhone}`, width / 2, y);
    y += 18;
  }
  if (data.isReprint) {
    ctx.fillStyle = '#475569';
    ctx.font = `700 12px ${monoFont}`;
    ctx.fillText('CETAK ULANG NOTA (REPRINT)', width / 2, y);
    y += 18;
  }

  y += 6;
  drawDashedDivider();

  // 2. Meta Rows
  for (const m of metaEntries) {
    ctx.textAlign = 'left';
    ctx.fillStyle = '#475569';
    ctx.font = `500 14px ${monoFont}`;
    ctx.fillText(m.label, padX, y);

    ctx.textAlign = 'right';
    ctx.fillStyle = m.color || '#0F172A';
    ctx.font = `${m.boldValue ? '700' : '500'} 14px ${monoFont}`;
    for (let i = 0; i < m.valueLines.length; i++) {
      ctx.fillText(m.valueLines[i], width - padX, y + i * 20);
    }
    y += m.valueLines.length * 20 + 4;
  }

  y += 6;
  drawDashedDivider();

  // 3. Items
  for (const { item, lines, noteLines } of wrappedItems) {
    ctx.textAlign = 'left';
    ctx.fillStyle = '#0F172A';
    ctx.font = `700 15px ${monoFont}`;
    for (const line of lines) {
      ctx.fillText(line, padX, y);
      y += 20;
    }

    if (noteLines.length > 0) {
      ctx.fillStyle = '#64748B';
      ctx.font = `italic 12px ${monoFont}`;
      for (const nLine of noteLines) {
        ctx.fillText(nLine, padX, y);
        y += 16;
      }
    }

    ctx.fillStyle = '#475569';
    ctx.font = `400 14px ${monoFont}`;
    ctx.fillText(
      `${Number(item.quantity).toLocaleString('id-ID')} ${item.unit_name || 'Pcs'} x ${formatRp(item.unit_price)}`,
      padX,
      y
    );

    ctx.textAlign = 'right';
    ctx.fillText(formatRp(item.subtotal), width - padX, y);
    y += 24;
  }

  y += 2;
  drawDashedDivider();

  // 4. Financial Summary
  const drawSumRow = (label: string, value: string, bold = false, color = '#1E293B', size = 14) => {
    ctx.textAlign = 'left';
    ctx.fillStyle = color;
    ctx.font = `${bold ? '700' : '500'} ${size}px ${monoFont}`;
    ctx.fillText(label, padX, y);

    ctx.textAlign = 'right';
    ctx.fillText(value, width - padX, y);
    y += size >= 17 ? 26 : 22;
  };

  drawSumRow('Subtotal:', formatRp(data.subtotal));
  if (data.points_discount && data.points_discount > 0) {
    drawSumRow(
      `Poin (${data.points_redeemed || 0} pt):`,
      `-${formatRp(data.points_discount)}`,
      false,
      '#B45309'
    );
  }
  if (extraDiscount > 0) {
    drawSumRow('Diskon Tambahan:', `-${formatRp(extraDiscount)}`, false, '#DC2626');
  }
  if (shouldShowTax) {
    drawSumRow(`${data.tax_label || 'PPN'}:`, formatRp(data.tax));
  }
  if (Number(data.rounding || 0) !== 0) {
    const r = Number(data.rounding || 0);
    drawSumRow(
      `${data.rounding_label || 'Pembulatan'}:`,
      `${r < 0 ? '-' : ''}${formatRp(Math.abs(r))}`
    );
  }

  // Thin solid separator before GRAND TOTAL
  ctx.strokeStyle = '#E2E8F0';
  ctx.lineWidth = 1;
  ctx.beginPath();
  ctx.moveTo(padX, y - 10);
  ctx.lineTo(width - padX, y - 10);
  ctx.stroke();
  y += 4;

  drawSumRow('GRAND TOTAL:', formatRp(data.grand_total), true, '#0F172A', 17);

  if (data.split_details && data.split_details.length > 0) {
    ctx.textAlign = 'left';
    ctx.fillStyle = '#115E59';
    ctx.font = `700 13px ${monoFont}`;
    ctx.fillText('Pembayaran (Split):', padX, y);
    y += 20;
    for (const sp of data.split_details) {
      drawSumRow(`  ${sp.method}:`, formatRp(sp.amount), false, '#475569', 13);
    }
  } else {
    drawSumRow('Bayar:', formatRp(data.paid_amount));
    drawSumRow('Kembali:', formatRp(data.change_amount));
  }

  y += 6;
  drawDashedDivider();

  // 5. Tempo Block (Identical to #printable-receipt)
  if (hasTempo) {
    const ar = data.receivable;
    const remainingDebt = Number(
      ar?.remaining_amount ??
        data.tempo_debt_amount ??
        Math.max(0, data.grand_total - (data.paid_amount || 0))
    );
    const paidDp = Number(data.paid_amount || 0);
    const issueDateFormatted = ar?.issue_date
      ? new Date(ar.issue_date).toLocaleDateString('id-ID', {
          day: '2-digit',
          month: 'short',
          year: 'numeric',
        })
      : new Date(data.sale_date).toLocaleDateString('id-ID', {
          day: '2-digit',
          month: 'short',
          year: 'numeric',
        });
    const dueDateFormatted = ar?.due_date
      ? new Date(ar.due_date).toLocaleDateString('id-ID', {
          day: '2-digit',
          month: 'short',
          year: 'numeric',
        })
      : 'Sesuai Syarat Tempo';

    ctx.fillStyle = '#FFFBEB';
    ctx.strokeStyle = '#94A3B8';
    ctx.lineWidth = 1.5;
    ctx.fillRect(padX, y, contentWidth, 50);
    ctx.strokeRect(padX, y, contentWidth, 50);

    ctx.textAlign = 'center';
    ctx.fillStyle = '#0F172A';
    ctx.font = `700 14px ${monoFont}`;
    ctx.fillText('SURAT PENGAKUAN HUTANG (TEMPO)', width / 2, y + 20);
    ctx.fillStyle = '#92400E';
    ctx.font = `700 13px ${monoFont}`;
    ctx.fillText(
      `STATUS: ${paidDp > 0 ? 'BAYAR SEBAGIAN (DP)' : 'BELUM LUNAS'}`,
      width / 2,
      y + 40
    );
    y += 70;

    drawSumRow('No. Surat Hutang:', ar?.receivable_number || 'Menunggu Sinkronisasi', true, '#0F172A', 13);
    drawSumRow('Reseller / Debitur:', data.customer_name || '-', true, '#0F172A', 13);
    drawSumRow('Tgl Terbit:', issueDateFormatted, false, '#1E293B', 13);
    drawSumRow('Jatuh Tempo:', dueDateFormatted, true, '#BE123C', 13);
    if (paidDp > 0) {
      drawSumRow('Uang Muka (DP):', formatRp(paidDp), false, '#1E293B', 13);
    }
    drawSumRow('SISA HUTANG:', formatRp(remainingDebt), true, '#0F172A', 15);

    ctx.textAlign = 'left';
    ctx.fillStyle = '#475569';
    ctx.font = `italic 12px ${monoFont}`;
    for (const cLine of clauseLines) {
      ctx.fillText(cLine, padX, y);
      y += 17;
    }

    y += 26;
    const colW = (contentWidth - 36) / 2;
    ctx.strokeStyle = '#94A3B8';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(padX, y);
    ctx.lineTo(padX + colW, y);
    ctx.moveTo(width - padX - colW, y);
    ctx.lineTo(width - padX, y);
    ctx.stroke();

    ctx.textAlign = 'center';
    ctx.fillStyle = '#475569';
    ctx.font = `400 12px ${monoFont}`;
    ctx.fillText('Penerima / Reseller', padX + colW / 2, y + 16);
    ctx.fillText('Kasir / Penjual', width - padX - colW / 2, y + 16);
    y += 38;

    drawDashedDivider();
  }

  // 6. Footer
  ctx.textAlign = 'center';
  ctx.fillStyle = '#475569';
  ctx.font = `400 14px ${monoFont}`;
  for (const fLine of footerLines) {
    ctx.fillText(fLine, width / 2, y);
    y += 20;
  }
  y += 6;
  ctx.fillStyle = '#94A3B8';
  ctx.font = `400 12px ${monoFont}`;
  ctx.fillText('Powered by KTipen', width / 2, y);

  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => {
      if (blob) resolve(blob);
      else reject(new Error('Gagal membuat gambar struk.'));
    }, 'image/png');
  });
}

export function normalizeWaPhone(phone: string): string {
  return toWaDigits(phone);
}
