import React, { useMemo, useState } from 'react';
import {
  ArrowRight,
  Clock,
  MapPin,
  Phone,
  Search,
  ShoppingBag,
  Store,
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

export const ModernMinimalistTemplate: React.FC<StorefrontEngineProps> = ({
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

  const accentColor = customization.secondary_color || 'var(--sf-primary)';
  const logoUrl = customization.logo_url || bundle.store.logo_url;
  const bannerUrl = !bannerFailed ? customization.banner_url : null;
  const visibility = customization.section_visibility as Record<string, boolean>;

  const showcasePair = useMemo(() => {
    const available = bundle.products.filter((p) => p.stock_available > 0);
    const source = available.length >= 2 ? available : bundle.products;
    return source.slice(0, 2);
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

  return (
    <div id="beranda" className="min-h-screen bg-[#FAF9F6] text-zinc-900 flex flex-col">
      {/* Ultra-Quiet Editorial Header — 3-Zone Contract */}
      <header
        className={`${
          customization.header_style !== 'static' ? 'sticky top-0 z-40' : ''
        } h-14 md:h-16 bg-[#FAF9F6]/95 backdrop-blur border-b border-stone-200/80`}
      >
        <div className="max-w-6xl mx-auto h-full px-5 sm:px-8 flex items-center justify-between gap-6">
          <a href="#beranda" className="flex items-center gap-2.5 min-w-0">
            {logoUrl && (
              <img
                src={logoUrl}
                alt={bundle.store.name}
                className="w-8 h-8 rounded-sm object-cover border border-stone-200 shrink-0"
              />
            )}
            <span className="text-lg sm:text-xl font-semibold tracking-tight text-zinc-950 truncate">
              {bundle.store.name}
            </span>
          </a>

          <nav
            aria-label="Navigasi utama"
            className="hidden md:flex items-center gap-8 text-[13px] font-medium text-stone-600"
          >
            <a href="#beranda" className="hover:text-zinc-950 transition-colors whitespace-nowrap">
              Beranda
            </a>
            <a href="#produk" className="hover:text-zinc-950 transition-colors whitespace-nowrap">
              Koleksi
            </a>
            {visibility.categories !== false && (
              <a href="#kategori" className="hover:text-zinc-950 transition-colors whitespace-nowrap">
                Kategori
              </a>
            )}
            {visibility.store_info !== false && (
              <a href="#tentang" className="hover:text-zinc-950 transition-colors whitespace-nowrap">
                Tentang
              </a>
            )}
          </nav>

          <button
            type="button"
            onClick={onOpenCart}
            aria-label={`Buka tas belanja, ${cartCount} item`}
            className="min-h-[40px] px-3.5 text-[13px] font-medium text-zinc-900 hover:text-stone-600 border border-stone-300/90 hover:border-zinc-900 rounded-sm transition-colors flex items-center gap-2 whitespace-nowrap shrink-0 cursor-pointer"
          >
            <ShoppingBag className="w-4 h-4 stroke-[1.6]" aria-hidden="true" />
            <span>Tas</span>
            <span className="tabular-nums text-stone-500">({cartCount})</span>
          </button>
        </div>
      </header>

      <main className={`flex-1 ${cartCount > 0 ? 'pb-24 md:pb-8' : ''}`}>
        {/* Order Success & Payment Card (Tahap 5B) */}
        {orderSuccess && (
          <div className="max-w-6xl mx-auto px-5 sm:px-8 pt-8">
            <OrderPaymentCard
              bundle={bundle}
              orderSuccess={orderSuccess}
              onOrderUpdated={onOrderUpdated}
              onDismiss={onDismissOrderSuccess}
              whatsAppLink={whatsAppLink}
              formatRupiah={formatRupiah}
              variant="minimal"
            />
          </div>
        )}

        {/* Centered Editorial Hero + Lookbook Strip */}
        {visibility.hero_banner !== false && (
          <section className="max-w-6xl mx-auto px-5 sm:px-8 pt-10 pb-12 sm:pt-14 sm:pb-16">
            <div className="max-w-2xl mx-auto text-center">
              <p className="text-xs text-stone-500">
                Kurasi Toko &middot; {bundle.settings.warehouse_address || bundle.store.address || bundle.store.name}
              </p>

              <h1 className="mt-4 text-3xl sm:text-5xl font-bold text-zinc-950 leading-[1.1] tracking-tight">
                {bundle.store.tagline || bundle.store.name}
              </h1>

              <p className="mt-4 text-sm sm:text-base text-stone-600 leading-relaxed max-w-lg mx-auto">
                {bundle.store.description ||
                  `Pilihan produk esensial dengan kualitas terjaga dan pemesanan langsung dari ${bundle.store.name}.`}
              </p>

              <div className="mt-7 flex items-center justify-center gap-6">
                <a
                  href="#produk"
                  className="min-h-[44px] px-7 rounded-sm text-white text-xs sm:text-sm font-semibold hover:opacity-90 transition-opacity inline-flex items-center gap-2 whitespace-nowrap"
                  style={{ backgroundColor: accentColor }}
                >
                  <span>Jelajahi Koleksi</span>
                  <ArrowRight className="w-4 h-4" aria-hidden="true" />
                </a>
                {visibility.store_info !== false && (
                  <a
                    href="#tentang"
                    className="text-xs sm:text-sm font-medium text-zinc-800 underline underline-offset-4 decoration-stone-300 hover:decoration-zinc-900 transition-colors whitespace-nowrap"
                  >
                    Tentang {bundle.store.name}
                  </a>
                )}
              </div>
            </div>

            {bannerUrl ? (
              <div className="mt-10 aspect-[21/7] w-full overflow-hidden rounded-sm border border-stone-200 bg-[#EFECE6]">
                <img
                  src={bannerUrl}
                  alt={bundle.store.name}
                  onError={() => setBannerFailed(true)}
                  className="w-full h-full object-cover"
                />
              </div>
            ) : (
              showcasePair.length === 2 && (
                <div className="mt-12 grid md:grid-cols-12 gap-6 sm:gap-8 items-stretch">
                  <button
                    type="button"
                    onClick={() => setDetailProduct(showcasePair[0])}
                    className="md:col-span-7 group text-left cursor-pointer"
                  >
                    <div className="aspect-[16/10] w-full bg-[#EFECE6] overflow-hidden">
                      {showcasePair[0].image_url ? (
                        <img
                          src={showcasePair[0].image_url}
                          alt={showcasePair[0].product_name}
                          className="w-full h-full object-cover transition-transform duration-700 ease-out group-hover:scale-[1.03]"
                        />
                      ) : (
                        <div className="w-full h-full flex items-center justify-center text-stone-400">
                          <Store className="w-12 h-12 opacity-40" />
                        </div>
                      )}
                    </div>
                    <div className="mt-3 flex items-baseline justify-between gap-4">
                      <div>
                        <span className="text-[11px] text-stone-500">01 &middot; Sorotan Utama</span>
                        <p className="text-base sm:text-lg font-semibold text-zinc-900 mt-0.5">
                          {showcasePair[0].product_name}
                        </p>
                      </div>
                      <span className="text-sm font-bold text-zinc-800 tabular-nums shrink-0">
                        {formatRupiah(showcasePair[0].price)}
                      </span>
                    </div>
                  </button>

                  <button
                    type="button"
                    onClick={() => setDetailProduct(showcasePair[1])}
                    className="md:col-span-5 group text-left flex flex-col cursor-pointer"
                  >
                    <div className="aspect-[16/10] md:aspect-auto md:flex-1 w-full bg-[#EFECE6] overflow-hidden">
                      {showcasePair[1].image_url ? (
                        <img
                          src={showcasePair[1].image_url}
                          alt={showcasePair[1].product_name}
                          className="w-full h-full object-cover transition-transform duration-700 ease-out group-hover:scale-[1.03]"
                        />
                      ) : (
                        <div className="w-full h-full flex items-center justify-center text-stone-400">
                          <Store className="w-12 h-12 opacity-40" />
                        </div>
                      )}
                    </div>
                    <div className="mt-3 flex items-baseline justify-between gap-4">
                      <div>
                        <span className="text-[11px] text-stone-500">02 &middot; Pilihan Etalase</span>
                        <p className="text-base sm:text-lg font-semibold text-zinc-900 mt-0.5">
                          {showcasePair[1].product_name}
                        </p>
                      </div>
                      <span className="text-sm font-bold text-zinc-800 tabular-nums shrink-0">
                        {formatRupiah(showcasePair[1].price)}
                      </span>
                    </div>
                  </button>
                </div>
              )
            )}
          </section>
        )}

        {/* Gallery Catalog */}
        <section id="produk" className="border-t border-stone-200/80 bg-[#FAF9F6]">
          <div className="max-w-6xl mx-auto px-5 sm:px-8 py-12 sm:py-16">
            <div className="flex flex-col md:flex-row md:items-end justify-between gap-6">
              <div>
                <p className="text-xs text-stone-500">Koleksi Lengkap</p>
                <h2 className="mt-1 text-2xl sm:text-3xl font-bold text-zinc-950 tracking-tight">
                  Etalase Pilihan
                </h2>
              </div>

              <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-4 w-full md:w-auto">
                {visibility.search !== false && (
                  <div className="relative flex-1 sm:w-64">
                    <Search
                      className="w-4 h-4 text-stone-400 absolute left-0 top-1/2 -translate-y-1/2 pointer-events-none"
                      aria-hidden="true"
                    />
                    <input
                      type="search"
                      value={searchQuery}
                      onChange={(e) => onSearchChange(e.target.value)}
                      placeholder="Cari koleksi, varian, SKU..."
                      aria-label="Cari produk"
                      className="w-full h-10 pl-7 pr-7 bg-transparent border-b border-stone-300 text-sm text-zinc-900 placeholder:text-stone-400 focus:outline-none focus:border-zinc-900 transition-colors"
                    />
                    {searchQuery.length > 0 && (
                      <button
                        type="button"
                        onClick={() => onSearchChange('')}
                        aria-label="Hapus pencarian"
                        className="text-stone-400 hover:text-zinc-900 absolute right-0 top-1/2 -translate-y-1/2 p-1 cursor-pointer"
                      >
                        <X className="w-3.5 h-3.5" aria-hidden="true" />
                      </button>
                    )}
                  </div>
                )}

                <select
                  value={sortBy}
                  onChange={(e) => setSortBy(e.target.value as SortOption)}
                  aria-label="Urutkan produk"
                  className="h-10 bg-transparent border-b border-stone-300 text-sm text-zinc-800 focus:outline-none focus:border-zinc-900 cursor-pointer pr-2"
                >
                  <option value="recommended">Urutkan: Kurasi</option>
                  <option value="price-asc">Harga Terendah</option>
                  <option value="price-desc">Harga Tertinggi</option>
                </select>
              </div>
            </div>

            {/* Underline-Only Category Tabs */}
            {visibility.categories !== false && (
              <div
                id="kategori"
                className="mt-8 border-b border-stone-200 flex items-center justify-between gap-4"
              >
                <div
                  role="tablist"
                  aria-label="Filter kategori"
                  className="flex items-center gap-6 overflow-x-auto"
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
                        className={`pb-3 text-sm transition-colors whitespace-nowrap shrink-0 border-b-2 -mb-px cursor-pointer ${
                          isActive
                            ? 'border-zinc-900 text-zinc-950 font-semibold'
                            : 'border-transparent text-stone-500 hover:text-zinc-900'
                        }`}
                      >
                        {category}
                      </button>
                    );
                  })}
                </div>

                <div className="flex items-center gap-3 pb-3 shrink-0">
                  <span className="hidden sm:inline text-xs text-stone-400 tabular-nums">
                    {displayedProducts.length} produk
                  </span>
                  {hasActiveFilter && (
                    <button
                      type="button"
                      onClick={resetFilters}
                      className="text-xs font-semibold text-zinc-800 underline cursor-pointer"
                    >
                      Reset
                    </button>
                  )}
                </div>
              </div>
            )}

            {/* Editorial Product Grid */}
            {displayedProducts.length === 0 ? (
              <div className="mt-10 py-14 text-center border border-stone-200 bg-white/70 rounded-sm px-4">
                <p className="text-sm font-semibold text-zinc-900">Koleksi tidak ditemukan</p>
                <p className="mt-1 text-xs text-stone-500">
                  Coba pilih kategori lain atau reset kata kunci pencarian.
                </p>
                {hasActiveFilter && (
                  <button
                    type="button"
                    onClick={resetFilters}
                    className="mt-4 px-5 h-10 rounded-sm text-xs font-semibold text-white cursor-pointer"
                    style={{ backgroundColor: accentColor }}
                  >
                    Tampilkan Semua
                  </button>
                )}
              </div>
            ) : (
              <div className="mt-8 grid grid-cols-2 md:grid-cols-3 gap-4 sm:gap-7">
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
                      cardStyle={customization.product_card_style || 'bordered'}
                      compactActionLabel
                    />
                  );
                })}
              </div>
            )}
          </div>
        </section>

        {/* Minimal Store Info Strip */}
        {visibility.store_info !== false && (
          <section id="tentang" className="border-t border-stone-200/80 bg-white">
            <div className="max-w-6xl mx-auto px-5 sm:px-8 py-12 grid md:grid-cols-2 gap-8 items-start">
              <div className="space-y-2.5">
                <p className="text-xs text-stone-500 uppercase tracking-wider">Tentang Toko</p>
                <h2 className="text-xl sm:text-2xl font-bold text-zinc-950">{bundle.store.name}</h2>
                {bundle.store.description && (
                  <p className="text-sm text-stone-600 leading-relaxed">
                    {bundle.store.description}
                  </p>
                )}
              </div>

              <div className="space-y-2.5 text-sm text-stone-600">
                {(bundle.settings.warehouse_address || bundle.store.address) && (
                  <div className="flex items-start gap-2.5">
                    <MapPin className="w-4 h-4 text-stone-400 shrink-0 mt-0.5" />
                    <span>{bundle.settings.warehouse_address || bundle.store.address}</span>
                  </div>
                )}
                {bundle.store.phone && (
                  <div className="flex items-center gap-2.5">
                    <Phone className="w-4 h-4 text-stone-400 shrink-0" />
                    <span className="tabular-nums">{bundle.store.phone}</span>
                  </div>
                )}
                <div className="flex items-center gap-2.5">
                  <Clock className="w-4 h-4 text-stone-400 shrink-0" />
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
        variant="minimal"
        title="Tas Belanja"
      />
    </div>
  );
};
