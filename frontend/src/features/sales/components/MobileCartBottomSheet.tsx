import React from 'react';
import {
  ShoppingBag,
  X,
  User,
  Percent,
  Clock,
  Minus,
  Plus,
  Trash2,
  CreditCard,
  PauseCircle,
} from 'lucide-react';
import { usePosStore } from '../../../stores/usePosStore';
import { useExperience } from '../../../hooks/useExperience';
import { getEffectiveTaxConfig } from '../../../services/api/storeSettingsService';

interface MobileCartBottomSheetProps {
  isOpen: boolean;
  onClose: () => void;
  onOpenCustomerModal: () => void;
  onOpenDiscountModal: () => void;
  onOpenHeldOrdersModal: () => void;
  onProceedPayment: () => void;
}

/**
 * Bottom sheet keranjang & ringkasan pembayaran bergaya APK native
 * khusus untuk perangkat mobile (< 768px).
 */
export const MobileCartBottomSheet: React.FC<MobileCartBottomSheetProps> = ({
  isOpen,
  onClose,
  onOpenCustomerModal,
  onOpenDiscountModal,
  onOpenHeldOrdersModal,
  onProceedPayment,
}) => {
  const {
    cart,
    updateQuantity,
    updateItemUnit,
    removeItem,
    clearCart,
    customerName,
    getSubtotal,
    getTotalDiscounts,
    getTaxAmount,
    getRoundingAmount,
    disableRounding,
    setDisableRounding,
    getGrandTotal,
    holdCurrentOrder,
    heldOrders,
  } = usePosStore();

  const { mode: experienceMode } = useExperience();
  const isSimpleMode = experienceMode === 'simple';

  if (!isOpen) return null;

  const subtotal = getSubtotal();
  const discounts = getTotalDiscounts();
  const tax = getTaxAmount();
  const rounding = getRoundingAmount();
  const grandTotal = getGrandTotal();
  const totalItemCount = cart.reduce((a, b) => a + b.quantity, 0);
  const taxConfig = getEffectiveTaxConfig();

  return (
    <div
      className="fixed inset-0 z-50 flex flex-col justify-end bg-slate-900/50 backdrop-blur-[2px] md:hidden animate-fade-in"
      onClick={onClose}
      role="dialog"
      aria-modal="true"
      aria-label="Keranjang Belanja Mobile"
    >
      <div
        className="w-full max-h-[88dvh] bg-white rounded-t-3xl shadow-2xl border-t border-slate-200 flex flex-col overflow-hidden pb-[env(safe-area-inset-bottom,0px)]"
        onClick={(e) => e.stopPropagation()}
      >
        {/* Drag Handle Indicator */}
        <div className="pt-2.5 pb-1 flex justify-center shrink-0">
          <div className="w-10 h-1.5 rounded-full bg-slate-300" />
        </div>

        {/* Sheet Header */}
        <div className="px-4 py-2.5 border-b border-slate-200 flex items-center justify-between bg-white shrink-0">
          <div className="flex items-center space-x-2.5">
            <div className="w-9 h-9 rounded-xl bg-teal-50 border border-teal-100 flex items-center justify-center">
              <ShoppingBag className="w-4.5 h-4.5 text-[#0D9488]" />
            </div>
            <div>
              <h3 className="font-extrabold text-slate-900 text-sm leading-tight">
                Keranjang Belanja
              </h3>
              <p className="text-[11px] font-semibold text-slate-500 tabular-nums">
                {totalItemCount} item • {cart.length} produk
              </p>
            </div>
          </div>

          <div className="flex items-center gap-1.5">
            {cart.length > 0 && (
              <button
                type="button"
                onClick={() => {
                  clearCart();
                  onClose();
                }}
                className="min-h-[40px] px-2.5 rounded-xl text-xs font-bold text-rose-600 hover:bg-rose-50 active:scale-95 transition-all"
              >
                Kosongkan
              </button>
            )}
            <button
              type="button"
              onClick={onClose}
              aria-label="Tutup keranjang"
              className="min-w-[44px] min-h-[44px] flex items-center justify-center text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-xl active:scale-95 transition-all"
            >
              <X className="w-5 h-5" />
            </button>
          </div>
        </div>

        {/* Quick Action Chips */}
        <div className="px-4 py-2.5 border-b border-slate-100 bg-slate-50/70 flex items-center gap-2 overflow-x-auto shrink-0">
          <button
            type="button"
            onClick={onOpenCustomerModal}
            className="min-h-[40px] px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform"
          >
            <User className="w-3.5 h-3.5 text-[#0D9488]" />
            <span className="max-w-[120px] truncate">{customerName}</span>
          </button>

          <button
            type="button"
            onClick={onOpenDiscountModal}
            className={`min-h-[40px] px-3 py-1.5 rounded-xl border text-xs font-bold flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform ${
              discounts > 0
                ? 'bg-teal-50 border-teal-300 text-[#0F766E]'
                : 'bg-white border-slate-200 text-slate-700'
            }`}
          >
            <Percent className="w-3.5 h-3.5 text-[#0D9488]" />
            <span className="tabular-nums">
              {discounts > 0 ? `-Rp ${discounts.toLocaleString('id-ID')}` : 'Diskon'}
            </span>
          </button>

          {cart.length > 0 && (
            <button
              type="button"
              onClick={() => {
                holdCurrentOrder();
                onClose();
              }}
              className="min-h-[40px] px-3 py-1.5 rounded-xl border border-amber-200 bg-amber-50 text-xs font-bold text-amber-800 flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform"
            >
              <PauseCircle className="w-3.5 h-3.5 text-amber-600" />
              <span>Tahan Nota</span>
            </button>
          )}

          <button
            type="button"
            onClick={() => {
              onClose();
              onOpenHeldOrdersModal();
            }}
            className="min-h-[40px] px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform"
          >
            <Clock className="w-3.5 h-3.5 text-teal-700" />
            <span className="tabular-nums">
              Ditahan{heldOrders.length > 0 ? ` (${heldOrders.length})` : ''}
            </span>
          </button>
        </div>

        {/* Compact Cart Items List */}
        <div className="flex-1 overflow-y-auto px-3.5 py-2.5 space-y-2 bg-slate-50/40">
          {cart.length === 0 ? (
            <div className="py-10 text-center text-slate-400">
              <ShoppingBag className="w-10 h-10 mx-auto mb-2 opacity-30" />
              <p className="text-xs font-semibold">Keranjang masih kosong</p>
            </div>
          ) : (
            cart.map((item) => {
              const hasMultiUnits =
                Array.isArray(item.available_units) && item.available_units.length > 1;
              return (
                <div
                  key={item.product_variant_id}
                  className="flex items-center justify-between gap-2 px-3 py-2.5 min-h-[58px] rounded-2xl border border-slate-200 bg-white shadow-2xs"
                >
                  <div className="flex-1 min-w-0">
                    <h4 className="text-xs font-bold text-slate-900 truncate">
                      {item.product_name}
                    </h4>
                    <div className="flex items-center flex-wrap gap-1.5 mt-0.5 text-[11px] text-slate-500 tabular-nums">
                      <span>Rp {item.unit_price.toLocaleString('id-ID')}</span>
                      {hasMultiUnits ? (
                        <select
                          aria-label={`Pilih satuan ${item.product_name}`}
                          value={String(item.unit_id ?? '')}
                          onChange={(e) => {
                            const selected = item.available_units?.find(
                              (u) => String(u.unit_id ?? '') === e.target.value
                            );
                            if (selected) {
                              updateItemUnit(item.product_variant_id, selected.unit_name);
                            }
                          }}
                          className="px-1.5 py-0.5 rounded-md border border-slate-200 bg-slate-50 text-[10px] font-bold text-slate-700"
                        >
                          {item.available_units?.map((u) => (
                            <option key={String(u.unit_id ?? u.unit_name)} value={String(u.unit_id ?? '')}>
                              {u.unit_symbol || u.unit_name}
                            </option>
                          ))}
                        </select>
                      ) : item.unit_symbol ? (
                        <span className="px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-bold text-slate-600">
                          /{item.unit_symbol}
                        </span>
                      ) : null}
                      <span>•</span>
                      <span className="font-bold text-slate-800">
                        Rp {item.subtotal.toLocaleString('id-ID')}
                      </span>
                    </div>
                  </div>

                  <div className="flex items-center gap-1.5 shrink-0">
                    <div className="flex items-center bg-slate-50 border border-slate-200 rounded-xl">
                      <button
                        type="button"
                        onClick={() => updateQuantity(item.product_variant_id, -1)}
                        aria-label={`Kurangi jumlah ${item.product_name}`}
                        className="w-10 h-10 flex items-center justify-center text-slate-600 active:scale-90 transition-transform"
                      >
                        <Minus className="w-3.5 h-3.5" />
                      </button>
                      <span className="w-7 text-center text-xs font-extrabold text-slate-900 tabular-nums">
                        {item.quantity}
                      </span>
                      <button
                        type="button"
                        onClick={() => updateQuantity(item.product_variant_id, 1)}
                        aria-label={`Tambah jumlah ${item.product_name}`}
                        className="w-10 h-10 flex items-center justify-center text-[#0D9488] active:scale-90 transition-transform"
                      >
                        <Plus className="w-3.5 h-3.5" />
                      </button>
                    </div>

                    <button
                      type="button"
                      onClick={() => removeItem(item.product_variant_id)}
                      aria-label={`Hapus ${item.product_name}`}
                      className="w-10 h-10 flex items-center justify-center text-slate-400 hover:text-rose-600 rounded-xl active:scale-90 transition-all"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>
                </div>
              );
            })
          )}
        </div>

        {/* Sticky Bottom Summary & Payment CTA */}
        <div className="p-4 border-t border-slate-200 bg-white space-y-3 shrink-0">
          <div className="space-y-1 text-xs">
            <div className="flex justify-between text-slate-600">
              <span>Subtotal</span>
              <span className="tabular-nums font-semibold">
                Rp {subtotal.toLocaleString('id-ID')}
              </span>
            </div>
            {discounts > 0 && (
              <div className="flex justify-between text-[#0D9488] font-bold">
                <span>Diskon</span>
                <span className="tabular-nums">-Rp {discounts.toLocaleString('id-ID')}</span>
              </div>
            )}
            {taxConfig.taxEnabled && (
              <div className="flex justify-between text-slate-600">
                <span>
                  {taxConfig.taxLabel}
                  {taxConfig.taxInclusive ? ' (Termasuk Harga)' : ''}
                </span>
                <span className="tabular-nums font-semibold">
                  Rp {tax.toLocaleString('id-ID')}
                </span>
              </div>
            )}
            {!isSimpleMode && (taxConfig.roundingMode > 0 || rounding !== 0) && (
              <div className="flex justify-between items-center text-slate-600">
                <div className="flex items-center gap-1.5">
                  <span>{taxConfig.roundingLabel}</span>
                  <button
                    type="button"
                    onClick={() => setDisableRounding(!disableRounding)}
                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold border transition-colors ${
                      disableRounding
                        ? 'bg-slate-100 text-slate-500 border-slate-300'
                        : 'bg-teal-50 text-[#0F766E] border-teal-200'
                    }`}
                  >
                    {disableRounding ? 'Nonaktif' : 'Aktif'}
                  </button>
                </div>
                <span className="tabular-nums">
                  {rounding >= 0 ? '' : '-'}Rp {Math.abs(rounding).toLocaleString('id-ID')}
                </span>
              </div>
            )}
            <div className="pt-2 border-t border-slate-200 flex justify-between items-baseline">
              <span className="text-sm font-bold text-slate-900">Total Pembayaran</span>
              <span className="text-xl font-black text-[#0D9488] tabular-nums">
                Rp {grandTotal.toLocaleString('id-ID')}
              </span>
            </div>
          </div>

          <button
            type="button"
            disabled={cart.length === 0}
            onClick={onProceedPayment}
            className="w-full min-h-[48px] py-3.5 bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 text-white rounded-2xl font-bold text-sm flex items-center justify-center space-x-2 shadow-lg shadow-teal-900/20 active:scale-[0.99] transition-all"
          >
            <CreditCard className="w-4 h-4" />
            <span>{isSimpleMode ? 'Bayar' : 'Lanjut ke Pembayaran'}</span>
          </button>
        </div>
      </div>
    </div>
  );
};
