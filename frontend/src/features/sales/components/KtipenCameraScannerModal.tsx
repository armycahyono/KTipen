import React, { useEffect, useId, useRef, useState } from 'react';
import { Camera, CheckCircle2, AlertTriangle, X } from 'lucide-react';

interface KtipenCameraScannerModalProps {
  isOpen: boolean;
  onClose: () => void;
  onBarcodeDetected: (code: string) => void | Promise<void>;
}

/**
 * Modal pemindai barcode menggunakan kamera perangkat (HTML5 getUserMedia via html5-qrcode).
 * Mendukung kamera belakang mobile/tablet maupun webcam desktop.
 */
export const KtipenCameraScannerModal: React.FC<KtipenCameraScannerModalProps> = ({
  isOpen,
  onClose,
  onBarcodeDetected,
}) => {
  const scannerElementId = useId().replace(/:/g, '_');
  const [isStarting, setIsStarting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [lastScanned, setLastScanned] = useState<string | null>(null);
  const [continuousMode, setContinuousMode] = useState(false);

  const continuousRef = useRef(continuousMode);
  continuousRef.current = continuousMode;

  const onDetectedRef = useRef(onBarcodeDetected);
  onDetectedRef.current = onBarcodeDetected;

  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;

  const lastScanRef = useRef<{ code: string; at: number }>({ code: '', at: 0 });

  useEffect(() => {
    if (!isOpen) {
      setErrorMsg(null);
      setLastScanned(null);
      return;
    }

    let cancelled = false;
    let html5QrCode: import('html5-qrcode').Html5Qrcode | null = null;
    let isRunning = false;

    const startScanner = async () => {
      setIsStarting(true);
      setErrorMsg(null);

      try {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          throw new Error(
            'Akses kamera tidak tersedia di browser ini. Pastikan menggunakan HTTPS atau perangkat dengan kamera.'
          );
        }

        const { Html5Qrcode, Html5QrcodeSupportedFormats } = await import('html5-qrcode');
        if (cancelled) return;

        const targetEl = document.getElementById(scannerElementId);
        if (!targetEl) return;

        html5QrCode = new Html5Qrcode(scannerElementId, {
          formatsToSupport: [
            Html5QrcodeSupportedFormats.EAN_13,
            Html5QrcodeSupportedFormats.EAN_8,
            Html5QrcodeSupportedFormats.UPC_A,
            Html5QrcodeSupportedFormats.UPC_E,
            Html5QrcodeSupportedFormats.CODE_128,
            Html5QrcodeSupportedFormats.CODE_39,
            Html5QrcodeSupportedFormats.QR_CODE,
          ],
          verbose: false,
        });

        await html5QrCode.start(
          { facingMode: 'environment' },
          {
            fps: 12,
            qrbox: (w: number, h: number) => ({
              width: Math.max(Math.min(Math.floor(w * 0.8), 280), 180),
              height: Math.max(Math.min(Math.floor(h * 0.45), 160), 110),
            }),
            aspectRatio: 1.333333,
          },
          (decodedText: string) => {
            const code = decodedText.trim();
            if (!code) return;

            const now = Date.now();
            if (lastScanRef.current.code === code && now - lastScanRef.current.at < 1500) {
              return;
            }
            lastScanRef.current = { code, at: now };
            setLastScanned(code);
            void onDetectedRef.current(code);

            if (!continuousRef.current) {
              onCloseRef.current();
            }
          },
          () => {
            // ignore frame without barcode
          }
        );

        if (cancelled) {
          await html5QrCode.stop().catch(() => {});
          html5QrCode.clear();
          return;
        }
        isRunning = true;
      } catch (err: any) {
        if (cancelled) return;
        const raw = String(err?.message || err || '');
        if (raw.includes('NotAllowedError') || raw.toLowerCase().includes('permission')) {
          setErrorMsg('Izin kamera ditolak. Izinkan akses kamera pada browser untuk memindai barcode.');
        } else if (raw.includes('NotFoundError')) {
          setErrorMsg('Kamera tidak ditemukan pada perangkat ini.');
        } else {
          setErrorMsg(raw || 'Gagal mengaktifkan kamera pemindai.');
        }
      } finally {
        if (!cancelled) setIsStarting(false);
      }
    };

    const timer = window.setTimeout(startScanner, 120);

    return () => {
      cancelled = true;
      window.clearTimeout(timer);
      if (html5QrCode) {
        const stopPromise = isRunning ? html5QrCode.stop().catch(() => {}) : Promise.resolve();
        stopPromise.finally(() => {
          try {
            html5QrCode?.clear();
          } catch {
            // ignore
          }
        });
      }
    };
  }, [isOpen, scannerElementId]);

  if (!isOpen) return null;

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/60 flex items-end sm:items-center justify-center p-0 sm:p-4">
      <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl overflow-hidden shadow-2xl">
        <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <Camera className="w-5 h-5 text-teal-600" />
            <h2 className="text-[16px] font-bold text-slate-900">Pindai Barcode Kamera</h2>
          </div>
          <button type="button" onClick={onClose} className="h-9 w-9 inline-flex items-center justify-center text-slate-500">
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="p-4 space-y-3">
          <div className="relative bg-slate-950 rounded-xl overflow-hidden min-h-[240px] flex items-center justify-center">
            <div id={scannerElementId} className="w-full" />
            {isStarting && (
              <div className="absolute inset-0 flex items-center justify-center bg-slate-950/70 text-white text-[13px] font-semibold">
                Mengaktifkan kamera...
              </div>
            )}
          </div>

          {errorMsg && (
            <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-[12px] flex items-start gap-2">
              <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>{errorMsg}</span>
            </div>
          )}

          {lastScanned && (
            <div className="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-[12px] font-semibold flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 shrink-0" />
              <span>Terbaca: {lastScanned}</span>
            </div>
          )}

          <label className="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-[13px] font-medium text-slate-700 cursor-pointer">
            <span>Scan berkelanjutan (multi-barang)</span>
            <input
              type="checkbox"
              checked={continuousMode}
              onChange={(e) => setContinuousMode(e.target.checked)}
              className="w-4 h-4 accent-teal-600"
            />
          </label>
        </div>
      </div>
    </div>
  );
};
