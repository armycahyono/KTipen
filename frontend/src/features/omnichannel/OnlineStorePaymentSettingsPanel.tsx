import React, { useRef, useState } from 'react';
import { Building2, ImagePlus, Lock, Plus, QrCode, Trash2 } from 'lucide-react';
import {
  omnichannelService,
  type OmnichannelOperationalSettings,
  type StoreBankAccount,
} from '../../services/api/omnichannelService';

interface OnlineStorePaymentSettingsPanelProps {
  settings: OmnichannelOperationalSettings;
  onChange: (next: OmnichannelOperationalSettings) => void;
  canEdit: boolean;
  onNotify?: (msg: string) => void;
  onError?: (msg: string) => void;
}

export const OnlineStorePaymentSettingsPanel: React.FC<OnlineStorePaymentSettingsPanelProps> = ({
  settings,
  onChange,
  canEdit,
  onNotify,
  onError,
}) => {
  const [isUploadingQris, setIsUploadingQris] = useState(false);
  const qrisInputRef = useRef<HTMLInputElement | null>(null);

  const bankEnabled = settings.bank_transfer_enabled ?? true;
  const bankAccounts = settings.bank_accounts || [];
  const qrisEnabled = settings.qris_enabled ?? true;

  const handleAddAccount = () => {
    const next: StoreBankAccount[] = [
      ...bankAccounts,
      { bank_name: '', account_number: '', account_holder: '' },
    ];
    onChange({ ...settings, bank_accounts: next });
  };

  const handleUpdateAccount = (idx: number, field: keyof StoreBankAccount, value: string) => {
    const next = bankAccounts.map((acc, i) => (i === idx ? { ...acc, [field]: value } : acc));
    onChange({ ...settings, bank_accounts: next });
  };

  const handleRemoveAccount = (idx: number) => {
    const next = bankAccounts.filter((_, i) => i !== idx);
    onChange({ ...settings, bank_accounts: next });
  };

  const handleQrisFileChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;

    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      onError?.('Format gambar QRIS harus JPG, PNG, atau WEBP.');
      return;
    }
    if (file.size > 2 * 1024 * 1024) {
      onError?.('Ukuran gambar QRIS maksimal 2 MB.');
      return;
    }

    setIsUploadingQris(true);
    try {
      const res = await omnichannelService.uploadQrisImage(file);
      onChange({
        ...settings,
        qris_enabled: true,
        qris_image_url: res.qris_image_url,
      });
      onNotify?.('Gambar QRIS statis toko berhasil diunggah.');
    } catch (err: any) {
      onError?.(err?.message || 'Gagal mengunggah gambar QRIS.');
    } finally {
      setIsUploadingQris(false);
    }
  };

  return (
    <div className="pt-4 border-t border-slate-200 space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-sm font-black text-slate-900">Pembayaran Toko Online</h4>
          <p className="text-xs text-slate-500">
            Atur rekening Transfer Bank dan QRIS Statis yang tampil kepada pembeli setelah checkout storefront.
          </p>
        </div>
        {!canEdit && (
          <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-800">
            <Lock className="w-3.5 h-3.5" />
            <span>Hanya Pemilik / Admin / Supervisor</span>
          </span>
        )}
      </div>

      {/* 1. Transfer Bank */}
      <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-4">
        <div className="flex items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <Building2 className="w-4 h-4 text-[#0D9488]" />
            <span className="text-xs font-extrabold uppercase tracking-wider text-slate-700">
              Transfer Bank
            </span>
          </div>
          <label className="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
            <input
              type="checkbox"
              disabled={!canEdit}
              checked={bankEnabled}
              onChange={(e) => onChange({ ...settings, bank_transfer_enabled: e.target.checked })}
            />
            <span>Aktif</span>
          </label>
        </div>

        <div className="space-y-2.5">
          {bankAccounts.length === 0 ? (
            <div className="p-3 rounded-xl bg-white border border-dashed border-slate-300 text-xs text-slate-500">
              Belum ada rekening bank terdaftar. Tambahkan minimal satu rekening untuk instruksi Transfer Bank.
            </div>
          ) : (
            bankAccounts.map((acc, idx) => (
              <div
                key={idx}
                className="p-3 rounded-xl bg-white border border-slate-200 grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end"
              >
                <div className="sm:col-span-3">
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">Nama Bank</label>
                  <input
                    type="text"
                    disabled={!canEdit}
                    required
                    value={acc.bank_name}
                    onChange={(e) => handleUpdateAccount(idx, 'bank_name', e.target.value)}
                    placeholder="BCA / Mandiri / BRI"
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold text-slate-800 disabled:opacity-60"
                  />
                </div>
                <div className="sm:col-span-4">
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">Nomor Rekening</label>
                  <input
                    type="text"
                    disabled={!canEdit}
                    required
                    value={acc.account_number}
                    onChange={(e) => handleUpdateAccount(idx, 'account_number', e.target.value)}
                    placeholder="1234567890"
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-bold text-slate-800 tabular-nums disabled:opacity-60"
                  />
                </div>
                <div className="sm:col-span-4">
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">Nama Pemilik</label>
                  <input
                    type="text"
                    disabled={!canEdit}
                    required
                    value={acc.account_holder}
                    onChange={(e) => handleUpdateAccount(idx, 'account_holder', e.target.value)}
                    placeholder="PT Salam Jaya"
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold text-slate-800 disabled:opacity-60"
                  />
                </div>
                <div className="sm:col-span-1 flex justify-end">
                  {canEdit && (
                    <button
                      type="button"
                      onClick={() => handleRemoveAccount(idx)}
                      title="Hapus rekening"
                      className="p-2 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  )}
                </div>
              </div>
            ))
          )}

          {canEdit && (
            <button
              type="button"
              onClick={handleAddAccount}
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-xs font-bold text-slate-700 cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5 text-[#0D9488]" />
              <span>Tambah Rekening</span>
            </button>
          )}
        </div>

        <div>
          <label className="block text-xs font-bold text-slate-700 mb-1">
            Catatan Pembayaran Transfer Bank (Opsional)
          </label>
          <input
            type="text"
            disabled={!canEdit}
            value={settings.bank_transfer_note || ''}
            onChange={(e) => onChange({ ...settings, bank_transfer_note: e.target.value })}
            placeholder="Contoh: Cantumkan nomor pesanan di berita transfer."
            className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-800 disabled:opacity-60"
          />
        </div>
      </div>

      {/* 2. QRIS Statis */}
      <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-4">
        <div className="flex items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <QrCode className="w-4 h-4 text-[#0D9488]" />
            <span className="text-xs font-extrabold uppercase tracking-wider text-slate-700">
              QRIS Statis Toko
            </span>
          </div>
          <label className="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
            <input
              type="checkbox"
              disabled={!canEdit}
              checked={qrisEnabled}
              onChange={(e) => onChange({ ...settings, qris_enabled: e.target.checked })}
            />
            <span>Aktif</span>
          </label>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-12 gap-4 items-start">
          <div className="sm:col-span-4 flex flex-col items-center gap-2.5 p-3 rounded-xl bg-white border border-slate-200">
            {settings.qris_image_url ? (
              <img
                src={settings.qris_image_url}
                alt="Preview QRIS Toko"
                className="w-36 h-36 object-contain rounded-lg border border-slate-100 bg-white"
              />
            ) : (
              <div className="w-36 h-36 rounded-lg border border-dashed border-slate-300 bg-slate-50 flex flex-col items-center justify-center text-slate-400 text-[11px] text-center p-2">
                <QrCode className="w-8 h-8 mb-1 opacity-50" />
                <span>Belum ada gambar QRIS</span>
              </div>
            )}

            {canEdit && (
              <>
                <input
                  ref={qrisInputRef}
                  type="file"
                  accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                  onChange={handleQrisFileChange}
                  className="hidden"
                />
                <button
                  type="button"
                  disabled={isUploadingQris}
                  onClick={() => qrisInputRef.current?.click()}
                  className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#CCFBF1] hover:bg-teal-200/70 text-[#115E59] text-xs font-bold cursor-pointer disabled:opacity-50"
                >
                  <ImagePlus className="w-3.5 h-3.5" />
                  <span>
                    {isUploadingQris
                      ? 'Mengunggah...'
                      : settings.qris_image_url
                        ? 'Ganti Gambar QRIS'
                        : 'Upload Gambar QRIS'}
                  </span>
                </button>
              </>
            )}
          </div>

          <div className="sm:col-span-8 space-y-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Nama Merchant QRIS
              </label>
              <input
                type="text"
                disabled={!canEdit}
                value={settings.qris_merchant_name || ''}
                onChange={(e) => onChange({ ...settings, qris_merchant_name: e.target.value })}
                placeholder="Contoh: Toko Salam Jaya"
                className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-800 disabled:opacity-60"
              />
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Catatan Pembayaran QRIS (Opsional)
              </label>
              <input
                type="text"
                disabled={!canEdit}
                value={settings.qris_note || ''}
                onChange={(e) => onChange({ ...settings, qris_note: e.target.value })}
                placeholder="Contoh: Pastikan nama merchant sesuai sebelum bayar."
                className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-800 disabled:opacity-60"
              />
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};
