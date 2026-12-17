import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  IonButton,
  IonChip,
  IonIcon,
  IonItem,
  IonLabel,
  IonList,
  IonSearchbar,
  IonSegment,
  IonSegmentButton,
  IonSpinner,
} from '@ionic/react';
import {
  addOutline,
  alertCircleOutline,
  arrowForwardOutline,
  bagHandleOutline,
  cameraOutline,
  checkmarkCircleOutline,
  documentTextOutline,
  gridOutline,
  listOutline,
  personAddOutline,
  personOutline,
  pricetagOutline,
  refreshOutline,
  starOutline,
  timeOutline,
} from 'ionicons/icons';
import { useDeviceMode } from '../../../hooks/useDeviceMode';
import { useExperience } from '../../../hooks/useExperience';
import { usePosStore } from '../../../stores/usePosStore';
import { getCachedStoreSettings } from '../../../services/api/storeSettingsService';
import { crmService } from '../../../services/api/crmService';
import { usePosCatalog } from '../hooks/usePosCatalog';
import { IonicPosCartSheet } from './IonicPosCartSheet';
import { IonicCameraScannerModal } from './IonicCameraScannerModal';
import { CartSidebar } from '../CartSidebar';
import { CustomerSelectModal } from '../CustomerSelectModal';
import { RecipientSelectModal } from '../RecipientSelectModal';
import { DiscountModal } from '../DiscountModal';
import { HeldOrdersModal } from '../HeldOrdersModal';
import { TableSelectModal } from '../TableSelectModal';

/**
 * Presentation Layer Kasir POS berbasis komponen Ionic asli
 * khusus untuk perangkat Mobile (< 768px) dan Tablet (768px–1023px).
 * Seluruh business logic tetap menggunakan usePosStore, usePosCatalog, dan service yang ada.
 */
