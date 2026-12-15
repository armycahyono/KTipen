import React, { useState, useEffect } from 'react';
import {
  X,
  FileSpreadsheet,
  Download,
  Calendar,
  CheckCircle2,
  Clock,
  Filter,
  Layers,
  ArrowRight,
  ShieldCheck,
  Building2,
  RefreshCw,
  Boxes,
  TrendingUp,
  Receipt,
  Landmark,
} from 'lucide-react';
import { dashboardService } from '../../services/api/dashboardService';

interface ExportReportModalProps {
  isOpen: boolean;
  onClose: () => void;
  defaultType?: 'sales' | 'sales_items' | 'inventory_movements' | 'executive_summary' | 'cash_book';
}

export const ExportReportModal: React.FC<ExportReportModalProps> = ({
  isOpen,
  onClose,
  defaultType = 'sales',
}) => {
  const [reportType, setReportType] = useState<string>(defaultType);
  const [dateRange, setDateRange] = useState<'today' | '7days' | '30days' | 'this_month' | 'custom'>('today');
  const [startDate, setStartDate] = useState<string>(new Date().toISOString().slice(0, 10));
  const [endDate, setEndDate] = useState<string>(new Date().toISOString().slice(0, 10));
  const [isExporting, setIsExporting] = useState<boolean>(false);
  const [notification, setNotification] = useState<string | null>(null);

  // History state
  const [activeTab, setActiveTab] = useState<'new_export' | 'history'>('new_export');
  const [historyList, setHistoryList] = useState<any[]>([]);
  const [isLoadingHistory, setIsLoadingHistory] = useState(false);

  useEffect(() => {
    if (isOpen) {
      setReportType(defaultType);
      handleDateRangeChange('today');
    }
  }, [isOpen, defaultType]);

  const handleDateRangeChange = (range: 'today' | '7days' | '30days' | 'this_month' | 'custom') => {
    setDateRange(range);
    const now = new Date();
    const todayStr = now.toISOString().slice(0, 10);

    if (range === 'today') {
      setStartDate(todayStr);
      setEndDate(todayStr);
    } else if (range === '7days') {
      const past7 = new Date();
      past7.setDate(now.getDate() - 7);
      setStartDate(past7.toISOString().slice(0, 10));
      setEndDate(todayStr);
    } else if (range === '30days') {
      const past30 = new Date();
      past30.setDate(now.getDate() - 30);
      setStartDate(past30.toISOString().slice(0, 10));
      setEndDate(todayStr);
    } else if (range === 'this_month') {
      const firstDay = new Date(now.getFullYear(), now.getMonth(), 1);
      setStartDate(firstDay.toISOString().slice(0, 10));
      setEndDate(todayStr);
    }
  };

  const loadHistory = async () => {
    setIsLoadingHistory(true);
    try {
      const history = await dashboardService.getExportHistory();
      setHistoryList(history);
    } catch (err) {
      console.warn('Gagal memuat riwayat ekspor:', err);
    } finally {
      setIsLoadingHistory(false);
    }
  };

  useEffect(() => {
    if (activeTab === 'history') {
      loadHistory();
    }
  }, [activeTab]);

  if (!isOpen) return null;

  const reportOptions = [
    {
      id: 'sales',
      label: 'Laporan Penjualan Transaksional',
      desc: 'No faktur, kasir, pelanggan, omzet kotor, diskon, PPN 11%, dan net sales',
      icon: Receipt,
      tag: 'Penjualan',
    },
    {
      id: 'sales_items',
      label: 'Rincian Produk Terjual & Laba Kotor HPP',
      desc: 'Analisis per SKU, kuantitas terjual, HPP Moving Average, dan persentase margin keuntungan',
      icon: TrendingUp,
      tag: 'Profitabilitas',
    },
    {
      id: 'inventory_movements',
      label: 'Kartu Stok & Mutasi Fisik FIFO',
      desc: 'Log keluar masuk barang per gudang, saldo fisik berjalan, dan nilai valuasi pergerakan',
      icon: Boxes,
      tag: 'Gudang',
    },
    {
      id: 'executive_summary',
      label: 'Ringkasan Eksekutif Harian (BI Summary)',
      desc: 'Kompilasi omzet bersih, perputaran transaksi, dan margin laba kotor harian',
      icon: Layers,
      tag: 'Executive',
    },
    {
      id: 'cash_book',
      label: 'Buku Kas Operasional & Shift Kasir',
      desc: 'Mutasi uang laci kasir (Cash In / Cash Out) dan rekonsiliasi kas riil',
      icon: Landmark,
      tag: 'Keuangan',
    },
  ];

  const handleExecuteExport = async () => {
    setIsExporting(true);
    setNotification(null);
    try {
      await dashboardService.exportReport(reportType, startDate, endDate);
      setNotification('File berhasil diunduh via streaming generator!');
      setTimeout(() => {
        setNotification(null);
        onClose();
      }, 2000);
    } catch (err: any) {
      alert(`Gagal mengekspor laporan: ${err.message}`);
    } finally {
      setIsExporting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div className="bg-white rounded-3xl shadow-2xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-100 animate-scale-in font-sans">
        {/* Header */}
        <div className="bg-gradient-to-r from-teal-800 to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
          <div className="flex items-center space-x-3">
            <div className="p-2 bg-white/10 rounded-xl">
              <FileSpreadsheet className="w-5 h-5 text-teal-200" />
            </div>
            <div>
              <h3 className="text-base font-black tracking-tight">Ekspor Laporan Bisnis (Excel & CSV)</h3>
              <p className="text-xs text-teal-100 mt-0.5">
                Streaming Exporter aman memori (Chunking Generator) berstandar SAK EMKM
              </p>
            </div>
          </div>
          <button
            onClick={onClose}
            className="p-1.5 rounded-full hover:bg-white/20 transition-colors text-white"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Tab Submenu */}
        <div className="bg-slate-100/70 border-b border-slate-200 px-6 py-2 flex items-center justify-between shrink-0">
          <div className="flex space-x-1">
            <button
              onClick={() => setActiveTab('new_export')}
              className={`px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all ${
                activeTab === 'new_export'
                  ? 'bg-white text-teal-800 shadow-xs border border-slate-200'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Buat File Ekspor Baru
            </button>
            <button
              onClick={() => setActiveTab('history')}
              className={`px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all ${
                activeTab === 'history'
                  ? 'bg-white text-teal-800 shadow-xs border border-slate-200'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Riwayat Ekspor Laporan
            </button>
          </div>

          <span className="text-[11px] font-semibold text-slate-500">Format: UTF-8 BOM CSV / Excel</span>
        </div>

        {/* Content Body */}
        <div className="p-6 overflow-y-auto space-y-5 flex-1">
          {notification && (
            <div className="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800 flex items-center space-x-2 animate-fade-in">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{notification}</span>
            </div>
          )}

          {activeTab === 'new_export' ? (
            <>
              {/* 1. Pilih Kategori Laporan */}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-2">
                  1. Pilih Jenis Data Laporan:
                </label>
                <div className="grid grid-cols-1 gap-2.5">
                  {reportOptions.map((opt) => {
                    const IconComp = opt.icon;
                    const isSelected = reportType === opt.id;
                    return (
                      <div
                        key={opt.id}
                        onClick={() => setReportType(opt.id)}
                        className={`p-3 rounded-2xl border transition-all cursor-pointer flex items-start space-x-3 ${
                          isSelected
                            ? 'bg-teal-50/60 border-teal-500 shadow-xs ring-1 ring-teal-500'
                            : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50/50'
                        }`}
                      >
                        <div
                          className={`p-2 rounded-xl shrink-0 mt-0.5 ${
                            isSelected ? 'bg-teal-600 text-white' : 'bg-slate-100 text-slate-600'
                          }`}
                        >
                          <IconComp className="w-4 h-4" />
                        </div>
                        <div className="flex-1 min-w-0">
                          <div className="flex items-center justify-between">
                            <span className="text-xs font-bold text-slate-900">{opt.label}</span>
                            <span
                              className={`text-[10px] font-bold px-2 py-0.5 rounded-full ${
                                isSelected ? 'bg-teal-200 text-teal-800' : 'bg-slate-100 text-slate-600'
                              }`}
                            >
                              {opt.tag}
                            </span>
                          </div>
                          <p className="text-[11px] text-slate-500 mt-0.5 line-clamp-1">{opt.desc}</p>
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>

              {/* 2. Rentang Tanggal */}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-2">
                  2. Pilih Rentang Waktu Transaksi:
                </label>
                <div className="flex flex-wrap gap-2 mb-3">
                  {[
                    { id: 'today', label: 'Hari Ini' },
                    { id: '7days', label: '7 Hari Terakhir' },
                    { id: '30days', label: '30 Hari Terakhir' },
                    { id: 'this_month', label: 'Bulan Ini' },
                    { id: 'custom', label: 'Kustom Tanggal' },
                  ].map((r) => (
                    <button
                      key={r.id}
                      type="button"
                      onClick={() => handleDateRangeChange(r.id as any)}
                      className={`px-3 py-1.5 rounded-xl text-xs font-bold transition-all ${
                        dateRange === r.id
                          ? 'bg-[#0D9488] text-white shadow-xs'
                          : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                      }`}
                    >
                      {r.label}
                    </button>
                  ))}
                </div>

                {/* Input Tanggal Kustom */}
                <div className="grid grid-cols-2 gap-3 bg-slate-50 p-3 rounded-2xl border border-slate-200">
                  <div>
                    <label className="block text-[11px] font-semibold text-slate-500 mb-1">Mulai Tanggal:</label>
                    <input
                      type="date"
                      value={startDate}
                      onChange={(e) => {
                        setStartDate(e.target.value);
                        setDateRange('custom');
                      }}
                      className="w-full text-xs p-2 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 font-medium"
                    />
                  </div>
                  <div>
                    <label className="block text-[11px] font-semibold text-slate-500 mb-1">Sampai Tanggal:</label>
                    <input
                      type="date"
                      value={endDate}
                      onChange={(e) => {
                        setEndDate(e.target.value);
                        setDateRange('custom');
                      }}
                      className="w-full text-xs p-2 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500 font-medium"
                    />
                  </div>
                </div>
              </div>

              {/* Informational Box */}
              <div className="bg-slate-50 border border-slate-200 rounded-2xl p-4 flex items-center space-x-3 text-xs text-slate-600">
                <ShieldCheck className="w-5 h-5 text-teal-600 shrink-0" />
                <div>
                  <span className="font-bold text-slate-800">Keamanan & Kecepatan Streaming:</span> Dokumen diunduh
                  langsung via *Stream Chunking* dengan memori minimal (&lt;10 MB) dan menyertakan tanda UTF-8 BOM agar
                  dapat langsung dibuka di Microsoft Excel, LibreOffice, atau Google Sheets tanpa teks acak.
                </div>
              </div>
            </>
          ) : (
            /* TAB RIWAYAT EKSPOR */
            <div className="space-y-3">
              <div className="flex items-center justify-between pb-2">
                <span className="text-xs font-bold text-slate-700">Daftar Dokumen yang Pernah Diunduh</span>
                <button
                  onClick={loadHistory}
                  className="p-1 rounded text-slate-500 hover:text-slate-800 hover:bg-slate-100"
                >
                  <RefreshCw className={`w-3.5 h-3.5 ${isLoadingHistory ? 'animate-spin' : ''}`} />
                </button>
              </div>

              {historyList.length === 0 ? (
                <div className="border border-dashed border-slate-200 rounded-2xl p-8 text-center text-xs text-slate-400">
                  Belum ada catatan riwayat ekspor laporan.
                </div>
              ) : (
                <div className="border border-slate-200 rounded-xl overflow-hidden">
                  <table className="w-full text-left text-xs border-collapse">
                    <thead>
                      <tr className="bg-slate-50 text-[10px] font-bold text-slate-600 uppercase border-b border-slate-200">
                        <th className="py-2.5 px-3">No. Ekspor</th>
                        <th className="py-2.5 px-3">Nama Berkas</th>
                        <th className="py-2.5 px-3">Format</th>
                        <th className="py-2.5 px-3">Status</th>
                        <th className="py-2.5 px-3">Waktu Buat</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {historyList.map((item) => (
                        <tr key={item.id} className="hover:bg-slate-50">
                          <td className="py-2 px-3 font-mono font-bold text-slate-800">{item.export_number}</td>
                          <td className="py-2 px-3 text-slate-700 font-medium truncate max-w-[200px]">
                            {item.file_path || 'Laporan SalamPOS'}
                          </td>
                          <td className="py-2 px-3 uppercase font-bold text-[10px] text-teal-800">{item.format}</td>
                          <td className="py-2 px-3">
                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                              {item.status}
                            </span>
                          </td>
                          <td className="py-2 px-3 text-slate-400 text-[11px]">{item.created_at?.slice(0, 16)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          )}
        </div>

        {/* Footer */}
        {activeTab === 'new_export' && (
          <div className="bg-slate-50 p-4 px-6 border-t border-slate-200 flex items-center justify-end space-x-3 shrink-0">
            <button
              onClick={onClose}
              disabled={isExporting}
              className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition-colors"
            >
              Batal
            </button>

            <button
              onClick={handleExecuteExport}
              disabled={isExporting}
              className="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 transition-colors shadow-sm flex items-center space-x-1.5 cursor-pointer"
            >
              <Download className={`w-4 h-4 ${isExporting ? 'animate-bounce' : ''}`} />
              <span>{isExporting ? 'Mengunduh Data...' : 'Mulai Ekspor Streaming (Download)'}</span>
            </button>
          </div>
        )}
      </div>
    </div>
  );
};
