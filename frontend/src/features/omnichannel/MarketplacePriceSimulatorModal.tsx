import React, { useEffect, useState } from 'react';
import { Calculator, X, Store, TrendingUp, AlertCircle } from 'lucide-react';
import type { SalesChannelItem } from '../../services/api/omnichannelService';
import { catalogService } from '../../services/api/catalogService';
import { getEffectiveTaxConfig } from '../../services/api/storeSettingsService';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import type { OfflineProduct } from '../../services/storage/offlineDb';

interface MarketplacePriceSimulatorModalProps {
  isOpen: boolean;
  onClose: () => void;
  channels: SalesChannelItem[];
}

export const MarketplacePriceSimulatorModal: React.FC<MarketplacePriceSimulatorModalProps> = ({
  isOpen,
  onClose,
  channels,
}) => {
  const [products, setProducts] = useState<OfflineProduct[]>([]);
  const [selectedChannelId, setSelectedChannelId] = useState<number>(0);
  const [selectedVariantId, setSelectedVariantId] = useState<number>(0);

  const [storePrice, setStorePrice] = useState<number>(100000);
  const [costPrice, setCostPrice] = useState<number>(70000);
  const [feePercent, setFeePercent] = useState<number>(6.5);
  const [fixedFee, setFixedFee] = useState<number>(1000);
  const [promoPercent, setPromoPercent] = useState<number>(2);
  const [taxMode, setTaxMode] = useState<'store_tax' | 'withheld_by_marketplace' | 'non_taxable'>('store_tax');
  const [taxRate, setTaxRate] = useState<number>(11);
  const [simMode, setSimMode] = useState<'net_from_price' | 'recommend_price'>('recommend_price');
  const [customMpPrice, setCustomMpPrice] = useState<number>(110000);

  useEffect(() => {
    if (!isOpen) return;
    const taxCfg = getEffectiveTaxConfig();
    setTaxRate(taxCfg.taxEnabled ? taxCfg.taxRate : 0);

    const mpChannels = channels.filter((c) => c.channel_type !== 'webstore');
    if (mpChannels.length > 0 && !selectedChannelId) {
      const first = mpChannels[0];
      setSelectedChannelId(first.id);
      setFeePercent(Number(first.fee_percent || 6.5));
      setFixedFee(Number(first.fixed_fee || 0));
      setTaxMode(
        first.tax_mode === 'withheld_by_marketplace' || first.tax_mode === 'non_taxable'
          ? first.tax_mode
          : 'store_tax'
      );
    }

    catalogService
      .getPosProducts()
      .then((list) => {
        setProducts(list);
      })
      .catch(() => {});
  }, [isOpen]);

  if (!isOpen) return null;

  const formatRupiah = (val: number) => 'Rp ' + Math.round(val || 0).toLocaleString('id-ID');

  const handleSelectChannel = (id: number) => {
    setSelectedChannelId(id);
    const ch = channels.find((c) => c.id === id);
    if (ch) {
      setFeePercent(Number(ch.fee_percent || 0));
      setFixedFee(Number(ch.fixed_fee || 0));
      setTaxMode(
        ch.tax_mode === 'withheld_by_marketplace' || ch.tax_mode === 'non_taxable'
          ? ch.tax_mode
          : 'store_tax'
      );
    }
  };

  const handleSelectProduct = (variantId: number) => {
    setSelectedVariantId(variantId);
    const prod = products.find((p) => p.product_variant_id === variantId);
    if (prod) {
      const p = Number(prod.price || 0);
      setStorePrice(p);
      setCustomMpPrice(p);
      setCostPrice(Math.round(p * 0.7));
    }
  };

  const totalPercentRate = Math.min(90, Math.max(0, feePercent + promoPercent)) / 100;
  const effectiveWithheldTaxRate =
    taxMode === 'withheld_by_marketplace' ? Math.max(0, taxRate) / 100 : 0;

  // Mode 1: Hitung hasil bersih dari harga jual marketplace (customMpPrice)
  const mpAdminFee1 = Math.round(customMpPrice * totalPercentRate + fixedFee);
  const mpTaxWithheld1 = Math.round(customMpPrice * effectiveWithheldTaxRate);
  const mpNetPayout1 = Math.max(0, customMpPrice - mpAdminFee1 - mpTaxWithheld1);
  const storeTaxLiability1 =
    taxMode === 'store_tax' && taxRate > 0
      ? Math.round((customMpPrice * taxRate) / (100 + taxRate))
      : 0;
  const netProfit1 = mpNetPayout1 - storeTaxLiability1 - costPrice;

  // Mode 2: Rekomendasi harga jual di marketplace agar Net Payout == storePrice
  const denominator = Math.max(0.05, 1 - totalPercentRate - effectiveWithheldTaxRate);
  const recommendedExact = Math.ceil((storePrice + fixedFee) / denominator);
  const recommendedRounded = Math.ceil(recommendedExact / 500) * 500;
  const recAdminFee = Math.round(recommendedRounded * totalPercentRate + fixedFee);
  const recTaxWithheld = Math.round(recommendedRounded * effectiveWithheldTaxRate);
  const recNetPayout = Math.max(0, recommendedRounded - recAdminFee - recTaxWithheld);
  const recMarkupPercent = storePrice > 0 ? ((recommendedRounded - storePrice) / storePrice) * 100 : 0;

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 font-sans">
      <div className="bg-white rounded-3xl shadow-2xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-100 animate-scale-in">
        {/* Header */}
        <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
          <div className="flex items-center space-x-3">
            <div className="p-2 bg-white/15 rounded-xl">
              <Calculator className="w-5 h-5 text-teal-100" />
            </div>
            <div>
              <h3 className="text-base font-black tracking-tight">Simulasi Harga &amp; Margin Marketplace</h3>
              <p className="text-xs text-teal-100 mt-0.5">
                Hitung harga jual ideal atau estimasi dana bersih setelah biaya admin &amp; pajak marketplace
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1.5 rounded-full hover:bg-white/20 text-white cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto p-6 space-y-5 text-xs">
          {/* Mode Switcher */}
          <div className="grid grid-cols-2 gap-2 bg-slate-100 p-1 rounded-2xl">
            <button
              type="button"
              onClick={() => setSimMode('recommend_price')}
              className={`py-2 px-3 rounded-xl font-bold transition-all cursor-pointer ${
                simMode === 'recommend_price'
                  ? 'bg-[#0D9488] text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Rekomendasi Harga Jual MP
            </button>
            <button
              type="button"
              onClick={() => setSimMode('net_from_price')}
              className={`py-2 px-3 rounded-xl font-bold transition-all cursor-pointer ${
                simMode === 'net_from_price'
                  ? 'bg-[#0D9488] text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Hitung Profit dari Harga Jual
            </button>
          </div>

          {/* Preset Saluran & Produk */}
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label className="block font-bold text-slate-700 mb-1">Saluran Marketplace</label>
              <select
                value={selectedChannelId}
                onChange={(e) => handleSelectChannel(Number(e.target.value))}
                className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
              >
                <option value={0}>Custom / Manual</option>
                {channels.map((ch) => (
                  <option key={ch.id} value={ch.id}>
                    {ch.name} ({ch.fee_percent || 0}%)
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label className="block font-bold text-slate-700 mb-1">Ambil Data Produk (Opsional)</label>
              <select
                value={selectedVariantId}
                onChange={(e) => handleSelectProduct(Number(e.target.value))}
                className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
              >
                <option value={0}>-- Input Harga Manual --</option>
                {products.map((p) => (
                  <option key={p.product_variant_id} value={p.product_variant_id}>
                    {p.product_name} ({formatRupiah(Number(p.price))})
                  </option>
                ))}
              </select>
            </div>
          </div>

          {/* Harga & Biaya Inputs */}
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            {simMode === 'recommend_price' ? (
              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  Target Dana Bersih / Harga Toko Fisik (Rp)
                </label>
                <FormattedNumberInput
                  min={0}
                  value={storePrice}
                  onChange={(val) => setStorePrice(val)}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-black text-sm tabular-nums"
                />
              </div>
            ) : (
              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  Harga Jual di Marketplace (Rp)
                </label>
                <FormattedNumberInput
                  min={0}
                  value={customMpPrice}
                  onChange={(val) => setCustomMpPrice(val)}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-black text-sm tabular-nums"
                />
              </div>
            )}

            <div>
              <label className="block font-bold text-slate-700 mb-1">
                Estimasi Modal / HPP Produk (Rp)
              </label>
              <FormattedNumberInput
                min={0}
                value={costPrice}
                onChange={(val) => setCostPrice(val)}
                className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-sm tabular-nums"
              />
            </div>
          </div>

          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div>
              <label className="block font-bold text-slate-700 mb-1">Biaya Admin (%)</label>
              <input
                type="number"
                step="0.1"
                min={0}
                max={80}
                value={feePercent}
                onChange={(e) => setFeePercent(Number(e.target.value) || 0)}
                className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold tabular-nums"
              />
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">Biaya Layanan/Promo (%)</label>
              <input
                type="number"
                step="0.1"
                min={0}
                max={50}
                value={promoPercent}
                onChange={(e) => setPromoPercent(Number(e.target.value) || 0)}
                className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold tabular-nums"
              />
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">Biaya Tetap (Rp)</label>
              <FormattedNumberInput
                min={0}
                value={fixedFee}
                onChange={(val) => setFixedFee(val)}
                className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold tabular-nums"
              />
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">Tarif Pajak (%)</label>
              <input
                type="number"
                step="0.1"
                min={0}
                max={30}
                value={taxRate}
                onChange={(e) => setTaxRate(Number(e.target.value) || 0)}
                className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold tabular-nums"
              />
            </div>
          </div>

          <div>
            <label className="block font-bold text-slate-700 mb-1">Perlakuan Pajak</label>
            <select
              value={taxMode}
              onChange={(e) => setTaxMode(e.target.value as any)}
              className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
            >
              <option value="store_tax">Dihitung &amp; Disetor Toko (Inklusif PPN Toko)</option>
              <option value="withheld_by_marketplace">Sudah Dipotong Langsung oleh Marketplace</option>
              <option value="non_taxable">Barang Tidak Kena Pajak (Bebas Pajak 0%)</option>
            </select>
          </div>

          {/* Result Card */}
          {simMode === 'recommend_price' ? (
            <div className="bg-teal-50 border border-teal-200 rounded-2xl p-5 space-y-3">
              <div className="flex items-center justify-between">
                <span className="font-bold text-teal-900 flex items-center gap-1.5">
                  <TrendingUp className="w-4 h-4 text-[#0D9488]" />
                  <span>Rekomendasi Harga Tayang di Marketplace</span>
                </span>
                <span className="px-2 py-0.5 rounded-full bg-white text-[#0F766E] border border-teal-200 font-black text-[11px] tabular-nums">
                  Markup +{recMarkupPercent.toFixed(1)}%
                </span>
              </div>
              <div className="text-2xl font-black text-[#0F766E] tabular-nums">
                {formatRupiah(recommendedRounded)}
                <span className="text-xs font-semibold text-teal-700 ml-2">
                  (Eksak: {formatRupiah(recommendedExact)})
                </span>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-2 border-t border-teal-200/70 text-[11px]">
                <div className="bg-white/80 p-2.5 rounded-xl">
                  <span className="text-slate-500 block">Potongan Admin &amp; Promo</span>
                  <span className="font-black text-rose-700 tabular-nums">-{formatRupiah(recAdminFee)}</span>
                </div>
                <div className="bg-white/80 p-2.5 rounded-xl">
                  <span className="text-slate-500 block">Pajak Dipotong MP</span>
                  <span className="font-black text-amber-700 tabular-nums">-{formatRupiah(recTaxWithheld)}</span>
                </div>
                <div className="bg-white/80 p-2.5 rounded-xl">
                  <span className="text-slate-500 block">Estimasi Dana Cair (Net)</span>
                  <span className="font-black text-emerald-700 tabular-nums">{formatRupiah(recNetPayout)}</span>
                </div>
              </div>
            </div>
          ) : (
            <div className="bg-slate-50 border border-slate-200 rounded-2xl p-5 space-y-3">
              <div className="flex items-center justify-between">
                <span className="font-bold text-slate-800 flex items-center gap-1.5">
                  <Store className="w-4 h-4 text-[#0D9488]" />
                  <span>Ringkasan Pencairan &amp; Laba Bersih</span>
                </span>
                <span
                  className={`px-2 py-0.5 rounded-full font-black text-[11px] tabular-nums ${
                    netProfit1 >= 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'
                  }`}
                >
                  Laba: {formatRupiah(netProfit1)}
                </span>
              </div>
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px]">
                <div className="bg-white p-2.5 rounded-xl border border-slate-200">
                  <span className="text-slate-500 block">Potongan MP</span>
                  <span className="font-black text-rose-700 tabular-nums">-{formatRupiah(mpAdminFee1)}</span>
                </div>
                <div className="bg-white p-2.5 rounded-xl border border-slate-200">
                  <span className="text-slate-500 block">Pajak Dipotong MP</span>
                  <span className="font-black text-amber-700 tabular-nums">-{formatRupiah(mpTaxWithheld1)}</span>
                </div>
                <div className="bg-white p-2.5 rounded-xl border border-slate-200">
                  <span className="text-slate-500 block">Dana Cair (Net Payout)</span>
                  <span className="font-black text-[#0D9488] tabular-nums">{formatRupiah(mpNetPayout1)}</span>
                </div>
                <div className="bg-white p-2.5 rounded-xl border border-slate-200">
                  <span className="text-slate-500 block">Laba Setelah HPP</span>
                  <span
                    className={`font-black tabular-nums ${
                      netProfit1 >= 0 ? 'text-emerald-700' : 'text-rose-700'
                    }`}
                  >
                    {formatRupiah(netProfit1)}
                  </span>
                </div>
              </div>
              {netProfit1 < 0 && (
                <div className="p-2.5 bg-rose-50 border border-rose-200 rounded-xl text-[11px] text-rose-800 flex items-center gap-1.5">
                  <AlertCircle className="w-4 h-4 shrink-0" />
                  <span>Harga jual saat ini mengalami rugi setelah dipotong biaya marketplace &amp; modal HPP.</span>
                </div>
              )}
            </div>
          )}
        </div>

        <div className="bg-slate-50 p-4 px-6 border-t border-slate-200 flex justify-end shrink-0">
          <button
            type="button"
            onClick={onClose}
            className="px-5 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold cursor-pointer"
          >
            Tutup Simulator
          </button>
        </div>
      </div>
    </div>
  );
};