export const IonicPosCashier: React.FC = () => {
  const { isMobile } = useDeviceMode();
  const { mode: experienceMode, hasFeature } = useExperience();
  const isSimpleMode = experienceMode === 'simple';
  const enableTableManagement = usePosStore((s) => s.enableTableManagement);

  const {
    cart,
    customerName,
    customerPoints,
    recipientName,
    recipientMode,
    enableRecipients,
    setRecipientMode,
    redeemedPoints,
    pointsDiscount,
    redeemPoints,
    orderNote,
    setOrderNote,
    getSubtotal,
    getTotalDiscounts,
    getGrandTotal,
    setIsPaymentModalOpen,
    heldOrders,
    setIsHeldOrdersModalOpen,
  } = usePosStore();

  const {
    catalogViewMode,
    setCatalogViewMode,
    categories,
    filteredProducts,
    selectedCategory,
    setSelectedCategory,
    searchQuery,
    setSearchQuery,
    scanNotification,
    stockWarning,
    setStockWarning,
    allowNegativeStock,
    isLoading,
    isSyncing,
    errorMessage,
    loadProducts,
    handleBarcodeLookup,
    handleAddProduct,
  } = usePosCatalog();

  const [isCustomerModalOpen, setIsCustomerModalOpen] = useState(false);
  const [isRecipientModalOpen, setIsRecipientModalOpen] = useState(false);
  const [isDiscountModalOpen, setIsDiscountModalOpen] = useState(false);
  const [isMobileCartOpen, setIsMobileCartOpen] = useState(false);
  const [isCameraScannerOpen, setIsCameraScannerOpen] = useState(false);
  const [showOrderNoteBar, setShowOrderNoteBar] = useState(false);
  const [, setSettingsTick] = useState(0);
  const resumeCartAfterModalRef = useRef(false);
  const isChainingRecipientRef = useRef(false);

  const openSubModalFromCart = (openFn: () => void) => {
    resumeCartAfterModalRef.current = true;
    setIsMobileCartOpen(false);
    openFn();
  };

  const maybeResumeCart = () => {
    if (resumeCartAfterModalRef.current) {
      resumeCartAfterModalRef.current = false;
      setIsMobileCartOpen(true);
    }
  };

  useEffect(() => {
    const syncCachedPosPolicy = () => {
      const cachedPos = getCachedStoreSettings()?.pos_settings;
      if (cachedPos) {
        usePosStore.getState().syncStorePosSettings(cachedPos);
      }
    };
    syncCachedPosPolicy();
    const handleSettingsUpdated = () => {
      syncCachedPosPolicy();
      setSettingsTick((t) => t + 1);
    };
    window.addEventListener('salampos:store-settings-updated', handleSettingsUpdated);
    return () => window.removeEventListener('salampos:store-settings-updated', handleSettingsUpdated);
  }, []);

  useEffect(() => {
    let active = true;
    crmService
      .getSettings()
      .then((remote) => {
        if (!active || !remote) return;
        try {
          localStorage.setItem('salampos_crm_settings', JSON.stringify(remote));
        } catch {
          // ignore
        }
        if (remote.recipientMode) {
          setRecipientMode(remote.recipientMode);
        }
      })
      .catch(() => {});
    return () => {
      active = false;
    };
  }, [setRecipientMode]);

  const cartQtyByVariant = useMemo(() => {
    const map = new Map<number, number>();
    for (const item of cart) {
      map.set(item.product_variant_id, (map.get(item.product_variant_id) || 0) + item.quantity);
    }
    return map;
  }, [cart]);

  const discounts = getTotalDiscounts();
  const totalDiscountWithPoints = discounts + pointsDiscount;
  const grandTotal = getGrandTotal();
  const totalItemCount = cart.reduce((a, b) => a + b.quantity, 0);

  const handleToggleRedeemPoints = () => {
    if (redeemedPoints > 0) {
      redeemPoints(0);
    } else {
      const maxPoints = Math.min(customerPoints, Math.floor(getSubtotal() / 100));
      redeemPoints(maxPoints);
    }
  };

  return (
    <div className="flex-1 flex flex-col md:flex-row h-full bg-[#f1f5f9] overflow-hidden relative density-compact">
      {/* Katalog Area (HP: full width compact card list | Tablet: left pane workspace + right CartSidebar) */}
      <div className="flex-1 min-w-0 flex flex-col h-full overflow-hidden">
        {/* Search & Quick Filter Bar */}
        <div className="bg-white/95 backdrop-blur-md border-b border-slate-200/80 shrink-0 space-y-1.5 px-2.5 pt-2 pb-1.5">
          <div className="flex items-center gap-1.5">
            <div className="flex-1 min-w-0">
              <IonSearchbar
                value={searchQuery}
                debounce={0}
                placeholder="Cari produk atau scan barcode..."
                onIonInput={(e) => setSearchQuery(String(e.detail.value ?? ''))}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') {
                    e.preventDefault();
                    void handleBarcodeLookup();
                  }
                }}
                className="p-0 salampos-pos-mobile-searchbar"
              />
            </div>
            <button
              type="button"
              onClick={() => setIsCameraScannerOpen(true)}
              aria-label="Scan barcode dengan kamera"
              title="Scan barcode dengan kamera"
              className="w-10 h-10 rounded-[var(--radius-control)] bg-teal-50 border border-teal-200/80 text-[#0F766E] flex items-center justify-center shrink-0 active:scale-95 transition-transform"
            >
              <IonIcon icon={cameraOutline} className="text-[19px]" />
            </button>
            {!isMobile && (
              <IonButton
                fill="clear"
                color="primary"
                onClick={() => void loadProducts(true)}
                aria-label="Segarkan katalog"
                className="shrink-0 m-0 h-9"
              >
                {isLoading || isSyncing ? (
                  <IonSpinner name="crescent" className="w-4 h-4" />
                ) : (
                  <IonIcon slot="icon-only" icon={refreshOutline} className="text-[18px]" />
                )}
              </IonButton>
            )}

            {/* Saklar 1 Tombol: Kartu <-> Daftar */}
            <button
              type="button"
              onClick={() =>
                setCatalogViewMode(catalogViewMode === 'card' ? 'list' : 'card')
              }
              aria-label={
                catalogViewMode === 'card'
                  ? 'Ubah ke tampilan daftar'
                  : 'Ubah ke tampilan kartu'
              }
              title={
                catalogViewMode === 'card'
                  ? 'Ubah ke tampilan daftar'
                  : 'Ubah ke tampilan kartu'
              }
              className="w-10 h-10 rounded-[var(--radius-control)] bg-teal-50 border border-teal-200/80 text-[#0F766E] flex items-center justify-center shrink-0 active:scale-95 transition-transform"
            >
              <IonIcon
                icon={catalogViewMode === 'card' ? listOutline : gridOutline}
                className="text-[19px]"
              />
            </button>
          </div>

          {/* Category Pills */}
          {categories.length > 1 && (
            <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
              {categories.map((cat) => {
                const isActive = selectedCategory === cat;
                return (
                  <button
                    key={cat}
                    type="button"
                    onClick={() => setSelectedCategory(cat)}
                    className={`min-h-[32px] px-3 rounded-full text-xs font-bold capitalize whitespace-nowrap shrink-0 inline-flex items-center transition-colors cursor-pointer ${
                      isActive
                        ? 'bg-teal-50 text-[#0F766E] border border-teal-300'
                        : 'bg-white text-slate-600 border border-slate-200'
                    }`}
                  >
                    <span>{cat}</span>
                  </button>
                );
              })}
            </div>
          )}

          {/* Mobile Quick Chips (Pelanggan, Penerima, Diskon, Poin, Catatan, Ditahan) */}
          {isMobile && (
            <div className="space-y-1">
              <div className="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                <IonChip
                  outline
                  color="primary"
                  onClick={() => setIsCustomerModalOpen(true)}
                  className="m-0 font-semibold shrink-0"
                >
                  <IonIcon icon={personOutline} />
                  <IonLabel className="max-w-[110px] truncate">
                    {customerName}
                    {customerPoints > 0 ? ` (${customerPoints})` : ''}
                  </IonLabel>
                </IonChip>

                {recipientMode !== 'off' && enableRecipients && (
                  <IonChip
                    outline={!recipientName}
                    color={recipientName ? 'primary' : recipientMode === 'required' ? 'warning' : 'medium'}
                    onClick={() => setIsRecipientModalOpen(true)}
                    className="m-0 font-semibold shrink-0"
                  >
                    <IonIcon icon={personAddOutline} />
                    <IonLabel className="max-w-[110px] truncate">
                      {recipientName || (recipientMode === 'required' ? 'Penerima *' : 'Penerima')}
                    </IonLabel>
                  </IonChip>
                )}

                <IonChip
                  outline={totalDiscountWithPoints <= 0}
                  color="primary"
                  onClick={() => setIsDiscountModalOpen(true)}
                  className="m-0 font-semibold shrink-0"
                >
                  <IonIcon icon={pricetagOutline} />
                  <IonLabel className="tabular-nums">
                    {totalDiscountWithPoints > 0
                      ? `-Rp ${totalDiscountWithPoints.toLocaleString('id-ID')}`
                      : 'Diskon'}
                  </IonLabel>
                </IonChip>

                {customerPoints > 0 && (
                  <IonChip
                    outline={redeemedPoints <= 0}
                    color="warning"
                    onClick={handleToggleRedeemPoints}
                    className="m-0 font-semibold shrink-0"
                  >
                    <IonIcon icon={starOutline} />
                    <IonLabel className="tabular-nums">
                      {redeemedPoints > 0 ? 'Batal Poin' : `Poin (${customerPoints})`}
                    </IonLabel>
                  </IonChip>
                )}

                <IonChip
                  outline={!orderNote.trim()}
                  color={orderNote.trim() ? 'primary' : 'medium'}
                  onClick={() => setShowOrderNoteBar((prev) => !prev)}
                  className="m-0 font-semibold shrink-0"
                >
                  <IonIcon icon={documentTextOutline} />
                  <IonLabel className="max-w-[95px] truncate">
                    {orderNote.trim() ? orderNote.trim() : 'Catatan'}
                  </IonLabel>
                </IonChip>

                <IonChip
                  outline
                  color="medium"
                  onClick={() => setIsHeldOrdersModalOpen(true)}
                  className="m-0 font-semibold shrink-0"
                >
                  <IonIcon icon={timeOutline} />
                  <IonLabel className="tabular-nums">
                    Ditahan{heldOrders.length > 0 ? ` (${heldOrders.length})` : ''}
                  </IonLabel>
                </IonChip>

                <IonChip
                  outline
                  color="primary"
                  onClick={() => void loadProducts(true)}
                  className="m-0 font-semibold shrink-0"
                >
                  {isLoading || isSyncing ? (
                    <IonSpinner name="crescent" className="w-3.5 h-3.5" />
                  ) : (
                    <IonIcon icon={refreshOutline} />
                  )}
                  <IonLabel>Segarkan</IonLabel>
                </IonChip>
              </div>

              {showOrderNoteBar && (
                <div className="flex items-center gap-2 px-3 py-1.5 rounded-xl border border-teal-200 bg-teal-50/50">
                  <IonIcon icon={documentTextOutline} className="text-[#0F766E] shrink-0 text-sm" />
                  <input
                    type="text"
                    value={orderNote}
                    onChange={(e) => setOrderNote(e.target.value)}
                    placeholder="Tulis catatan transaksi..."
                    aria-label="Catatan transaksi"
                    className="w-full bg-transparent text-xs font-semibold text-slate-800 placeholder:text-slate-400 focus:outline-none"
                  />
                  {orderNote && (
                    <button
                      type="button"
                      onClick={() => setOrderNote('')}
                      className="text-[11px] font-bold text-slate-500 shrink-0"
                    >
                      Hapus
                    </button>
                  )}
                </div>
              )}
            </div>
          )}

          {/* Feedback Banners */}
          {scanNotification && (
            <div className="text-xs font-semibold text-teal-800 bg-teal-50 border border-teal-200 px-3 py-1.5 rounded-xl flex items-center gap-1.5">
              <IonIcon icon={checkmarkCircleOutline} className="text-[#0F766E] shrink-0" />
              <span className="truncate">{scanNotification}</span>
            </div>
          )}
          {stockWarning && (
            <div
              role="alert"
              className="text-xs font-semibold text-amber-900 bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-xl flex items-center justify-between gap-2"
            >
              <div className="flex items-center gap-1.5 min-w-0">
                <IonIcon icon={alertCircleOutline} className="text-amber-600 shrink-0" />
                <span className="truncate">{stockWarning}</span>
              </div>
              <button
                type="button"
                onClick={() => setStockWarning(null)}
                className="text-[11px] font-bold text-amber-700 shrink-0"
              >
                Tutup
              </button>
            </div>
          )}
        </div>

        {/* Scrollable Product Catalog */}
        <div
          className={`flex-1 overflow-y-auto ${
            isMobile && cart.length > 0 ? 'pb-24' : 'pb-4'
          }`}
        >
          {isLoading ? (
            <div className="h-56 flex flex-col items-center justify-center text-slate-500 gap-2">
              <IonSpinner name="crescent" color="primary" />
              <p className="text-xs font-semibold">Memuat katalog produk...</p>
            </div>
          ) : errorMessage ? (
            <div className="m-4 p-5 bg-rose-50 border border-rose-200 rounded-2xl text-center space-y-3">
              <p className="text-xs font-bold text-rose-700">{errorMessage}</p>
              <IonButton size="small" color="primary" onClick={() => void loadProducts(true)}>
                Muat Ulang
              </IonButton>
            </div>
          ) : filteredProducts.length === 0 ? (
            <div className="py-12 px-4 text-center text-slate-500">
              <p className="text-sm font-bold text-slate-700">
                {searchQuery
                  ? `Tidak ada produk cocok dengan "${searchQuery}".`
                  : 'Belum ada produk aktif di katalog.'}
              </p>
            </div>
          ) : catalogViewMode === 'list' ? (
            /* Tampilan Daftar Produk Ringkas (HP & Tablet) */
            <div className="p-2.5 space-y-1.5">
              {filteredProducts.map((product) => {
                const stock = Number(product.stock_available);
                const isLowStock = stock <= 10 && stock > 0;
                const isOutOfStock = stock <= 0;
                const inCartQty = cartQtyByVariant.get(product.product_variant_id) || 0;

                return (
                  <button
                    key={product.product_variant_id}
                    type="button"
                    onClick={() => handleAddProduct(product)}
                    className={`w-full salampos-card-elevated flex items-center justify-between gap-2 text-left active:scale-[0.98] transition-transform min-h-[52px] px-2.5 py-1.5 ${
                      inCartQty > 0 ? 'ring-1 ring-[#0D9488]/60 bg-teal-50/20' : ''
                    } ${
                      isOutOfStock && !allowNegativeStock ? 'opacity-60' : ''
                    }`}
                  >
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-1.5">
                        <h3 className="text-[12px] font-medium text-slate-900 truncate leading-snug">
                          {product.product_name}
                        </h3>
                        {inCartQty > 0 && (
                          <span className="px-1.5 py-0.2 rounded-full bg-[#0D9488] text-white text-[10px] font-medium tabular-nums shrink-0">
                            {inCartQty}x
                          </span>
                        )}
                      </div>
                      <div className="flex items-center gap-1.5 mt-0.5 sp-secondary">
                        <span className="text-[12.5px] font-semibold text-[#0F766E] tabular-nums">
                          Rp {Number(product.price).toLocaleString('id-ID')} /{' '}
                          {product.unit_symbol || 'Pcs'}
                        </span>
                        <span>•</span>
                        <span
                          className={`font-semibold tabular-nums ${
                            isOutOfStock
                              ? 'text-rose-600'
                              : isLowStock
                              ? 'text-amber-700'
                              : 'text-slate-500'
                          }`}
                        >
                          {isOutOfStock
                            ? 'Habis'
                            : `Stok ${Number(stock).toLocaleString('id-ID')}`}
                        </span>
                      </div>
                    </div>

                    <div className="w-8 h-8 rounded-[var(--radius-control)] bg-teal-50 text-[#0D9488] flex items-center justify-center shrink-0">
                      <IonIcon icon={addOutline} className="text-[18px]" />
                    </div>
                  </button>
                );
              })}
            </div>
          ) : (
            /* Tampilan Kartu Produk Ringkas (HP 2 Kolom / Tablet 2 Kolom + CartSidebar) */
            <div
              className={`grid gap-2 p-2.5 ${
                isMobile ? 'grid-cols-2' : 'grid-cols-2 lg:grid-cols-3'
              }`}
            >
              {filteredProducts.map((product) => {
                const stock = Number(product.stock_available);
                const isLowStock = stock <= 10 && stock > 0;
                const isOutOfStock = stock <= 0;
                const inCartQty = cartQtyByVariant.get(product.product_variant_id) || 0;
                const initials = product.product_name
                  .split(/\s+/)
                  .filter(Boolean)
                  .slice(0, 2)
                  .map((word) => word[0]?.toUpperCase() || '')
                  .join('') || 'SP';

                return (
                  <button
                    key={product.product_variant_id}
                    type="button"
                    onClick={() => handleAddProduct(product)}
                    className={`salampos-card-elevated overflow-hidden flex flex-col justify-between text-left active:scale-[0.98] transition-all cursor-pointer ${
                      inCartQty > 0 ? 'ring-2 ring-[#0D9488]/70' : ''
                    } ${
                      isOutOfStock && !allowNegativeStock
                        ? 'opacity-60'
                        : ''
                    }`}
                  >
                    {/* Foto Produk Tanpa Frame + Overlay Kategori & Stok */}
                    <div
                      className={`relative h-24 md:h-28 w-full overflow-hidden flex items-center justify-center shrink-0 ${
                        product.image_url ? '' : 'bg-teal-50/75'
                      }`}
                    >
                      {product.image_url ? (
                        <img
                          src={product.image_url}
                          alt={product.product_name}
                          className="w-full h-full object-cover"
                          loading="lazy"
                        />
                      ) : (
                        <span className="text-sm font-bold text-[#0F766E] tracking-wide">
                          {initials}
                        </span>
                      )}
                      {product.image_url && (
                        <div className="absolute inset-x-0 top-0 h-12 bg-gradient-to-b from-black/35 via-black/10 to-transparent pointer-events-none" />
                      )}
                      <div className="absolute top-1.5 left-1.5 right-1.5 flex items-start justify-between gap-1 pointer-events-none">
                        <span className="text-[9.5px] font-bold uppercase px-1.5 py-0.5 rounded bg-white/90 backdrop-blur-xs text-slate-800 shadow-xs truncate max-w-[55%]">
                          {product.category || 'Umum'}
                        </span>
                        <span
                          className={`text-[9.5px] font-bold px-1.5 py-0.5 rounded tabular-nums shrink-0 shadow-xs backdrop-blur-xs ${
                            isOutOfStock
                              ? 'bg-rose-50/95 text-rose-800 border border-rose-200'
                              : isLowStock
                              ? 'bg-amber-50/95 text-amber-800 border border-amber-200'
                              : 'bg-white/90 text-[#0F766E]'
                          }`}
                        >
                          {isOutOfStock ? 'Habis' : `Stok ${Number(stock).toLocaleString('id-ID')}`}
                        </span>
                      </div>
                      {inCartQty > 0 && (
                        <span className="absolute bottom-1.5 right-1.5 px-1.5 py-0.5 rounded-full bg-[#0D9488] text-white text-[10px] font-bold tabular-nums shadow-xs">
                          {inCartQty}x
                        </span>
                      )}
                    </div>

                    <div className="p-2 flex-1 flex flex-col justify-between w-full">
                      <div>
                        <h4 className="text-[12px] font-medium text-slate-900 line-clamp-2 leading-snug">
                          {product.product_name}
                        </h4>
                        {!isSimpleMode && (
                          <p className="sp-secondary font-mono mt-0.5 truncate">
                            {product.sku}
                          </p>
                        )}
                      </div>

                      <div className="mt-1.5 pt-1.5 border-t border-slate-100 flex items-center justify-between gap-1">
                        <div className="min-w-0">
                          <span className="text-[12.5px] font-semibold text-[#0F766E] tabular-nums">
                            Rp {Number(product.price).toLocaleString('id-ID')}
                          </span>
                          <span className="text-[10px] text-slate-500 ml-0.5">
                            /{product.unit_symbol || 'Pcs'}
                          </span>
                        </div>
                        <div className="w-7 h-7 rounded-[var(--radius-control)] bg-teal-50 text-[#0F766E] flex items-center justify-center shrink-0">
                          <IonIcon icon={addOutline} className="text-[17px]" />
                        </div>
                      </div>
                    </div>
                  </button>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* TABLET: Keranjang Persisten di Sisi Kanan (memakai CartSidebar existing) */}
      {!isMobile && (
        <CartSidebar
          onOpenCustomerModal={() => setIsCustomerModalOpen(true)}
          onOpenRecipientModal={() => setIsRecipientModalOpen(true)}
          onOpenDiscountModal={() => setIsDiscountModalOpen(true)}
        />
      )}

      {/* HP: Sticky Bottom Checkout Bar */}
      {isMobile && cart.length > 0 && !isMobileCartOpen && (
        <div className="fixed bottom-2.5 left-2.5 right-2.5 z-30 pb-[env(safe-area-inset-bottom,0px)]">
          <button
            type="button"
            onClick={() => setIsMobileCartOpen(true)}
            className="w-full min-h-[52px] px-3 py-2 bg-gradient-to-r from-[#0D9488] to-[#115E59] text-white rounded-[var(--radius-card)] shadow-lg shadow-teal-900/25 flex items-center justify-between border border-teal-400/30 active:scale-[0.99] transition-transform"
          >
            <div className="flex items-center gap-2.5">
              <div className="w-9 h-9 rounded-[var(--radius-control)] bg-white/20 flex items-center justify-center">
                <IonIcon icon={bagHandleOutline} className="text-[20px] text-white" />
              </div>
              <div className="text-left">
                <p className="text-[11px] font-semibold text-teal-100 tabular-nums">
                  {totalItemCount} Item di Keranjang
                </p>
                <p className="sp-metric text-white">
                  Rp {grandTotal.toLocaleString('id-ID')}
                </p>
              </div>
            </div>

            <div className="flex items-center gap-1.5 min-h-[36px] text-[12px] font-bold bg-white text-[#0D9488] px-3 py-1.5 rounded-[var(--radius-control)] shadow-2xs">
              <span>Keranjang</span>
              <IonIcon icon={arrowForwardOutline} className="text-[16px]" />
            </div>
          </button>
        </div>
      )}

      {/* HP: Keranjang Bottom Sheet (IonModal breakpoints) */}
      {isMobile && (
        <IonicPosCartSheet
          isOpen={isMobileCartOpen}
          onDismiss={() => setIsMobileCartOpen(false)}
          onOpenCustomerModal={() => openSubModalFromCart(() => setIsCustomerModalOpen(true))}
          onOpenRecipientModal={() => openSubModalFromCart(() => setIsRecipientModalOpen(true))}
          onOpenDiscountModal={() => openSubModalFromCart(() => setIsDiscountModalOpen(true))}
          onOpenHeldOrdersModal={() => {
            setIsMobileCartOpen(false);
            setIsHeldOrdersModalOpen(true);
          }}
          onProceedPayment={() => {
            if (recipientMode === 'required' && !recipientName.trim()) {
              resumeCartAfterModalRef.current = true;
              setIsMobileCartOpen(false);
              setIsRecipientModalOpen(true);
              return;
            }
            resumeCartAfterModalRef.current = false;
            setIsMobileCartOpen(false);
            setIsPaymentModalOpen(true);
          }}
        />
      )}

      {/* Auxiliary POS Modals (shared 100% with Desktop) */}
      <CustomerSelectModal
        isOpen={isCustomerModalOpen}
        onClose={() => {
          setIsCustomerModalOpen(false);
          window.setTimeout(() => {
            if (!isChainingRecipientRef.current) {
              maybeResumeCart();
            }
          }, 120);
        }}
        onCustomerSelected={async (cust) => {
          if (
            cust.recipientAlreadyChosen ||
            cust.isGuest ||
            cust.isNewlyCreated ||
            cust.id == null ||
            recipientMode === 'off' ||
            !enableRecipients
          ) {
            return;
          }

          try {
            const data = await crmService.getRecipients(cust.id);
            const list = Array.isArray(data) ? data : [];

            const store = usePosStore.getState();
            if (store.customerId !== cust.id || store.recipientMode === 'off') {
              return;
            }

            store.setCustomerRecipients(list);

            if (list.length === 1) {
              const only = list[0];
              store.setRecipient({
                id: only.id,
                name: only.name,
                phone: only.phone || '',
                notes: only.notes || '',
              });
            } else if (list.length > 1) {
              isChainingRecipientRef.current = true;
              setIsRecipientModalOpen(true);
            }
          } catch {
            // ignore offline fallback
          }
        }}
      />
      {recipientMode !== 'off' && enableRecipients && (
        <RecipientSelectModal
          isOpen={isRecipientModalOpen}
          onClose={() => {
            isChainingRecipientRef.current = false;
            setIsRecipientModalOpen(false);
            maybeResumeCart();
          }}
        />
      )}
      <DiscountModal
        isOpen={isDiscountModalOpen}
        onClose={() => {
          setIsDiscountModalOpen(false);
          maybeResumeCart();
        }}
      />
      <HeldOrdersModal />
      {enableTableManagement && <TableSelectModal />}
      <IonicCameraScannerModal
        isOpen={isCameraScannerOpen}
        onDismiss={() => setIsCameraScannerOpen(false)}
        onBarcodeDetected={(code) => handleBarcodeLookup(code)}
      />
    </div>
  );
};
