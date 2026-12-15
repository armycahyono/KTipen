import React, { useEffect, useState } from 'react';
import {
  CheckCircle2,
  Download,
  FileText,
  MessageCircle,
  Printer,
  Share2,
  X,
} from 'lucide-react';
import type { ReceiptData } from '../../../services/api/ktipenPosService';
import {
  formatWhatsAppReceiptText,
  generateReceiptImageBlob,
  normalizeWaPhone,
  type ReceiptImagePayload,
} from '../../../utils/receiptImageGenerator';
import { openDownloadableInvoiceA4 } from '../../../utils/invoiceGenerator';

interface KtipenReceiptModalProps {
  receipt: ReceiptData | null;
  onClose: () => void;
}

const fmtIdr = (n: number | string | null | undefined): string => {
  const v = Number(n ?? 0);
  if (!Number.isFinite(v)) return '0';
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(v));
};

const getConfiguredPaperWidth = (): '58mm' | '80mm' => {
  try {
    const raw =
      localStorage.getItem('ktipen_device_config') ||
      localStorage.getItem('salampos_device_config');
    if (raw) {
      const parsed = JSON.parse(raw);
      if (parsed?.paperWidth === '80mm') return '80mm';
      if (parsed?.paperWidth === '58mm') return '58mm';
    }
  } catch {
    // fallback
  }
  return '80mm';
};

