import React from 'react';
import { AlertTriangle, RefreshCw, ShieldAlert } from 'lucide-react';

interface ProvisioningStatusBannerProps {
  status: 'provisioning' | 'provisioning_failed' | 'suspended' | 'expired';
  message?: string;
  onRetry?: () => void;
  retrying?: boolean;
}

export const ProvisioningStatusBanner: React.FC<ProvisioningStatusBannerProps> = ({
  status,
  message,
  onRetry,
  retrying = false,
}) => {
  const isError = status === 'provisioning_failed' || status === 'suspended' || status === 'expired';

  const defaultTitle = {
    provisioning: 'Menyiapkan Ruang Usaha KTipen...',
    provisioning_failed: 'Inisialisasi Usaha Belum Selesai',
    suspended: 'Akses Usaha Sedang Ditangguhkan',
    expired: 'Masa Aktif Langganan Berakhir',
  }[status];

  const defaultMessage = {
    provisioning: 'Sistem sedang menyiapkan cabang dan gudang awal Anda. Mohon tunggu beberapa saat.',
    provisioning_failed: 'Terjadi kendala saat menyiapkan data operasional. Anda dapat mencoba ulang tanpa membuat akun duplikat.',
    suspended: 'Tenant Anda saat ini ditangguhkan oleh administrator platform. Hubungi dukungan KTipen untuk pemulihan.',
    expired: 'Paket langganan Anda telah berakhir. Silakan perbarui langganan untuk melanjutkan transaksi.',
  }[status];

  return (
    <div
      role="alert"
      className={`rounded-xl border p-4 ${
        isError
          ? 'border-amber-200 bg-amber-50 text-amber-900'
          : 'border-teal-200 bg-teal-50 text-teal-900'
      }`}
    >
      <div className="flex items-start justify-between gap-3">
        <div className="flex items-start gap-3">
          {isError ? (
            <ShieldAlert className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
          ) : (
            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-teal-600" />
          )}
          <div>
            <h3 className="text-sm font-bold">{defaultTitle}</h3>
            <p className="mt-1 text-xs leading-relaxed opacity-90">{message || defaultMessage}</p>
          </div>
        </div>

        {status === 'provisioning_failed' && onRetry && (
          <button
            type="button"
            disabled={retrying}
            onClick={onRetry}
            className="inline-flex h-10 items-center gap-1.5 rounded-lg bg-teal-600 px-3 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-50"
          >
            <RefreshCw className={`h-3.5 w-3.5 ${retrying ? 'animate-spin' : ''}`} />
            <span>{retrying ? 'Mencoba Ulang...' : 'Coba Lagi'}</span>
          </button>
        )}
      </div>
    </div>
  );
};
