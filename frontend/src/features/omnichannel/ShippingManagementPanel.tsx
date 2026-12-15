import React, { useEffect, useState } from 'react';
import { Truck, Plus, Pencil, Trash2, CheckCircle2, XCircle, Loader2, DollarSign } from 'lucide-react';
import { omnichannelService } from '../../services/api/omnichannelService';

interface ShippingProvider {
  id: number;
  code: string;
  name: string;
  logo_url?: string | null;
  is_active: boolean;
}

interface ShippingRate {
  id: number;
  shipping_provider_id: number;
  provider?: { id: number; name: string; code: string };
  origin_city?: string | null;
  destination_city?: string | null;
  rate_type: 'flat' | 'per_kg' | 'per_km';
  base_rate: number;
  per_kg_rate: number;
  estimated_delivery_days?: string | null;
  is_active: boolean;
}

export const ShippingManagementPanel: React.FC = () => {
  const [providers, setProviders] = useState<ShippingProvider[]>([]);
  const [rates, setRates] = useState<ShippingRate[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [successMsg, setSuccessMsg] = useState<string | null>(null);

  // Provider form
  const [editingProviderId, setEditingProviderId] = useState<number | null>(null);
  const [providerCode, setProviderCode] = useState('');
  const [providerName, setProviderName] = useState('');
  const [providerActive, setProviderActive] = useState(true);

  // Rate form
  const [editingRateId, setEditingRateId] = useState<number | null>(null);
  const [rateProviderId, setRateProviderId] = useState<string>('');
  const [rateType, setRateType] = useState<'flat' | 'per_kg' | 'per_km'>('flat');
  const [destinationCity, setDestinationCity] = useState('');
  const [baseRate, setBaseRate] = useState('10000');
  const [perKgRate, setPerKgRate] = useState('0');
  const [estimatedDays, setEstimatedDays] = useState('1-2 hari');
  const [rateActive, setRateActive] = useState(true);

  const loadData = async () => {
    setLoading(true);
    setErrorMsg(null);
    try {
      const [provRes, rateRes] = await Promise.all([
        omnichannelService.getShippingProviders(),
        omnichannelService.getShippingRates(),
      ]);
      setProviders(provRes);
      setRates(rateRes);
      if (!rateProviderId && provRes.length > 0) {
        setRateProviderId(String(provRes[0].id));
      }
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal memuat data kurir dan tarif.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const resetProviderForm = () => {
    setEditingProviderId(null);
    setProviderCode('');
    setProviderName('');
    setProviderActive(true);
  };

  const resetRateForm = () => {
    setEditingRateId(null);
    setRateType('flat');
    setDestinationCity('');
    setBaseRate('10000');
    setPerKgRate('0');
    setEstimatedDays('1-2 hari');
    setRateActive(true);
  };

  const handleSaveProvider = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setErrorMsg(null);
    setSuccessMsg(null);
    try {
      if (editingProviderId) {
        await omnichannelService.updateShippingProvider(editingProviderId, {
          code: providerCode.trim().toLowerCase(),
          name: providerName.trim(),
          is_active: providerActive,
        });
        setSuccessMsg('Kurir berhasil diperbarui.');
      } else {
        await omnichannelService.createShippingProvider({
          code: providerCode.trim().toLowerCase(),
          name: providerName.trim(),
          is_active: providerActive,
        });
        setSuccessMsg('Kurir baru berhasil ditambahkan.');
      }
      resetProviderForm();
      await loadData();
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal menyimpan kurir.');
    } finally {
      setSaving(false);
    }
  };

  const handleDeleteProvider = async (id: number) => {
    if (!window.confirm('Nonaktifkan/hapus kurir ini?')) return;
    setSaving(true);
    setErrorMsg(null);
    try {
      await omnichannelService.deleteShippingProvider(id);
      setSuccessMsg('Kurir dihapus.');
      await loadData();
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal menghapus kurir.');
    } finally {
      setSaving(false);
    }
  };

  const handleSaveRate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!rateProviderId) {
      setErrorMsg('Pilih kurir terlebih dahulu.');
      return;
    }
    setSaving(true);
    setErrorMsg(null);
    setSuccessMsg(null);
    try {
      const payload = {
        shipping_provider_id: Number(rateProviderId),
        rate_type: rateType,
        destination_city: destinationCity.trim() || null,
        base_rate: Math.max(0, Number(baseRate) || 0),
        per_kg_rate: Math.max(0, Number(perKgRate) || 0),
        estimated_delivery_days: estimatedDays.trim() || null,
        is_active: rateActive,
      };
      if (editingRateId) {
        await omnichannelService.updateShippingRate(editingRateId, payload);
        setSuccessMsg('Tarif pengiriman berhasil diperbarui.');
      } else {
        await omnichannelService.createShippingRate(payload);
        setSuccessMsg('Tarif pengiriman baru berhasil ditambahkan.');
      }
      resetRateForm();
      await loadData();
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal menyimpan tarif pengiriman.');
    } finally {
      setSaving(false);
    }
  };

  const handleDeleteRate = async (id: number) => {
    if (!window.confirm('Hapus tarif pengiriman ini?')) return;
    setSaving(true);
    setErrorMsg(null);
    try {
      await omnichannelService.deleteShippingRate(id);
      setSuccessMsg('Tarif pengiriman dihapus.');
      await loadData();
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal menghapus tarif.');
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return (
      <div className="flex items-center justify-center py-16 text-slate-500 gap-2">
        <Loader2 size={18} className="animate-spin text-teal-600" />
        <span className="text-sm">Memuat master kurir dan tarif pengiriman...</span>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {errorMsg && (
        <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">{errorMsg}</div>
      )}
      {successMsg && (
        <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
          {successMsg}
        </div>
      )}

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Master Kurir */}
        <div className="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
          <div className="flex items-center gap-2.5">
            <div className="w-9 h-9 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center">
              <Truck size={18} />
            </div>
            <div>
              <h3 className="text-sm font-bold text-slate-900">Master Kurir Pengiriman</h3>
              <p className="text-xs text-slate-500">Digunakan di checkout Storefront & Omnichannel</p>
            </div>
          </div>

          <form onSubmit={handleSaveProvider} className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <input
              type="text"
              required
              value={providerCode}
              onChange={(e) => setProviderCode(e.target.value)}
              placeholder="Kode (mis: jne)"
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl focus:outline-none focus:border-teal-600"
            />
            <input
              type="text"
              required
              value={providerName}
              onChange={(e) => setProviderName(e.target.value)}
              placeholder="Nama Kurir (mis: JNE Express)"
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl focus:outline-none focus:border-teal-600"
            />
            <div className="flex items-center gap-2">
              <label className="flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer">
                <input
                  type="checkbox"
                  checked={providerActive}
                  onChange={(e) => setProviderActive(e.target.checked)}
                  className="rounded text-teal-600 focus:ring-teal-500"
                />
                Aktif
              </label>
              <button
                type="submit"
                disabled={saving}
                className="flex-1 px-3 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold flex items-center justify-center gap-1"
              >
                <Plus size={14} /> {editingProviderId ? 'Simpan' : 'Tambah'}
              </button>
              {editingProviderId && (
                <button
                  type="button"
                  onClick={resetProviderForm}
                  className="px-2.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-600"
                >
                  Batal
                </button>
              )}
            </div>
          </form>

          <div className="divide-y divide-slate-100 border border-slate-100 rounded-xl overflow-hidden">
            {providers.length === 0 ? (
              <div className="p-6 text-center text-xs text-slate-400">Belum ada kurir terdaftar.</div>
            ) : (
              providers.map((p) => (
                <div key={p.id} className="flex items-center justify-between px-4 py-3 bg-white hover:bg-slate-50/70">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="text-sm font-semibold text-slate-800">{p.name}</span>
                      <span className="text-[11px] font-mono px-2 py-0.5 rounded bg-slate-100 text-slate-600">
                        {p.code}
                      </span>
                      {String(p.code).toUpperCase() === 'KURIR_TOKO' && (
                        <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-teal-50 text-[#0F766E] border border-teal-200">
                          Bawaan
                        </span>
                      )}
                      {p.is_active ? (
                        <CheckCircle2 size={14} className="text-emerald-600" />
                      ) : (
                        <XCircle size={14} className="text-slate-400" />
                      )}
                    </div>
                  </div>
                  <div className="flex items-center gap-1.5">
                    <button
                      type="button"
                      onClick={() => {
                        setEditingProviderId(p.id);
                        setProviderCode(p.code);
                        setProviderName(p.name);
                        setProviderActive(Boolean(p.is_active));
                      }}
                      className="p-1.5 rounded-lg text-slate-500 hover:text-teal-700 hover:bg-teal-50"
                    >
                      <Pencil size={14} />
                    </button>
                    {String(p.code).toUpperCase() !== 'KURIR_TOKO' && (
                      <button
                        type="button"
                        onClick={() => handleDeleteProvider(p.id)}
                        className="p-1.5 rounded-lg text-slate-500 hover:text-rose-600 hover:bg-rose-50"
                      >
                        <Trash2 size={14} />
                      </button>
                    )}
                  </div>
                </div>
              ))
            )}
          </div>
        </div>

        {/* Layanan & Tarif Pengiriman */}
        <div className="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
          <div className="flex items-center gap-2.5">
            <div className="w-9 h-9 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center">
              <DollarSign size={18} />
            </div>
            <div>
              <h3 className="text-sm font-bold text-slate-900">Layanan & Tarif Pengiriman</h3>
              <p className="text-xs text-slate-500">Tarif dasar, tarif per kg, dan estimasi waktu tiba</p>
            </div>
          </div>

          <form onSubmit={handleSaveRate} className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <select
              value={rateProviderId}
              onChange={(e) => setRateProviderId(e.target.value)}
              required
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl bg-white focus:outline-none focus:border-teal-600"
            >
              <option value="">-- Pilih Kurir --</option>
              {providers.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name} ({p.code})
                </option>
              ))}
            </select>
            <select
              value={rateType}
              onChange={(e) => setRateType(e.target.value as 'flat' | 'per_kg' | 'per_km')}
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl bg-white focus:outline-none focus:border-teal-600"
            >
              <option value="flat">Tarif Flat</option>
              <option value="per_kg">Tarif Per Kg</option>
              <option value="per_km">Tarif Per Km</option>
            </select>
            <input
              type="text"
              value={destinationCity}
              onChange={(e) => setDestinationCity(e.target.value)}
              placeholder="Kota Tujuan (opsional)"
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl focus:outline-none focus:border-teal-600"
            />
            <input
              type="number"
              min="0"
              required
              value={baseRate}
              onChange={(e) => setBaseRate(e.target.value)}
              placeholder="Tarif Dasar (Rp)"
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl tabular-nums focus:outline-none focus:border-teal-600"
            />
            <input
              type="number"
              min="0"
              value={perKgRate}
              onChange={(e) => setPerKgRate(e.target.value)}
              placeholder="Tarif / Kg (Rp)"
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl tabular-nums focus:outline-none focus:border-teal-600"
            />
            <input
              type="text"
              value={estimatedDays}
              onChange={(e) => setEstimatedDays(e.target.value)}
              placeholder="Estimasi (mis: 1-2 hari)"
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl focus:outline-none focus:border-teal-600"
            />
            <div className="flex items-center gap-2">
              <label className="flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer">
                <input
                  type="checkbox"
                  checked={rateActive}
                  onChange={(e) => setRateActive(e.target.checked)}
                  className="rounded text-teal-600 focus:ring-teal-500"
                />
                Aktif
              </label>
              <button
                type="submit"
                disabled={saving}
                className="flex-1 px-3 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold flex items-center justify-center gap-1"
              >
                <Plus size={14} /> {editingRateId ? 'Simpan Tarif' : 'Tambah Tarif'}
              </button>
              {editingRateId && (
                <button
                  type="button"
                  onClick={resetRateForm}
                  className="px-2.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-600"
                >
                  Batal
                </button>
              )}
            </div>
          </form>

          <div className="divide-y divide-slate-100 border border-slate-100 rounded-xl overflow-hidden">
            {rates.length === 0 ? (
              <div className="p-6 text-center text-xs text-slate-400">Belum ada tarif pengiriman.</div>
            ) : (
              rates.map((r) => (
                <div key={r.id} className="flex items-center justify-between px-4 py-3 bg-white hover:bg-slate-50/70">
                  <div>
                    <div className="text-sm font-semibold text-slate-800">
                      {r.provider?.name || 'Kurir'} — {r.rate_type.toUpperCase()}
                      {r.destination_city ? ` (${r.destination_city})` : ''}
                    </div>
                    <div className="text-xs text-slate-500 tabular-nums mt-0.5">
                      Dasar: Rp {Number(r.base_rate || 0).toLocaleString('id-ID')}
                      {Number(r.per_kg_rate) > 0 && ` • +Rp ${Number(r.per_kg_rate).toLocaleString('id-ID')}/kg`}
                      {r.estimated_delivery_days && ` • Est. ${r.estimated_delivery_days}`}
                    </div>
                  </div>
                  <div className="flex items-center gap-1.5">
                    <button
                      type="button"
                      onClick={() => {
                        setEditingRateId(r.id);
                        setRateProviderId(String(r.shipping_provider_id));
                        setRateType(r.rate_type || 'flat');
                        setDestinationCity(r.destination_city || '');
                        setBaseRate(String(r.base_rate ?? 0));
                        setPerKgRate(String(r.per_kg_rate ?? 0));
                        setEstimatedDays(r.estimated_delivery_days || '');
                        setRateActive(Boolean(r.is_active));
                      }}
                      className="p-1.5 rounded-lg text-slate-500 hover:text-teal-700 hover:bg-teal-50"
                    >
                      <Pencil size={14} />
                    </button>
                    <button
                      type="button"
                      onClick={() => handleDeleteRate(r.id)}
                      className="p-1.5 rounded-lg text-slate-500 hover:text-rose-600 hover:bg-rose-50"
                    >
                      <Trash2 size={14} />
                    </button>
                  </div>
                </div>
              ))
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
