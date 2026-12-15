import React, { useEffect, useState } from 'react';
import { crmService } from '../../services/api/crmService';
import { normalizePhoneE164 } from '../../utils/phoneNumber';
import {
  Store,
  UserCheck,
  MapPin,
  Camera,
  CheckCircle2,
  AlertCircle,
  Loader2,
  ShieldCheck,
  Upload,
} from 'lucide-react';

interface PublicResellerRegisterPageProps {
  slug: string;
}

export const PublicResellerRegisterPage: React.FC<PublicResellerRegisterPageProps> = ({ slug }) => {
  const [storeInfo, setStoreInfo] = useState<{
    name: string;
    slug: string;
    business_code: string;
    logo?: string | null;
    address?: string | null;
    phone?: string | null;
  } | null>(null);
  const [loadingStore, setLoadingStore] = useState(true);
  const [storeError, setStoreError] = useState<string | null>(null);

  // Form fields
  const [name, setName] = useState('');
  const [businessName, setBusinessName] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [identityNumber, setIdentityNumber] = useState('');
  const [taxNumber, setTaxNumber] = useState('');
  const [address, setAddress] = useState('');
  const [province, setProvince] = useState('');
  const [city, setCity] = useState('');
  const [district, setDistrict] = useState('');
  const [village, setVillage] = useState('');
  const [postalCode, setPostalCode] = useState('');
  const [notes, setNotes] = useState('');
  const [agreed, setAgreed] = useState(false);

  // Files & previews
  const [idCardFile, setIdCardFile] = useState<File | null>(null);
  const [idCardPreview, setIdCardPreview] = useState<string | null>(null);
  const [selfieFile, setSelfieFile] = useState<File | null>(null);
  const [selfiePreview, setSelfiePreview] = useState<string | null>(null);
  const [storeFile, setStoreFile] = useState<File | null>(null);
  const [storePreview, setStorePreview] = useState<string | null>(null);

  const [isSubmitting, setIsSubmitting] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);
  const [submittedResult, setSubmittedResult] = useState<{
    customer_code: string;
    business_name: string;
    store_name: string;
  } | null>(null);

  useEffect(() => {
    let active = true;
    setLoadingStore(true);
    setStoreError(null);
    crmService
      .getPublicResellerStoreInfo(slug)
      .then((info) => {
        if (!active) return;
        setStoreInfo(info);
      })
      .catch((err: any) => {
        if (!active) return;
        setStoreError(
          err?.response?.data?.message ||
            'Tautan pendaftaran reseller tidak valid atau toko tidak ditemukan.'
        );
      })
      .finally(() => {
        if (active) setLoadingStore(false);
      });

    return () => {
      active = false;
    };
  }, [slug]);

  const handleFilePick = (
    file: File | null,
    setFile: (f: File | null) => void,
    setPreview: (p: string | null) => void
  ) => {
    setFile(file);
    if (!file) {
      setPreview(null);
      return;
    }
    const url = URL.createObjectURL(file);
    setPreview(url);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitError(null);

    if (!idCardFile || !selfieFile) {
      setSubmitError('Foto KTP/Identitas dan Foto Diri (Selfie dengan KTP) wajib diunggah.');
      return;
    }

    if (!agreed) {
      setSubmitError('Harap centang persetujuan syarat & ketentuan mitra reseller.');
      return;
    }

    const fd = new FormData();
    fd.append('name', name.trim());
    fd.append('business_name', businessName.trim());
    fd.append('phone', normalizePhoneE164(phone));
    if (email.trim()) fd.append('email', email.trim());
    fd.append('identity_number', identityNumber.trim());
    if (taxNumber.trim()) fd.append('tax_number', taxNumber.trim());
    fd.append('address', address.trim());
    fd.append('province', province.trim());
    fd.append('city', city.trim());
    fd.append('district', district.trim());
    if (village.trim()) fd.append('village', village.trim());
    if (postalCode.trim()) fd.append('postal_code', postalCode.trim());
    if (notes.trim()) fd.append('notes', notes.trim());
    fd.append('id_card_photo', idCardFile);
    fd.append('selfie_photo', selfieFile);
    if (storeFile) fd.append('store_photo', storeFile);

    setIsSubmitting(true);
    try {
      const res = await crmService.submitPublicResellerRegistration(slug, fd);
      setSubmittedResult(res);
    } catch (err: any) {
      setSubmitError(
        err?.response?.data?.message ||
          err?.message ||
          'Gagal mengirim pengajuan reseller. Periksa kembali isian Anda.'
      );
    } finally {
      setIsSubmitting(false);
    }
  };

  if (loadingStore) {
    return (
      <div className="min-h-screen bg-[#F8FAFC] flex items-center justify-center p-4">
        <div className="text-center space-y-3">
          <Loader2 className="w-8 h-8 animate-spin text-[#0D9488] mx-auto" />
          <p className="text-xs font-bold text-slate-600">Memuat informasi toko tujuan...</p>
        </div>
      </div>
    );
  }

  if (storeError || !storeInfo) {
    return (
      <div className="min-h-screen bg-[#F8FAFC] flex items-center justify-center p-4">
        <div className="max-w-md w-full bg-white rounded-3xl border border-rose-200 p-6 text-center space-y-3 shadow-sm">
          <AlertCircle className="w-10 h-10 text-rose-500 mx-auto" />
          <h1 className="text-base font-black text-slate-900">Tautan Tidak Valid</h1>
          <p className="text-xs text-slate-600 leading-relaxed">{storeError}</p>
        </div>
      </div>
    );
  }

  if (submittedResult) {
    return (
      <div className="min-h-screen bg-[#F8FAFC] flex items-center justify-center p-4">
        <div className="max-w-md w-full bg-white rounded-3xl border border-teal-200 p-7 text-center space-y-4 shadow-sm">
          <div className="w-14 h-14 rounded-2xl bg-teal-50 text-[#0D9488] flex items-center justify-center mx-auto">
            <CheckCircle2 className="w-8 h-8" />
          </div>
          <h1 className="text-lg font-black text-slate-900">Pengajuan Reseller Terkirim!</h1>
          <p className="text-xs text-slate-600 leading-relaxed">
            Terima kasih, pengajuan kemitraan usaha{' '}
            <strong className="text-slate-900">{submittedResult.business_name}</strong> untuk{' '}
            <strong className="text-[#0F766E]">{submittedResult.store_name}</strong> sedang menunggu
            verifikasi Admin toko.
          </p>
          <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200 text-xs">
            <span className="text-slate-500 block">Kode Pengajuan Anda:</span>
            <span className="text-base font-black font-mono text-slate-900 tracking-wider">
              {submittedResult.customer_code}
            </span>
          </div>
          <p className="text-[11px] text-slate-500">
            Admin toko akan menghubungi nomor WhatsApp Anda setelah akun Reseller disetujui dan
            plafon kredit diaktifkan.
          </p>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-[#F8FAFC] py-8 px-4">
      <div className="max-w-2xl mx-auto space-y-6">
        {/* Identitas Toko Tujuan (Anti-Salah Toko) */}
        <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] text-white rounded-3xl p-6 shadow-md">
          <div className="flex items-start gap-4">
            <div className="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
              <Store className="w-6 h-6 text-white" />
            </div>
            <div className="min-w-0 flex-1">
              <span className="inline-block text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-white/20 text-teal-50 mb-1">
                Formulir Resmi Pendaftaran Reseller
              </span>
              <h1 className="text-xl font-black tracking-tight truncate">{storeInfo.name}</h1>
              <p className="text-xs text-teal-100 mt-1">
                Kode Toko: <strong className="font-mono">{storeInfo.business_code}</strong>
                {storeInfo.address ? ` • ${storeInfo.address}` : ''}
              </p>
            </div>
          </div>
        </div>

        <form onSubmit={handleSubmit} className="space-y-5">
          {submitError && (
            <div className="p-4 bg-rose-50 border border-rose-200 rounded-2xl text-xs font-bold text-rose-800 flex items-start gap-2">
              <AlertCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
              <span>{submitError}</span>
            </div>
          )}

          {/* 1. Data Identitas & Usaha */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
              <UserCheck className="w-4 h-4 text-[#0D9488]" />
              <span>1. Data Pemilik &amp; Usaha</span>
            </h2>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Nama Lengkap (Sesuai KTP) *
                </label>
                <input
                  type="text"
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="Contoh: Ahmad Fauzi"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Nama Toko / Usaha Reseller *
                </label>
                <input
                  type="text"
                  required
                  value={businessName}
                  onChange={(e) => setBusinessName(e.target.value)}
                  placeholder="Contoh: Toko Berkah Jaya"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  No. WhatsApp / HP Aktif *
                </label>
                <input
                  type="tel"
                  required
                  value={phone}
                  onChange={(e) => setPhone(e.target.value)}
                  onBlur={() => {
                    if (phone.trim()) setPhone(normalizePhoneE164(phone));
                  }}
                  placeholder="0812xxxxxxxx"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs tabular-nums focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Email</label>
                <input
                  type="email"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="email@toko.com"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  NIK (Nomor KTP) *
                </label>
                <input
                  type="text"
                  required
                  minLength={8}
                  value={identityNumber}
                  onChange={(e) => setIdentityNumber(e.target.value.replace(/\D/g, ''))}
                  placeholder="16 digit NIK KTP"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs tabular-nums focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  NPWP (Opsional)
                </label>
                <input
                  type="text"
                  value={taxNumber}
                  onChange={(e) => setTaxNumber(e.target.value)}
                  placeholder="Nomor NPWP bila ada"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs tabular-nums focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>
            </div>
          </div>

          {/* 2. Alamat Lengkap */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
              <MapPin className="w-4 h-4 text-[#0D9488]" />
              <span>2. Alamat Lengkap Usaha / Pengiriman</span>
            </h2>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Alamat Jalan / Nomor / RT-RW *
              </label>
              <textarea
                required
                rows={2}
                value={address}
                onChange={(e) => setAddress(e.target.value)}
                placeholder="Jl. Merdeka No. 12, RT 02 / RW 05..."
                className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none resize-none"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Provinsi *</label>
                <input
                  type="text"
                  required
                  value={province}
                  onChange={(e) => setProvince(e.target.value)}
                  placeholder="Contoh: Jawa Barat"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Kota / Kabupaten *
                </label>
                <input
                  type="text"
                  required
                  value={city}
                  onChange={(e) => setCity(e.target.value)}
                  placeholder="Contoh: Kota Bandung"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Kecamatan *</label>
                <input
                  type="text"
                  required
                  value={district}
                  onChange={(e) => setDistrict(e.target.value)}
                  placeholder="Contoh: Coblong"
                  className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>
              <div className="grid grid-cols-2 gap-2">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Kelurahan</label>
                  <input
                    type="text"
                    value={village}
                    onChange={(e) => setVillage(e.target.value)}
                    placeholder="Kelurahan"
                    className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Kode Pos</label>
                  <input
                    type="text"
                    value={postalCode}
                    onChange={(e) => setPostalCode(e.target.value.replace(/\D/g, ''))}
                    placeholder="40132"
                    className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs tabular-nums focus:ring-2 focus:ring-[#0D9488] outline-none"
                  />
                </div>
              </div>
            </div>
          </div>

          {/* 3. Unggah Foto Verifikasi (KYC) */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <div>
              <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <Camera className="w-4 h-4 text-[#0D9488]" />
                <span>3. Dokumen Verifikasi (KYC)</span>
              </h2>
              <p className="text-[11px] text-slate-500 mt-1">
                Format JPG/PNG maks. 5 MB. Dokumen hanya diakses oleh Admin toko untuk verifikasi
                kemitraan &amp; fasilitas tempo.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
              {/* Foto KTP */}
              <label className="block p-3 rounded-2xl border border-dashed border-slate-300 hover:border-[#0D9488] bg-slate-50/70 text-center cursor-pointer transition-colors">
                <input
                  type="file"
                  accept="image/*"
                  className="hidden"
                  onChange={(e) =>
                    handleFilePick(
                      e.target.files?.[0] || null,
                      setIdCardFile,
                      setIdCardPreview
                    )
                  }
                />
                {idCardPreview ? (
                  <img
                    src={idCardPreview}
                    alt="Preview KTP"
                    className="w-full h-28 object-cover rounded-xl mb-2"
                  />
                ) : (
                  <Upload className="w-6 h-6 text-slate-400 mx-auto my-4" />
                )}
                <span className="text-xs font-bold text-slate-800 block">Foto KTP / Identitas *</span>
                <span className="text-[10px] text-slate-500">
                  {idCardFile ? idCardFile.name : 'Klik untuk unggah'}
                </span>
              </label>

              {/* Foto Selfie + KTP */}
              <label className="block p-3 rounded-2xl border border-dashed border-slate-300 hover:border-[#0D9488] bg-slate-50/70 text-center cursor-pointer transition-colors">
                <input
                  type="file"
                  accept="image/*"
                  className="hidden"
                  onChange={(e) =>
                    handleFilePick(
                      e.target.files?.[0] || null,
                      setSelfieFile,
                      setSelfiePreview
                    )
                  }
                />
                {selfiePreview ? (
                  <img
                    src={selfiePreview}
                    alt="Preview Selfie"
                    className="w-full h-28 object-cover rounded-xl mb-2"
                  />
                ) : (
                  <Upload className="w-6 h-6 text-slate-400 mx-auto my-4" />
                )}
                <span className="text-xs font-bold text-slate-800 block">
                  Foto Diri + KTP (Selfie) *
                </span>
                <span className="text-[10px] text-slate-500">
                  {selfieFile ? selfieFile.name : 'Klik untuk unggah'}
                </span>
              </label>

              {/* Foto Toko (Opsional) */}
              <label className="block p-3 rounded-2xl border border-dashed border-slate-300 hover:border-[#0D9488] bg-slate-50/70 text-center cursor-pointer transition-colors">
                <input
                  type="file"
                  accept="image/*"
                  className="hidden"
                  onChange={(e) =>
                    handleFilePick(
                      e.target.files?.[0] || null,
                      setStoreFile,
                      setStorePreview
                    )
                  }
                />
                {storePreview ? (
                  <img
                    src={storePreview}
                    alt="Preview Toko"
                    className="w-full h-28 object-cover rounded-xl mb-2"
                  />
                ) : (
                  <Upload className="w-6 h-6 text-slate-400 mx-auto my-4" />
                )}
                <span className="text-xs font-bold text-slate-800 block">
                  Foto Toko / Usaha (Opsional)
                </span>
                <span className="text-[10px] text-slate-500">
                  {storeFile ? storeFile.name : 'Klik untuk unggah'}
                </span>
              </label>
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Catatan Tambahan (Opsional)
              </label>
              <input
                type="text"
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Estimasi belanja bulanan atau catatan pengiriman..."
                className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
              />
            </div>

            <label className="flex items-start gap-2.5 p-3 bg-teal-50/70 border border-teal-200 rounded-2xl cursor-pointer">
              <input
                type="checkbox"
                checked={agreed}
                onChange={(e) => setAgreed(e.target.checked)}
                className="mt-0.5 w-4 h-4 rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
              />
              <span className="text-[11px] text-teal-900 leading-relaxed">
                Saya menyatakan seluruh data &amp; dokumen di atas adalah benar dan bersedia mematuhi
                syarat kemitraan serta ketentuan pembayaran tempo dari{' '}
                <strong>{storeInfo.name}</strong>.
              </span>
            </label>
          </div>

          <button
            type="submit"
            disabled={isSubmitting}
            className="w-full py-3.5 bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-60 text-white rounded-2xl text-sm font-extrabold shadow-md shadow-teal-900/20 flex items-center justify-center gap-2 cursor-pointer transition-all"
          >
            {isSubmitting ? (
              <>
                <Loader2 className="w-4 h-4 animate-spin" />
                <span>Mengirim Pengajuan...</span>
              </>
            ) : (
              <>
                <ShieldCheck className="w-5 h-5" />
                <span>Kirim Pengajuan Reseller</span>
              </>
            )}
          </button>
        </form>
      </div>
    </div>
  );
};
