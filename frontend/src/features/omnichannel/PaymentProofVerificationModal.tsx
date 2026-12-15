import React, { useEffect, useState } from 'react';
import {
  CheckCircle2,
  Clock,
  ExternalLink,
  FileCheck2,
  Lock,
  X,
  XCircle,
} from 'lucide-react';
import {
  omnichannelService,
  type OmnichannelOrder,
  type SalesOrderPaymentProofInfo,
} from '../../services/api/omnichannelService';
import type { ApiPaymentMethod } from '../../services/api/posService';

interface PaymentProofVerificationModalProps {
  order: OmnichannelOrder;
  paymentMethods: ApiPaymentMethod[];
  canVerify: boolean;
  onClose: () => void;
  onActionCompleted: (message: string) => void;
  onError: (message: string) => void;
}

const PROOF_STATUS_META: Record<string, { label: string; cls: string }> = {
  pending: {
    label: 'Menunggu Verifikasi',
    cls: 'bg-sky-50 text-sky-800 border-sky-200',
  },
  verified: {
    label: 'Disetujui',
    cls: 'bg-emerald-50 text-emerald-800 border-emerald-200',
  },
  rejected: {
    label: 'Ditolak',
    cls: 'bg-rose-50 text-rose-800 border-rose-200',
  },
};

