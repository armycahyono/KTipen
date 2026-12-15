import React, { useEffect, useState } from 'react';
import { crmService } from '../../services/api/crmService';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import {
  UserCheck,
  MapPin,
  Phone,
  Mail,
  FileText,
  CheckCircle2,
  XCircle,
  Eye,
  X,
  Loader2,
  Clock,
  ShieldAlert,
} from 'lucide-react';

interface ResellerApplicationsPanelProps {
  defaultCreditLimit: number;
  defaultPaymentTerms: number;
  onApprovedOrRejected: (message: string) => void;
  onPendingCountChange?: (count: number) => void;
}

export const ResellerApplicationsPanel: React.FC<ResellerApplicationsPanelProps> = ({
  defaultCreditLimit,
  defaultPaymentTerms,
  onApprovedOrRejected,
  onPendingCountChange,
}) => {
  const [statusTab, setStatusTab] = useState<'pending' | 'rejected'>('pending');
  const [applications, setApplications] = useState<any[]>([]);
  const [isLoading, setIsLoading] = useState(false);

  // Review Modal state
  const [selectedApp, setSelectedApp] = useState<any | null>(null);
  const [approveLimit, setApproveLimit] = useState<number>(defaultCreditLimit);
  const [approveTerms, setApproveTerms] = useState<number>(defaultPaymentTerms);
  const [rejectReason, setRejectReason] = useState<string>('');
  const [isProcessing, setIsProcessing] = useState(false);
  const [photos, setPhotos] = useState<{
    id_card: string | null;
    selfie: string | null;
    store: string | null;
  }>({ id_card: null, selfie: null, store: null });
  const [loadingPhotos, setLoadingPhotos] = useState(false);

  const loadApplications = async () => {
    setIsLoading(true);
    try {
      const list = await crmService.getCustomers(undefined, statusTab);
      const safeList = Array.isArray(list) ? list : [];
      setApplications(safeList);
      if (statusTab === 'pending' && onPendingCountChange) {
        onPendingCountChange(safeList.length);
      }
    } catch {
      setApplications([]);
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    loadApplications();
  }, [statusTab]);

  const openReviewModal = async (app: any) => {
    setSelectedApp(app);
    setApproveLimit(defaultCreditLimit);
    setApproveTerms(defaultPaymentTerms);
    setRejectReason('');
    setPhotos({ id_card: null, selfie: null, store: null });
    setLoadingPhotos(true);

    try {
      const [idCardUrl, selfieUrl, storeUrl] = await Promise.all([
        app.id_card_photo_path ? crmService.getKycPhotoBlobUrl(app.id, 'id_card') : null,
        app.selfie_photo_path ? crmService.getKycPhotoBlobUrl(app.id, 'selfie') : null,
        app.store_photo_path ? crmService.getKycPhotoBlobUrl(app.id, 'store') : null,
      ]);
      setPhotos({ id_card: idCardUrl, selfie: selfieUrl, store: storeUrl });
    } finally {
      setLoadingPhotos(false);
    }
  };

  const closeReviewModal = () => {
    if (photos.id_card) URL.revokeObjectURL(photos.id_card);
    if (photos.selfie) URL.revokeObjectURL(photos.selfie);
    if (photos.store) URL.revokeObjectURL(photos.store);
    setSelectedApp(null);
  };

  const handleApprove = async () => {
    if (!selectedApp || isProcessing) return;
    setIsProcessing(true);
    try {
      await crmService.approveReseller(selectedApp.id, {
        credit_limit: approveLimit,
        payment_term_days: approveTerms,
      });
      closeReviewModal();
      await loadApplications();
      onApprovedOrRejected(
        `Pengajuan Reseller "${selectedApp.business_name || selectedApp.name}" berhasil disetujui.`
      );
    } catch (err: any) {
      alert(err?.response?.data?.message || 'Gagal menyetujui pengajuan reseller.');
    } finally {
      setIsProcessing(false);
    }
  };

  const handleReject = async () => {
    if (!selectedApp || isProcessing) return;
    if (!rejectReason.trim()) {
      alert('Harap isi alasan penolakan pengajuan reseller.');
      return;
    }
    setIsProcessing(true);
    try {
      await crmService.rejectReseller(selectedApp.id, rejectReason.trim());
      closeReviewModal();
      await loadApplications();
      onApprovedOrRejected(
        `Pengajuan Reseller "${selectedApp.business_name || selectedApp.name}" telah ditolak.`
      );
    } catch (err: any) {
      alert(err?.response?.data?.message || 'Gagal menolak pengajuan reseller.');
    } finally {
      setIsProcessing(false);
    }
  };

  return (
    <div className="space-y-4 animate-fade-in">
      <div className="bg-white p-4 rounded-3xl border border-slate-200 shadow-xs flex flex-wrap items-center justify-between gap-3">
        <div className="flex bg-slate-100 p-1 rounded-2xl border border-slate-200">
          <button
            type="button"
            onClick={() => setStatusTab('pending')}
            className={`px-3.5 py-1.5 text-xs font-bold rounded-xl transition-all cursor-pointer flex items-center gap-1.5 ${
              statusTab === 'pending'
                ? 'bg-white text-amber-800 shadow-xs font-extrabold'
                : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            <Clock className="w-3.5 h-3.5" />
            <span>Menunggu Verifikasi</span>
          </button>
          <button
            type="button"
            onClick={() => setStatusTab('rejected')}
            className={`px-3.5 py-1.5 text-xs font-bold rounded-xl transition-all cursor-pointer flex items-center gap-1.5 ${
              statusTab === 'rejected'
                ? 'bg-white text-rose-800 shadow-xs font-extrabold'
                : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            <XCircle className="w-3.5 h-3.5" />
            <span>Ditolak</span>
          </button>
        </div>
        <p className="text-xs text-slate-500">
          Calon reseller dari tautan publik harus diverifikasi dokumen KYC-nya sebelum aktif di kasir.
        </p>
      </div>

      <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        {isLoading ? (
          <div className="py-12 text-center text-slate-400">
            <Loader2 className="w-7 h-7 animate-spin mx-auto mb-2 text-[#0D9488]" />
            <p className="text-xs font-medium">Memuat daftar pengajuan reseller...</p>
          </div>
        ) : applications.length === 0 ? (
          <div className="py-12 text-center text-slate-400 space-y-1">
            <UserCheck className="w-8 h-8 mx-auto text-slate-300" />
            <p className="text-xs font-semibold text-slate-500">
              {statusTab === 'pending'
                ? 'Belum ada pengajuan reseller yang menunggu verifikasi.'
                : 'Tidak ada pengajuan reseller yang ditolak.'}
            </p>
          </div>
        ) : (
          <div className="divide-y divide-slate-100">
            {applications.map((app) => {
              const addr = Array.isArray(app.addresses) && app.addresses[0] ? app.addresses[0] : null;
              return (
                <div
                  key={app.id}
                  className="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition-colors"
                >
                  <div className="space-y-1 min-w-0">
                    <div className="flex items-center gap-2 flex-wrap">
                      <span className="font-mono text-[11px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                        {app.customer_code}
                      </span>
                      <h3 className="text-sm font-black text-slate-900">
                        {app.business_name || app.name}
                      </h3>
                      <span className="text-xs text-slate-500">• Pemilik: {app.name}</span>
                    </div>
                    <div className="flex flex-wrap items-center gap-3 text-xs text-slate-600">
                      <span className="inline-flex items-center gap-1 tabular-nums">
                        <Phone className="w-3.5 h-3.5 text-[#0D9488]" />
                        {app.phone || '-'}
                      </span>
                      {app.identity_number && (
                        <span className="inline-flex items-center gap-1 tabular-nums">
                          <FileText className="w-3.5 h-3.5 text-slate-400" />
                          NIK: {app.identity_number}
                        </span>
                      )}
                      {addr && (
                        <span className="inline-flex items-center gap-1">
                          <MapPin className="w-3.5 h-3.5 text-slate-400" />
                          {addr.city}, {addr.province}
                        </span>
                      )}
                    </div>
                    {statusTab === 'rejected' && app.rejection_reason && (
                      <p className="text-[11px] text-rose-700 font-semibold">
                        Alasan penolakan: {app.rejection_reason}
                      </p>
                    )}
                  </div>

                  <button
                    type="button"
                    onClick={() => openReviewModal(app)}
                    className="self-start sm:self-center px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-xs cursor-pointer shrink-0"
                  >
                    <Eye className="w-4 h-4" />
                    <span>{statusTab === 'pending' ? 'Tinjau & Verifikasi' : 'Lihat Detail'}</span>
                  </button>
                </div>
              );
            })}
          </div>
        )}
      </div>

      {/* Modal Review Pengajuan & KYC */}
      {selectedApp && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col border border-slate-100">
            <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50 shrink-0">
              <div>
                <h3 className="text-base font-black text-slate-900">
                  Verifikasi Pengajuan Reseller
                </h3>
                <p className="text-xs text-slate-500">
                  {selectedApp.business_name || selectedApp.name} ({selectedApp.customer_code})
                </p>
              </div>
              <button
                type="button"
                onClick={closeReviewModal}
                className="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-6 overflow-y-auto space-y-5 flex-1">
              {/* Info Identitas & Alamat */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 bg-slate-50 rounded-2xl border border-slate-200 text-xs">
                <div className="space-y-1.5">
                  <p className="text-[11px] font-black uppercase text-slate-400">Identitas</p>
                  <p><strong>Nama Pemilik:</strong> {selectedApp.name}</p>
                  <p><strong>Nama Usaha:</strong> {selectedApp.business_name || '-'}</p>
                  <p className="tabular-nums"><strong>No. WA/HP:</strong> {selectedApp.phone || '-'}</p>
                  <p className="tabular-nums"><strong>NIK (KTP):</strong> {selectedApp.identity_number || '-'}</p>
                  {selectedApp.email && (
                    <p className="inline-flex items-center gap-1">
                      <Mail className="w-3 h-3 text-slate-400" />
                      {selectedApp.email}
                    </p>
                  )}
                </div>

                <div className="space-y-1.5">
                  <p className="text-[11px] font-black uppercase text-slate-400">Alamat Lengkap</p>
                  {Array.isArray(selectedApp.addresses) && selectedApp.addresses[0] ? (
                    <>
                      <p>{selectedApp.addresses[0].address}</p>
                      <p>
                        {[
                          selectedApp.addresses[0].village,
                          selectedApp.addresses[0].district,
                          selectedApp.addresses[0].city,
                          selectedApp.addresses[0].province,
                        ]
                          .filter(Boolean)
                          .join(', ')}
                      </p>
                      {selectedApp.addresses[0].postal_code && (
                        <p className="tabular-nums">Kode Pos: {selectedApp.addresses[0].postal_code}</p>
                      )}
                    </>
                  ) : (
                    <p className="text-slate-400 italic">Alamat tidak tersedia</p>
                  )}
                </div>
              </div>

              {/* Foto KYC */}
              <div className="space-y-2">
                <p className="text-xs font-black text-slate-800">Dokumen Verifikasi (KYC)</p>
                {loadingPhotos ? (
                  <div className="py-6 text-center text-xs text-slate-400">
                    <Loader2 className="w-5 h-5 animate-spin mx-auto mb-1 text-[#0D9488]" />
                    Memuat dokumen foto aman...
                  </div>
                ) : (
                  <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div className="p-2 bg-slate-50 rounded-2xl border border-slate-200 text-center">
                      {photos.id_card ? (
                        <a href={photos.id_card} target="_blank" rel="noreferrer">
                          <img
                            src={photos.id_card}
                            alt="Foto KTP"
                            className="w-full h-32 object-cover rounded-xl mb-1.5"
                          />
                        </a>
                      ) : (
                        <div className="h-32 flex items-center justify-center text-[11px] text-slate-400">
                          Tidak ada foto
                        </div>
                      )}
                      <span className="text-[11px] font-bold text-slate-700">Foto KTP</span>
                    </div>

                    <div className="p-2 bg-slate-50 rounded-2xl border border-slate-200 text-center">
                      {photos.selfie ? (
                        <a href={photos.selfie} target="_blank" rel="noreferrer">
                          <img
                            src={photos.selfie}
                            alt="Foto Selfie"
                            className="w-full h-32 object-cover rounded-xl mb-1.5"
                          />
                        </a>
                      ) : (
                        <div className="h-32 flex items-center justify-center text-[11px] text-slate-400">
                          Tidak ada foto
                        </div>
                      )}
                      <span className="text-[11px] font-bold text-slate-700">Foto Diri + KTP</span>
                    </div>

                    <div className="p-2 bg-slate-50 rounded-2xl border border-slate-200 text-center">
                      {photos.store ? (
                        <a href={photos.store} target="_blank" rel="noreferrer">
                          <img
                            src={photos.store}
                            alt="Foto Toko"
                            className="w-full h-32 object-cover rounded-xl mb-1.5"
                          />
                        </a>
                      ) : (
                        <div className="h-32 flex items-center justify-center text-[11px] text-slate-400">
                          Opsional (kosong)
                        </div>
                      )}
                      <span className="text-[11px] font-bold text-slate-700">Foto Toko</span>
                    </div>
                  </div>
                )}
              </div>

              {/* Aksi Persetujuan (hanya jika pending) */}
              {selectedApp.verification_status === 'pending' && (
                <div className="space-y-4 pt-2 border-t border-slate-200">
                  <div className="p-4 bg-teal-50/70 border border-teal-200 rounded-2xl space-y-3">
                    <h4 className="text-xs font-black text-teal-900">
                      Setujui &amp; Tetapkan Fasilitas Kredit
                    </h4>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                      <div>
                        <label className="block text-[11px] font-bold text-slate-700 mb-1">
                          Plafon Kredit (Rp)
                        </label>
                        <FormattedNumberInput
                          min={0}
                          value={approveLimit}
                          onChange={setApproveLimit}
                          className="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black outline-none focus:ring-2 focus:ring-[#0D9488]"
                        />
                      </div>
                      <div>
                        <label className="block text-[11px] font-bold text-slate-700 mb-1">
                          Jatuh Tempo (Hari)
                        </label>
                        <select
                          value={approveTerms}
                          onChange={(e) => setApproveTerms(Number(e.target.value))}
                          className="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold outline-none focus:ring-2 focus:ring-[#0D9488]"
                        >
                          <option value={7}>7 Hari</option>
                          <option value={14}>14 Hari</option>
                          <option value={30}>30 Hari</option>
                          <option value={45}>45 Hari</option>
                          <option value={60}>60 Hari</option>
                        </select>
                      </div>
                    </div>
                    <button
                      type="button"
                      disabled={isProcessing}
                      onClick={handleApprove}
                      className="w-full py-2.5 bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-60 text-white rounded-xl text-xs font-extrabold flex items-center justify-center gap-1.5 cursor-pointer"
                    >
                      <CheckCircle2 className="w-4 h-4" />
                      <span>Setujui &amp; Aktifkan Reseller</span>
                    </button>
                  </div>

                  <div className="p-4 bg-rose-50/60 border border-rose-200 rounded-2xl space-y-2.5">
                    <h4 className="text-xs font-black text-rose-900 flex items-center gap-1.5">
                      <ShieldAlert className="w-4 h-4 text-rose-600" />
                      <span>Atau Tolak Pengajuan</span>
                    </h4>
                    <input
                      type="text"
                      value={rejectReason}
                      onChange={(e) => setRejectReason(e.target.value)}
                      placeholder="Tuliskan alasan penolakan (mis: Foto KTP buram / di luar area)..."
                      className="w-full px-3 py-2 bg-white border border-rose-200 rounded-xl text-xs outline-none focus:ring-2 focus:ring-rose-400"
                    />
                    <button
                      type="button"
                      disabled={isProcessing}
                      onClick={handleReject}
                      className="px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-60 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 cursor-pointer"
                    >
                      <XCircle className="w-4 h-4" />
                      <span>Tolak Pengajuan</span>
                    </button>
                  </div>
                </div>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