export const KtipenReceiptModal: React.FC<KtipenReceiptModalProps> = ({ receipt, onClose }) => {
  const [paperWidth, setPaperWidth] = useState<'58mm' | '80mm'>(() => getConfiguredPaperWidth());
  const [isWaOpen, setIsWaOpen] = useState(false);
  const [waPhone, setWaPhone] = useState('08');
  const [waMode, setWaMode] = useState<'image' | 'text'>('image');
  const [waBusy, setWaBusy] = useState(false);
  const [feedback, setFeedback] = useState<string | null>(null);

  useEffect(() => {
    if (receipt) {
      setPaperWidth(getConfiguredPaperWidth());
      const phone = (receipt.recipient_phone || receipt.customer_phone || '').trim();
      setWaPhone(phone && phone !== '-' ? phone : '08');
      setIsWaOpen(false);
      setFeedback(null);
    }
  }, [receipt]);

  if (!receipt) return null;

  const buildPayload = (): ReceiptImagePayload => ({
    storeName: receipt.store_name,
    branchName: receipt.branch_name || '',
    slogan: receipt.slogan || undefined,
    storeAddress: receipt.store_address || receipt.branch_address || undefined,
    storePhone: receipt.store_phone || receipt.branch_phone || undefined,
    receiptFooter: receipt.footer_note,
    invoice_number: receipt.invoice_number,
    sale_date: receipt.sale_date,
    cashier_name: receipt.cashier_name,
    customer_name: receipt.customer_name,
    recipient_name: receipt.recipient_name || undefined,
    recipient_phone: receipt.recipient_phone || undefined,
    recipient_notes: receipt.recipient_notes || undefined,
    order_note: receipt.order_note || undefined,
    order_type: receipt.order_type || undefined,
    table_number: receipt.table_number || undefined,
    payment_method: receipt.payment_method,
    items: (receipt.items || []).map((it) => ({
      product_name: it.product_name,
      quantity: Number(it.quantity),
      unit_name: it.unit_symbol,
      unit_price: Number(it.unit_price),
      subtotal: Number(it.total),
      note: it.notes || undefined,
    })),
    subtotal: Number(receipt.subtotal),
    discount: Number(receipt.discount_amount),
    tax: 0,
    tax_enabled: false,
    rounding: 0,
    grand_total: Number(receipt.grand_total),
    paid_amount: Number(receipt.tender_amount),
    change_amount: Number(receipt.change_amount),
    split_details: (receipt.split_details || []).map((sp) => ({
      method: sp.method_name,
      amount: Number(sp.amount),
    })),
  });

  const handleDownloadPng = async () => {
    try {
      setWaBusy(true);
      const blob = await generateReceiptImageBlob(buildPayload());
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `struk-${receipt.invoice_number}.png`;
      a.click();
      URL.revokeObjectURL(url);
      setFeedback('Gambar struk (.PNG) berhasil diunduh.');
    } catch (err: any) {
      setFeedback(err?.message || 'Gagal membuat gambar struk.');
    } finally {
      setWaBusy(false);
    }
  };

  const handleSendWhatsApp = async () => {
    const cleanPhone = normalizeWaPhone(waPhone);
    if (cleanPhone.length < 9) {
      setFeedback('Masukkan nomor WhatsApp tujuan yang valid.');
      return;
    }

    try {
      setWaBusy(true);
      const payload = buildPayload();
      if (waMode === 'image') {
        const blob = await generateReceiptImageBlob(payload);
        const file = new File([blob], `struk-${receipt.invoice_number}.png`, { type: 'image/png' });
        if (navigator.share && navigator.canShare?.({ files: [file] })) {
          await navigator.share({
            files: [file],
            title: `Struk ${receipt.invoice_number}`,
            text: `Struk transaksi ${receipt.invoice_number} dari ${receipt.store_name}`,
          });
          setFeedback('Struk gambar dibagikan.');
          return;
        }
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `struk-${receipt.invoice_number}.png`;
        a.click();
        URL.revokeObjectURL(url);
      }

      const msg = formatWhatsAppReceiptText(payload);
      window.open(`https://wa.me/${cleanPhone}?text=${encodeURIComponent(msg)}`, '_blank', 'noopener,noreferrer');
      setFeedback('Membuka WhatsApp untuk mengirim detail struk (tekan Kirim di WhatsApp).');
    } catch (err: any) {
      setFeedback(err?.message || 'Gagal mengirim struk ke WhatsApp.');
    } finally {
      setWaBusy(false);
    }
  };

  const handlePrintA4 = () => {
    openDownloadableInvoiceA4({
      storeName: receipt.store_name,
      branchName: receipt.branch_name || '',
      storeAddress: receipt.store_address || receipt.branch_address || undefined,
      storePhone: receipt.store_phone || receipt.branch_phone || undefined,
      invoice_number: receipt.invoice_number,
      sale_date: receipt.sale_date,
      cashier_name: receipt.cashier_name,
      customer_name: receipt.customer_name,
      recipient_name: receipt.recipient_name || undefined,
      recipient_phone: receipt.recipient_phone || undefined,
      recipient_notes: receipt.recipient_notes || undefined,
      order_note: [receipt.table_number ? `Meja ${receipt.table_number}` : '', receipt.order_note || ''].filter(Boolean).join(' • ') || undefined,
      payment_method: receipt.payment_method,
      items: (receipt.items || []).map((it) => ({
        product_name: it.product_name,
        quantity: Number(it.quantity),
        unit_name: it.unit_symbol,
        unit_price: Number(it.unit_price),
        subtotal: Number(it.total),
        note: it.notes || undefined,
      })),
      subtotal: Number(receipt.subtotal),
      discount: Number(receipt.discount_amount),
      tax: 0,
      grand_total: Number(receipt.grand_total),
      paid_amount: Number(receipt.tender_amount),
      change_amount: Number(receipt.change_amount),
    });
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
      <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl overflow-hidden max-h-[92vh] flex flex-col shadow-2xl">
        <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
          <div className="flex items-center gap-2 text-emerald-700 font-bold text-[16px]">
            <CheckCircle2 className="w-5 h-5" />
            <span>Transaksi Berhasil</span>
          </div>
          <div className="flex items-center gap-2">
            <span className="text-[11px] font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-600">
              Kertas {paperWidth}
            </span>
            <button
              type="button"
              onClick={onClose}
              className="h-8 w-8 inline-flex items-center justify-center text-slate-500 hover:text-slate-800"
            >
              <X className="w-5 h-5" />
            </button>
          </div>
        </div>

        <div className="p-4 overflow-y-auto flex justify-center bg-slate-100">
          <div
            className={`bg-white p-4 shadow-xs font-mono text-[12px] text-slate-900 ${
              paperWidth === '58mm' ? 'w-[240px]' : 'w-[310px]'
            }`}
          >
            <div className="text-center border-b border-dashed border-slate-400 pb-2 mb-2">
              <div className="font-bold text-[14px]">{receipt.store_name}</div>
              {receipt.slogan && <div className="text-[10px] text-slate-600">{receipt.slogan}</div>}
              {receipt.branch_name && <div>{receipt.branch_name}</div>}
              {(receipt.store_address || receipt.branch_address) && (
                <div className="text-[11px]">{receipt.store_address || receipt.branch_address}</div>
              )}
              {(receipt.store_phone || receipt.branch_phone) && (
                <div className="text-[11px]">Telp: {receipt.store_phone || receipt.branch_phone}</div>
              )}
            </div>

            <div className="text-[11px] space-y-0.5 border-b border-dashed border-slate-400 pb-2 mb-2">
              <div>No: {receipt.invoice_number}</div>
              <div>Kasir: {receipt.cashier_name}</div>
              <div>Pelanggan: {receipt.customer_name}</div>
              {receipt.recipient_name && (
                <div>
                  Penerima: {receipt.recipient_name}
                  {receipt.recipient_phone ? ` (${receipt.recipient_phone})` : ''}
                </div>
              )}
              {receipt.table_number && (
                <div>
                  Layanan: Dine-In (Meja {receipt.table_number})
                </div>
              )}
              <div>Tgl: {new Date(receipt.sale_date).toLocaleString('id-ID')}</div>
            </div>

            <div className="space-y-1.5 border-b border-dashed border-slate-400 pb-2 mb-2">
              {receipt.items.map((it, idx) => (
                <div key={idx}>
                  <div className="font-semibold">{it.product_name}</div>
                  <div className="flex justify-between tabular-nums">
                    <span>
                      {Number(it.quantity)} {it.unit_symbol} x {fmtIdr(it.unit_price)}
                    </span>
                    <span>{fmtIdr(it.total)}</span>
                  </div>
                  {it.notes && <div className="text-[10px] italic text-slate-600">Catatan: {it.notes}</div>}
                </div>
              ))}
            </div>

            <div className="space-y-0.5 tabular-nums">
              <div className="flex justify-between">
                <span>Subtotal</span>
                <span>{fmtIdr(receipt.subtotal)}</span>
              </div>
              {Number(receipt.discount_amount) > 0 && (
                <div className="flex justify-between">
                  <span>Diskon</span>
                  <span>-{fmtIdr(receipt.discount_amount)}</span>
                </div>
              )}
              <div className="flex justify-between font-bold text-[13px] pt-1 border-t border-dashed border-slate-400">
                <span>TOTAL</span>
                <span>Rp {fmtIdr(receipt.grand_total)}</span>
              </div>
              {receipt.split_details && receipt.split_details.length > 1 ? (
                receipt.split_details.map((sp, idx) => (
                  <div key={idx} className="flex justify-between text-[11px]">
                    <span>{sp.method_name}</span>
                    <span>{fmtIdr(sp.tender_amount)}</span>
                  </div>
                ))
              ) : (
                <div className="flex justify-between">
                  <span>{receipt.payment_method}</span>
                  <span>{fmtIdr(receipt.tender_amount)}</span>
                </div>
              )}
              <div className="flex justify-between">
                <span>Kembali</span>
                <span>{fmtIdr(receipt.change_amount)}</span>
              </div>
            </div>

            {receipt.order_note && (
              <div className="mt-2 pt-1.5 border-t border-dashed border-slate-300 text-[10px]">
                Catatan: {receipt.order_note}
              </div>
            )}

            <div className="text-center text-[11px] mt-3 pt-2 border-t border-dashed border-slate-400">
              {receipt.footer_note}
            </div>
          </div>
        </div>

        {feedback && (
          <div className="px-4 py-2 bg-teal-50 border-t border-teal-100 text-[12px] text-teal-800 font-medium">
            {feedback}
          </div>
        )}

        {isWaOpen && (
          <div className="px-4 py-3 bg-slate-50 border-t border-slate-200 space-y-2">
            <div className="flex items-center justify-between">
              <span className="text-[12px] font-bold text-slate-700">Kirim Struk ke WhatsApp</span>
              <div className="flex gap-1 text-[11px]">
                <button
                  type="button"
                  onClick={() => setWaMode('image')}
                  className={`px-2 py-1 rounded font-semibold ${
                    waMode === 'image' ? 'bg-teal-600 text-white' : 'bg-white border border-slate-300 text-slate-600'
                  }`}
                >
                  Gambar PNG
                </button>
                <button
                  type="button"
                  onClick={() => setWaMode('text')}
                  className={`px-2 py-1 rounded font-semibold ${
                    waMode === 'text' ? 'bg-teal-600 text-white' : 'bg-white border border-slate-300 text-slate-600'
                  }`}
                >
                  Teks
                </button>
              </div>
            </div>
            <div className="flex gap-2">
              <input
                type="text"
                value={waPhone}
                onChange={(e) => setWaPhone(e.target.value)}
                placeholder="08xxxxxxxxxx"
                className="flex-1 h-9 px-3 rounded-lg border border-slate-300 bg-white text-[13px]"
              />
              <button
                type="button"
                disabled={waBusy}
                onClick={handleSendWhatsApp}
                className="h-9 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[12px] font-bold inline-flex items-center gap-1"
              >
                <Share2 className="w-3.5 h-3.5" />
                <span>Kirim</span>
              </button>
            </div>
          </div>
        )}

        <div className="p-3 border-t border-slate-200 space-y-2">
          <div className="grid grid-cols-3 gap-2">
            <button
              type="button"
              onClick={() => window.print()}
              className="h-10 rounded-xl border border-slate-300 hover:bg-slate-50 text-[12px] font-semibold inline-flex items-center justify-center gap-1"
            >
              <Printer className="w-4 h-4" /> Thermal
            </button>
            <button
              type="button"
              disabled={waBusy}
              onClick={handleDownloadPng}
              className="h-10 rounded-xl border border-slate-300 hover:bg-slate-50 text-[12px] font-semibold inline-flex items-center justify-center gap-1"
            >
              <Download className="w-4 h-4" /> PNG
            </button>
            <button
              type="button"
              onClick={handlePrintA4}
              className="h-10 rounded-xl border border-slate-300 hover:bg-slate-50 text-[12px] font-semibold inline-flex items-center justify-center gap-1"
            >
              <FileText className="w-4 h-4" /> Invoice A4
            </button>
          </div>
          <div className="flex gap-2">
            <button
              type="button"
              onClick={() => setIsWaOpen((v) => !v)}
              className="flex-1 h-11 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[13px] font-bold inline-flex items-center justify-center gap-1.5"
            >
              <MessageCircle className="w-4 h-4" /> WhatsApp
            </button>
            <button
              type="button"
              onClick={onClose}
              className="flex-1 h-11 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-bold"
            >
              Transaksi Baru
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};
