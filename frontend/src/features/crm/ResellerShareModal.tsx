import React, { useEffect, useState } from 'react';
import QRCode from 'qrcode';
import { crmService } from '../../services/api/crmService';
import { getResellerRegisterUrl } from '../../utils/ecosystem';
import {
  Share2,
  X,
  Copy,
  Check,
  MessageCircle,
  Send,
  Download,
  ExternalLink,
  QrCode,
  ShieldCheck,
  Loader2,
  Sparkles,
} from 'lucide-react';

interface ResellerShareModalProps {
  isOpen: boolean;
  onClose: () => void;
  onNotify?: (msg: string) => void;
}

interface ResellerLinkMeta {
  tenant_id: number;
  store_name: string;
  slug: string;
  business_code: string;
  phone?: string | null;
  email?: string | null;
  address?: string | null;
  slogan?: string | null;
  logo_url?: string | null;
  default_credit_limit?: number;
  default_payment_terms?: number;
  path: string;
  url?: string;
}

function drawRoundRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  r: number
) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

function wrapCanvasText(
  ctx: CanvasRenderingContext2D,
  text: string,
  x: number,
  y: number,
  maxWidth: number,
  lineHeight: number,
  align: CanvasTextAlign = 'left'
): number {
  const words = text.split(/\s+/);
  let line = '';
  let currY = y;
  ctx.textAlign = align;

  for (let i = 0; i < words.length; i++) {
    const testLine = line ? `${line} ${words[i]}` : words[i];
    if (ctx.measureText(testLine).width > maxWidth && i > 0) {
      ctx.fillText(line, x, currY);
      line = words[i];
      currY += lineHeight;
    } else {
      line = testLine;
    }
  }
  if (line) {
    ctx.fillText(line, x, currY);
    currY += lineHeight;
  }
  return currY;
}

