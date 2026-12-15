import React, { useState, useEffect } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { useDeviceMode } from '../../hooks/useDeviceMode';
import { useExperience } from '../../hooks/useExperience';
import { getEffectiveStoreInfo, getEffectiveTaxConfig } from '../../services/api/storeSettingsService';
import {
  generateReceiptImageBlob,
  formatWhatsAppReceiptText,
  normalizeWaPhone,
  type ReceiptImagePayload,
} from '../../utils/receiptImageGenerator';
import { openDownloadableInvoiceA4 } from '../../utils/invoiceGenerator';
import { Printer, Check, X, MessageCircle, Image as ImageIcon, FileText, Download, CheckCircle2, Share2 } from 'lucide-react';

export const ReceiptModal: React.FC = () => {
  const { lastSale, isReceiptModalOpen, setIsReceiptModalOpen, recipientMode, enableRecipients } =
    usePosStore();
  const { isMobile } = useDeviceMode();
  const { mode: experienceMode, hasFeature } = useExperience();
  const isSimpleMode = experienceMode === 'simple';
  const canWhatsappReceipt = hasFeature('pos.whatsapp_receipt');
  const [phoneNumber, setPhoneNumber] = useState('08');
  const [waMode, setWaMode] = useState<'image' | 'text'>('image');
  const [isWaPromptOpen, setIsWaPromptOpen] = useState(false);
  const [isSendingWa, setIsSendingWa] = useState(false);
  const [waFeedback, setWaFeedback] = useState<string | null>(null);

  useEffect(() => {
    if (isReceiptModalOpen && lastSale) {
      const custPhone = typeof lastSale.customer_phone === 'string' ? lastSale.customer_phone.trim() : '';
      if (custPhone && custPhone !== '-') {
        setPhoneNumber(custPhone);
      } else {
        setPhoneNumber('08');
      }
      setIsWaPromptOpen(false);
      setWaFeedback(null);
    }
  }, [isReceiptModalOpen, lastSale]);

  if (!isReceiptModalOpen || !lastSale) return null;

  const getStoreInfo = () => {
    const base = getEffectiveStoreInfo();
    const snap = (lastSale as any)?.receipt_snapshot;
    if (!snap) return base;
    return {
      ...base,
      storeName: snap.store_name || base.storeName,
      branchName: snap.branch_name || base.branchName,
      slogan: snap.slogan ?? base.slogan,
      storeAddress: snap.store_address ?? base.storeAddress,
      storePhone: snap.store_phone ?? base.storePhone,
      receiptFooter: snap.receipt_footer || base.receiptFooter,
    };
  };

  const storeInfo = getStoreInfo();
  const effectiveTaxCfg = getEffectiveTaxConfig();
  const shouldShowRecipient = recipientMode !== 'off' && enableRecipients;
  const shouldShowTax =
    (lastSale.tax_enabled ?? effectiveTaxCfg.taxEnabled) || Number(lastSale.tax || 0) > 0;

  const buildReceiptPayload = (): ReceiptImagePayload => {
    const info = getStoreInfo();
    const taxCfg = getEffectiveTaxConfig();
    return {
      storeName: info.storeName,
      branchName: info.branchName,
      slogan: info.slogan,
      storeAddress: info.storeAddress,
      storePhone: info.storePhone,
      receiptFooter: info.receiptFooter,
      invoice_number: lastSale.invoice_number,
      sale_date: lastSale.sale_date,
      cashier_name: lastSale.cashier_name,
      customer_name: lastSale.customer_name,
      recipient_name: shouldShowRecipient ? lastSale.recipient_name : undefined,
      recipient_phone: shouldShowRecipient ? lastSale.recipient_phone : undefined,
      recipient_notes: shouldShowRecipient ? lastSale.recipient_notes : undefined,
      order_note: lastSale.order_note,
      order_type: lastSale.order_type,
      table_number: lastSale.table_number,
      payment_method: lastSale.payment_method,
      items: lastSale.items || [],
      subtotal: lastSale.subtotal,
      discount: lastSale.discount,
      points_discount: lastSale.points_discount,
      points_redeemed: lastSale.points_redeemed,
      tax: lastSale.tax,
      tax_enabled: shouldShowTax,
      tax_label: lastSale.tax_label || taxCfg.taxLabel,
      rounding: lastSale.rounding || 0,
      rounding_label: lastSale.rounding_label || taxCfg.roundingLabel,
      grand_total: lastSale.grand_total,
      paid_amount: lastSale.paid_amount,
      change_amount: lastSale.change_amount,
      split_details: lastSale.split_details,
      is_tempo: lastSale.is_tempo,
      tempo_debt_amount: lastSale.tempo_debt_amount,
      receivable: lastSale.receivable,
    };
  };

  const buildImageBlob = async () => {
    return generateReceiptImageBlob(buildReceiptPayload());
  };

  const handleDownloadImage = async () => {
    try {
      setIsSendingWa(true);
      const blob = await buildImageBlob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `struk-${lastSale.invoice_number}.png`;
      a.click();
      URL.revokeObjectURL(url);
      setWaFeedback('Gambar struk (.PNG) berhasil diunduh.');
    } catch (err: any) {
      alert(err.message || 'Gagal mengunduh gambar struk.');
    } finally {
      setIsSendingWa(false);
    }
  };

  const handlePrint = () => {
    window.print();
  };

  const handleGenericShare = async () => {
    setIsSendingWa(true);
    setWaFeedback(null);
    try {
      // Web Desktop: bagikan berupa teks yang sama persis dengan isi struk ke WhatsApp
      if (!isMobile) {
        const receiptText = formatWhatsAppReceiptText(buildReceiptPayload());
        if (navigator.clipboard?.writeText) {
          navigator.clipboard.writeText(receiptText).catch(() => {});
        }
        window.open(
          `https://wa.me/?text=${encodeURIComponent(receiptText)}`,
          '_blank',
          'noopener,noreferrer'
        );
        setWaFeedback('Teks struk dibuka di WhatsApp dan disalin ke clipboard.');
        return;
      }

      // Mobile / PWA: bagikan screen capture gambar struk (.PNG) melalui Share Sheet perangkat
      const blob = await buildImageBlob();
      const file = new File([blob], `struk-${lastSale.invoice_number}.png`, { type: 'image/png' });

      if (
        typeof navigator !== 'undefined' &&
        typeof navigator.share === 'function' &&
        typeof navigator.canShare === 'function' &&
        navigator.canShare({ files: [file] })
      ) {
        await navigator.share({
          files: [file],
          title: `Struk ${lastSale.invoice_number}`,
        });
        return;
      }

      if (typeof ClipboardItem !== 'undefined' && navigator.clipboard?.write) {
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
        setWaFeedback('Gambar struk (.PNG) disalin ke clipboard dan siap dibagikan.');
        return;
      }

      await handleDownloadImage();
    } catch (err: any) {
      if (err?.name !== 'AbortError') {
        if (!isMobile) {
          alert(err?.message || 'Gagal membagikan teks struk.');
        } else {
          await handleDownloadImage();
        }
      }
    } finally {
      setIsSendingWa(false);
    }
  };

  const handleSendWhatsApp = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!phoneNumber || phoneNumber.replace(/\D/g, '').length < 9) {
      alert('Masukkan nomor WhatsApp yang valid (contoh: 081234567890)');
      return;
    }

    setIsSendingWa(true);
    setWaFeedback(null);
    try {
      if (waMode === 'image') {
        const blob = await buildImageBlob();
        const file = new File([blob], `struk-${lastSale.invoice_number}.png`, { type: 'image/png' });

        // 1. Mobile/Tablet: Web Share API (lampirkan gambar langsung ke WhatsApp)
        if (
          typeof navigator !== 'undefined' &&
          typeof navigator.share === 'function' &&
          typeof navigator.canShare === 'function' &&
          navigator.canShare({ files: [file] })
        ) {
          await navigator.share({
            files: [file],
            title: `Struk ${lastSale.invoice_number}`,
          });
          setIsWaPromptOpen(false);
          return;
        }

        // 2. Desktop/PC: Salin gambar ke Clipboard + buka chat WhatsApp pelanggan
        if (typeof ClipboardItem !== 'undefined' && navigator.clipboard?.write) {
          await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
          const waPhone = normalizeWaPhone(phoneNumber);
          window.open(`https://wa.me/${waPhone}`, '_blank');
          setWaFeedback('Gambar struk disalin! Tekan Ctrl + V lalu Enter di chat WhatsApp.');
          return;
        }

        // 3. Fallback: Unduh PNG jika browser memblokir clipboard
        await handleDownloadImage();
      } else {
        const messageText = formatWhatsAppReceiptText(buildReceiptPayload());
        const waPhone = normalizeWaPhone(phoneNumber);
        window.open(`https://api.whatsapp.com/send?phone=${waPhone}&text=${encodeURIComponent(messageText)}`, '_blank');
        setIsWaPromptOpen(false);
      }
    } catch (err: any) {
      if (err?.name !== 'AbortError') {
        alert(err.message || 'Gagal memproses pengiriman struk WhatsApp');
      }
    } finally {
      setIsSendingWa(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 animate-fade-in">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-sm max-h-[92vh] overflow-hidden flex flex-col">
        {/* Header */}
        <div className="shrink-0 px-5 py-3.5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
          <div className="flex items-center space-x-1.5 text-teal-700">
            <Check className="w-4 h-4 text-teal-600 font-bold" />
            <h4 className="text-xs font-bold uppercase tracking-wider">Transaksi Berhasil</h4>
          </div>
          <button
            onClick={() => setIsReceiptModalOpen(false)}
            className="text-slate-400 hover:text-slate-600 cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Thermal Receipt Preview Area */}
        <div className="flex-1 min-h-0 p-5 sm:p-6 overflow-y-auto bg-slate-100 flex justify-center items-start">
          <div
            id="printable-receipt"
            className="w-full bg-white p-5 shadow-xs border border-slate-200 text-slate-800 font-mono text-[11px] leading-relaxed"
          >
            {/* Store Header */}
            <div className="text-center pb-3 border-b border-dashed border-slate-300">
              <h2 className="text-sm font-bold uppercase tracking-wide">
                {storeInfo.storeName}
              </h2>
              <p className="text-[10px] text-slate-500">
                {storeInfo.branchName}
              </p>
              {storeInfo.slogan && (
                <p className="text-[10px] text-slate-500 italic">{storeInfo.slogan}</p>
              )}
              {storeInfo.storeAddress && (
                <p className="text-[9px] text-slate-500">{storeInfo.storeAddress}</p>
              )}
              {storeInfo.storePhone && (
                <p className="text-[9px] text-slate-500">Telp/WA: {storeInfo.storePhone}</p>
              )}
            </div>

            {/* Receipt Meta */}
            <div className="py-2.5 border-b border-dashed border-slate-300 space-y-0.5 text-[10px]">
              <div className="flex justify-between">
                <span>No. Faktur:</span>
                <span className="font-bold">{lastSale.invoice_number}</span>
              </div>
              <div className="flex justify-between">
                <span>Waktu:</span>
                <span>{new Date(lastSale.sale_date).toLocaleString('id-ID')}</span>
              </div>
              <div className="flex justify-between">
                <span>Kasir:</span>
                <span>{lastSale.cashier_name}</span>
              </div>
              <div className="flex justify-between">
                <span>Metode:</span>
                <span className="font-bold">{lastSale.payment_method}</span>
              </div>
              {lastSale.customer_name && lastSale.customer_name !== 'Pelanggan Umum' && (
                <div className="flex justify-between">
                  <span>Pelanggan:</span>
                  <span className="font-bold">{lastSale.customer_name}</span>
                </div>
              )}
              {shouldShowRecipient && lastSale.recipient_name && (
                <div className="flex justify-between text-teal-800 gap-2">
                  <span>Penerima:</span>
                  <span className="font-bold text-right">
                    {lastSale.recipient_name}
                    {lastSale.recipient_phone ? ` (${lastSale.recipient_phone})` : ''}
                    {lastSale.recipient_notes ? ` - ${lastSale.recipient_notes}` : ''}
                  </span>
                </div>
              )}
              {lastSale.order_note && (
                <div className="flex justify-between text-slate-600">
                  <span>Catatan:</span>
                  <span className="font-medium text-right max-w-[180px]">{lastSale.order_note}</span>
                </div>
              )}
              {lastSale.table_number ? (
                <div className="flex justify-between text-teal-800 font-bold">
                  <span>Tipe / Meja:</span>
                  <span>Dine-In ({lastSale.table_number})</span>
                </div>
              ) : lastSale.order_type === 'takeaway' ? (
                <div className="flex justify-between text-amber-800 font-bold">
                  <span>Tipe:</span>
                  <span>Takeaway (Bawa Pulang)</span>
                </div>
              ) : null}
            </div>

            {/* Items */}
            <div className="py-2.5 border-b border-dashed border-slate-300 space-y-1.5">
              {lastSale.items.map((item: any, idx: number) => {
                const itemNote = item.note || item.notes;
                return (
                  <div key={idx}>
                    <div className="font-bold truncate">{item.product_name}</div>
                    {itemNote && (
                      <div className="text-[9px] italic text-slate-500 leading-tight">
                        Catatan: {itemNote}
                      </div>
                    )}
                    <div className="flex justify-between text-slate-600 text-[10px]">
                      <span>
                        {item.quantity} {item.unit_name || 'Pcs'} x Rp {item.unit_price.toLocaleString('id-ID')}
                      </span>
                      <span>Rp {item.subtotal.toLocaleString('id-ID')}</span>
                    </div>
                  </div>
                );
              })}
            </div>

            {/* Financial Summary */}
            <div className="py-2.5 border-b border-dashed border-slate-300 space-y-1">
              <div className="flex justify-between">
                <span>Subtotal:</span>
                <span>Rp {lastSale.subtotal.toLocaleString('id-ID')}</span>
              </div>
              {lastSale.points_discount > 0 && (
                <div className="flex justify-between text-amber-700 font-medium">
                  <span>Poin ({lastSale.points_redeemed} pt):</span>
                  <span>-Rp {lastSale.points_discount.toLocaleString('id-ID')}</span>
                </div>
              )}
              {lastSale.discount > (lastSale.points_discount || 0) && (
                <div className="flex justify-between text-red-600">
                  <span>Diskon Tambahan:</span>
                  <span>-Rp {(lastSale.discount - (lastSale.points_discount || 0)).toLocaleString('id-ID')}</span>
                </div>
              )}
              {shouldShowTax && (
                <div className="flex justify-between">
                  <span>{lastSale.tax_label || effectiveTaxCfg.taxLabel}:</span>
                  <span>Rp {lastSale.tax.toLocaleString('id-ID')}</span>
                </div>
              )}
              {Number(lastSale.rounding || 0) !== 0 && (
                <div className="flex justify-between">
                  <span>{lastSale.rounding_label || getEffectiveTaxConfig().roundingLabel}:</span>
                  <span>
                    {Number(lastSale.rounding) < 0 ? '-' : ''}Rp{' '}
                    {Math.abs(Number(lastSale.rounding)).toLocaleString('id-ID')}
                  </span>
                </div>
              )}
              <div className="flex justify-between font-bold text-xs pt-1 border-t border-slate-200">
                <span>GRAND TOTAL:</span>
                <span>Rp {lastSale.grand_total.toLocaleString('id-ID')}</span>
              </div>

              {/* Payment Details (Single vs Split) */}
              {lastSale.split_details && lastSale.split_details.length > 0 ? (
                <div className="pt-1 border-t border-dashed border-slate-200 space-y-0.5">
                  <div className="text-[10px] font-bold text-teal-800">Pembayaran (Split):</div>
                  {lastSale.split_details.map((sp: any, sIdx: number) => (
                    <div key={sIdx} className="flex justify-between text-[10px] text-slate-600 pl-1">
                      <span>{sp.method}:</span>
                      <span>Rp {Number(sp.amount).toLocaleString('id-ID')}</span>
                    </div>
                  ))}
                </div>
              ) : (
                <>
                  <div className="flex justify-between">
                    <span>Bayar:</span>
                    <span>Rp {lastSale.paid_amount.toLocaleString('id-ID')}</span>
                  </div>
                  <div className="flex justify-between">
                    <span>Kembali:</span>
                    <span>Rp {lastSale.change_amount.toLocaleString('id-ID')}</span>
                  </div>
                </>
              )}
            </div>

            {/* Blok Surat Pengakuan Hutang & Jatuh Tempo (untuk Pembayaran Tempo) */}
            {(lastSale.is_tempo || lastSale.receivable) && (() => {
              const ar = lastSale.receivable;
              const remainingDebt = Number(
                ar?.remaining_amount ?? lastSale.tempo_debt_amount ?? Math.max(0, lastSale.grand_total - (lastSale.paid_amount || 0))
              );
              const paidDp = Number(lastSale.paid_amount || 0);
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
                : new Date(lastSale.sale_date).toLocaleDateString('id-ID', {
                    day: '2-digit',
                    month: 'short',
                    year: 'numeric',
                  });

              return (
                <div className="py-3 border-b border-dashed border-slate-300 space-y-2 text-[10px] text-slate-800">
                  <div className="text-center border border-slate-400 rounded-md py-1 px-2 bg-amber-50/70">
                    <p className="font-black uppercase tracking-wider text-slate-900">
                      SURAT PENGAKUAN HUTANG (TEMPO)
                    </p>
                    <p className="font-bold text-amber-800">
                      STATUS: {paidDp > 0 ? 'BAYAR SEBAGIAN (DP)' : 'BELUM LUNAS'}
                    </p>
                  </div>

                  <div className="space-y-1">
                    <div className="flex justify-between">
                      <span>No. Surat Hutang:</span>
                      <span className="font-bold tabular-nums">
                        {ar?.receivable_number || 'Menunggu Sinkronisasi'}
                      </span>
                    </div>
                    <div className="flex justify-between">
                      <span>Reseller / Debitur:</span>
                      <span className="font-bold">{lastSale.customer_name || '-'}</span>
                    </div>
                    <div className="flex justify-between">
                      <span>Tgl Terbit:</span>
                      <span className="tabular-nums">{issueDateFormatted}</span>
                    </div>
                    <div className="flex justify-between font-bold text-rose-700">
                      <span>Jatuh Tempo:</span>
                      <span className="tabular-nums">{dueDateFormatted}</span>
                    </div>
                    {paidDp > 0 && (
                      <div className="flex justify-between">
                        <span>Uang Muka (DP):</span>
                        <span className="tabular-nums">Rp {paidDp.toLocaleString('id-ID')}</span>
                      </div>
                    )}
                    <div className="flex justify-between font-black text-[11px] pt-1 border-t border-dashed border-slate-300 text-slate-900">
                      <span>SISA HUTANG:</span>
                      <span className="tabular-nums">Rp {remainingDebt.toLocaleString('id-ID')}</span>
                    </div>
                  </div>

                  <p className="text-[9px] text-slate-600 leading-snug italic">
                    Barang diterima dalam kondisi baik. Penerima mengakui hutang dagang sebesar sisa tagihan di atas dan wajib melunasi paling lambat pada tanggal jatuh tempo.
                  </p>

                  <div className="grid grid-cols-2 gap-4 pt-4 text-center text-[9px] text-slate-600">
                    <div>
                      <div className="border-b border-slate-400 h-7 mb-1" />
                      <span>Penerima / Reseller</span>
                    </div>
                    <div>
                      <div className="border-b border-slate-400 h-7 mb-1" />
                      <span>Kasir / Penjual</span>
                    </div>
                  </div>
                </div>
              );
            })()}

            {/* Footer */}
            <div className="text-center pt-3 text-[10px] text-slate-500 space-y-0.5">
              <p>{storeInfo.receiptFooter}</p>
              <p className="pt-1 text-[9px] text-slate-400">Powered by KTipen</p>
            </div>
          </div>
        </div>

        {/* WhatsApp Digital Receipt Popover / Form (memerlukan entitlement pos.whatsapp_receipt) */}
        {!isSimpleMode && canWhatsappReceipt && isWaPromptOpen ? (
          <form onSubmit={handleSendWhatsApp} className="p-3 bg-emerald-50 border-t border-emerald-100 space-y-2">
            {/* Mode Switcher: Gambar (PNG) vs Teks */}
            <div className="flex items-center justify-between gap-2">
              <div className="inline-flex bg-white p-0.5 rounded-lg border border-emerald-200">
                <button
                  type="button"
                  onClick={() => {
                    setWaMode('image');
                    setWaFeedback(null);
                  }}
                  className={`px-2.5 py-1 rounded-md text-[11px] font-bold flex items-center space-x-1 transition-all cursor-pointer ${
                    waMode === 'image'
                      ? 'bg-emerald-600 text-white shadow-2xs'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  <ImageIcon className="w-3 h-3" />
                  <span>Gambar (PNG)</span>
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setWaMode('text');
                    setWaFeedback(null);
                  }}
                  className={`px-2.5 py-1 rounded-md text-[11px] font-bold flex items-center space-x-1 transition-all cursor-pointer ${
                    waMode === 'text'
                      ? 'bg-emerald-600 text-white shadow-2xs'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  <FileText className="w-3 h-3" />
                  <span>Teks</span>
                </button>
              </div>

              <button
                type="button"
                onClick={handleDownloadImage}
                disabled={isSendingWa}
                title="Unduh Gambar Struk (.PNG)"
                className="px-2 py-1 bg-white hover:bg-emerald-100 border border-emerald-200 rounded-lg text-[11px] font-bold text-emerald-800 flex items-center space-x-1 cursor-pointer transition-colors"
              >
                <Download className="w-3 h-3" />
                <span>Unduh PNG</span>
              </button>
            </div>

            <div className="flex items-center space-x-2">
              <input
                type="tel"
                value={phoneNumber}
                onChange={(e) => setPhoneNumber(e.target.value)}
                placeholder="Contoh: 081234567890"
                className="flex-1 px-3 py-2 bg-white border border-emerald-300 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-emerald-500 tabular-nums"
                autoFocus
              />
              <button
                type="submit"
                disabled={isSendingWa}
                className="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition-all cursor-pointer shadow-xs flex items-center space-x-1"
              >
                <span>{isSendingWa ? '...' : 'Kirim'}</span>
              </button>
              <button
                type="button"
                onClick={() => setIsWaPromptOpen(false)}
                className="p-2 text-slate-400 hover:text-slate-600 rounded-lg cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            {waFeedback && (
              <div className="flex items-center space-x-1.5 text-[11px] font-semibold text-emerald-800 bg-white/80 border border-emerald-200 rounded-lg px-2.5 py-1.5">
                <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                <span>{waFeedback}</span>
              </div>
            )}
          </form>
        ) : null}

        {!isWaPromptOpen && waFeedback && (
          <div className="px-4 py-2 bg-emerald-50 border-t border-emerald-100 flex items-center space-x-1.5 text-[11px] font-semibold text-emerald-800">
            <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
            <span>{waFeedback}</span>
          </div>
        )}

        {/* Action Buttons — Seragam untuk semua model tampilan & semua perangkat */}
        {isMobile ? (
          <div className="shrink-0 p-3 bg-white border-t border-slate-100 grid grid-cols-3 gap-1.5">
            <button
              type="button"
              onClick={handlePrint}
              className="min-h-[44px] py-2 px-1.5 bg-teal-600 hover:bg-teal-700 text-white rounded-xl text-[11px] font-bold shadow-md shadow-teal-600/20 flex items-center justify-center gap-1 transition-all cursor-pointer"
            >
              <Printer className="w-3.5 h-3.5 shrink-0" />
              <span>Cetak</span>
            </button>

            <button
              type="button"
              onClick={handleDownloadImage}
              disabled={isSendingWa}
              title="Unduh Gambar Struk (.PNG)"
              aria-label="Unduh Gambar Struk (.PNG)"
              className="min-h-[44px] py-2 px-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 transition-all cursor-pointer"
            >
              <Download className="w-3.5 h-3.5 text-sky-700 shrink-0" />
              <span>Unduh</span>
            </button>

            <button
              type="button"
              onClick={handleGenericShare}
              disabled={isSendingWa}
              title="Bagikan Gambar Struk (.PNG)"
              aria-label="Bagikan Gambar Struk (.PNG)"
              className="min-h-[44px] py-2 px-1.5 bg-teal-50 hover:bg-teal-100 text-[#0F766E] border border-teal-200 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 transition-all cursor-pointer"
            >
              <Share2 className="w-3.5 h-3.5 text-[#0D9488] shrink-0" />
              <span>Bagikan</span>
            </button>

            <button
              type="button"
              onClick={() => {
                const { storeName, branchName, storeAddress, storePhone } = getStoreInfo();
                openDownloadableInvoiceA4({
                  storeName,
                  branchName,
                  storeAddress,
                  storePhone,
                  invoice_number: lastSale.invoice_number,
                  sale_date: lastSale.sale_date,
                  cashier_name: lastSale.cashier_name,
                  customer_name: lastSale.customer_name,
                  recipient_name: shouldShowRecipient ? lastSale.recipient_name : undefined,
                  recipient_phone: shouldShowRecipient ? lastSale.recipient_phone : undefined,
                  recipient_notes: shouldShowRecipient ? lastSale.recipient_notes : undefined,
                  order_note: lastSale.order_note,
                  payment_method: lastSale.payment_method,
                  items: lastSale.items || [],
                  subtotal: lastSale.subtotal,
                  discount: lastSale.discount,
                  tax: lastSale.tax,
                  tax_enabled: shouldShowTax,
                  tax_label: lastSale.tax_label || effectiveTaxCfg.taxLabel,
                  rounding: lastSale.rounding || 0,
                  rounding_label: lastSale.rounding_label || getEffectiveTaxConfig().roundingLabel,
                  grand_total: lastSale.grand_total,
                  paid_amount: lastSale.paid_amount,
                  change_amount: lastSale.change_amount,
                  is_tempo: lastSale.is_tempo,
                  receivable: lastSale.receivable,
                });
              }}
              className="min-h-[44px] py-2 px-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 transition-all cursor-pointer"
              title="Unduh / Cetak Faktur A4 (PDF)"
            >
              <FileText className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
              <span>Faktur</span>
            </button>

            <button
              type="button"
              onClick={() => setIsReceiptModalOpen(false)}
              className="col-span-2 min-h-[44px] py-2 px-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-[11px] font-bold flex items-center justify-center transition-colors cursor-pointer"
            >
              Baru
            </button>
          </div>
        ) : (
        <div className="shrink-0 p-3.5 bg-white border-t border-slate-100 grid grid-cols-5 gap-2">
          <button
            type="button"
            onClick={handlePrint}
            className="w-full min-h-[44px] py-2.5 px-1.5 bg-teal-600 hover:bg-teal-700 text-white rounded-xl text-xs font-bold shadow-md shadow-teal-600/20 flex items-center justify-center gap-1 transition-all cursor-pointer"
          >
            <Printer className="w-3.5 h-3.5 shrink-0" />
            <span>Cetak</span>
          </button>
          <button
            type="button"
            onClick={handleDownloadImage}
            disabled={isSendingWa}
            className="w-full min-h-[44px] py-2.5 px-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded-xl text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer"
            title="Unduh Gambar Struk (.PNG)"
            aria-label="Unduh Gambar Struk (.PNG)"
          >
            <Download className="w-3.5 h-3.5 text-sky-700 shrink-0" />
            <span>Unduh</span>
          </button>
          <button
            type="button"
            onClick={handleGenericShare}
            disabled={isSendingWa}
            className="w-full min-h-[44px] py-2.5 px-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded-xl text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer"
            title="Bagikan Teks Struk ke WhatsApp"
            aria-label="Bagikan Teks Struk ke WhatsApp"
          >
            <Share2 className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
            <span>Bagikan</span>
          </button>
          <button
            type="button"
            onClick={() => {
              const { storeName, branchName, storeAddress, storePhone } = getStoreInfo();
              openDownloadableInvoiceA4({
                storeName,
                branchName,
                storeAddress,
                storePhone,
                invoice_number: lastSale.invoice_number,
                sale_date: lastSale.sale_date,
                cashier_name: lastSale.cashier_name,
                customer_name: lastSale.customer_name,
                recipient_name: shouldShowRecipient ? lastSale.recipient_name : undefined,
                recipient_phone: shouldShowRecipient ? lastSale.recipient_phone : undefined,
                recipient_notes: shouldShowRecipient ? lastSale.recipient_notes : undefined,
                order_note: lastSale.order_note,
                payment_method: lastSale.payment_method,
                items: lastSale.items || [],
                subtotal: lastSale.subtotal,
                discount: lastSale.discount,
                tax: lastSale.tax,
                tax_enabled: shouldShowTax,
                tax_label: lastSale.tax_label || effectiveTaxCfg.taxLabel,
                rounding: lastSale.rounding || 0,
                rounding_label: lastSale.rounding_label || getEffectiveTaxConfig().roundingLabel,
                grand_total: lastSale.grand_total,
                paid_amount: lastSale.paid_amount,
                change_amount: lastSale.change_amount,
                is_tempo: lastSale.is_tempo,
                receivable: lastSale.receivable,
              });
            }}
            className="w-full min-h-[44px] py-2.5 px-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 rounded-xl text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer"
            title="Unduh / Cetak Faktur A4 (PDF)"
          >
            <FileText className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
            <span>Faktur</span>
          </button>
          <button
            type="button"
            onClick={() => setIsReceiptModalOpen(false)}
            className="w-full min-h-[44px] py-2.5 px-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold flex items-center justify-center transition-colors cursor-pointer"
          >
            Baru
          </button>
        </div>
        )}
      </div>
    </div>
  );
};
