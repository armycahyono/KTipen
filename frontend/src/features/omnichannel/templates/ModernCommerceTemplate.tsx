import React, { useMemo, useState } from 'react';
import {
  ArrowRight,
  Clock,
  MapPin,
  Phone,
  Search,
  ShoppingBag,
  SlidersHorizontal,
  Store,
  X,
} from 'lucide-react';
import type { PublicStoreProduct } from '../../../services/api/omnichannelService';
import type { StorefrontEngineProps } from './types';
import {
  ProductCard,
  StorefrontFooter,
  StorefrontCartDrawer,
  MobileStickyCartBar,
  ProductDetailModal,
  OrderPaymentCard,
} from '../storefront-ds';

type SortOption = 'recommended' | 'price-asc' | 'price-desc';

export const ModernCommerceTemplate: React.FC<StorefrontEngineProps> = ({
  bundle,
  customization,
  selectedCategory,
  onSelectCategory,
  categories,
  searchQuery,
  onSearchChange,
  filteredProducts,
  cart,
  cartCount,
  cartSubtotal,
  isCartOpen,
  onOpenCart,
  onCloseCart,
  onAddToCart,
  onUpdateCartQty,
  onRemoveFromCart,
  checkoutForm,
  orderSuccess,
  onOrderUpdated,
  onDismissOrderSuccess,
  whatsAppLink,
  formatRupiah,
}) => {
  const [bannerFailed, setBannerFailed] = useState(false);
  const [detailProduct, setDetailProduct] = useState<PublicStoreProduct | null>(null);
  const [spotlightIndex, setSpotlightIndex] = useState(0);
  const [sortBy, setSortBy] = useState<SortOption>('recommended');

  const logoUrl = customization.logo_url || bundle.store.logo_url;
  const bannerUrl = !bannerFailed ? customization.banner_url : null;
  const visibility = customization.section_visibility as Record<string, boolean>;

  const spotlightProducts = useMemo(() => {
    const inStock = bundle.products.filter((p) => p.stock_available > 0);
    const source = inStock.length > 0 ? inStock : bundle.products;
    return source.slice(0, 3);
  }, [bundle.products]);

  const activeSpotlight = spotlightProducts[spotlightIndex] || spotlightProducts[0] || null;

  const displayedProducts = useMemo(() => {
    if (sortBy === 'price-asc') {
      return [...filteredProducts].sort((a, b) => a.price - b.price);
    }
    if (sortBy === 'price-desc') {
      return [...filteredProducts].sort((a, b) => b.price - a.price);
    }
    return filteredProducts;
  }, [filteredProducts, sortBy]);

  const hasActiveFilter =
    selectedCategory !== 'Semua' || searchQuery.trim().length > 0 || sortBy !== 'recommended';

  const resetFilters = () => {
    onSelectCategory('Semua');
    onSearchChange('');
    setSortBy('recommended');
  };

  const handleAddQtyFromDetail = (product: PublicStoreProduct, qty: number) => {
    const existing = cart.find((i) => i.product.product_variant_id === product.product_variant_id);
    if (!existing) {
      onAddToCart(product);
      if (qty > 1) {
        onUpdateCartQty(product.product_variant_id, qty - 1);
      }
    } else {
      onUpdateCartQty(product.product_variant_id, qty);
    }
  };

  const storeInitial = (bundle.store.name || 'S').trim().charAt(0).toUpperCase();

  return (
    <div id="beranda" className="min-h-screen bg-white text-slate-950 flex flex-col">
      {/* Sleek Dark-Accent Header — 3-Zone Contract */}
      <header
        className={`${
          customization.header_style !== 'static' ? 'sticky top-0 z-40' : ''
        } h-14 md:h-16 bg-slate-950/95 backdrop-blur border-b border-slate-800/90 text-white`}
      >
        <div className="max-w-7xl mx-auto h-full px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-6">
          <a href="#beranda" className="flex items-center gap-2.5 text-white font-extrabold text-base sm:text-lg tracking-tight min-w-0">
            {logoUrl ? (
              <img
                src={logoUrl}
                alt={bundle.store.name}
                className="w-8 h-8 rounded-lg object-cover border border-slate-700 shrink-0"
              />
            ) : (
              <span
                className="w-8 h-8 rounded-lg text-white flex items-center justify-center text-sm font-extrabold shrink-0"
                style={{ backgroundColor: 'var(--sf-primary)' }}
                aria-hidden="true"
              >
                {storeInitial}
              </span>
            )}
            <span className="truncate">{bundle.store.name}</span>
          </a>

          <nav
            aria-label="Navigasi utama"
            className="hidden md:flex items-center gap-7 text-sm font-medium text-slate-300"
          >
            <a href="#beranda" className="hover:text-white transition-colors whitespace-nowrap">
              Sorotan
            </a>
            <a href="#produk" className="hover:text-white transition-colors whitespace-nowrap">
              Katalog
            </a>
            {visibility.categories !== false && (
              <a href="#kategori" className="hover:text-white transition-colors whitespace-nowrap">
                Kategori
              </a>
            )}
            {visibility.store_info !== false && (
              <a href="#tentang" className="hover:text-white transition-colors whitespace-nowrap">
                Tentang Toko
              </a>
            )}
          </nav>

          <button
            type="button"
            onClick={onOpenCart}
            aria-label={`Buka keranjang belanja, ${cartCount} item`}
            className="min-h-[40px] px-4 rounded-xl text-white text-sm font-bold transition-opacity hover:opacity-95 flex items-center gap-2 whitespace-nowrap shrink-0 cursor-pointer"
            style={{ backgroundColor: 'var(--sf-primary)' }}
          >
            <ShoppingBag className="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>Keranjang</span>
            {cartCount > 0 && (
              <span className="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-md bg-white text-slate-950 text-xs font-extrabold tabular-nums">
                {cartCount}
              </span>
            )}
            {cartSubtotal > 0 && (
              <span className="hidden lg:inline text-xs text-white/85 pl-1.5 border-l border-white/30 tabular-nums">
                {formatRupiah(cartSubtotal)}
              </span>
            )}
          </button>
        </div>
      </header>

      <main className={`flex-1 ${cartCount > 0 ? 'pb-24 sm:pb-10' : ''}`}>
        {/* Order Success & Payment Card (Tahap 5B) */}
        {orderSuccess && (
          <div className="bg-slate-50 border-b border-slate-200">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
              <OrderPaymentCard
                bundle={bundle}
                orderSuccess={orderSuccess}
                onOrderUpdated={onOrderUpdated}
                onDismiss={onDismissOrderSuccess}
                whatsAppLink={whatsAppLink}
                formatRupiah={formatRupiah}
                variant="classic"
              />
            </div>
          </div>
        )}

        {/* Bold Interactive Product Spotlight Hero */}
        {visibility.hero_banner !== false && activeSpotlight && (
          <section className="bg-slate-950 text-white border-b border-slate-900">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12 lg:py-14">
              <div className="grid lg:grid-cols-12 gap-8 lg:gap-10 items-stretch">
                {/* Dominant Visual Frame */}
                <div className="lg:col-span-7 flex flex-col gap-4">
                  {bannerUrl ? (
                    <div className="aspect-[16/10] w-full rounded-2xl overflow-hidden bg-slate-900 border border-slate-800">
                      <img
                        src={bannerUrl}
                        alt={bundle.store.name}
                        onError={() => setBannerFailed(true)}
                        className="w-full h-full object-cover"
                      />
                    </div>
                  ) : (
                    <>
                      <button
                        type="button"
                        onClick={() => setDetailProduct(activeSpotlight)}
                        className="group relative aspect-[16/10] lg:flex-1 w-full rounded-2xl overflow-hidden bg-slate-900 text-left cursor-pointer"
                        aria-label={`Buka detail ${activeSpotlight.product_name}`}
                      >
                        {activeSpotlight.image_url ? (
                          <img
                            src={activeSpotlight.image_url}
                            alt={activeSpotlight.product_name}
                            className="w-full h-full object-cover transition-transform duration-500 ease-out group-hover:scale-[1.03]"
                          />
                        ) : (
                          <div className="w-full h-full flex items-center justify-center text-slate-600">
                            <Store className="w-14 h-14 opacity-40" />
                          </div>
                        )}
                      </button>

                      {spotlightProducts.length > 1 && (
                        <div
                          role="tablist"
                          aria-label="Pilih produk sorotan"
                          className="grid grid-cols-3 gap-3"
                        >
                          {spotlightProducts.map((item, idx) => {
                            const isSelected = idx === spotlightIndex;
                            return (
                              <button
                                key={item.product_variant_id}
                                type="button"
                                role="tab"
                                aria-selected={isSelected}
                                onClick={() => setSpotlightIndex(idx)}
                                className={`flex items-center gap-3 p-2 rounded-xl border text-left transition-colors cursor-pointer ${
                                  isSelected
                                    ? 'border-teal-400 bg-slate-900'
                                    : 'border-slate-800 bg-slate-900/40 hover:border-slate-700'
                                }`}
                              >
                                <div className="w-12 h-10 rounded-lg overflow-hidden bg-slate-800 shrink-0">
                                  {item.image_url ? (
                                    <img
                                      src={item.image_url}
                                      alt={item.product_name}
                                      className="w-full h-full object-cover"
                                    />
                                  ) : (
                                    <div className="w-full h-full flex items-center justify-center text-slate-600">
                                      <Store className="w-4 h-4" />
                                    </div>
                                  )}
                                </div>
                                <div className="min-w-0 hidden sm:block">
                                  <p className="text-xs font-semibold text-white truncate">
                                    {item.product_name}
                                  </p>
                                  <p className="text-[11px] text-slate-400 tabular-nums mt-0.5">
                                    {formatRupiah(item.price)}
                                  </p>
                                </div>
                              </button>
                            );
                          })}
                        </div>
                      )}
                    </>
                  )}
                </div>

                {/* Right Editorial Product Pitch */}
                <div className="lg:col-span-5 flex flex-col justify-center">
                  <p className="text-xs font-bold text-teal-300">
                    Sorotan Produk &middot; {activeSpotlight.category} &middot; {activeSpotlight.unit_symbol}
                  </p>

                  <h1 className="mt-3 text-3xl sm:text-4xl lg:text-[2.65rem] font-extrabold text-white leading-[1.12] tracking-tight">
                    {activeSpotlight.product_name}
                  </h1>

                  <p className="mt-3 text-sm sm:text-base text-slate-300 leading-relaxed">
                    {activeSpotlight.variant_name
                      ? `Varian ${activeSpotlight.variant_name} · SKU ${activeSpotlight.sku}. `
                      : ''}
                    {bundle.store.tagline || bundle.store.description || `Tersedia langsung dari etalase ${bundle.store.name}.`}
                  </p>

                  <div className="mt-6 flex items-baseline gap-3">
                    <span className="text-2xl sm:text-3xl font-extrabold text-white tabular-nums">
                      {formatRupiah(activeSpotlight.price)}
                    </span>
                    <span className="text-xs text-slate-400 tabular-nums">
                      Stok: {activeSpotlight.stock_available} {activeSpotlight.unit_symbol}
                    </span>
                  </div>

                  <div className="mt-7 flex flex-wrap items-center gap-3">
                    <button
                      type="button"
                      disabled={activeSpotlight.stock_available <= 0}
                      onClick={() => onAddToCart(activeSpotlight)}
                      className="min-h-[48px] px-6 rounded-xl text-white text-sm font-bold transition-opacity hover:opacity-95 disabled:opacity-50 inline-flex items-center gap-2 whitespace-nowrap cursor-pointer"
                      style={{ backgroundColor: 'var(--sf-primary)' }}
                    >
                      <span>
                        {activeSpotlight.stock_available <= 0 ? 'Stok Habis' : '+ Tambah ke Keranjang'}
                      </span>
                      <ArrowRight className="w-4 h-4" aria-hidden="true" />
                    </button>

                    <button
                      type="button"
                      onClick={() => setDetailProduct(activeSpotlight)}
                      className="min-h-[48px] px-5 rounded-xl border border-slate-700 hover:border-slate-500 text-slate-200 hover:text-white text-sm font-bold transition-colors whitespace-nowrap cursor-pointer"
                    >
                      Lihat Detail
                    </button>
                  </div>

                  <div className="mt-8 pt-6 border-t border-slate-800/90 flex flex-wrap gap-x-4 gap-y-2 text-xs text-slate-400 tabular-nums">
                    <span>
                      {bundle.settings.pickup_in_store_enabled ? 'Ambil di toko tersedia' : 'Pengiriman kurir'}
                    </span>
                    <span>&middot;</span>
                    <span>Reservasi {bundle.settings.reservation_ttl_minutes} menit</span>
                    <span>&middot;</span>
                    <span>QRIS &amp; Transfer Bank</span>
                  </div>
                </div>
              </div>
            </div>
          </section>
        )}

        {/* Visual-First Catalog Section */}
        <section id="produk" className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-14">
          <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
            <div>
              <p className="text-xs font-bold" style={{ color: 'var(--sf-primary)' }}>
                Koleksi {bundle.store.name}
              </p>
              <h2 className="mt-1 text-2xl sm:text-3xl font-extrabold text-slate-950 tracking-tight">
                Eksplorasi Produk Unggulan
              </h2>
            </div>

            <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full lg:w-auto">
              {visibility.search !== false && (
                <div className="relative flex-1 sm:w-72">
                  <Search
                    className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                    aria-hidden="true"
                  />
                  <input
                    type="search"
                    value={searchQuery}
                    onChange={(e) => onSearchChange(e.target.value)}
                    placeholder="Cari produk, varian, atau SKU..."
                    aria-label="Cari produk"
                    className="w-full h-11 pl-10 pr-9 rounded-xl border border-slate-200 bg-slate-50 text-sm text-slate-900 placeholder:text-slate-400 focus:bg-white focus:outline-none focus:border-[#0D9488]"
                  />
                  {searchQuery.length > 0 && (
                    <button
                      type="button"
                      onClick={() => onSearchChange('')}
                      aria-label="Hapus kata kunci"
                      className="w-7 h-7 rounded-md text-slate-400 hover:text-slate-700 flex items-center justify-center absolute right-1.5 top-1/2 -translate-y-1/2 cursor-pointer"
                    >
                      <X className="w-4 h-4" aria-hidden="true" />
                    </button>
                  )}
                </div>
              )}

              <div className="relative sm:w-52 shrink-0">
                <SlidersHorizontal
                  className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                  aria-hidden="true"
                />
                <select
                  value={sortBy}
                  onChange={(e) => setSortBy(e.target.value as SortOption)}
                  aria-label="Urutkan produk"
                  className="w-full h-11 pl-10 pr-8 rounded-xl border border-slate-200 bg-white text-sm font-semibold text-slate-700 focus:outline-none focus:border-[#0D9488] cursor-pointer"
                >
                  <option value="recommended">Urutkan: Rekomendasi</option>
                  <option value="price-asc">Harga: Rendah ke Tinggi</option>
                  <option value="price-desc">Harga: Tinggi ke Rendah</option>
                </select>
              </div>
            </div>
          </div>

          {visibility.categories !== false && (
            <div
              id="kategori"
              className="mt-6 pt-5 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
            >
              <div role="tablist" aria-label="Kategori" className="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0">
                {categories.map((cat) => {
                  const isActive = selectedCategory === cat;
                  return (
                    <button
                      key={cat}
                      type="button"
                      role="tab"
                      aria-selected={isActive}
                      onClick={() => onSelectCategory(cat)}
                      className={`h-10 px-4 rounded-full text-xs sm:text-sm font-bold whitespace-nowrap shrink-0 cursor-pointer transition-colors ${
                        isActive
                          ? 'text-white'
                          : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                      }`}
                      style={isActive ? { backgroundColor: 'var(--sf-primary)' } : undefined}
                    >
                      {cat}
                    </button>
                  );
                })}
              </div>

              <div className="flex items-center gap-3 text-xs text-slate-500 shrink-0">
                <span className="tabular-nums">{displayedProducts.length} produk</span>
                {hasActiveFilter && (
                  <button
                    type="button"
                    onClick={resetFilters}
                    className="font-bold text-[#0F766E] hover:underline cursor-pointer"
                  >
                    Reset filter
                  </button>
                )}
              </div>
            </div>
          )}

          {displayedProducts.length === 0 ? (
            <div className="mt-10 py-14 px-4 text-center rounded-2xl border border-slate-200 bg-slate-50">
              <p className="text-base font-bold text-slate-900">Produk tidak ditemukan</p>
              <p className="mt-1 text-sm text-slate-500">
                Coba ubah kategori atau kata kunci pencarian Anda.
              </p>
              {hasActiveFilter && (
                <button
                  type="button"
                  onClick={resetFilters}
                  className="mt-4 h-10 px-5 rounded-xl text-white text-sm font-bold cursor-pointer"
                  style={{ backgroundColor: 'var(--sf-primary)' }}
                >
                  Tampilkan Semua Produk
                </button>
              )}
            </div>
          ) : (
            <div className="mt-7 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3.5 sm:gap-5">
              {displayedProducts.map((product) => {
                const inCart = cart.find(
                  (i) => i.product.product_variant_id === product.product_variant_id
                );
                return (
                  <ProductCard
                    key={product.product_variant_id}
                    product={product}
                    cartQuantity={inCart?.quantity || 0}
                    onAddToCart={onAddToCart}
                    onUpdateCartQty={onUpdateCartQty}
                    onViewDetail={setDetailProduct}
                    formatRupiah={formatRupiah}
                    cardStyle={customization.product_card_style || 'rounded'}
                  />
                );
              })}
            </div>
          )}
        </section>

        {/* Store Info Section */}
        {visibility.store_info !== false && (
          <section id="tentang" className="border-t border-slate-200 bg-slate-50">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 grid md:grid-cols-2 gap-8 items-start">
              <div className="space-y-2.5">
                <p className="text-xs font-bold uppercase tracking-wider" style={{ color: 'var(--sf-primary)' }}>
                  Tentang Toko
                </p>
                <h2 className="text-2xl font-extrabold text-slate-950">{bundle.store.name}</h2>
                {bundle.store.description && (
                  <p className="text-sm text-slate-600 leading-relaxed">{bundle.store.description}</p>
                )}
              </div>

              <div className="space-y-2.5 text-sm text-slate-600">
                {(bundle.settings.warehouse_address || bundle.store.address) && (
                  <div className="flex items-start gap-2.5">
                    <MapPin className="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                    <span>{bundle.settings.warehouse_address || bundle.store.address}</span>
                  </div>
                )}
                {bundle.store.phone && (
                  <div className="flex items-center gap-2.5">
                    <Phone className="w-4 h-4 text-slate-400 shrink-0" />
                    <span className="tabular-nums">{bundle.store.phone}</span>
                  </div>
                )}
                <div className="flex items-center gap-2.5">
                  <Clock className="w-4 h-4 text-slate-400 shrink-0" />
                  <span className="tabular-nums">
                    Reservasi stok {bundle.settings.reservation_ttl_minutes} menit
                    {bundle.settings.min_order_amount > 0
                      ? ` · Min. belanja ${formatRupiah(bundle.settings.min_order_amount)}`
                      : ''}
                  </span>
                </div>
              </div>
            </div>
          </section>
        )}
      </main>

      {visibility.footer !== false && (
        <StorefrontFooter
          storeName={bundle.store.name}
          address={bundle.settings.warehouse_address || bundle.store.address}
          phone={bundle.store.phone}
        />
      )}

      <MobileStickyCartBar
        cartCount={cartCount}
        cartSubtotal={cartSubtotal}
        isCartOpen={isCartOpen}
        onOpenCart={onOpenCart}
        formatRupiah={formatRupiah}
      />

      <ProductDetailModal
        product={detailProduct}
        cartQuantity={
          detailProduct
            ? cart.find((i) => i.product.product_variant_id === detailProduct.product_variant_id)
                ?.quantity || 0
            : 0
        }
        onClose={() => setDetailProduct(null)}
        onAddQtyToCart={handleAddQtyFromDetail}
        formatRupiah={formatRupiah}
      />

      <StorefrontCartDrawer
        isOpen={isCartOpen}
        onClose={onCloseCart}
        bundle={bundle}
        cart={cart}
        cartCount={cartCount}
        cartSubtotal={cartSubtotal}
        onUpdateCartQty={onUpdateCartQty}
        onRemoveFromCart={onRemoveFromCart}
        checkoutForm={checkoutForm}
        formatRupiah={formatRupiah}
        variant="classic"
      />
    </div>
  );
};