export const ResellerShareModal: React.FC<ResellerShareModalProps> = ({
  isOpen,
  onClose,
  onNotify,
}) => {
  const [loading, setLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [meta, setMeta] = useState<ResellerLinkMeta | null>(null);
  const [fullUrl, setFullUrl] = useState('');
  const [qrDataUrl, setQrDataUrl] = useState('');
  const [shareMessage, setShareMessage] = useState('');
  const [copiedUrl, setCopiedUrl] = useState(false);
  const [copiedMsg, setCopiedMsg] = useState(false);
  const [downloadingFlyer, setDownloadingFlyer] = useState(false);
  const [downloadingQrCard, setDownloadingQrCard] = useState(false);

  useEffect(() => {
    if (!isOpen) return;
    let active = true;

    const init = async () => {
      setLoading(true);
      setErrorMsg(null);
      try {
        const info = await crmService.getResellerRegistrationLink();
        if (!active) return;

        const url = info.url || getResellerRegisterUrl(info.slug);
        setMeta(info);
        setFullUrl(url);

        const qr = await QRCode.toDataURL(url, {
          width: 520,
          margin: 2,
          errorCorrectionLevel: 'H',
          color: { dark: '#0F172A', light: '#FFFFFF' },
        });
        if (!active) return;
        setQrDataUrl(qr);

        const creditVal = Number(info.default_credit_limit ?? 0);
        const termsVal = Number(info.default_payment_terms ?? 14);
        const creditLine =
          creditVal > 0
            ? `- Fasilitas Plafon Tempo s/d Rp ${Math.round(creditVal).toLocaleString('id-ID')} (tenor ${termsVal.toLocaleString('id-ID')} hari)\n`
            : '';

        setShareMessage(
          `Assalamualaikum / Halo! 🤝\n\n` +
            `Kami membuka kesempatan bergabung sebagai *Mitra Reseller Resmi ${info.store_name}*.\n\n` +
            `*Keuntungan Mitra:*\n` +
            `- Harga khusus grosir / reseller\n` +
            `- Prioritas ketersediaan stok & katalog produk\n` +
            creditLine +
            `\n*Syarat Pendaftaran Mudah:*\n` +
            `Siapkan foto KTP & foto selfie bersama KTP untuk verifikasi kemitraan.\n\n` +
            `Daftar langsung melalui tautan berikut:\n${url}`
        );
      } catch (err: any) {
        if (active) {
          setErrorMsg(err?.message || 'Gagal memuat tautan pendaftaran reseller.');
        }
      } finally {
        if (active) setLoading(false);
      }
    };

    init();

    return () => {
      active = false;
    };
  }, [isOpen]);

  useEffect(() => {
    if (!isOpen) return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [isOpen, onClose]);

  if (!isOpen) return null;

  const handleCopyUrl = async () => {
    if (!fullUrl) return;
    try {
      await navigator.clipboard?.writeText(fullUrl);
      setCopiedUrl(true);
      onNotify?.(`Tautan daftar reseller (${meta?.store_name || 'Toko'}) berhasil disalin.`);
      setTimeout(() => setCopiedUrl(false), 2500);
    } catch {
      onNotify?.('Gagal menyalin tautan ke clipboard.');
    }
  };

  const handleCopyMessage = async () => {
    if (!shareMessage.trim()) return;
    try {
      await navigator.clipboard?.writeText(shareMessage);
      setCopiedMsg(true);
      onNotify?.('Teks ajakan & tautan pendaftaran berhasil disalin.');
      setTimeout(() => setCopiedMsg(false), 2500);
    } catch {
      onNotify?.('Gagal menyalin pesan ke clipboard.');
    }
  };

  const handleShareWhatsApp = () => {
    if (!fullUrl) return;
    const target = `https://wa.me/?text=${encodeURIComponent(shareMessage || fullUrl)}`;
    window.open(target, '_blank', 'noopener,noreferrer');
  };

  const handleShareTelegram = () => {
    if (!fullUrl) return;
    const caption = shareMessage.replace(fullUrl, '').trim();
    const target = `https://t.me/share/url?url=${encodeURIComponent(fullUrl)}&text=${encodeURIComponent(caption)}`;
    window.open(target, '_blank', 'noopener,noreferrer');
  };

  const handleDownloadQrCard = async () => {
    if (!qrDataUrl || !meta) return;
    setDownloadingQrCard(true);
    try {
      const canvas = document.createElement('canvas');
      const W = 760;
      const H = 940;
      canvas.width = W;
      canvas.height = H;
      const ctx = canvas.getContext('2d');
      if (!ctx) return;

      const fontFamily = '"Plus Jakarta Sans", "Segoe UI", Arial, sans-serif';

      // Outer background
      ctx.fillStyle = '#F8FAFC';
      ctx.fillRect(0, 0, W, H);

      // Card container with border & shadow
      ctx.fillStyle = '#FFFFFF';
      ctx.shadowColor = 'rgba(15, 23, 42, 0.08)';
      ctx.shadowBlur = 20;
      ctx.shadowOffsetY = 8;
      drawRoundRect(ctx, 32, 32, W - 64, H - 64, 32);
      ctx.fill();
      ctx.shadowBlur = 0;
      ctx.shadowOffsetY = 0;

      ctx.strokeStyle = '#E2E8F0';
      ctx.lineWidth = 2;
      drawRoundRect(ctx, 32, 32, W - 64, H - 64, 32);
      ctx.stroke();

      // Top Teal Header inside Card
      const grad = ctx.createLinearGradient(32, 32, W - 32, 185);
      grad.addColorStop(0, '#115E59');
      grad.addColorStop(1, '#0D9488');
      ctx.fillStyle = grad;
      drawRoundRect(ctx, 32, 32, W - 64, 158, 32);
      ctx.fill();
      ctx.fillRect(32, 148, W - 64, 42);

      ctx.fillStyle = '#CCFBF1';
      ctx.font = `800 14px ${fontFamily}`;
      ctx.textAlign = 'center';
      ctx.fillText('PENDAFTARAN MITRA RESELLER RESMI', W / 2, 78);

      ctx.fillStyle = '#FFFFFF';
      ctx.font = `900 34px ${fontFamily}`;
      ctx.fillText(meta.store_name.slice(0, 28), W / 2, 126);

      ctx.fillStyle = '#99F6E4';
      ctx.font = `600 15px ${fontFamily}`;
      ctx.fillText(
        `${meta.slogan || 'Mitra Reseller Resmi & Terpercaya'} · ${meta.business_code || ''}`.trim(),
        W / 2,
        162
      );

      // Headline
      ctx.fillStyle = '#0F172A';
      ctx.font = `800 24px ${fontFamily}`;
      ctx.textAlign = 'center';
      ctx.fillText('Gabung Jadi Mitra & Dapatkan Harga Grosir!', W / 2, 242);

      // QR Code Frame
      const qrImg = await new Promise<HTMLImageElement>((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = reject;
        img.src = qrDataUrl;
      });

      const qrSize = 400;
      const qrX = (W - qrSize) / 2;
      const qrY = 278;

      ctx.fillStyle = '#F8FAFC';
      drawRoundRect(ctx, qrX - 18, qrY - 18, qrSize + 36, qrSize + 36, 24);
      ctx.fill();
      ctx.strokeStyle = '#0D9488';
      ctx.lineWidth = 4;
      drawRoundRect(ctx, qrX - 18, qrY - 18, qrSize + 36, qrSize + 36, 24);
      ctx.stroke();

      ctx.drawImage(qrImg, qrX, qrY, qrSize, qrSize);

      // Callout & URL
      ctx.fillStyle = '#0F766E';
      ctx.font = `900 19px ${fontFamily}`;
      ctx.textAlign = 'center';
      ctx.fillText('SCAN QR CODE UNTUK DAFTAR SEKARANG', W / 2, 742);

      ctx.fillStyle = '#475569';
      ctx.font = `600 15px ${fontFamily}`;
      wrapCanvasText(ctx, fullUrl, W / 2, 774, W - 140, 22, 'center');

      // Bottom Footer Pill
      ctx.fillStyle = '#F1F5F9';
      drawRoundRect(ctx, 64, 830, W - 128, 52, 14);
      ctx.fill();

      ctx.fillStyle = '#334155';
      ctx.font = `700 15px ${fontFamily}`;
      ctx.textAlign = 'left';
      ctx.fillText(
        meta.phone ? `Info Mitra (WA/Telp): ${meta.phone}` : `Pendaftaran Online ${meta.store_name}`,
        84,
        861
      );

      ctx.fillStyle = '#0F766E';
      ctx.font = `900 15px ${fontFamily}`;
      ctx.textAlign = 'right';
      ctx.fillText('SalamPOS', W - 84, 861);

      const pngUrl = canvas.toDataURL('image/png');
      const a = document.createElement('a');
      a.href = pngUrl;
      a.download = `Kartu-QR-Reseller-${meta.slug || 'toko'}.png`;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      onNotify?.(`Kartu QR Mitra Reseller (${meta.store_name}) berhasil diunduh.`);
    } finally {
      setDownloadingQrCard(false);
    }
  };

  const handleDownloadFlyer = async () => {
    if (!qrDataUrl || !meta) return;
    setDownloadingFlyer(true);
    try {
      const canvas = document.createElement('canvas');
      const W = 1080;
      const H = 1520;
      canvas.width = W;
      canvas.height = H;
      const ctx = canvas.getContext('2d');
      if (!ctx) return;

      const fontFamily = '"Plus Jakarta Sans", "Segoe UI", Arial, sans-serif';

      // Canvas Background
      ctx.fillStyle = '#F8FAFC';
      ctx.fillRect(0, 0, W, H);

      // Top Header Gradient Banner
      const grad = ctx.createLinearGradient(0, 0, W, 330);
      grad.addColorStop(0, '#115E59');
      grad.addColorStop(1, '#0D9488');
      ctx.fillStyle = grad;
      ctx.fillRect(0, 0, W, 330);

      // Subtle decorative circles
      ctx.fillStyle = 'rgba(255, 255, 255, 0.06)';
      ctx.beginPath();
      ctx.arc(W - 90, 80, 160, 0, Math.PI * 2);
      ctx.fill();
      ctx.beginPath();
      ctx.arc(100, 290, 110, 0, Math.PI * 2);
      ctx.fill();

      // Badge pill in header
      ctx.fillStyle = 'rgba(204, 251, 241, 0.18)';
      drawRoundRect(ctx, W / 2 - 240, 44, 480, 44, 22);
      ctx.fill();
      ctx.fillStyle = '#CCFBF1';
      ctx.font = `800 18px ${fontFamily}`;
      ctx.textAlign = 'center';
      ctx.fillText('PENDAFTARAN MITRA RESELLER RESMI', W / 2, 72);

      // Store Name & Code
      ctx.fillStyle = '#FFFFFF';
      ctx.font = `900 50px ${fontFamily}`;
      ctx.textAlign = 'center';
      ctx.fillText(meta.store_name.slice(0, 28), W / 2, 152);

      ctx.fillStyle = '#99F6E4';
      ctx.font = `700 22px ${fontFamily}`;
      const sloganText = meta.slogan || 'Mitra Reseller Resmi & Terpercaya';
      wrapCanvasText(ctx, sloganText, W / 2, 198, 860, 30, 'center');

      ctx.fillStyle = 'rgba(255, 255, 255, 0.85)';
      ctx.font = `600 18px ${fontFamily}`;
      ctx.fillText(`Kode Toko: ${meta.business_code || '-'}`, W / 2, 266);

      // Main QR Center Card overlapping banner
      ctx.fillStyle = '#FFFFFF';
      ctx.shadowColor = 'rgba(15, 23, 42, 0.08)';
      ctx.shadowBlur = 24;
      ctx.shadowOffsetY = 10;
      drawRoundRect(ctx, 90, 296, W - 180, 620, 32);
      ctx.fill();
      ctx.shadowBlur = 0;
      ctx.shadowOffsetY = 0;

      ctx.strokeStyle = '#E2E8F0';
      ctx.lineWidth = 2;
      drawRoundRect(ctx, 90, 296, W - 180, 620, 32);
      ctx.stroke();

      // Promo Headline inside QR Card
      ctx.fillStyle = '#0F172A';
      ctx.font = `800 30px ${fontFamily}`;
      ctx.textAlign = 'center';
      ctx.fillText('Gabung Jadi Mitra & Dapatkan Harga Grosir!', W / 2, 358);

      // Load local QR image & draw in bordered box
      const qrImg = await new Promise<HTMLImageElement>((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = reject;
        img.src = qrDataUrl;
      });

      const qrSize = 400;
      const qrX = (W - qrSize) / 2;
      const qrY = 390;

      ctx.fillStyle = '#F8FAFC';
      drawRoundRect(ctx, qrX - 18, qrY - 18, qrSize + 36, qrSize + 36, 24);
      ctx.fill();
      ctx.strokeStyle = '#0D9488';
      ctx.lineWidth = 4;
      drawRoundRect(ctx, qrX - 18, qrY - 18, qrSize + 36, qrSize + 36, 24);
      ctx.stroke();

      ctx.drawImage(qrImg, qrX, qrY, qrSize, qrSize);

      // Scan Callout & URL
      ctx.fillStyle = '#0F766E';
      ctx.font = `900 22px ${fontFamily}`;
      ctx.textAlign = 'center';
      ctx.fillText('SCAN QR CODE DI ATAS UNTUK DAFTAR SEKARANG', W / 2, 845);

      ctx.fillStyle = '#475569';
      ctx.font = `600 18px ${fontFamily}`;
      wrapCanvasText(ctx, fullUrl, W / 2, 880, 820, 24, 'center');

      // Two Side-by-Side Information Cards below QR Card
      const cardY = 950;
      const cardH = 385;
      const cardW = 435;

      // Left Info Card: Keuntungan Mitra
      ctx.fillStyle = '#FFFFFF';
      drawRoundRect(ctx, 90, cardY, cardW, cardH, 24);
      ctx.fill();
      ctx.strokeStyle = '#CBD5E1';
      ctx.lineWidth = 2;
      drawRoundRect(ctx, 90, cardY, cardW, cardH, 24);
      ctx.stroke();

      ctx.fillStyle = '#0D9488';
      drawRoundRect(ctx, 90, cardY, cardW, 58, 24);
      ctx.fill();
      ctx.fillRect(90, cardY + 34, cardW, 24);

      ctx.fillStyle = '#FFFFFF';
      ctx.font = `800 21px ${fontFamily}`;
      ctx.textAlign = 'left';
      ctx.fillText('KEUNTUNGAN MITRA RESELLER', 118, cardY + 38);

      const creditLimitNum = Number(meta.default_credit_limit ?? 0);
      const termsNum = Number(meta.default_payment_terms ?? 14);
      const benefits = [
        '• Harga khusus grosir / mitra reseller resmi',
        '• Prioritas stok & update katalog produk',
        creditLimitNum > 0
          ? `• Plafon tempo mitra s/d Rp ${Math.round(creditLimitNum).toLocaleString('id-ID')} (${termsNum.toLocaleString('id-ID')} hari)`
          : '• Pembinaan kemitraan langsung dari tim toko',
        '• Riwayat transaksi & struk tercatat rapi',
      ];
      ctx.fillStyle = '#334155';
      ctx.font = `600 19px ${fontFamily}`;
      let bY = cardY + 100;
      benefits.forEach((line) => {
        bY = wrapCanvasText(ctx, line, 118, bY, cardW - 56, 28, 'left') + 14;
      });

      // Right Info Card: Syarat & Langkah Daftar
      const rightX = W - 90 - cardW;
      ctx.fillStyle = '#FFFFFF';
      drawRoundRect(ctx, rightX, cardY, cardW, cardH, 24);
      ctx.fill();
      ctx.strokeStyle = '#CBD5E1';
      ctx.lineWidth = 2;
      drawRoundRect(ctx, rightX, cardY, cardW, cardH, 24);
      ctx.stroke();

      ctx.fillStyle = '#1E293B';
      drawRoundRect(ctx, rightX, cardY, cardW, 58, 24);
      ctx.fill();
      ctx.fillRect(rightX, cardY + 34, cardW, 24);

      ctx.fillStyle = '#FFFFFF';
      ctx.font = `800 21px ${fontFamily}`;
      ctx.textAlign = 'left';
      ctx.fillText('SYARAT & CARA PENDAFTARAN', rightX + 28, cardY + 38);

      const steps = [
        '1. Scan QR Code atau buka tautan pendaftaran',
        '2. Isi data diri, nama usaha, & alamat toko',
        '3. Siapkan & unggah Foto KTP + Selfie KTP',
        '4. Admin toko memverifikasi dalam 1x24 jam',
      ];
      ctx.fillStyle = '#334155';
      ctx.font = `600 19px ${fontFamily}`;
      let sY = cardY + 100;
      steps.forEach((line) => {
        sY = wrapCanvasText(ctx, line, rightX + 28, sY, cardW - 56, 28, 'left') + 14;
      });

      // Bottom Footer Contact & Brand Strip
      ctx.fillStyle = '#115E59';
      drawRoundRect(ctx, 90, 1365, W - 180, 115, 22);
      ctx.fill();

      ctx.fillStyle = '#FFFFFF';
      ctx.font = `800 20px ${fontFamily}`;
      ctx.textAlign = 'left';
      const contactLine = [
        meta.phone ? `Telp/WA: ${meta.phone}` : null,
        meta.email ? `Email: ${meta.email}` : null,
      ]
        .filter(Boolean)
        .join('   |   ');
      ctx.fillText(contactLine || `Hubungi Admin ${meta.store_name}`, 120, 1412);

      ctx.fillStyle = '#99F6E4';
      ctx.font = `600 17px ${fontFamily}`;
      const addrText = meta.address
        ? meta.address.slice(0, 72)
        : 'Sistem Kasir & Kemitraan Digital oleh SalamPOS';
      ctx.fillText(addrText, 120, 1448);

      ctx.fillStyle = '#CCFBF1';
      ctx.font = `900 18px ${fontFamily}`;
      ctx.textAlign = 'right';
      ctx.fillText('SalamPOS', W - 120, 1432);

      const pngUrl = canvas.toDataURL('image/png');
      const a = document.createElement('a');
      a.href = pngUrl;
      a.download = `Flyer-Mitra-Reseller-${meta.slug || 'toko'}.png`;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      onNotify?.(`Flyer QR Pendaftaran Reseller (${meta.store_name}) berhasil diunduh.`);
    } finally {
      setDownloadingFlyer(false);
    }
  };

  const creditVal = Number(meta?.default_credit_limit ?? 0);
  const termsVal = Number(meta?.default_payment_terms ?? 14);

  return (
    <div
      onClick={onClose}
      className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 animate-fade-in"
    >
      <div
        onClick={(e) => e.stopPropagation()}
        className="bg-white rounded-3xl shadow-2xl w-full max-w-4xl max-h-[92vh] flex flex-col overflow-hidden border border-slate-200"
      >
        {/* Modal Header */}
        <div className="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80 shrink-0">
          <div className="flex items-center space-x-2.5">
            <div className="w-9 h-9 rounded-xl bg-teal-50 border border-teal-200 text-[#0D9488] flex items-center justify-center">
              <Share2 className="w-4 h-4" />
            </div>
            <div>
              <h3 className="font-black text-sm sm:text-base text-slate-900">
                Bagikan Tautan Daftar Reseller
              </h3>
              <p className="text-[11px] text-slate-500">
                Sebarkan formulir mitra reseller ke WhatsApp, Telegram, salin tautan, atau unduh Flyer QR siap cetak.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 rounded-xl cursor-pointer"
            aria-label="Tutup modal bagikan tautan"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Body */}
        <div className="p-5 overflow-y-auto grid grid-cols-1 lg:grid-cols-12 gap-6 text-xs">
          {loading ? (
            <div className="lg:col-span-12 py-16 flex flex-col items-center justify-center text-slate-400 space-y-2">
              <Loader2 className="w-7 h-7 animate-spin text-[#0D9488]" />
              <p className="font-semibold">Menyiapkan tautan &amp; QR Code pendaftaran...</p>
            </div>
          ) : errorMsg ? (
            <div className="lg:col-span-12 p-5 bg-rose-50 border border-rose-200 rounded-2xl text-rose-800 font-bold text-center">
              {errorMsg}
            </div>
          ) : (
            <>
              {/* Left Column: Direct Link, WhatsApp/Telegram Share & Invitation Message */}
              <div className="lg:col-span-6 space-y-4">
                <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5">
                  <div className="flex items-center justify-between">
                    <span className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      Tautan Formulir Pendaftaran Resmi
                    </span>
                    <span className="px-2 py-0.5 bg-teal-50 text-teal-800 border border-teal-200 rounded-full text-[10px] font-bold">
                      {meta?.business_code}
                    </span>
                  </div>

                  <div className="flex items-center gap-2">
                    <input
                      type="text"
                      readOnly
                      value={fullUrl}
                      className="flex-1 min-w-0 px-3 py-2 bg-white border border-slate-200 rounded-xl font-mono text-[11px] text-slate-700 outline-none"
                    />
                    <button
                      type="button"
                      onClick={handleCopyUrl}
                      className="px-3 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold inline-flex items-center space-x-1 shrink-0 cursor-pointer"
                    >
                      {copiedUrl ? <Check className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />}
                      <span>{copiedUrl ? 'Tersalin' : 'Salin'}</span>
                    </button>
                    <a
                      href={fullUrl}
                      target="_blank"
                      rel="noreferrer"
                      className="px-3 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-xl font-bold inline-flex items-center space-x-1 shrink-0"
                      title="Buka halaman pendaftaran di tab baru"
                    >
                      <ExternalLink className="w-3.5 h-3.5" />
                      <span>Buka</span>
                    </a>
                  </div>
                </div>

                {/* Quick Share Channels */}
                <div className="space-y-2">
                  <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    Bagikan Langsung ke Kanal Pesan
                  </p>
                  <div className="grid grid-cols-3 gap-2.5">
                    <button
                      type="button"
                      onClick={handleShareWhatsApp}
                      className="py-2.5 px-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold flex items-center justify-center space-x-1.5 shadow-xs cursor-pointer transition-all"
                    >
                      <MessageCircle className="w-4 h-4" />
                      <span>WhatsApp</span>
                    </button>
                    <button
                      type="button"
                      onClick={handleShareTelegram}
                      className="py-2.5 px-3 bg-sky-600 hover:bg-sky-700 text-white rounded-xl font-bold flex items-center justify-center space-x-1.5 shadow-xs cursor-pointer transition-all"
                    >
                      <Send className="w-4 h-4" />
                      <span>Telegram</span>
                    </button>
                    <button
                      type="button"
                      onClick={handleCopyUrl}
                      className="py-2.5 px-3 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold flex items-center justify-center space-x-1.5 shadow-xs cursor-pointer transition-all"
                    >
                      <Copy className="w-4 h-4" />
                      <span>Salin Tautan</span>
                    </button>
                  </div>
                </div>

                {/* Customizable Broadcast Message */}
                <div className="space-y-2">
                  <div className="flex items-center justify-between">
                    <label className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      Template Pesan Ajakan (Otomatis ke WA / Telegram)
                    </label>
                    <button
                      type="button"
                      onClick={handleCopyMessage}
                      className="text-[11px] font-bold text-[#0D9488] hover:underline inline-flex items-center space-x-1 cursor-pointer"
                    >
                      {copiedMsg ? <Check className="w-3 h-3" /> : <Copy className="w-3 h-3" />}
                      <span>{copiedMsg ? 'Pesan Tersalin' : 'Salin Teks Ajakan'}</span>
                    </button>
                  </div>
                  <textarea
                    rows={8}
                    value={shareMessage}
                    onChange={(e) => setShareMessage(e.target.value)}
                    className="w-full p-3 bg-slate-50 focus:bg-white border border-slate-200 focus:border-[#0D9488] rounded-2xl text-xs text-slate-700 leading-relaxed outline-none"
                  />
                </div>
              </div>

              {/* Right Column: Live Flyer Preview & Download Flyer */}
              <div className="lg:col-span-6 space-y-3">
                <div className="flex items-center justify-between">
                  <span className="text-[11px] font-bold uppercase tracking-wider text-slate-500 flex items-center space-x-1.5">
                    <QrCode className="w-3.5 h-3.5 text-[#0D9488]" />
                    <span>Preview Flyer QR Siap Cetak &amp; Sebar</span>
                  </span>
                  <span className="text-[10px] font-semibold text-slate-400">Resolusi HD 1080 × 1520 px</span>
                </div>

                {/* Visual Poster Card Preview */}
                <div className="rounded-3xl border border-slate-200 bg-slate-50 overflow-hidden shadow-sm">
                  <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] text-white p-4 text-center space-y-1">
                    <span className="inline-block px-2.5 py-0.5 rounded-full bg-white/15 text-teal-100 text-[9px] font-black tracking-widest uppercase">
                      Pendaftaran Mitra Reseller Resmi
                    </span>
                    <h4 className="text-base font-black tracking-tight">{meta?.store_name}</h4>
                    <p className="text-[11px] text-teal-100">
                      {meta?.slogan || 'Mitra Reseller Resmi & Terpercaya'}
                    </p>
                  </div>

                  <div className="p-4 space-y-3">
                    <div className="bg-white rounded-2xl border border-slate-200 p-4 text-center space-y-2 shadow-2xs">
                      <p className="font-extrabold text-slate-800 text-xs flex items-center justify-center space-x-1">
                        <Sparkles className="w-3.5 h-3.5 text-[#0D9488]" />
                        <span>Gabung Jadi Mitra &amp; Dapatkan Harga Grosir!</span>
                      </p>
                      {qrDataUrl && (
                        <div className="inline-block p-2 rounded-2xl border-2 border-[#0D9488] bg-slate-50">
                          <img
                            src={qrDataUrl}
                            alt="QR Code Pendaftaran Reseller"
                            className="w-36 h-36 object-contain mx-auto"
                          />
                        </div>
                      )}
                      <p className="text-[10px] font-black uppercase tracking-wider text-[#0F766E]">
                        Scan QR untuk Daftar Sekarang
                      </p>
                      <p className="text-[10px] font-mono text-slate-500 break-all px-2">{fullUrl}</p>
                    </div>

                    <div className="grid grid-cols-2 gap-2.5 text-[10px]">
                      <div className="bg-white rounded-xl border border-slate-200 p-2.5 space-y-1">
                        <p className="font-black text-[#0F766E] uppercase">Keuntungan Mitra</p>
                        <ul className="space-y-0.5 text-slate-600">
                          <li>• Harga khusus grosir</li>
                          <li>• Prioritas stok toko</li>
                          <li className="tabular-nums">
                            {creditVal > 0
                              ? `• Plafon tempo s/d Rp ${Math.round(creditVal).toLocaleString('id-ID')} (${termsVal} hr)`
                              : '• Pembinaan langsung tim toko'}
                          </li>
                        </ul>
                      </div>
                      <div className="bg-white rounded-xl border border-slate-200 p-2.5 space-y-1">
                        <p className="font-black text-slate-800 uppercase flex items-center space-x-1">
                          <ShieldCheck className="w-3 h-3 text-[#0D9488]" />
                          <span>Syarat Pendaftaran</span>
                        </p>
                        <ul className="space-y-0.5 text-slate-600">
                          <li>1. Scan QR / klik tautan</li>
                          <li>2. Lengkapi data &amp; alamat usaha</li>
                          <li>3. Unggah Foto KTP &amp; Selfie KTP</li>
                        </ul>
                      </div>
                    </div>

                    <div className="bg-[#115E59] text-white rounded-xl px-3 py-2 flex items-center justify-between text-[10px]">
                      <div className="truncate pr-2">
                        <span className="font-bold">
                          {meta?.phone ? `Telp/WA: ${meta.phone}` : meta?.store_name}
                        </span>
                        {meta?.address && (
                          <span className="block text-teal-200 truncate">{meta.address}</span>
                        )}
                      </div>
                      <span className="font-black text-teal-100 shrink-0">SalamPOS</span>
                    </div>
                  </div>
                </div>

                {/* Download Actions */}
                <div className="flex flex-col sm:flex-row gap-2 pt-1">
                  <button
                    type="button"
                    disabled={downloadingFlyer || !qrDataUrl}
                    onClick={handleDownloadFlyer}
                    className="flex-1 py-2.5 px-4 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold flex items-center justify-center space-x-2 shadow-sm cursor-pointer disabled:opacity-50"
                  >
                    <Download className="w-4 h-4" />
                    <span>{downloadingFlyer ? 'Menyiapkan Flyer...' : 'Download Flyer QR (PNG)'}</span>
                  </button>
                  <button
                    type="button"
                    disabled={downloadingQrCard || !qrDataUrl}
                    onClick={handleDownloadQrCard}
                    className="py-2.5 px-3.5 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl font-bold inline-flex items-center justify-center space-x-1.5 cursor-pointer disabled:opacity-50"
                  >
                    <QrCode className="w-4 h-4 text-[#0D9488]" />
                    <span>{downloadingQrCard ? 'Menyiapkan Kartu...' : 'Unduh Kartu QR'}</span>
                  </button>
                </div>
              </div>
            </>
          )}
        </div>
      </div>
    </div>
  );
};
