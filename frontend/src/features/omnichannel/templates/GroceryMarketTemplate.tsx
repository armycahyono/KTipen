import React, { useMemo, useState } from 'react';
import {
  Clock,
  MapPin,
  Minus,
  Phone,
  Plus,
  Search,
  ShoppingBasket,
  SlidersHorizontal,
  Store,
  Trash2,
  Truck,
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

export const GroceryMarketTemplate: React.FC<StorefrontEngineProps> = ({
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
  const visibility = customization.section_visibility as Record<string, boolean>;

  const categoryCounts = useMemo(() => {
    const counts: Record<string, number> = { Semua: bundle.products.length };
    for (const p of bundle.products) {
      counts[p.category] = (counts[p.category] ?? 0) + 1;
    }
    return counts;
  }, [bundle.products]);

  const featuredStaple = useMemo(() => {
    const inStock = bundle.products.find((p) => p.stock_available > 0);
    return inStock || bundle.products[0] || null;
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

  const storeInitial = (bundle.store.name || 'M').trim().charAt(0).toUpperCase();
  const minOrder = Number(bundle.settings.min_order_amount || 0);
  const remainingMinOrder = Math.max(0, minOrder - cartSubtotal);

  return (
    <div id="beranda" className="min-h-screen bg-[#F7F9F7] text-slate-900 flex flex-col">
      {/* Grocery Top Bar — 3-Zone Contract */}
      <header
        className={`${
          customization.header_style !== 'static' ? 'sticky top-0 z-40' : ''
        } h-14 md:h-16 bg-white border-b border-slate-200`}
      >
        <div className="max-w-7xl mx-auto h-full px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-6">
          <a href="#beranda" className="flex items-center gap-2.5 text-slate-950 font-extrabold text-base sm:text-lg tracking-tight min-w-0">
            {logoUrl ? (
              <img
                src={logoUrl}
                alt={bundle.store.name}
                className="w-8 h-8 rounded-lg object-cover border border-slate-200 shrink-0"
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
            className="hidden md:flex items-center gap-7 text-sm font-medium text-slate-600"
          >
            <a href="#beranda" className="hover:text-[#0F766E] transition-colors whitespace-nowrap">
              Beranda
            </a>
            <a href="#produk" className="hover:text-[#0F766E] transition-colors whitespace-nowrap">
              Belanja Harian
            </a>
            {visibility.categories !== false && (
              <a href="#kategori" className="hover:text-[#0F766E] transition-colors whitespace-nowrap">
                Rak Kategori
              </a>
            )}
            {visibility.store_info !== false && (
              <a href="#tentang" className="hover:text-[#0F766E] transition-colors whitespace-nowrap">
                Info Toko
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
            <ShoppingBasket className="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>Keranjang</span>
            {cartCount > 0 && (
              <span className="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-md bg-white text-slate-900 text-xs font-extrabold tabular-nums">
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

      <main className={`flex-1 ${cartCount > 0 ? 'pb-24 md:pb-8' : ''}`}>
        {/* Order Success & Payment Card (Tahap 5B) */}
        {orderSuccess && (
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-5">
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

        {/* Compact Utility Grocery Hero — Speed to Aisle */}
        <section className="bg-white border-b border-slate-200/80">
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
            {visibility.store_info !== false && (
              <div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-slate-600 pb-4 mb-5 border-b border-slate-100">
                <span className="inline-flex items-center gap-1.5">
                  <Truck className="w-3.5 h-3.5" style={{ color: 'var(--sf-primary)' }} aria-hidden="true" />
                  <span>
                    {bundle.settings.pickup_in_store_enabled && bundle.settings.delivery_enabled
                      ? 'Ambil di Toko & Kirim Kurir'
                      : bundle.settings.pickup_in_store_enabled
                        ? 'Ambil di Toko'
                        : 'Pengiriman Kurir'}
                  </span>
                </span>
                <span className="inline-flex items-center gap-1.5 tabular-nums">
                  <Clock className="w-3.5 h-3.5" style={{ color: 'var(--sf-primary)' }} aria-hidden="true" />
                  <span>Reservasi stok {bundle.settings.reservation_ttl_minutes} menit</span>
                </span>
                {(bundle.settings.warehouse_address || bundle.store.address) && (
                  <span className="inline-flex items-center gap-1.5">
                    <MapPin className="w-3.5 h-3.5" style={{ color: 'var(--sf-primary)' }} aria-hidden="true" />
                    <span>{bundle.settings.warehouse_address || bundle.store.address}</span>
                  </span>
                )}
              </div>
            )}

            <div className="grid lg:grid-cols-12 gap-6 items-stretch">
              <div className="lg:col-span-8 flex flex-col justify-center">
                <h1 className="text-2xl sm:text-3xl lg:text-[2.15rem] font-extrabold text-slate-950 leading-tight tracking-tight">
                  {bundle.store.tagline || `Belanja Kebutuhan Harian di ${bundle.store.name}`}
                </h1>
                <p className="mt-2 text-sm text-slate-600 max-w-2xl">
                  {bundle.store.description ||
                    `Pilih kebutuhan pokok dan produk harian langsung dari rak ${bundle.store.name}. Stok tersinkronisasi dengan gudang toko.`}
                </p>

                {/* Instant Search + Sort Right in Hero */}
                <div className="mt-5 flex flex-col sm:flex-row gap-3">
                  {visibility.search !== false && (
                    <div className="relative flex-1">
                      <Search
                        className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                        aria-hidden="true"
                      />
                      <input
                        type="search"
                        value={searchQuery}
                        onChange={(e) => onSearchChange(e.target.value)}
                        placeholder="Cari produk harian, varian, atau SKU..."
                        aria-label="Cari produk"
                        className="w-full h-12 pl-10 pr-9 rounded-xl border border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-[#0D9488] focus:ring-2 focus:ring-[#0D9488]/15"
                      />
                      {searchQuery.length > 0 && (
                        <button
                          type="button"
                          onClick={() => onSearchChange('')}
                          aria-label="Hapus pencarian"
                          className="w-8 h-8 rounded-md text-slate-400 hover:text-slate-700 flex items-center justify-center absolute right-1.5 top-1/2 -translate-y-1/2 cursor-pointer"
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
                      className="w-full h-12 pl-10 pr-8 rounded-xl border border-slate-300 bg-white text-sm font-semibold text-slate-700 focus:outline-none focus:border-[#0D9488] cursor-pointer"
                    >
                      <option value="recommended">Urutkan: Terlaris</option>
                      <option value="price-asc">Harga Termurah</option>
                      <option value="price-desc">Harga Tertinggi</option>
                    </select>
                  </div>
                </div>
              </div>

              {/* Right Banner or Compact Daily Staple Card */}
              <div className="lg:col-span-4">
                {bannerUrl ? (
                  <div className="w-full h-full min-h-[140px] max-h-[210px] rounded-xl overflow-hidden border border-slate-200 bg-slate-100">
                    <img
                      src={bannerUrl}
                      alt={bundle.store.name}
                      onError={() => setBannerFailed(true)}
                      className="w-full h-full object-cover"
                    />
                  </div>
                ) : (
                  featuredStaple && (
                    <div
                      className="h-full rounded-xl text-white p-4 sm:p-5 flex items-center gap-4"
                      style={{ backgroundColor: 'var(--sf-primary-hover, #115E59)' }}
                    >
                      <div className="w-20 h-20 sm:w-24 sm:h-24 rounded-lg overflow-hidden bg-white/10 shrink-0 flex items-center justify-center">
                        {featuredStaple.image_url ? (
                          <img
                            src={featuredStaple.image_url}
                            alt={featuredStaple.product_name}
                            className="w-full h-full object-cover"
                          />
                        ) : (
                          <Store className="w-8 h-8 opacity-60" />
                        )}
                      </div>
                      <div className="min-w-0 flex-1">
                        <p className="text-[11px] font-semibold text-white/80">
                          Pilihan Cepat &middot; {featuredStaple.unit_symbol}
                        </p>
                        <p className="mt-0.5 text-sm font-bold leading-snug line-clamp-2">
                          {featuredStaple.product_name}
                        </p>
                        <p className="mt-1 text-base font-extrabold tabular-nums">
                          {formatRupiah(featuredStaple.price)}
                        </p>
                        <button
                          type="button"
                          disabled={featuredStaple.stock_available <= 0}
                          onClick={() => onAddToCart(featuredStaple)}
                          className="mt-2.5 h-8 px-3 rounded-lg bg-white text-slate-900 hover:bg-slate-100 text-xs font-bold transition-colors whitespace-nowrap cursor-pointer disabled:opacity-50"
                        >
                          {featuredStaple.stock_available <= 0 ? 'Stok Habis' : '+ Tambah Cepat'}
                        </button>
                      </div>
                    </div>
                  )
                )}
              </div>
            </div>
          </div>
        </section>

        {/* Aisle Workspace: Product Grid + Desktop Sticky Live Basket */}
        <section id="produk" className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-9">
          {visibility.categories !== false && (
            <div
              id="kategori"
              className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6"
            >
              <div
                role="tablist"
                aria-label="Rak kategori"
                className="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0"
              >
                {categories.map((cat) => {
                  const isActive = selectedCategory === cat;
                  return (
                    <button
                      key={cat}
                      type="button"
                      role="tab"
                      aria-selected={isActive}
                      onClick={() => onSelectCategory(cat)}
                      className={`h-10 px-4 rounded-xl text-xs sm:text-sm font-bold whitespace-nowrap shrink-0 cursor-pointer transition-colors ${
                        isActive
                          ? 'text-white'
                          : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100'
                      }`}
                      style={isActive ? { backgroundColor: 'var(--sf-primary)' } : undefined}
                    >
                      <span>{cat}</span>
                      <span
                        className={`ml-1.5 text-xs tabular-nums ${
                          isActive ? 'text-white/80' : 'text-slate-400'
                        }`}
                      >
                        {categoryCounts[cat] ?? 0}
                      </span>
                    </button>
                  );
                })}
              </div>

              <div className="flex items-center gap-3 text-xs text-slate-500 shrink-0">
                <span className="tabular-nums font-semibold">
                  {displayedProducts.length} produk
                </span>
                {hasActiveFilter && (
                  <button
                    type="button"
                    onClick={resetFilters}
                    className="font-bold text-[#0F766E] hover:underline cursor-pointer"
                  >
                    Reset
                  </button>
                )}
              </div>
            </div>
          )}

          <div className="grid xl:grid-cols-12 gap-6 items-start">
            {/* Main Dense Grocery Grid */}
            <div className="xl:col-span-9">
              {displayedProducts.length === 0 ? (
                <div className="py-14 px-4 text-center rounded-2xl border border-slate-200 bg-white">
                  <p className="text-base font-bold text-slate-900">Produk tidak ditemukan</p>
                  <p className="mt-1 text-sm text-slate-500">
                    Coba pilih rak kategori lain atau ubah kata kunci pencarian.
                  </p>
                  {hasActiveFilter && (
                    <button
                      type="button"
                      onClick={resetFilters}
                      className="mt-4 h-10 px-5 rounded-xl text-white text-sm font-bold cursor-pointer"
                      style={{ backgroundColor: 'var(--sf-primary)' }}
                    >
                      Lihat Semua Produk
                    </button>
                  )}
                </div>
              ) : (
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 sm:gap-4">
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
                        cardStyle={customization.product_card_style || 'compact'}
                        compactActionLabel
                      />
                    );
                  })}
                </div>
              )}
            </div>

            {/* Desktop Live Shopping Basket Panel (Synced with Shared SalamPOS Cart) */}
            <aside className="hidden xl:flex xl:col-span-3 sticky top-20 flex-col bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs">
              <div className="px-4 py-3.5 border-b border-slate-100 flex items-center justify-between">
                <h2 className="text-sm font-extrabold text-slate-900">Ringkasan Belanja</h2>
                <span
                  className="text-xs font-bold tabular-nums"
                  style={{ color: 'var(--sf-primary)' }}
                >
                  {cartCount} item
                </span>
              </div>

              {minOrder > 0 && (
                <div className="px-4 py-2.5 bg-slate-50 border-b border-slate-100 text-xs text-slate-700">
                  {remainingMinOrder > 0 ? (
                    <span>
                      Tambah <strong className="tabular-nums">{formatRupiah(remainingMinOrder)}</strong> lagi untuk memenuhi minimal belanja.
                    </span>
                  ) : (
                    <span className="font-bold text-emerald-700">Minimal belanja terpenuhi.</span>
                  )}
                </div>
              )}

              {cart.length === 0 ? (
                <div className="p-6 text-center">
                  <ShoppingBasket className="w-8 h-8 text-slate-300 mx-auto mb-2 stroke-[1.5]" />
                  <p className="text-xs font-bold text-slate-700">Keranjang masih kosong</p>
                  <p className="text-[11px] text-slate-400 mt-1">
                    Klik + Tambah pada produk untuk mulai mengisi belanjaan.
                  </p>
                </div>
              ) : (
                <>
                  <ul className="max-h-[340px] overflow-y-auto divide-y divide-slate-100 px-4">
                    {cart.map((item) => (
                      <li key={item.product.product_variant_id} className="py-3 space-y-2">
                        <div className="flex items-start justify-between gap-2">
                          <div className="min-w-0">
                            <p className="text-xs font-bold text-slate-900 leading-snug line-clamp-2">
                              {item.product.product_name}
                            </p>
                            {item.product.variant_name && (
                              <p className="text-[10px] text-slate-400 truncate">
                                {item.product.variant_name}
                              </p>
                            )}
                          </div>
                          <span className="text-xs font-bold text-slate-900 tabular-nums shrink-0">
                            {formatRupiah(item.product.price * item.quantity)}
                          </span>
                        </div>
                        <div className="flex items-center justify-between gap-2">
                          <div className="flex items-center gap-1">
                            <button
                              type="button"
                              onClick={() => onUpdateCartQty(item.product.product_variant_id, -1)}
                              aria-label={`Kurangi ${item.product.product_name}`}
                              className="w-7 h-7 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-center hover:bg-slate-100 cursor-pointer"
                            >
                              <Minus className="w-3 h-3" />
                            </button>
                            <span className="text-xs font-bold w-6 text-center tabular-nums">
                              {item.quantity}
                            </span>
                            <button
                              type="button"
                              disabled={item.quantity >= item.product.stock_available}
                              onClick={() => onUpdateCartQty(item.product.product_variant_id, 1)}
                              aria-label={`Tambah ${item.product.product_name}`}
                              className="w-7 h-7 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-center hover:bg-slate-100 disabled:opacity-40 cursor-pointer"
                            >
                              <Plus className="w-3 h-3" />
                            </button>
                          </div>
                          <button
                            type="button"
                            onClick={() => onRemoveFromCart(item.product.product_variant_id)}
                            aria-label={`Hapus ${item.product.product_name}`}
                            className="p-1 text-slate-400 hover:text-rose-600 cursor-pointer"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        </div>
                      </li>
                    ))}
                  </ul>

                  <div className="p-4 border-t border-slate-100 space-y-3 bg-slate-50/70">
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-bold text-slate-600">Subtotal</span>
                      <span
                        className="text-base font-black tabular-nums"
                        style={{ color: 'var(--sf-primary)' }}
                      >
                        {formatRupiah(cartSubtotal)}
                      </span>
                    </div>
                    <button
                      type="button"
                      onClick={onOpenCart}
                      className="w-full min-h-[44px] rounded-xl text-white text-xs font-bold cursor-pointer hover:opacity-95"
                      style={{ backgroundColor: 'var(--sf-primary)' }}
                    >
                      Lanjut ke Checkout
                    </button>
                  </div>
                </>
              )}
            </aside>
          </div>
        </section>

        {/* Store Info Section */}
        {visibility.store_info !== false && (
          <section id="tentang" className="border-t border-slate-200 bg-white">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
              <div className="space-y-1.5">
                <h2 className="text-lg font-extrabold text-slate-950">{bundle.store.name}</h2>
                {bundle.store.description && (
                  <p className="text-xs sm:text-sm text-slate-600 max-w-2xl">
                    {bundle.store.description}
                  </p>
                )}
              </div>
              <div className="flex flex-wrap gap-4 text-xs sm:text-sm text-slate-600">
                {bundle.store.phone && (
                  <span className="inline-flex items-center gap-1.5 tabular-nums">
                    <Phone className="w-4 h-4 text-slate-400" />
                    <span>{bundle.store.phone}</span>
                  </span>
                )}
                {(bundle.settings.warehouse_address || bundle.store.address) && (
                  <span className="inline-flex items-center gap-1.5">
                    <MapPin className="w-4 h-4 text-slate-400" />
                    <span>{bundle.settings.warehouse_address || bundle.store.address}</span>
                  </span>
                )}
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
