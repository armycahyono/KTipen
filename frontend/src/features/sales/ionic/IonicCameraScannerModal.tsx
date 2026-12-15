import React, { useEffect, useId, useRef, useState } from 'react';
import {
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonIcon,
  IonModal,
  IonSpinner,
  IonTitle,
  IonToggle,
  IonToolbar,
} from '@ionic/react';
import {
  cameraOutline,
  checkmarkCircleOutline,
  closeOutline,
  warningOutline,
} from 'ionicons/icons';

interface IonicCameraScannerModalProps {
  isOpen: boolean;
  onDismiss: () => void;
  onBarcodeDetected: (code: string) => void | Promise<void>;
}

/**
 * Modal pemindai barcode menggunakan kamera perangkat (HTML5 getUserMedia via html5-qrcode).
 * Bekerja di browser mobile/tablet (HTTPS atau localhost) serta WebView APK Android Capacitor.
 */
export const IonicCameraScannerModal: React.FC<IonicCameraScannerModalProps> = ({
  isOpen,
  onDismiss,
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

  const onDismissRef = useRef(onDismiss);
  onDismissRef.current = onDismiss;

  const lastScanRecordRef = useRef<{ code: string; at: number }>({ code: '', at: 0 });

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
            'Akses kamera tidak tersedia di browser ini. Pastikan menggunakan HTTPS atau aplikasi Android SalamPOS.'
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
            qrbox: (viewfinderWidth: number, viewfinderHeight: number) => {
              const width = Math.min(Math.floor(viewfinderWidth * 0.8), 280);
              const height = Math.min(Math.floor(viewfinderHeight * 0.45), 160);
              return { width: Math.max(width, 180), height: Math.max(height, 110) };
            },
            aspectRatio: 1.333333,
          },
          (decodedText: string) => {
            const code = decodedText.trim();
            if (!code) return;

            const now = Date.now();
            if (
              lastScanRecordRef.current.code === code &&
              now - lastScanRecordRef.current.at < 1500
            ) {
              return;
            }
            lastScanRecordRef.current = { code, at: now };
            setLastScanned(code);

            void onDetectedRef.current(code);

            if (!continuousRef.current) {
              onDismissRef.current();
            }
          },
          () => {
            // Abaikan frame tanpa barcode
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
        const rawMessage = String(err?.message || err || '');
        if (rawMessage.includes('NotAllowedError') || rawMessage.toLowerCase().includes('permission')) {
          setErrorMsg(
            'Izin kamera ditolak. Izinkan akses kamera pada pengaturan browser atau aplikasi untuk memindai barcode.'
          );
        } else if (rawMessage.includes('NotFoundError') || rawMessage.includes('Requested device not found')) {
          setErrorMsg('Kamera tidak ditemukan pada perangkat ini.');
        } else if (rawMessage.includes('HTTPS') || rawMessage.includes('secure')) {
          setErrorMsg(rawMessage);
        } else {
          setErrorMsg(rawMessage || 'Gagal menyalakan kamera pemindai barcode.');
        }
      } finally {
        if (!cancelled) {
          setIsStarting(false);
        }
      }
    };

    // Beri jeda singkat agar DOM IonModal selesai mount sebelum Html5Qrcode mengikat container
    const timer = window.setTimeout(() => {
      void startScanner();
    }, 180);

    return () => {
      cancelled = true;
      window.clearTimeout(timer);
      if (html5QrCode && isRunning) {
        void html5QrCode
          .stop()
          .then(() => {
            html5QrCode?.clear();
          })
          .catch(() => {});
      }
    };
  }, [isOpen, scannerElementId]);

  return (
    <IonModal
      isOpen={isOpen}
      onDidDismiss={onDismiss}
      initialBreakpoint={0.78}
      breakpoints={[0, 0.78, 0.95]}
    >
      <IonHeader className="salampos-sheet-header">
        <div className="pt-2.5 pb-1 flex justify-center bg-white">
          <div className="w-10 h-1.5 rounded-full bg-slate-300" />
        </div>
        <IonToolbar className="salampos-sheet-toolbar">
          <IonTitle className="text-sm font-extrabold text-slate-900">
            Scan Barcode Kamera
          </IonTitle>
          <IonButtons slot="end">
            <IonButton onClick={onDismiss} aria-label="Tutup kamera">
              <IonIcon slot="icon-only" icon={closeOutline} />
            </IonButton>
          </IonButtons>
        </IonToolbar>
      </IonHeader>

      <IonContent>
        <div className="p-4 space-y-3 bg-[#f1f5f9] min-h-full">
          {/* Viewfinder Kamera */}
          <div className="relative w-full rounded-2xl overflow-hidden bg-slate-900 border border-slate-200 shadow-sm min-h-[260px] flex items-center justify-center">
            <div id={scannerElementId} className="w-full" />

            {isStarting && (
              <div className="absolute inset-0 flex flex-col items-center justify-center bg-slate-900/85 text-white gap-2 z-10">
                <IonSpinner name="crescent" color="light" />
                <p className="text-xs font-semibold">Menyiapkan kamera belakang...</p>
              </div>
            )}

            {errorMsg && (
              <div className="absolute inset-0 flex flex-col items-center justify-center bg-slate-900/95 text-center p-5 gap-3 z-20">
                <div className="w-12 h-12 rounded-2xl bg-amber-500/20 text-amber-400 flex items-center justify-center">
                  <IonIcon icon={warningOutline} className="text-2xl" />
                </div>
                <p className="text-xs font-semibold text-slate-100 leading-relaxed max-w-xs">
                  {errorMsg}
                </p>
                <IonButton size="small" color="light" onClick={onDismiss}>
                  Tutup
                </IonButton>
              </div>
            )}
          </div>

          {/* Info & Mode Scan */}
          <div className="salampos-card-elevated p-3.5 space-y-2.5">
            <div className="flex items-center justify-between gap-3">
              <div className="flex items-center gap-2 min-w-0">
                <div className="w-9 h-9 rounded-xl bg-teal-50 text-[#0F766E] flex items-center justify-center shrink-0">
                  <IonIcon icon={cameraOutline} className="text-lg" />
                </div>
                <div className="min-w-0">
                  <p className="text-xs font-bold text-slate-900">Scan Beruntun</p>
                  <p className="text-[11px] text-slate-500">
                    Biarkan kamera tetap terbuka untuk banyak barang
                  </p>
                </div>
              </div>
              <IonToggle
                checked={continuousMode}
                onIonChange={(e) => setContinuousMode(Boolean(e.detail.checked))}
                aria-label="Aktifkan scan beruntun"
              />
            </div>

            {lastScanned && (
              <div className="text-xs font-semibold text-teal-800 bg-teal-50 border border-teal-200 px-3 py-2 rounded-xl flex items-center gap-2">
                <IonIcon icon={checkmarkCircleOutline} className="text-[#0F766E] shrink-0" />
                <span className="truncate tabular-nums">Terpindai: {lastScanned}</span>
              </div>
            )}
          </div>
        </div>
      </IonContent>
    </IonModal>
  );
};
