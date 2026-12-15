import React from 'react';
import {
  IonButton,
  IonButtons,
  IonHeader,
  IonIcon,
  IonItem,
  IonLabel,
  IonList,
  IonModal,
  IonTitle,
  IonToolbar,
} from '@ionic/react';
import {
  addOutline,
  cardOutline,
  closeOutline,
  documentTextOutline,
  personAddOutline,
  personOutline,
  pricetagOutline,
  removeOutline,
  starOutline,
  timeOutline,
  trashOutline,
} from 'ionicons/icons';
import { usePosStore } from '../../../stores/usePosStore';
import { useExperience } from '../../../hooks/useExperience';
import { getEffectiveTaxConfig } from '../../../services/api/storeSettingsService';

interface IonicPosCartSheetProps {
  isOpen: boolean;
  onDismiss: () => void;
  onOpenCustomerModal: () => void;
  onOpenRecipientModal: () => void;
  onOpenDiscountModal: () => void;
  onOpenHeldOrdersModal: () => void;
  onProceedPayment: () => void;
}

/**
 * Keranjang Kasir Mobile berbasis IonModal bottom sheet dengan breakpoints.
 * Memakai 100% state & kalkulasi dari usePosStore tanpa logika duplikat.
 */
export const IonicPosCartSheet: React.FC<IonicPosCartSheetProps> = ({
  isOpen,
  onDismiss,
  onOpenCustomerModal,
  onOpenRecipientModal,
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
    customerPoints,
    recipientName,
    recipientMode,
    enableRecipients,
    redeemedPoints,
    pointsDiscount,
    redeemPoints,
    orderNote,
    setOrderNote,
    getSubtotal,
    getTotalDiscounts,
    getTaxAmount,
    getRoundingAmount,
    disableRounding,
    setDisableRounding,
    getGrandTotal,
    heldOrders,
  } = usePosStore();

  const handleToggleRedeemPoints = () => {
    if (redeemedPoints > 0) {
      redeemPoints(0);
    } else {
      const maxPoints = Math.min(customerPoints, Math.floor(getSubtotal() / 100));
      redeemPoints(maxPoints);
    }
  };

  const { mode: experienceMode } = useExperience();
  const isSimpleMode = experienceMode === 'simple';

  const subtotal = getSubtotal();
  const discounts = getTotalDiscounts();
  const tax = getTaxAmount();
  const rounding = getRoundingAmount();
  const grandTotal = getGrandTotal();
  const totalItemCount = cart.reduce((a, b) => a + b.quantity, 0);
  const taxConfig = getEffectiveTaxConfig();

  return (
    <IonModal
      isOpen={isOpen}
      onDidDismiss={onDismiss}
      className="salampos-cart-sheet-modal"
    >
      <div className="flex flex-col h-full bg-white overflow-hidden density-compact">
        <IonHeader className="shrink-0 salampos-sheet-header">
          <div className="pt-1.5 pb-0.5 flex justify-center bg-white">
            <div className="w-9 h-1 rounded-full bg-slate-300" />
          </div>
          <IonToolbar className="salampos-sheet-toolbar">
            <IonTitle className="text-[14px] font-bold text-slate-900">
              Keranjang ({totalItemCount} Item)
            </IonTitle>
            <IonButtons slot="end">
              {cart.length > 0 && (
                <IonButton
                  color="danger"
                  onClick={() => {
                    clearCart();
                    onDismiss();
                  }}
                >
                  Kosongkan
                </IonButton>
              )}
              <IonButton onClick={onDismiss} aria-label="Tutup keranjang">
                <IonIcon slot="icon-only" icon={closeOutline} />
              </IonButton>
            </IonButtons>
          </IonToolbar>

          {/* Quick Actions Strip */}
          <div className="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center gap-2 overflow-x-auto scrollbar-none">
            <button
              type="button"
              onClick={onOpenCustomerModal}
              className="min-h-[36px] px-3 py-1 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform"
            >
              <IonIcon icon={personOutline} className="text-[#0D9488]" />
              <span className="max-w-[120px] truncate">{customerName}</span>
            </button>

            {recipientMode !== 'off' && enableRecipients && (
              <button
                type="button"
                onClick={onOpenRecipientModal}
                className={`min-h-[36px] px-3 py-1 rounded-xl border text-xs font-bold flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform ${
                  recipientName
                    ? 'bg-teal-50 border-teal-300 text-[#0F766E]'
                    : recipientMode === 'required'
                    ? 'bg-amber-50 border-amber-300 text-amber-800'
                    : 'bg-white border-slate-200 text-slate-700'
                }`}
              >
                <IonIcon icon={personAddOutline} className="text-[#0D9488]" />
                <span className="max-w-[120px] truncate">
                  {recipientName || (recipientMode === 'required' ? 'Penerima *' : 'Penerima')}
                </span>
              </button>
            )}

            <button
              type="button"
              onClick={onOpenDiscountModal}
              className={`min-h-[36px] px-3 py-1 rounded-xl border text-xs font-bold flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform ${
                discounts + pointsDiscount > 0
                  ? 'bg-teal-50 border-teal-300 text-[#0F766E]'
                  : 'bg-white border-slate-200 text-slate-700'
              }`}
            >
              <IonIcon icon={pricetagOutline} className="text-[#0D9488]" />
              <span className="tabular-nums">
                {discounts + pointsDiscount > 0
                  ? `-Rp ${(discounts + pointsDiscount).toLocaleString('id-ID')}`
                  : 'Diskon'}
              </span>
            </button>

            {customerPoints > 0 && (
              <button
                type="button"
                onClick={handleToggleRedeemPoints}
                className={`min-h-[36px] px-3 py-1 rounded-xl border text-xs font-bold flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform ${
                  redeemedPoints > 0
                    ? 'bg-amber-50 border-amber-300 text-amber-800'
                    : 'bg-white border-slate-200 text-slate-700'
                }`}
              >
                <IonIcon icon={starOutline} className="text-amber-500" />
                <span className="tabular-nums">
                  {redeemedPoints > 0 ? 'Batal Poin' : `Tukar Poin (${customerPoints})`}
                </span>
              </button>
            )}

            <button
              type="button"
              onClick={() => {
                onDismiss();
                onOpenHeldOrdersModal();
              }}
              className={`min-h-[36px] px-3 py-1 rounded-xl border text-xs font-bold flex items-center gap-1.5 shrink-0 active:scale-95 transition-transform ${
                heldOrders.length > 0
                  ? 'border-amber-200 bg-amber-50 text-amber-800'
                  : 'border-slate-200 bg-white text-slate-700'
              }`}
            >
              <IonIcon icon={timeOutline} className={heldOrders.length > 0 ? 'text-amber-600' : 'text-teal-700'} />
              <span className="tabular-nums">
                Tahan{heldOrders.length > 0 ? ` (${heldOrders.length})` : ''}
              </span>
            </button>
          </div>
        </IonHeader>

        <div className="flex-1 min-h-0 overflow-y-auto bg-white">
          {cart.length === 0 ? (
            <div className="py-12 px-4 text-center text-slate-400">
              <p className="text-xs font-semibold">Keranjang masih kosong.</p>
            </div>
          ) : (
            <IonList lines="full" className="py-1">
              {cart.map((item) => {
                const hasMultiUnits =
                  Array.isArray(item.available_units) && item.available_units.length > 1;
                return (
                  <IonItem key={item.product_variant_id}>
                    <IonLabel className="py-1.5">
                      <h4 className="text-[12px] font-medium text-slate-900 truncate">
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
                            className="px-1.5 py-0.5 rounded-md border border-slate-200 bg-slate-50 text-[11px] font-bold text-slate-700"
                          >
                            {item.available_units?.map((u) => (
                              <option
                                key={String(u.unit_id ?? u.unit_name)}
                                value={String(u.unit_id ?? '')}
                              >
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
                        <span className="font-semibold text-slate-800">
                          Rp {item.subtotal.toLocaleString('id-ID')}
                        </span>
                      </div>
                    </IonLabel>

                    <div slot="end" className="flex items-center gap-1 shrink-0">
                      <div className="flex items-center bg-slate-50 border border-slate-200 rounded-xl">
                        <button
                          type="button"
                          onClick={() => updateQuantity(item.product_variant_id, -1)}
                          aria-label={`Kurangi jumlah ${item.product_name}`}
                          className="w-11 h-11 flex items-center justify-center text-slate-600 active:scale-90 transition-transform"
                        >
                          <IonIcon icon={removeOutline} className="text-base" />
                        </button>
                        <span className="w-7 text-center text-[12px] font-semibold text-slate-900 tabular-nums">
                          {item.quantity}
                        </span>
                        <button
                          type="button"
                          onClick={() => updateQuantity(item.product_variant_id, 1)}
                          aria-label={`Tambah jumlah ${item.product_name}`}
                          className="w-11 h-11 flex items-center justify-center text-[#0D9488] active:scale-90 transition-transform"
                        >
                          <IonIcon icon={addOutline} className="text-base" />
                        </button>
                      </div>

                      <button
                        type="button"
                        onClick={() => removeItem(item.product_variant_id)}
                        aria-label={`Hapus ${item.product_name}`}
                        className="w-10 h-10 flex items-center justify-center text-slate-400 hover:text-rose-600 rounded-xl"
                      >
                        <IonIcon icon={trashOutline} className="text-base" />
                      </button>
                    </div>
                  </IonItem>
                );
              })}
            </IonList>
          )}
        </div>

        <div className="shrink-0 p-3 border-t border-slate-200 bg-white space-y-2 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))]">
          {/* Catatan Transaksi */}
          <div className="flex items-center gap-2 px-2.5 py-1.5 rounded-[var(--radius-control)] border border-slate-200 bg-slate-50/70 focus-within:border-[#0D9488] focus-within:bg-white transition-colors">
            <IonIcon icon={documentTextOutline} className="text-slate-400 shrink-0 text-sm" />
            <input
              type="text"
              value={orderNote}
              onChange={(e) => setOrderNote(e.target.value)}
              placeholder="Catatan transaksi (opsional)..."
              aria-label="Catatan transaksi"
              className="w-full bg-transparent text-xs font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none"
            />
          </div>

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
            {pointsDiscount > 0 && (
              <div className="flex justify-between text-amber-700 font-bold">
                <span>Tukar Poin Member ({redeemedPoints} pt)</span>
                <span className="tabular-nums">-Rp {pointsDiscount.toLocaleString('id-ID')}</span>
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
                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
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
            <div className="pt-1.5 border-t border-slate-200 flex justify-between items-baseline">
              <span className="text-[13px] font-bold text-slate-900">Total Pembayaran</span>
              <span className="text-[18px] font-extrabold text-[#0D9488] tabular-nums">
                Rp {grandTotal.toLocaleString('id-ID')}
              </span>
            </div>
          </div>

          <IonButton
            expand="block"
            color="primary"
            disabled={cart.length === 0}
            onClick={onProceedPayment}
            className="min-h-[44px] h-[44px] text-[13px] font-bold"
          >
            <IonIcon slot="start" icon={cardOutline} />
            {isSimpleMode ? 'Bayar' : 'Lanjut ke Pembayaran'}
          </IonButton>
        </div>
      </div>
    </IonModal>
  );
};
