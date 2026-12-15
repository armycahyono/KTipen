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
  Truck,
  X,
} from 'lucide-react';
import type { PublicStoreProduct } from '../../../services/api/omnichannelService';
import { StorefrontEngineProps } from './types';
import {
  ProductCard,
  StorefrontFooter,
  StorefrontCartDrawer,
  MobileStickyCartBar,
  ProductDetailModal,
  OrderPaymentCard,
} from '../storefront-ds';

type SortOption = 'recommended' | 'price-asc' | 'price-desc';

export const DefaultClassicTemplate: React.FC<StorefrontEngineProps> = ({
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
  const [sortBy, setSortBy] = useState<SortOption>('recommended');

  const logoUrl = customization.logo_url || bundle.store.logo_url;
  const bannerUrl = !bannerFailed ? customization.banner_url : null;
  const visibility = customization.section_visibility;

  const featuredProduct = useMemo(() => {
    const inStock = bundle.products.find((p) => p.stock_available > 0);
    return inStock || bundle.products[0] || null;
  }, [bundle.products]);

  const categoryCounts = useMemo(() => {
    const counts: Record<string, number> = {
      Semua: bundle.products.length,
    };
    for (const p of bundle.products) {
      counts[p.category] = (counts[p.category] || 0) + 1;
    }
    return counts;
  }, [bundle.products]);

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

  const serviceSummary = useMemo(() => {
    const pickup = bundle.settings.pickup_in_store_enabled;
    const delivery = bundle.settings.delivery_enabled;
    if (pickup && delivery) return 'Antar Kurir & Ambil di Toko';
    if (pickup) return 'Ambil Langsung di Toko';
    if (delivery) return 'Pengiriman Kurir';
    return 'Pemesanan Online';
  }, [bundle.settings.pickup_in_store_enabled, bundle.settings.delivery_enabled]);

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

  const resetFilters = () => {
    onSelectCategory('Semua');
    onSearchChange('');
    setSortBy('recommended');
  };

  return (
    <div className="min-h-screen bg-white text-slate-900 flex flex-col">
      {/* 3-Zone Clean Classic Header */}
      <header
        className={`${
          customization.header_style !== 'static' ? 'sticky top-0 z-30' : ''
        } bg-white/95 backdrop-blur border-b border-slate-200/80`}
      >
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 sm:h-[72px] flex items-center justify-between gap-4">
          {/* Zone 1: Store Brand */}
          <a href="#beranda" className="flex items-center gap-3 min-w-0 group">
            {logoUrl ? (
              <img
                src={logoUrl}
                alt={bundle.store.name}
                className="w-10 h-10 rounded-xl object-cover border border-slate-200 shrink-0"
              />
            ) : (
              <div
                className="w-10 h-10 rounded-xl flex items-center justify-center text-white shrink-0 shadow-2xs"
                style={{ backgroundColor: 'var(--sf-primary)' }}
              >
                <Store className="w-5 h-5" />
              </div>
            )}
            <div className="min-w-0">
              <div className="text-sm sm:text-base font-extrabold text-slate-950 truncate leading-tight">
                {bundle.store.name}
              </div>
              {bundle.store.tagline && (
                <div className="text-[11px] text-slate-500 truncate">
                  {bundle.store.tagline}
                </div>
              )}
            </div>
          </a>

          {/* Zone 2: Clean Single-Line Navigation Links */}
          <nav
            aria-label="Navigasi utama"
            className="hidden md:flex items-center gap-7 text-sm font-medium text-slate-600"
          >
            <a
              href="#beranda"
              className="hover:text-[#0F766E] transition-colors whitespace-nowrap shrink-0 py-1 border-b-2 border-transparent hover:border-[#0D9488]"
            >
              Beranda
            </a>
            <a
              href="#produk"
              className="hover:text-[#0F766E] transition-colors whitespace-nowrap shrink-0 py-1 border-b-2 border-transparent hover:border-[#0D9488]"
            >
              Produk
            </a>
            {visibility.categories && (
              <a
                href="#kategori"
                className="hover:text-[#0F766E] transition-colors whitespace-nowrap shrink-0 py-1 border-b-2 border-transparent hover:border-[#0D9488]"
              >
                Kategori
              </a>
            )}
            {visibility.store_info && (
              <a
                href="#tentang"
                className="hover:text-[#0F766E] transition-colors whitespace-nowrap shrink-0 py-1 border-b-2 border-transparent hover:border-[#0D9488]"
              >
                Tentang Toko
              </a>
            )}
          </nav>

          {/* Zone 3: Cart Trigger with Count & Subtotal */}
          <button
            type="button"
            onClick={onOpenCart}
            aria-label={`Buka keranjang belanja, ${cartCount} item`}
            className="min-h-[44px] px-3.5 sm:px-4 rounded-xl border border-slate-200 bg-white text-slate-900 hover:border-[#0D9488] hover:text-[#0F766E] transition-colors flex items-center gap-2 text-sm font-bold whitespace-nowrap shrink-0 cursor-pointer"
          >
            <ShoppingBag className="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>Keranjang</span>
            {cartCount > 0 && (
              <span
                className="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-md text-white text-xs font-bold tabular-nums"
                style={{ backgroundColor: 'var(--sf-primary)' }}
              >
                {cartCount}
              </span>
            )}
            {cartSubtotal > 0 && (
              <span className="hidden lg:inline text-xs font-semibold text-slate-500 pl-1.5 border-l border-slate-200 tabular-nums">
                {formatRupiah(cartSubtotal)}
              </span>
            )}
          </button>
        </div>
      </header>

      <main className={`flex-1 ${cartCount > 0 ? 'pb-24 sm:pb-8' : ''}`}>
        {/* Active Order Summary & Payment Card (Tahap 5B) */}
        {orderSuccess && (
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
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
        )}

        {/* SECTION 1: CLASSIC COMMERCE SPLIT HERO */}
        <section id="beranda" className="border-b border-slate-100 bg-white">
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 lg:py-12">
            <div className="grid lg:grid-cols-12 gap-8 lg:gap-12 items-stretch">
              {/* Left Copy & Primary CTA */}
              <div className="lg:col-span-6 flex flex-col justify-center">
                <p
                  className="text-xs sm:text-sm font-bold"
                  style={{ color: 'var(--sf-primary)' }}
                >
                  Toko Resmi &middot; {serviceSummary}
                </p>

                <h1 className="mt-3 text-3xl sm:text-4xl lg:text-[2.65rem] font-extrabold text-slate-950 leading-[1.15] tracking-tight">
                  {bundle.store.tagline || `Belanja Produk Pilihan di ${bundle.store.name}`}
                </h1>

                <p className="mt-4 text-sm sm:text-base text-slate-600 leading-relaxed max-w-xl">
                  {bundle.store.description ||
                    `Temukan berbagai produk berkualitas dengan harga dan stok terkini langsung dari etalase ${bundle.store.name}.`}
                </p>

                <div className="mt-7 flex flex-wrap items-center gap-3">
                  <a
                    href="#produk"
                    className="min-h-[48px] px-6 rounded-xl text-white text-sm font-bold transition-opacity hover:opacity-95 inline-flex items-center gap-2 whitespace-nowrap"
                    style={{ backgroundColor: 'var(--sf-primary)' }}
                  >
                    <span>Belanja Sekarang</span>
                    <ArrowRight className="w-4 h-4" aria-hidden="true" />
                  </a>

                  {visibility.store_info && (
                    <a
                      href="#tentang"
                      className="min-h-[48px] px-4 rounded-xl text-sm font-bold text-slate-700 hover:text-[#0F766E] hover:bg-slate-50 transition-colors inline-flex items-center whitespace-nowrap border border-slate-200"
                    >
                      Info Pengiriman &amp; Toko
                    </a>
                  )}
                </div>

                {/* Store Trust Facts */}
                <dl className="mt-8 pt-6 border-t border-slate-200/80 grid grid-cols-3 gap-4">
                  <div>
                    <dt className="text-xs text-slate-500">
                      {bundle.settings.min_order_amount > 0 ? 'Minimal Belanja' : 'Pengambilan'}
                    </dt>
                    <dd className="mt-0.5 text-sm font-bold text-slate-900 tabular-nums">
                      {bundle.settings.min_order_amount > 0
                        ? formatRupiah(bundle.settings.min_order_amount)
                        : bundle.settings.pickup_in_store_enabled
                          ? 'Ambil di Toko'
                          : 'Kirim Kurir'}
                    </dd>
                  </div>
                  <div>
                    <dt className="text-xs text-slate-500">Reservasi Stok</dt>
                    <dd className="mt-0.5 text-sm font-bold text-slate-900 tabular-nums">
                      {bundle.settings.reservation_ttl_minutes} Menit
                    </dd>
                  </div>
                  <div>
                    <dt className="text-xs text-slate-500">Pembayaran</dt>
                    <dd className="mt-0.5 text-sm font-bold text-slate-900">
                      QRIS &middot; Transfer &middot; COD
                    </dd>
                  </div>
                </dl>
              </div>

              {/* Right Custom Banner or Featured Product Showcase */}
              <div className="lg:col-span-6">
                {bannerUrl ? (
                  <div className="relative w-full h-full min-h-[240px] sm:min-h-[320px] lg:min-h-[380px] rounded-2xl overflow-hidden bg-slate-100 border border-slate-200/80">
                    <img
                      src={bannerUrl}
                      alt={bundle.store.name}
                      onError={() => setBannerFailed(true)}
                      className="w-full h-full object-cover"
                    />
                  </div>
                ) : featuredProduct ? (
                  <button
                    type="button"
                    onClick={() => setDetailProduct(featuredProduct)}
                    className="group relative block w-full h-full min-h-[260px] sm:min-h-[340px] lg:min-h-[380px] rounded-2xl overflow-hidden bg-[#F5F4F0] text-left cursor-pointer"
                    aria-label={`Lihat produk unggulan ${featuredProduct.product_name}`}
                  >
                    {featuredProduct.image_url ? (
                      <img
                        src={featuredProduct.image_url}
                        alt={featuredProduct.product_name}
                        className="w-full h-full object-cover transition-transform duration-500 ease-out group-hover:scale-[1.03]"
                      />
                    ) : (
                      <div className="w-full h-full flex items-center justify-center bg-slate-100 text-slate-400">
                        <Store className="w-14 h-14 opacity-40" />
                      </div>
                    )}

                    <div className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-slate-950/85 via-slate-950/45 to-transparent p-5 sm:p-6 pt-14 flex items-end justify-between gap-4">
                      <div className="text-white min-w-0">
                        <p className="text-xs text-slate-200">
                          Produk Unggulan &middot; {featuredProduct.category}
                        </p>
                        <p className="mt-1 text-base sm:text-lg font-bold leading-snug truncate">
                          {featuredProduct.product_name}
                        </p>
                        <div className="mt-1 flex items-baseline gap-2">
                          <span className="text-sm sm:text-base font-bold tabular-nums">
                            {formatRupiah(featuredProduct.price)}
                          </span>
                          {featuredProduct.variant_name && (
                            <span className="text-xs text-slate-300 truncate">
                              {featuredProduct.variant_name}
                            </span>
                          )}
                        </div>
                      </div>

                      <span className="shrink-0 h-9 px-3.5 rounded-lg bg-white text-slate-900 text-xs font-bold inline-flex items-center gap-1.5 group-hover:bg-teal-50 group-hover:text-teal-900 transition-colors whitespace-nowrap">
                        <span>Lihat Detail</span>
                        <ArrowRight className="w-3.5 h-3.5" aria-hidden="true" />
                      </span>
                    </div>
                  </button>
                ) : (
                  <div className="w-full h-full min-h-[240px] rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400">
                    <Store className="w-12 h-12 opacity-40" />
                  </div>
                )}
              </div>
            </div>
          </div>
        </section>

        {/* SECTION 2: KATALOG PRODUK (SEARCH + SORT + CATEGORY + GRID) */}
        <section
          id="produk"
          className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14"
        >
          {/* Catalog Header & Search/Sort Controls */}
          <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
            <div>
              <h2 className="text-2xl sm:text-3xl font-extrabold text-slate-950 tracking-tight">
                Katalog Produk
              </h2>
              <p className="mt-1 text-sm text-slate-500">
                Harga dan stok diperbarui langsung dari sistem toko {bundle.store.name}.
              </p>
            </div>

            <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full lg:w-auto">
              {visibility.search && (
                <div className="relative flex-1 sm:w-72 lg:w-80">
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
                    className="w-full h-11 pl-10 pr-9 rounded-xl border border-slate-200 bg-slate-50/70 text-sm text-slate-900 placeholder:text-slate-400 focus:bg-white focus:outline-none focus:border-[#0D9488] focus:ring-2 focus:ring-[#0D9488]/15 transition-colors"
                  />
                  {searchQuery.length > 0 && (
                    <button
                      type="button"
                      onClick={() => onSearchChange('')}
                      aria-label="Hapus kata kunci pencarian"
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
                  className="w-full h-11 pl-10 pr-8 rounded-xl border border-slate-200 bg-white text-sm font-semibold text-slate-700 focus:outline-none focus:border-[#0D9488] focus:ring-2 focus:ring-[#0D9488]/15 cursor-pointer"
                >
                  <option value="recommended">Urutkan: Rekomendasi</option>
                  <option value="price-asc">Harga: Rendah ke Tinggi</option>
                  <option value="price-desc">Harga: Tinggi ke Rendah</option>
                </select>
              </div>
            </div>
          </div>

          {/* Interactive Category Filter Bar */}
          {visibility.categories && (
            <div
              id="kategori"
              className="mt-6 pt-5 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
            >
              <div
                role="tablist"
                aria-label="Filter kategori produk"
                className="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0"
              >
                {categories.map((category) => {
                  const isActive = selectedCategory === category;
                  return (
                    <button
                      key={category}
                      type="button"
                      role="tab"
                      aria-selected={isActive}
                      onClick={() => onSelectCategory(category)}
                      className={`h-10 px-4 rounded-lg text-sm font-semibold transition-colors whitespace-nowrap shrink-0 cursor-pointer ${
                        isActive
                          ? 'text-white'
                          : 'bg-slate-100/80 text-slate-700 hover:bg-slate-200/70 hover:text-slate-950'
                      }`}
                      style={isActive ? { backgroundColor: 'var(--sf-primary)' } : undefined}
                    >
                      <span>{category}</span>
                      <span
                        className={`ml-1.5 text-xs tabular-nums ${
                          isActive ? 'text-white/85' : 'text-slate-400'
                        }`}
                      >
                        {categoryCounts[category] ?? 0}
                      </span>
                    </button>
                  );
                })}
              </div>

              <div className="flex items-center justify-between sm:justify-end gap-3 text-xs text-slate-500 shrink-0">
                <span className="tabular-nums">
                  Menampilkan {displayedProducts.length} dari {bundle.products.length} produk
                </span>
                {hasActiveFilter && (
                  <button
                    type="button"
                    onClick={resetFilters}
                    className="font-bold text-[#0F766E] hover:underline whitespace-nowrap cursor-pointer"
                  >
                    Reset filter
                  </button>
                )}
              </div>
            </div>
          )}

          {/* Product Grid — 2 Columns Mobile, 3 Columns Desktop */}
          {displayedProducts.length > 0 ? (
            <div className="mt-7 grid grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6 lg:gap-7">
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
                    cardStyle={customization.product_card_style}
                    compactActionLabel
                  />
                );
              })}
            </div>
          ) : (
            <div className="mt-10 py-16 px-4 text-center rounded-2xl border border-slate-200 bg-slate-50/50">
              <p className="text-base font-bold text-slate-900">Produk tidak ditemukan</p>
              <p className="mt-1.5 text-sm text-slate-500 max-w-md mx-auto">
                Tidak ada produk yang cocok pada kategori <strong>{selectedCategory}</strong>
                {searchQuery.trim() ? ` dengan kata kunci "${searchQuery.trim()}"` : ''}.
              </p>
              {hasActiveFilter && (
                <button
                  type="button"
                  onClick={resetFilters}
                  className="mt-5 h-10 px-5 rounded-lg text-white text-sm font-bold cursor-pointer"
                  style={{ backgroundColor: 'var(--sf-primary)' }}
                >
                  Tampilkan Semua Produk
                </button>
              )}
            </div>
          )}
        </section>

        {/* SECTION 3: TENTANG TOKO & INFORMASI LAYANAN */}
        {visibility.store_info && (
          <section
            id="tentang"
            className="border-t border-slate-200/80 bg-slate-50/70"
          >
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-14">
              <div className="grid lg:grid-cols-12 gap-8 lg:gap-12 items-start">
                <div className="lg:col-span-6 space-y-3">
                  <p
                    className="text-xs font-bold uppercase tracking-wider"
                    style={{ color: 'var(--sf-primary)' }}
                  >
                    Tentang Toko
                  </p>
                  <h2 className="text-2xl sm:text-3xl font-extrabold text-slate-950 tracking-tight">
                    {bundle.store.name}
                  </h2>
                  {bundle.store.description && (
                    <p className="text-sm sm:text-base text-slate-600 leading-relaxed">
                      {bundle.store.description}
                    </p>
                  )}
                  <div className="pt-2 space-y-2 text-sm text-slate-600">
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
                  </div>
                </div>

                <div className="lg:col-span-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="p-4 rounded-2xl bg-white border border-slate-200/80 space-y-1.5">
                    <div className="flex items-center gap-2 text-xs font-bold text-slate-900">
                      <Truck className="w-4 h-4" style={{ color: 'var(--sf-primary)' }} />
                      <span>Layanan Pengiriman</span>
                    </div>
                    <p className="text-xs text-slate-600 leading-relaxed">
                      {serviceSummary}
                      {bundle.settings.warehouse_name
                        ? ` dari ${bundle.settings.warehouse_name}`
                        : ''}
                      .
                    </p>
                  </div>

                  <div className="p-4 rounded-2xl bg-white border border-slate-200/80 space-y-1.5">
                    <div className="flex items-center gap-2 text-xs font-bold text-slate-900">
                      <Clock className="w-4 h-4" style={{ color: 'var(--sf-primary)' }} />
                      <span>Reservasi &amp; Pembayaran</span>
                    </div>
                    <p className="text-xs text-slate-600 leading-relaxed tabular-nums">
                      Stok direservasi {bundle.settings.reservation_ttl_minutes} menit setelah
                      checkout. Mendukung Transfer Bank, QRIS, COD, dan konfirmasi WhatsApp.
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </section>
        )}
      </main>

      {/* Shared Storefront Footer */}
      {visibility.footer && (
        <StorefrontFooter
          storeName={bundle.store.name}
          address={bundle.settings.warehouse_address || bundle.store.address}
          phone={bundle.store.phone}
        />
      )}

      {/* Mobile Sticky Bottom Cart Bar */}
      <MobileStickyCartBar
        cartCount={cartCount}
        cartSubtotal={cartSubtotal}
        isCartOpen={isCartOpen}
        onOpenCart={onOpenCart}
        formatRupiah={formatRupiah}
      />

      {/* Product Quick-View Modal */}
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

      {/* Shared Cart Drawer & Checkout Form */}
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
