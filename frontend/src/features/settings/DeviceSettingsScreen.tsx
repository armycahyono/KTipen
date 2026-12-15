import React, { useState, useEffect } from 'react';
import {
  Printer,
  Sliders,
  CheckCircle2,
  RefreshCw,
  HardDrive,
  QrCode,
  Scan,
  Radio,
  FileText,
  Volume2,
  Check,
  AlertCircle,
} from 'lucide-react';

interface DeviceConfig {
  printerType: 'usb' | 'bluetooth' | 'network';
  paperWidth: '58mm' | '80mm';
  autoCut: boolean;
  openDrawerOnCash: boolean;
  printLogo: boolean;
  printerIp: string;
  scannerMode: 'hid' | 'camera';
  beepOnScan: boolean;
}

export const DeviceSettingsScreen: React.FC = () => {
  const [config, setConfig] = useState<DeviceConfig>(() => {
    const saved = localStorage.getItem('ktipen_device_config') || localStorage.getItem('salampos_device_config');
    if (saved) {
      try {
        return JSON.parse(saved);
      } catch {
        // ignore
      }
    }
    return {
      printerType: 'usb',
      paperWidth: '80mm',
      autoCut: true,
      openDrawerOnCash: true,
      printLogo: true,
      printerIp: '192.168.1.200',
      scannerMode: 'hid',
      beepOnScan: true,
    };
  });

  const [testPrintStatus, setTestPrintStatus] = useState<string | null>(null);
  const [isDrawerTesting, setIsDrawerTesting] = useState(false);
  const [saveSuccess, setSaveSuccess] = useState(false);

  const saveConfig = (newConfig: DeviceConfig) => {
    setConfig(newConfig);
    localStorage.setItem('ktipen_device_config', JSON.stringify(newConfig));
    localStorage.setItem('salampos_device_config', JSON.stringify(newConfig));
    setSaveSuccess(true);
    setTimeout(() => setSaveSuccess(false), 2000);
  };

  const handleTestPrint = () => {
    setTestPrintStatus('Sedang mengirim sinyal cetak...');
    setTimeout(() => {
      // Simulate direct thermal print
      const printWindow = window.open('', '_blank', 'width=350,height=500');
      if (printWindow) {
        printWindow.document.write(`
          <html>
            <head>
              <title>Test Print - KTipen</title>
              <style>
                body { font-family: monospace; font-size: 12px; margin: 0; padding: 10px; width: ${config.paperWidth === '58mm' ? '190px' : '280px'}; }
                .center { text-align: center; }
                .divider { border-top: 1px dashed #000; margin: 8px 0; }
                .bold { font-weight: bold; }
              </style>
            </head>
            <body>
              <div class="center bold">=== KTIPEN ===</div>
              <div class="center">TEST PRINTER THERMAL</div>
              <div class="divider"></div>
              <div>Tanggal : ${new Date().toLocaleString('id-ID')}</div>
              <div>Printer : ${config.printerType.toUpperCase()} (${config.paperWidth})</div>
              <div>Auto Cut : ${config.autoCut ? 'Aktif' : 'Non-aktif'}</div>
              <div class="divider"></div>
              <div class="center bold">PRINTER SIAP DIGUNAKAN!</div>
              <div class="divider"></div>
              <div class="center" style="font-size:10px;">Terima kasih telah menggunakan KTipen</div>
            </body>
          </html>
        `);
        printWindow.document.close();
        printWindow.focus();
        printWindow.print();
        printWindow.close();
      }
      setTestPrintStatus('Sinyal cetak berhasil dikirim ke printer!');
      setTimeout(() => setTestPrintStatus(null), 3000);
    }, 600);
  };

  const handleTestDrawer = () => {
    setIsDrawerTesting(true);
    // Simulate drawer trigger pulse
    setTimeout(() => {
      setIsDrawerTesting(false);
      alert('Sinyal pulsa laci kas (ESC/POS 27,112,0,25,250) berhasil dikirim!');
    }, 800);
  };

  return (
    <div className="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8 bg-slate-50">
      <div className="max-w-4xl mx-auto space-y-6">
        {/* Header */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between pb-4 border-b border-slate-200 gap-4">
          <div>
            <h1 className="text-xl sm:text-2xl font-black text-slate-900 tracking-tight flex items-center space-x-2">
              <Printer className="w-6 h-6 text-[#0D9488]" />
              <span>Pengaturan Perangkat Kasir</span>
            </h1>
            <p className="text-xs sm:text-sm text-slate-500 mt-1">
              Konfigurasi hardware kasir lokal: printer thermal struk, cash drawer (laci uang), dan barcode scanner.
            </p>
          </div>
          {saveSuccess && (
            <div className="flex items-center space-x-1.5 px-3 py-1.5 bg-teal-50 border border-teal-200 rounded-xl text-teal-800 text-xs font-bold animate-fade-in">
              <Check className="w-4 h-4 text-teal-600" />
              <span>Pengaturan Disimpan</span>
            </div>
          )}
        </div>

        {/* 1. Printer Struk Kasir */}
        <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 sm:p-6 space-y-5">
          <div className="flex items-center justify-between">
            <h2 className="text-base font-extrabold text-slate-900 flex items-center space-x-2">
              <span className="w-2.5 h-2.5 rounded-full bg-[#0D9488]" />
              <span>Printer Struk Thermal</span>
            </h2>
            <span className="text-[11px] font-bold px-2 py-0.5 rounded-full bg-teal-50 text-teal-800 border border-teal-200">
              ESC/POS Standard
            </span>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {/* Tipe Koneksi */}
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5">Tipe Koneksi Printer</label>
              <div className="grid grid-cols-3 gap-2">
                {[
                  { id: 'usb', label: 'USB / Driver' },
                  { id: 'bluetooth', label: 'Bluetooth' },
                  { id: 'network', label: 'LAN / WiFi' },
                ].map((item) => (
                  <button
                    key={item.id}
                    onClick={() => saveConfig({ ...config, printerType: item.id as any })}
                    className={`py-2 px-3 text-xs font-bold rounded-xl border text-center transition-all ${
                      config.printerType === item.id
                        ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    {item.label}
                  </button>
                ))}
              </div>
            </div>

            {/* Lebar Kertas */}
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5">Lebar Kertas Struk</label>
              <div className="grid grid-cols-2 gap-2">
                {[
                  { id: '58mm', label: '58 mm (Kecil / Mobile)' },
                  { id: '80mm', label: '80 mm (Standar Kasir)' },
                ].map((item) => (
                  <button
                    key={item.id}
                    onClick={() => saveConfig({ ...config, paperWidth: item.id as any })}
                    className={`py-2 px-3 text-xs font-bold rounded-xl border text-center transition-all ${
                      config.paperWidth === item.id
                        ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    {item.label}
                  </button>
                ))}
              </div>
            </div>
          </div>

          {config.printerType === 'network' && (
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Alamat IP Printer (Network LAN)</label>
              <input
                type="text"
                value={config.printerIp}
                onChange={(e) => saveConfig({ ...config, printerIp: e.target.value })}
                className="w-full sm:w-64 px-3 py-2 border border-slate-300 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0D9488] outline-none"
                placeholder="192.168.1.200:9100"
              />
            </div>
          )}

          {/* Opsi Tambahan Printer */}
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-100">
            <label className="flex items-center space-x-2 text-xs font-bold text-slate-700 cursor-pointer">
              <input
                type="checkbox"
                checked={config.autoCut}
                onChange={(e) => saveConfig({ ...config, autoCut: e.target.checked })}
                className="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
              />
              <span>Auto-Cut Kertas Otomatis</span>
            </label>

            <label className="flex items-center space-x-2 text-xs font-bold text-slate-700 cursor-pointer">
              <input
                type="checkbox"
                checked={config.printLogo}
                onChange={(e) => saveConfig({ ...config, printLogo: e.target.checked })}
                className="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
              />
              <span>Cetak Logo SalamPOS di Header</span>
            </label>

            <label className="flex items-center space-x-2 text-xs font-bold text-slate-700 cursor-pointer">
              <input
                type="checkbox"
                checked={config.openDrawerOnCash}
                onChange={(e) => saveConfig({ ...config, openDrawerOnCash: e.target.checked })}
                className="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
              />
              <span>Buka Laci Uang saat Bayar Tunai</span>
            </label>
          </div>

          {/* Tombol Test Print & Status */}
          <div className="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center space-x-3">
              <button
                onClick={handleTestPrint}
                className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-2 shadow-xs transition-colors"
              >
                <Printer className="w-4 h-4" />
                <span>Test Cetak Struk</span>
              </button>

              <button
                onClick={handleTestDrawer}
                disabled={isDrawerTesting}
                className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-xl text-xs font-bold flex items-center space-x-2 transition-colors"
              >
                <HardDrive className="w-4 h-4 text-slate-600" />
                <span>{isDrawerTesting ? 'Membuka...' : 'Buka Laci Kas (Drawer)'}</span>
              </button>
            </div>

            {testPrintStatus && (
              <span className="text-xs font-bold text-teal-800 animate-pulse">
                {testPrintStatus}
              </span>
            )}
          </div>
        </div>

        {/* 2. Barcode & Scanner */}
        <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 sm:p-6 space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-base font-extrabold text-slate-900 flex items-center space-x-2">
              <span className="w-2.5 h-2.5 rounded-full bg-indigo-600" />
              <span>Barcode Scanner & Kamera</span>
            </h2>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5">Mode Scanner Utama</label>
              <div className="grid grid-cols-2 gap-2">
                {[
                  { id: 'hid', label: 'USB Scanner / Bluetooth HID (Keyboard Emulation)' },
                  { id: 'camera', label: 'Kamera HP / Web Kamera' },
                ].map((item) => (
                  <button
                    key={item.id}
                    onClick={() => saveConfig({ ...config, scannerMode: item.id as any })}
                    className={`py-2 px-3 text-xs font-bold rounded-xl border text-center transition-all ${
                      config.scannerMode === item.id
                        ? 'bg-indigo-50 border-indigo-600 text-indigo-950 shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    {item.label}
                  </button>
                ))}
              </div>
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5">Efek Suara Audio</label>
              <label className="flex items-center space-x-2 text-xs font-bold text-slate-700 cursor-pointer pt-2">
                <input
                  type="checkbox"
                  checked={config.beepOnScan}
                  onChange={(e) => saveConfig({ ...config, beepOnScan: e.target.checked })}
                  className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600"
                />
                <Volume2 className="w-4 h-4 text-indigo-600" />
                <span>Bunyi 'Beep' saat Barcode Berhasil Dipindai</span>
              </label>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};