export const PaymentProofVerificationModal: React.FC<PaymentProofVerificationModalProps> = ({
  order,
  paymentMethods,
  canVerify,
  onClose,
  onActionCompleted,
  onError,
}) => {
  const [proofs, setProofs] = useState<SalesOrderPaymentProofInfo[]>(order.payment_proofs || []);
  const [liveOrder, setLiveOrder] = useState<OmnichannelOrder>(order);
  const [isLoading, setIsLoading] = useState(true);
  const [isProcessing, setIsProcessing] = useState(false);
  const [selectedPaymentMethodId, setSelectedPaymentMethodId] = useState<string>('');
  const [rejectingProofId, setRejectingProofId] = useState<number | null>(null);
  const [rejectionReason, setRejectionReason] = useState('');
  const [openingFileId, setOpeningFileId] = useState<number | null>(null);

  const formatRupiah = (val: number) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

  const loadProofs = async () => {
    setIsLoading(true);
    try {
      const res = await omnichannelService.getOrderPaymentProofs(order.id);
      setLiveOrder(res.order || order);
      setProofs(Array.isArray(res.proofs) ? res.proofs : []);
    } catch (err: any) {
      onError(err?.message || 'Gagal memuat riwayat bukti pembayaran.');
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    loadProofs();
  }, [order.id]);

  const handleOpenFile = async (proof: SalesOrderPaymentProofInfo) => {
    setOpeningFileId(proof.id);
    try {
      const blob = await omnichannelService.fetchOrderPaymentProofBlob(order.id, proof.id);
      const url = URL.createObjectURL(blob);
      window.open(url, '_blank', 'noopener,noreferrer');
      window.setTimeout(() => URL.revokeObjectURL(url), 60000);
    } catch (err: any) {
      onError(err?.message || 'Gagal membuka file bukti pembayaran.');
    } finally {
      setOpeningFileId(null);
    }
  };

  const handleApprove = async (proof: SalesOrderPaymentProofInfo) => {
    setIsProcessing(true);
    try {
      await omnichannelService.approveOrderPaymentProof(order.id, proof.id, {
        ...(selectedPaymentMethodId ? { payment_method_id: Number(selectedPaymentMethodId) } : {}),
      });
      onActionCompleted(`Bukti pembayaran untuk ${order.order_number} disetujui dan pesanan dikonfirmasi.`);
      onClose();
    } catch (err: any) {
      onError(err?.message || 'Gagal menyetujui bukti pembayaran.');
    } finally {
      setIsProcessing(false);
    }
  };

  const handleRejectSubmit = async (proofId: number) => {
    if (rejectionReason.trim().length < 3) {
      onError('Alasan penolakan minimal 3 karakter.');
      return;
    }
    setIsProcessing(true);
    try {
      await omnichannelService.rejectOrderPaymentProof(order.id, proofId, rejectionReason.trim());
      setRejectingProofId(null);
      setRejectionReason('');
      await loadProofs();
      onActionCompleted(`Bukti pembayaran pada ${order.order_number} ditolak. Pelanggan dapat mengunggah ulang.`);
    } catch (err: any) {
      onError(err?.message || 'Gagal menolak bukti pembayaran.');
    } finally {
      setIsProcessing(false);
    }
  };

  const latestProofId = proofs.length > 0 ? Math.max(...proofs.map((p) => p.id)) : 0;

  return (
    <div
      className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
      onClick={onClose}
      role="dialog"
      aria-modal="true"
      aria-label={`Verifikasi Bukti Pembayaran ${order.order_number}`}
    >
      <div
        className="bg-white rounded-3xl shadow-2xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-100"
        onClick={(e) => e.stopPropagation()}
      >
        {/* Header */}
        <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
          <div className="flex items-center gap-3">
            <FileCheck2 className="w-5 h-5" />
            <div>
              <h3 className="text-base font-black tracking-tight tabular-nums">
                Verifikasi Bukti Bayar &mdash; {liveOrder.order_number}
              </h3>
              <p className="text-xs text-teal-100 tabular-nums">
                {liveOrder.customer_name} &middot; Total {formatRupiah(liveOrder.grand_total)}
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-2 rounded-full hover:bg-white/20 cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto p-5 space-y-4">
          {!canVerify && (
            <div className="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800 flex items-center gap-2">
              <Lock className="w-4 h-4 shrink-0" />
              <span>Akses verifikasi bukti pembayaran hanya tersedia untuk Pemilik, Admin, Supervisor, atau Finance.</span>
            </div>
          )}

          {isLoading ? (
            <div className="py-10 text-center text-xs font-semibold text-slate-500">
              Memuat riwayat bukti pembayaran...
            </div>
          ) : proofs.length === 0 ? (
            <div className="py-10 text-center text-xs text-slate-500">
              Belum ada bukti pembayaran yang diunggah untuk pesanan ini.
            </div>
          ) : (
            <div className="space-y-3">
              {proofs.map((proof) => {
                const statusMeta = PROOF_STATUS_META[proof.verification_status] || PROOF_STATUS_META.pending;
                const isLatest = proof.id === latestProofId;
                const canActOnThisProof =
                  canVerify &&
                  isLatest &&
                  proof.verification_status === 'pending' &&
                  liveOrder.status === 'pending' &&
                  liveOrder.payment_status !== 'paid';

                return (
                  <div
                    key={proof.id}
                    className={`p-4 rounded-2xl border space-y-3 ${
                      isLatest ? 'bg-slate-50 border-slate-200' : 'bg-white border-slate-200 opacity-85'
                    }`}
                  >
                    <div className="flex flex-wrap items-start justify-between gap-2">
                      <div className="space-y-0.5">
                        <div className="flex items-center gap-2">
                          <span className="text-xs font-black text-slate-900">
                            {proof.sender_name}
                          </span>
                          {proof.sender_bank && (
                            <span className="text-[11px] font-bold text-slate-500">
                              ({proof.sender_bank})
                            </span>
                          )}
                          <span
                            className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border ${statusMeta.cls}`}
                          >
                            {statusMeta.label}
                          </span>
                          {!isLatest && proof.verification_status === 'pending' && (
                            <span className="text-[10px] font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded-full border border-amber-200">
                              Digantikan bukti baru
                            </span>
                          )}
                        </div>
                        <div className="text-[11px] text-slate-500 tabular-nums flex items-center gap-1.5">
                          <Clock className="w-3 h-3" />
                          <span>Diunggah: {new Date(proof.created_at).toLocaleString('id-ID')}</span>
                          {proof.transfer_amount !== null && proof.transfer_amount !== undefined && (
                            <span>&middot; Nominal: <strong>{formatRupiah(proof.transfer_amount)}</strong></span>
                          )}
                        </div>
                      </div>

                      {canVerify && (
                        <button
                          type="button"
                          disabled={openingFileId === proof.id}
                          onClick={() => handleOpenFile(proof)}
                          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-xs font-bold text-[#0F766E] cursor-pointer disabled:opacity-50"
                        >
                          <ExternalLink className="w-3.5 h-3.5" />
                          <span>{openingFileId === proof.id ? 'Membuka...' : 'Lihat / Unduh Bukti'}</span>
                        </button>
                      )}
                    </div>

                    {proof.notes && (
                      <div className="text-xs text-slate-600 bg-white px-3 py-2 rounded-xl border border-slate-200">
                        Catatan pembeli: {proof.notes}
                      </div>
                    )}

                    {(proof.verified_at || proof.verified_by_user?.name || proof.rejection_reason) && (
                      <div className="text-[11px] text-slate-600 space-y-0.5 pt-1 border-t border-slate-200/70">
                        {proof.verified_by_user?.name && (
                          <div>
                            Petugas verifikasi: <strong>{proof.verified_by_user.name}</strong>
                            {proof.verified_at ? ` (${new Date(proof.verified_at).toLocaleString('id-ID')})` : ''}
                          </div>
                        )}
                        {proof.rejection_reason && (
                          <div className="text-rose-700 font-semibold">
                            Alasan penolakan: {proof.rejection_reason}
                          </div>
                        )}
                      </div>
                    )}

                    {canActOnThisProof && (
                      <div className="pt-2 border-t border-slate-200 space-y-3">
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5 items-end">
                          <div>
                            <label className="block text-[11px] font-bold text-slate-600 mb-1">
                              Metode Pembayaran Non-Tunai (Bank / QRIS / E-Wallet)
                            </label>
                            <select
                              value={selectedPaymentMethodId}
                              onChange={(e) => setSelectedPaymentMethodId(e.target.value)}
                              className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800"
                            >
                              <option value="">Otomatis (Akun Non-Tunai / Bank)</option>
                              {paymentMethods
                                .filter((pm) => !pm.is_cash)
                                .map((pm) => (
                                  <option key={pm.id} value={pm.id}>
                                    {pm.name}
                                  </option>
                                ))}
                            </select>
                          </div>

                          <div className="flex items-center gap-2 justify-end">
                            <button
                              type="button"
                              disabled={isProcessing}
                              onClick={() => handleApprove(proof)}
                              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                            >
                              <CheckCircle2 className="w-3.5 h-3.5" />
                              <span>{isProcessing ? 'Memproses...' : 'Setujui & Konfirmasi'}</span>
                            </button>
                            <button
                              type="button"
                              disabled={isProcessing}
                              onClick={() => setRejectingProofId(proof.id)}
                              className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 text-xs font-bold cursor-pointer disabled:opacity-50"
                            >
                              <XCircle className="w-3.5 h-3.5" />
                              <span>Tolak</span>
                            </button>
                          </div>
                        </div>

                        {rejectingProofId === proof.id && (
                          <div className="p-3 rounded-xl bg-rose-50/70 border border-rose-200 space-y-2">
                            <label className="block text-xs font-bold text-rose-900">
                              Alasan Penolakan Bukti *
                            </label>
                            <input
                              type="text"
                              value={rejectionReason}
                              onChange={(e) => setRejectionReason(e.target.value)}
                              placeholder="Contoh: Nominal transfer kurang atau foto buram"
                              className="w-full px-3 py-2 bg-white border border-rose-200 rounded-xl text-xs text-slate-800"
                            />
                            <div className="flex items-center gap-2">
                              <button
                                type="button"
                                disabled={isProcessing}
                                onClick={() => handleRejectSubmit(proof.id)}
                                className="px-3.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                              >
                                Simpan Penolakan
                              </button>
                              <button
                                type="button"
                                onClick={() => {
                                  setRejectingProofId(null);
                                  setRejectionReason('');
                                }}
                                className="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-xs font-bold text-slate-600 cursor-pointer"
                              >
                                Batal
                              </button>
                            </div>
                          </div>
                        )}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>
    </div>
  );
};
