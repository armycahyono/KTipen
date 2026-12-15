import React from 'react';
import { AlertCircle, Store, Truck } from 'lucide-react';
import type { PublicStorefrontBundle } from '../../../services/api/omnichannelService';
import type { StorefrontCheckoutFormState } from '../templates/types';
import { StorefrontInput, StorefrontButton } from './FormControls';

export interface StorefrontCheckoutFormProps {
  bundle: PublicStorefrontBundle;
  checkoutForm: StorefrontCheckoutFormState;
  cartSubtotal: number;
  formatRupiah: (val: number) => string;
  variant?: 'classic' | 'minimal';
}

export const StorefrontCheckoutForm: React.FC<StorefrontCheckoutFormProps> = ({
  bundle,
  checkoutForm,
  cartSubtotal,
  formatRupiah,
  variant = 'classic',
}) => {
  const isMinimal = variant === 'minimal';
  const belowMinOrder =
    bundle.settings.min_order_amount > 0 && cartSubtotal < bundle.settings.min_order_amount;

  return (
    <div className="space-y-4 text-xs">
      {checkoutForm.checkoutError && (
        <div
          role="alert"
          className="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs font-semibold text-rose-800 flex items-start gap-2"
        >
          <AlertCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
          <span>{checkoutForm.checkoutError}</span>
        </div>
      )}

      {belowMinOrder && (
        <div className="p-3 bg-amber-50 border border-amber-200 rounded-xl text-[11px] font-semibold text-amber-800 tabular-nums">
          Minimal belanja di toko ini adalah {formatRupiah(bundle.settings.min_order_amount)}.
        </div>
      )}

      {/* 1. Informasi Pembeli */}
      <div className="space-y-2.5">
        <div className="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
          1. Informasi Pembeli
        </div>
        <StorefrontInput
          label="Nama Pembeli *"
          type="text"
          required
          value={checkoutForm.customerName}
          onChange={(e) => checkoutForm.setCustomerName(e.target.value)}
          placeholder="Nama lengkap Anda"
        />
        <StorefrontInput
          label="No. WhatsApp / HP *"
          type="tel"
          required
          value={checkoutForm.customerPhone}
          onChange={(e) => checkoutForm.setCustomerPhone(e.target.value)}
          placeholder="0812xxxxxxxx"
          className="tabular-nums"
        />
      </div>

      {/* 2. Metode Penerimaan Pesanan */}
      <div className="space-y-2">
        <div className="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
          2. Metode Pengambilan
        </div>
        <div className="grid grid-cols-2 gap-2">
          {bundle.settings.pickup_in_store_enabled && (
            <button
              type="button"
              onClick={() => checkoutForm.setDeliveryMethod('pickup')}
              className={`min-h-[44px] p-2.5 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-colors cursor-pointer ${
                checkoutForm.deliveryMethod === 'pickup'
                  ? 'bg-slate-50 text-slate-900'
                  : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
              }`}
              style={
                checkoutForm.deliveryMethod === 'pickup'
                  ? {
                      borderColor: 'var(--sf-primary)',
                      backgroundColor: isMinimal ? '#F8FAFC' : 'var(--sf-primary-soft)',
                      color: isMinimal ? '#0F172A' : 'var(--sf-primary)',
                    }
                  : undefined
              }
            >
              <Store className="w-3.5 h-3.5 shrink-0" />
              <span>Ambil di Toko</span>
            </button>
          )}
          {bundle.settings.delivery_enabled && (
            <button
              type="button"
              onClick={() => checkoutForm.setDeliveryMethod('delivery')}
              className={`min-h-[44px] p-2.5 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition-colors cursor-pointer ${
                checkoutForm.deliveryMethod === 'delivery'
                  ? 'bg-slate-50 text-slate-900'
                  : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
              }`}
              style={
                checkoutForm.deliveryMethod === 'delivery'
                  ? {
                      borderColor: 'var(--sf-primary)',
                      backgroundColor: isMinimal ? '#F8FAFC' : 'var(--sf-primary-soft)',
                      color: isMinimal ? '#0F172A' : 'var(--sf-primary)',
                    }
                  : undefined
              }
            >
              <Truck className="w-3.5 h-3.5 shrink-0" />
              <span>Kirim Kurir</span>
            </button>
          )}
        </div>
      </div>

      {/* 3. Alamat Pengiriman (jika delivery) */}
      {checkoutForm.deliveryMethod === 'delivery' && (
        <div className="space-y-2.5">
          <div className="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
            3. Alamat Pengiriman
          </div>
          {bundle.settings.warehouse_name && (
            <div
              className="p-2.5 rounded-xl border text-[11px]"
              style={{
                backgroundColor: 'var(--sf-primary-soft)',
                borderColor: 'var(--sf-border)',
                color: 'var(--sf-text-primary)',
              }}
            >
              <span className="font-bold">Pickup Kurir dari: </span>
              <span>
                {bundle.settings.warehouse_name}
                {bundle.settings.warehouse_address
                  ? ` (${bundle.settings.warehouse_address})`
                  : ''}
              </span>
            </div>
          )}
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">
              Alamat Pengiriman *
            </label>
            <textarea
              rows={2}
              required
              value={checkoutForm.shippingAddress}
              onChange={(e) => checkoutForm.setShippingAddress(e.target.value)}
              placeholder="Jalan, RT/RW, patokan rumah..."
              className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:bg-white focus:ring-2 focus:ring-slate-900/10 focus:border-slate-400"
            />
          </div>
          <StorefrontInput
            label="Kota / Kecamatan"
            type="text"
            value={checkoutForm.shippingCity}
            onChange={(e) => checkoutForm.setShippingCity(e.target.value)}
            placeholder="Contoh: Kediri"
          />

          {/* Pilihan Layanan Pengiriman & Ongkos Kirim */}
          {(bundle.settings.shipping_options && bundle.settings.shipping_options.length > 0) ? (
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Layanan Pengiriman *
              </label>
              <select
                required
                value={checkoutForm.shippingRateId ?? ''}
                onChange={(e) => {
                  const val = e.target.value ? Number(e.target.value) : null;
                  checkoutForm.setShippingRateId?.(val);
                }}
                className="w-full min-h-[44px] px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:bg-white focus:ring-2 focus:ring-slate-900/10 tabular-nums"
              >
                {bundle.settings.shipping_options.map((opt) => (
                  <option key={opt.id} value={opt.id}>
                    {opt.label} — {formatRupiah(opt.shipping_cost)}
                  </option>
                ))}
              </select>
            </div>
          ) : (
            <div className="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] font-medium text-amber-800">
              Toko belum mengatur tarif ongkos kirim otomatis. Ongkos kirim akan dikonfirmasi oleh toko sebelum pengiriman.
            </div>
          )}
        </div>
      )}

      {/* 4. Metode Pembayaran & Catatan */}
      <div className="space-y-2.5">
        <div className="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
          {checkoutForm.deliveryMethod === 'delivery'
            ? '4. Pembayaran & Catatan'
            : '3. Pembayaran & Catatan'}
        </div>
        <div>
          <label className="block text-xs font-bold text-slate-700 mb-1">
            Metode Pembayaran
          </label>
          <select
            value={checkoutForm.paymentMethod}
            onChange={(e) => checkoutForm.setPaymentMethod(e.target.value as any)}
            className="w-full min-h-[44px] px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:bg-white focus:ring-2 focus:ring-slate-900/10"
          >
            {bundle.settings.payment_instructions?.bank_transfer_enabled !== false && (
              <option value="transfer">Transfer Bank</option>
            )}
            {bundle.settings.payment_instructions?.qris_enabled !== false && (
              <option value="qris">QRIS</option>
            )}
            <option value="cod_pickup">Bayar di Toko / COD</option>
            <option value="whatsapp">Konfirmasi via WhatsApp</option>
          </select>
        </div>

        <StorefrontInput
          label="Catatan Pesanan (Opsional)"
          type="text"
          value={checkoutForm.notes}
          onChange={(e) => checkoutForm.setNotes(e.target.value)}
          placeholder="Catatan untuk kasir / kurir..."
        />
      </div>

      {/* Submit */}
      <div className="pt-2">
        <StorefrontButton
          type="submit"
          variant="primary"
          size="lg"
          fullWidth
          disabled={checkoutForm.isSubmitting}
          className={isMinimal ? 'rounded-full' : 'rounded-xl'}
        >
          {checkoutForm.isSubmitting ? 'Memproses Pesanan...' : 'Buat Pesanan Sekarang'}
        </StorefrontButton>
      </div>
    </div>
  );
};
