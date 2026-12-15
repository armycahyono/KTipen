import React, { useState } from 'react';
import {
  Download,
  Upload,
  FileSpreadsheet,
  AlertCircle,
  CheckCircle2,
  X,
  Loader2,
  AlertTriangle,
} from 'lucide-react';
import {
  importExportService,
  type DuplicateMode,
  type ImportExecuteSummary,
  type ImportExportEntity,
  type ImportPreviewResult,
} from '../../services/api/importExportService';

interface DataImportExportModalProps {
  isOpen: boolean;
  onClose: () => void;
  entity: ImportExportEntity;
  title: string;
  warehouseId?: number | null;
  exportFilters?: { q?: string; warehouse_id?: number; branch_id?: number };
  onImportCompleted?: () => void;
}

const ENTITY_LABELS: Record<ImportExportEntity, string> = {
  products: 'Produk',
  categories: 'Kategori',
  variants: 'Varian Produk',
  customers: 'Pelanggan',
  suppliers: 'Pemasok (Supplier)',
  opening_stock: 'Persediaan Awal',
  customer_price_lists: 'Daftar Harga Pelanggan',
};

export const DataImportExportModal: React.FC<DataImportExportModalProps> = ({
  isOpen,
  onClose,
  entity,
  title,
  warehouseId,
  exportFilters,
  onImportCompleted,
}) => {
  const [activeTab, setActiveTab] = useState<'import' | 'export'>('import');
  const [file, setFile] = useState<File | null>(null);
  const [duplicateMode, setDuplicateMode] = useState<DuplicateMode>('skip');
  const [preview, setPreview] = useState<ImportPreviewResult | null>(null);
  const [summary, setSummary] = useState<ImportExecuteSummary | null>(null);
  const [loading, setLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  if (!isOpen) return null;

  const entityLabel = ENTITY_LABELS[entity] || entity;

  const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const selected = e.target.files?.[0] || null;
    setFile(selected);
    setPreview(null);
    setSummary(null);
    setErrorMsg(null);
  };

  const handleDownloadTemplate = async () => {
    setLoading(true);
    setErrorMsg(null);
    try {
      await importExportService.downloadTemplate(entity);
    } catch (err: any) {
      setErrorMsg(err?.message || 'Gagal mengunduh template CSV.');
    } finally {
      setLoading(false);
    }
  };

  const handlePreview = async () => {
    if (!file) {
      setErrorMsg('Pilih file CSV terlebih dahulu.');
      return;
    }
    setLoading(true);
    setErrorMsg(null);
    setSummary(null);
    try {
      const res = await importExportService.previewImport(entity, file, duplicateMode);
      setPreview(res);
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal memproses pratinjau CSV.');
    } finally {
      setLoading(false);
    }
  };

  const handleExecute = async () => {
    if (!file) return;
    setLoading(true);
    setErrorMsg(null);
    try {
      const res = await importExportService.executeImport(entity, file, duplicateMode, warehouseId);
      setSummary(res);
      if (onImportCompleted) {
        onImportCompleted();
      }
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal menjalankan import data.');
    } finally {
      setLoading(false);
    }
  };

  const handleExport = async () => {
    setLoading(true);
    setErrorMsg(null);
    try {
      await importExportService.exportCsv(entity, exportFilters);
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal mengekspor data CSV.');
    } finally {
      setLoading(false);
    }
  };

  const activeErrors = summary?.errors?.length ? summary.errors : preview?.errors || [];

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4">
      <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
        {/* Header */}
        <div className="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/70">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center">
              <FileSpreadsheet size={20} />
            </div>
            <div>
              <h3 className="text-base font-bold text-slate-900">{title}</h3>
              <p className="text-xs text-slate-500">Import & Export CSV — {entityLabel}</p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-2 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors"
          >
            <X size={18} />
          </button>
        </div>

        {/* Tabs */}
        <div className="flex border-b border-slate-200 px-6 bg-white">
          <button
            type="button"
            onClick={() => {
              setActiveTab('import');
              setErrorMsg(null);
            }}
            className={`px-4 py-3 text-sm font-semibold border-b-2 transition-colors flex items-center gap-2 ${
              activeTab === 'import'
                ? 'border-teal-600 text-teal-700'
                : 'border-transparent text-slate-500 hover:text-slate-700'
            }`}
          >
            <Upload size={15} /> Import Data
          </button>
          <button
            type="button"
            onClick={() => {
              setActiveTab('export');
              setErrorMsg(null);
            }}
            className={`px-4 py-3 text-sm font-semibold border-b-2 transition-colors flex items-center gap-2 ${
              activeTab === 'export'
                ? 'border-teal-600 text-teal-700'
                : 'border-transparent text-slate-500 hover:text-slate-700'
            }`}
          >
            <Download size={15} /> Export Data
          </button>
        </div>

        {/* Body */}
        <div className="p-6 overflow-y-auto space-y-5 flex-1">
          {errorMsg && (
            <div className="flex items-start gap-2.5 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
              <AlertCircle size={18} className="shrink-0 mt-0.5" />
              <span>{errorMsg}</span>
            </div>
          )}

          {activeTab === 'import' ? (
            <>
              <div className="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-teal-50/70 border border-teal-100">
                <div>
                  <p className="text-sm font-semibold text-teal-900">1. Unduh Template CSV Resmi</p>
                  <p className="text-xs text-teal-700 mt-0.5">
                    Gunakan template agar urutan kolom dan format data sesuai standar SalamPOS.
                  </p>
                </div>
                <button
                  type="button"
                  onClick={handleDownloadTemplate}
                  disabled={loading}
                  className="px-3.5 py-2 rounded-lg bg-white border border-teal-200 text-teal-700 hover:bg-teal-50 text-xs font-semibold flex items-center gap-1.5 shadow-sm disabled:opacity-50"
                >
                  <Download size={14} /> Unduh Template
                </button>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    2. Pilih File CSV (Maks. 5 MB)
                  </label>
                  <input
                    type="file"
                    accept=".csv,text/csv"
                    onChange={handleFileChange}
                    className="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-teal-50 file:text-teal-700 hover:file:bg-teal-100 border border-slate-200 rounded-xl p-1.5"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Perilaku Data Duplikat
                  </label>
                  <select
                    value={duplicateMode}
                    onChange={(e) => {
                      setDuplicateMode(e.target.value as DuplicateMode);
                      setPreview(null);
                    }}
                    className="w-full px-3 py-2.5 text-sm border border-slate-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600"
                  >
                    <option value="skip">Skip (Lewati data yang sudah ada)</option>
                    <option value="update">Update (Perbarui data yang ada)</option>
                    <option value="reject">Reject (Tolak baris jika duplikat)</option>
                  </select>
                </div>
              </div>

              {preview && !summary && (
                <div className="space-y-3 border border-slate-200 rounded-xl p-4 bg-slate-50/50">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <h4 className="text-sm font-bold text-slate-800">Hasil Pratinjau</h4>
                    <div className="flex items-center gap-2 text-xs font-semibold tabular-nums">
                      <span className="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700">
                        Total: {preview.total_rows.toLocaleString('id-ID')}
                      </span>
                      <span className="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700">
                        Valid: {preview.valid_count.toLocaleString('id-ID')}
                      </span>
                      <span className="px-2.5 py-1 rounded-full bg-rose-100 text-rose-700">
                        Error: {preview.invalid_count.toLocaleString('id-ID')}
                      </span>
                    </div>
                  </div>

                  {preview.rows_preview.length > 0 && (
                    <div className="overflow-x-auto max-h-48 border border-slate-200 rounded-lg bg-white">
                      <table className="w-full text-xs text-left">
                        <thead className="bg-slate-50 border-b border-slate-200 text-slate-600">
                          <tr>
                            <th className="px-3 py-2 font-semibold">Baris</th>
                            <th className="px-3 py-2 font-semibold">Status</th>
                            <th className="px-3 py-2 font-semibold">Ringkasan Data</th>
                            <th className="px-3 py-2 font-semibold">Catatan</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                          {preview.rows_preview.slice(0, 15).map((item) => (
                            <tr key={item.row}>
                              <td className="px-3 py-2 tabular-nums font-medium">{item.row}</td>
                              <td className="px-3 py-2">
                                {item.valid ? (
                                  <span className="text-emerald-600 font-semibold">Valid</span>
                                ) : (
                                  <span className="text-rose-600 font-semibold">Gagal</span>
                                )}
                              </td>
                              <td className="px-3 py-2 text-slate-600 truncate max-w-[220px]">
                                {Object.values(item.data).slice(0, 3).join(' • ')}
                              </td>
                              <td className="px-3 py-2 text-rose-600">{item.error || '-'}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                </div>
              )}

              {summary && (
                <div className="p-4 rounded-xl border border-emerald-200 bg-emerald-50/70 space-y-3">
                  <div className="flex items-center gap-2 text-emerald-800 font-bold text-sm">
                    <CheckCircle2 size={18} /> Import Selesai Diproses
                  </div>
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center tabular-nums">
                    <div className="bg-white rounded-lg p-2.5 border border-emerald-100">
                      <div className="text-[11px] text-slate-500">Berhasil Baru</div>
                      <div className="text-base font-bold text-emerald-700">
                        {summary.created.toLocaleString('id-ID')}
                      </div>
                    </div>
                    <div className="bg-white rounded-lg p-2.5 border border-emerald-100">
                      <div className="text-[11px] text-slate-500">Diperbarui</div>
                      <div className="text-base font-bold text-teal-700">
                        {summary.updated.toLocaleString('id-ID')}
                      </div>
                    </div>
                    <div className="bg-white rounded-lg p-2.5 border border-emerald-100">
                      <div className="text-[11px] text-slate-500">Dilewati</div>
                      <div className="text-base font-bold text-amber-600">
                        {summary.skipped.toLocaleString('id-ID')}
                      </div>
                    </div>
                    <div className="bg-white rounded-lg p-2.5 border border-emerald-100">
                      <div className="text-[11px] text-slate-500">Gagal</div>
                      <div className="text-base font-bold text-rose-600">
                        {summary.failed.toLocaleString('id-ID')}
                      </div>
                    </div>
                  </div>
                </div>
              )}

              {activeErrors.length > 0 && (
                <div className="flex items-center justify-between p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
                  <div className="flex items-center gap-2">
                    <AlertTriangle size={16} className="shrink-0" />
                    <span>Terdapat {activeErrors.length} baris yang memiliki kesalahan validasi.</span>
                  </div>
                  <button
                    type="button"
                    onClick={() => importExportService.downloadErrorReport(entity, activeErrors)}
                    className="px-3 py-1.5 rounded-lg bg-white border border-amber-300 text-amber-900 font-semibold hover:bg-amber-100"
                  >
                    Unduh Laporan Error
                  </button>
                </div>
              )}
            </>
          ) : (
            <div className="p-5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-4">
              <div>
                <h4 className="text-sm font-bold text-slate-800">Export Data {entityLabel}</h4>
                <p className="text-xs text-slate-600 mt-1">
                  File CSV diekspor menggunakan streaming untuk mendukung data besar, terisolasi per tenant, dan
                  dilindungi dari formula injection.
                </p>
              </div>
              <button
                type="button"
                onClick={handleExport}
                disabled={loading}
                className="px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold flex items-center gap-2 shadow-sm disabled:opacity-50"
              >
                {loading ? <Loader2 size={16} className="animate-spin" /> : <Download size={16} />}
                Unduh CSV {entityLabel}
              </button>
            </div>
          )}
        </div>

        {/* Footer */}
        <div className="px-6 py-4 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-3">
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 text-sm font-semibold"
          >
            Tutup
          </button>
          {activeTab === 'import' && (
            <>
              <button
                type="button"
                onClick={handlePreview}
                disabled={!file || loading}
                className="px-4 py-2 rounded-xl border border-teal-600 text-teal-700 hover:bg-teal-50 text-sm font-semibold disabled:opacity-50 flex items-center gap-2"
              >
                {loading && !preview ? <Loader2 size={15} className="animate-spin" /> : null}
                Pratinjau Data
              </button>
              <button
                type="button"
                onClick={handleExecute}
                disabled={!file || !preview || preview.valid_count === 0 || loading}
                className="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold disabled:opacity-50 flex items-center gap-2 shadow-sm"
              >
                {loading && preview ? <Loader2 size={15} className="animate-spin" /> : <Upload size={15} />}
                Jalankan Import
              </button>
            </>
          )}
        </div>
      </div>
    </div>
  );
};
