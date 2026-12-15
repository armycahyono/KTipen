import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  Check,
  Minus,
  Plus,
  Printer,
  RotateCcw,
  Search,
  Trash2,
  Wifi,
  WifiOff,
} from 'lucide-react';
import {
  formatIdr,
  formatNumber,
  Locale,
  SIM_PRODUCTS,
  SimProduct,
  TRANSLATIONS,
} from '../content/translations';

interface CartLine {
  product: SimProduct;
  qty: number;
}

interface CompletedReceipt {
  id: string;
  timestamp: string;
  lines: CartLine[];
  discount: number;
  subtotal: number;
  total: number;
  totalCost: number;
  paymentMethod: 'cash' | 'qris' | 'transfer';
  offline: boolean;
  synced: boolean;
}

interface PosSimulatorProps {
  locale: Locale;
  content?: {
    sectionTitle?: string;
    sectionSubtitle?: string;
    shortcutsHint?: string;
  };
}

export const PosSimulator: React.FC<PosSimulatorProps> = ({ locale, content }) => {
  const t = { ...TRANSLATIONS[locale].sim, ...(content || {}) };
  const searchInputRef = useRef<HTMLInputElement | null>(null);

  const [isOffline, setIsOffline] = useState(false);
  const [searchQuery, setSearchQuery] = useState('');
  const [cart, setCart] = useState<CartLine[]>([
    { product: SIM_PRODUCTS[0], qty: 2 },
    { product: SIM_PRODUCTS[1], qty: 1 },
  ]);
  const [heldCart, setHeldCart] = useState<CartLine[] | null>(null);
  const [discountPct, setDiscountPct] = useState<0 | 5 | 10>(0);
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'qris' | 'transfer'>('qris');
  const [activeRightTab, setActiveRightTab] = useState<'journal' | 'stock' | 'receipt'>('journal');

  const [stockMap, setStockMap] = useState<Record<string, number>>(() =>
    Object.fromEntries(SIM_PRODUCTS.map((p) => [p.id, p.initialStock]))
  );
  const [lastDeltaMap, setLastDeltaMap] = useState<Record<string, number>>({});
  const [receipts, setReceipts] = useState<CompletedReceipt[]>([]);
  const [checkoutCounter, setCheckoutCounter] = useState(1);

  const filteredProducts = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return SIM_PRODUCTS;
    return SIM_PRODUCTS.filter(
      (p) =>
        p.name[locale].toLowerCase().includes(q) ||
        p.sku.toLowerCase().includes(q) ||
        p.category[locale].toLowerCase().includes(q)
    );
  }, [searchQuery, locale]);

  const subtotal = useMemo(
    () => cart.reduce((acc, item) => acc + item.product.price * item.qty, 0),
    [cart]
  );
  const discountAmount = Math.round((subtotal * discountPct) / 100);
  const totalDue = Math.max(0, subtotal - discountAmount);
  const totalCost = useMemo(
    () => cart.reduce((acc, item) => acc + item.product.cost * item.qty, 0),
    [cart]
  );

  const addProduct = (product: SimProduct) => {
    const available = stockMap[product.id] ?? 0;
    const currentInCart = cart.find((c) => c.product.id === product.id)?.qty ?? 0;
    if (currentInCart >= available) return;

    setCart((prev) => {
      const existing = prev.find((line) => line.product.id === product.id);
      if (existing) {
        return prev.map((line) =>
          line.product.id === product.id ? { ...line, qty: line.qty + 1 } : line
        );
      }
      return [...prev, { product, qty: 1 }];
    });
  };

  const updateQty = (productId: string, delta: number) => {
    const available = stockMap[productId] ?? 0;
    setCart((prev) =>
      prev
        .map((line) => {
          if (line.product.id !== productId) return line;
          const nextQty = Math.min(available, line.qty + delta);
          return nextQty > 0 ? { ...line, qty: nextQty } : null;
        })
        .filter((x): x is CartLine => x !== null)
    );
  };

  const handleToggleDiscount = () => {
    setDiscountPct((prev) => (prev === 0 ? 5 : prev === 5 ? 10 : 0));
  };

  const handleHoldOrRecall = () => {
    if (cart.length > 0 && !heldCart) {
      setHeldCart(cart);
      setCart([]);
      return;
    }
    if (heldCart) {
      setCart(heldCart);
      setHeldCart(null);
    }
  };

  const handleCheckout = () => {
    if (cart.length === 0) return;

    const seq = String(checkoutCounter).padStart(4, '0');
    const receiptId = isOffline ? `OFF-${seq}` : `INV-2026-${seq}`;
    const now = new Date();
    const timestamp = now.toLocaleTimeString('id-ID', {
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    });

    const newReceipt: CompletedReceipt = {
      id: receiptId,
      timestamp,
      lines: cart,
      discount: discountAmount,
      subtotal,
      total: totalDue,
      totalCost,
      paymentMethod,
      offline: isOffline,
      synced: !isOffline,
    };

    // Deduct stock immediately
    const deltaMap: Record<string, number> = {};
    setStockMap((prev) => {
      const updated = { ...prev };
      for (const line of cart) {
        updated[line.product.id] = Math.max(0, (updated[line.product.id] ?? 0) - line.qty);
        deltaMap[line.product.id] = line.qty;
      }
      return updated;
    });

    setLastDeltaMap(deltaMap);
    setReceipts((prev) => [newReceipt, ...prev]);
    setCheckoutCounter((c) => c + 1);
    setCart([]);
    setDiscountPct(0);
  };

  const handleRestoreConnectionAndSync = () => {
    setIsOffline(false);
    setReceipts((prev) =>
      prev.map((r) => (r.synced ? r : { ...r, synced: true }))
    );
  };

  const handleResetSimulator = () => {
    setIsOffline(false);
    setSearchQuery('');
    setCart([
      { product: SIM_PRODUCTS[0], qty: 2 },
      { product: SIM_PRODUCTS[1], qty: 1 },
    ]);
    setHeldCart(null);
    setDiscountPct(0);
    setStockMap(Object.fromEntries(SIM_PRODUCTS.map((p) => [p.id, p.initialStock])));
    setLastDeltaMap({});
    setReceipts([]);
    setCheckoutCounter(1);
  };

  // Real keyboard shortcut support matching SalamPOS AGENTS.md (F2, F4, F8, F9)
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'F2') {
        e.preventDefault();
        searchInputRef.current?.focus();
      } else if (e.key === 'F4') {
        e.preventDefault();
        handleToggleDiscount();
      } else if (e.key === 'F8') {
        e.preventDefault();
        handleCheckout();
      } else if (e.key === 'F9') {
        e.preventDefault();
        handleHoldOrRecall();
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  });

  const latestReceipt = receipts[0] ?? null;
  const pendingOfflineCount = receipts.filter((r) => !r.synced).length;

  const aggregatedTotals = useMemo(() => {
    return receipts.reduce(
      (acc, r) => ({
        revenue: acc.revenue + r.total,
        cogs: acc.cogs + r.totalCost,
        grossSales: acc.grossSales + r.subtotal,
        discounts: acc.discounts + r.discount,
      }),
      { revenue: 0, cogs: 0, grossSales: 0, discounts: 0 }
    );
  }, [receipts]);

  return (
    <section id="simulasi" className="scroll-mt-20 py-14 sm:py-16">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        <div className="mb-8 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div className="max-w-2xl">
            <h2 className="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl text-balance">
              {t.sectionTitle}
            </h2>
            <p className="mt-2 text-sm leading-relaxed text-slate-600 sm:text-base">
              {t.sectionSubtitle}
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {/* Interactive Connection Mode Switch */}
            <button
              type="button"
              onClick={() => setIsOffline((prev) => !prev)}
              className={`inline-flex min-h-[40px] items-center gap-2 rounded-lg border px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap shrink-0 ${
                isOffline
                  ? 'border-amber-300 bg-amber-50 text-amber-900'
                  : 'border-slate-200 bg-white text-slate-700 hover:border-[#0D9488] hover:text-[#0D9488]'
              }`}
            >
              {isOffline ? (
                <WifiOff className="h-4 w-4 text-amber-700" />
              ) : (
                <Wifi className="h-4 w-4 text-[#0D9488]" />
              )}
              <span>{isOffline ? t.offlineLabel : t.onlineLabel}</span>
            </button>

            <button
              type="button"
              onClick={handleResetSimulator}
              className="inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 cursor-pointer whitespace-nowrap shrink-0"
            >
              <RotateCcw className="h-3.5 w-3.5" />
              <span>{t.resetBtn}</span>
            </button>
          </div>
        </div>

        {/* Offline Sync Alert Bar when Offline or Pending Queue exists */}
        {(isOffline || pendingOfflineCount > 0) && (
          <div className="mb-4 flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-xs text-amber-950 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex items-center gap-2.5 font-medium">
              <WifiOff className="h-4 w-4 shrink-0 text-amber-700" />
              <span>
                {isOffline ? t.syncBannerOffline : ''}{' '}
                {pendingOfflineCount > 0 && (
                  <strong className="tabular-nums">
                    {pendingOfflineCount} {t.syncPending}
                  </strong>
                )}
              </span>
            </div>
            <button
              type="button"
              onClick={handleRestoreConnectionAndSync}
              className="inline-flex items-center justify-center rounded-lg bg-amber-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-800 cursor-pointer whitespace-nowrap shrink-0"
            >
              {t.syncNowBtn}
            </button>
          </div>
        )}

        {/* Dual-Column Architectural Simulator Frame */}
        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
          <div className="grid grid-cols-1 lg:grid-cols-12">
            {/* LEFT: Ergonomic POS Terminal */}
            <div className="border-b border-slate-200 p-5 sm:p-6 lg:col-span-7 lg:border-b-0 lg:border-r">
              {/* Search & Shortcuts */}
              <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="relative flex-1">
                  <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                  <input
                    ref={searchInputRef}
                    type="text"
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                    placeholder={t.searchPlaceholder}
                    className="w-full rounded-lg border border-slate-200 bg-slate-50 py-2.5 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#0D9488] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D9488]/20"
                  />
                </div>
                <span className="font-mono text-[11px] font-medium text-slate-500">
                  {t.shortcutsHint}
                </span>
              </div>

              {/* Product Touch Grid (min 48px touch targets per AGENTS.md) */}
              <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
                {filteredProducts.map((product) => {
                  const stockLeft = stockMap[product.id] ?? 0;
                  const qtyInCart = cart.find((c) => c.product.id === product.id)?.qty ?? 0;
                  const outOfStock = stockLeft - qtyInCart <= 0;

                  return (
                    <button
                      key={product.id}
                      type="button"
                      disabled={outOfStock}
                      onClick={() => addProduct(product)}
                      className={`group flex min-h-[84px] flex-col justify-between rounded-xl border p-3.5 text-left transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0D9488] ${
                        qtyInCart > 0
                          ? 'border-[#0D9488] bg-[#F0FDFA]'
                          : 'border-slate-200 bg-white hover:border-[#0D9488]/60 hover:bg-slate-50'
                      } disabled:opacity-45 disabled:cursor-not-allowed`}
                    >
                      <div className="flex items-start justify-between gap-2">
                        <span className="font-mono text-[11px] text-slate-500">
                          {product.sku}
                        </span>
                        <span className="text-[11px] font-medium text-slate-500 tabular-nums">
                          {locale === 'id' ? 'Stok' : 'Stock'} {formatNumber(stockLeft - qtyInCart)}
                        </span>
                      </div>
                      <div className="mt-1.5">
                        <p className="text-sm font-bold leading-snug text-slate-900">
                          {product.name[locale]}
                        </p>
                        <div className="mt-1 flex items-center justify-between">
                          <span className="text-sm font-extrabold text-[#0D9488] tabular-nums">
                            {formatIdr(product.price)}
                          </span>
                          {qtyInCart > 0 && (
                            <span className="font-mono text-xs font-bold text-[#115E59] tabular-nums">
                              ×{qtyInCart}
                            </span>
                          )}
                        </div>
                      </div>
                    </button>
                  );
                })}
              </div>

              {/* Active Cart & Action Bar */}
              <div className="mt-5 border-t border-slate-200 pt-4">
                <div className="mb-3 flex items-center justify-between">
                  <h3 className="text-sm font-bold text-slate-900">{t.cartTitle}</h3>
                  <div className="flex items-center gap-2">
                    <button
                      type="button"
                      onClick={handleToggleDiscount}
                      className={`min-h-[36px] rounded-lg border px-2.5 py-1 text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap ${
                        discountPct > 0
                          ? 'border-[#0D9488] bg-[#CCFBF1] text-[#115E59]'
                          : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                      }`}
                    >
                      {t.discountLabel}
                      {discountPct > 0 ? `: ${discountPct}%` : ''}
                    </button>

                    <button
                      type="button"
                      disabled={cart.length === 0 && !heldCart}
                      onClick={handleHoldOrRecall}
                      className="min-h-[36px] rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer whitespace-nowrap"
                    >
                      {heldCart ? `${t.recallBtn} (${heldCart.length})` : t.holdBtn}
                    </button>
                  </div>
                </div>

                {cart.length === 0 ? (
                  <p className="rounded-lg border border-dashed border-slate-200 bg-slate-50/70 px-4 py-5 text-center text-xs text-slate-500">
                    {t.emptyCart}
                  </p>
                ) : (
                  <div className="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-slate-50/60 px-3">
                    {cart.map((line) => (
                      <div
                        key={line.product.id}
                        className="flex items-center justify-between gap-3 py-2.5 text-sm"
                      >
                        <div className="min-w-0 flex-1">
                          <p className="truncate font-semibold text-slate-900">
                            {line.product.name[locale]}
                          </p>
                          <p className="text-xs text-slate-500 tabular-nums">
                            {formatIdr(line.product.price)} / {line.product.unit}
                          </p>
                        </div>

                        <div className="flex items-center gap-1.5">
                          <button
                            type="button"
                            aria-label="Decrease quantity"
                            onClick={() => updateQty(line.product.id, -1)}
                            className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 cursor-pointer"
                          >
                            {line.qty === 1 ? (
                              <Trash2 className="h-3.5 w-3.5 text-slate-500" />
                            ) : (
                              <Minus className="h-3.5 w-3.5" />
                            )}
                          </button>
                          <span className="w-7 text-center text-sm font-bold text-slate-900 tabular-nums">
                            {line.qty}
                          </span>
                          <button
                            type="button"
                            aria-label="Increase quantity"
                            onClick={() => updateQty(line.product.id, 1)}
                            className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 cursor-pointer"
                          >
                            <Plus className="h-3.5 w-3.5" />
                          </button>
                        </div>

                        <div className="w-24 text-right font-bold text-slate-900 tabular-nums">
                          {formatIdr(line.product.price * line.qty)}
                        </div>
                      </div>
                    ))}
                  </div>
                )}

                {/* Payment Method & Primary Checkout Button (48px height per AGENTS.md) */}
                <div className="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                  <div className="flex items-center gap-1.5 rounded-lg bg-slate-100 p-1">
                    {(['cash', 'qris', 'transfer'] as const).map((method) => (
                      <button
                        key={method}
                        type="button"
                        onClick={() => setPaymentMethod(method)}
                        className={`rounded-md px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap ${
                          paymentMethod === method
                            ? 'bg-white text-[#115E59] shadow-xs'
                            : 'text-slate-600 hover:text-slate-900'
                        }`}
                      >
                        {t[method]}
                      </button>
                    ))}
                  </div>

                  <button
                    type="button"
                    disabled={cart.length === 0}
                    onClick={handleCheckout}
                    className="inline-flex min-h-[48px] items-center justify-between gap-6 rounded-xl bg-[#0D9488] px-5 py-3 text-sm font-bold text-white transition-colors hover:bg-[#0F766E] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer whitespace-nowrap"
                  >
                    <span>{t.payBtn}</span>
                    <span className="font-mono text-base tabular-nums">
                      {formatIdr(totalDue)}
                    </span>
                  </button>
                </div>
              </div>
            </div>

            {/* RIGHT: Automated SAK EMKM Ledger, Stock Card & Thermal Receipt */}
            <div className="flex flex-col bg-[#0F172A] p-5 text-slate-100 sm:p-6 lg:col-span-5">
              {/* Segmented Tabs */}
              <div className="mb-4 flex items-center gap-1 rounded-lg bg-slate-800/80 p-1">
                {(
                  [
                    { key: 'journal', label: t.rightTabJournal },
                    { key: 'stock', label: t.rightTabStock },
                    { key: 'receipt', label: t.rightTabReceipt },
                  ] as const
                ).map((tab) => (
                  <button
                    key={tab.key}
                    type="button"
                    onClick={() => setActiveRightTab(tab.key)}
                    className={`flex-1 rounded-md px-2.5 py-2 text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap ${
                      activeRightTab === tab.key
                        ? 'bg-[#0D9488] text-white'
                        : 'text-slate-300 hover:text-white'
                    }`}
                  >
                    {tab.label}
                  </button>
                ))}
              </div>

              {/* Tab 1: Automated SAK EMKM Double-Entry Journal */}
              {activeRightTab === 'journal' && (
                <div className="flex flex-1 flex-col justify-between">
                  <div>
                    <div className="mb-3 flex items-center justify-between text-xs">
                      <span className="text-slate-300">
                        {receipts.length > 0
                          ? `${receipts.length} ${locale === 'id' ? 'transaksi tercatat' : 'posted entries'}`
                          : locale === 'id'
                            ? 'Menunggu transaksi kasir'
                            : 'Waiting for checkout'}
                      </span>
                      {receipts.length > 0 && (
                        <span className="inline-flex items-center gap-1 font-medium text-[#5EEAD4]">
                          <Check className="h-3.5 w-3.5" />
                          {t.journalBalanced}
                        </span>
                      )}
                    </div>

                    {receipts.length === 0 ? (
                      <div className="rounded-xl border border-slate-800 bg-slate-900/80 px-4 py-10 text-center text-xs leading-relaxed text-slate-400">
                        {t.journalEmpty}
                      </div>
                    ) : (
                      <div className="overflow-hidden rounded-xl border border-slate-800 bg-slate-900/90">
                        <table className="w-full text-left text-xs">
                          <thead className="border-b border-slate-800 bg-slate-900 text-slate-400">
                            <tr>
                              <th className="px-3 py-2.5 font-semibold">{t.accountCol}</th>
                              <th className="px-3 py-2.5 text-right font-semibold">{t.debitCol}</th>
                              <th className="px-3 py-2.5 text-right font-semibold">{t.creditCol}</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-slate-800/80 tabular-nums">
                            <tr>
                              <td className="px-3 py-2.5">
                                <span className="font-mono text-[11px] text-[#5EEAD4]">1101</span>{' '}
                                {locale === 'id' ? 'Kas / QRIS Toko' : 'Store Cash / QRIS'}
                              </td>
                              <td className="px-3 py-2.5 text-right font-semibold text-white">
                                {formatIdr(aggregatedTotals.revenue)}
                              </td>
                              <td className="px-3 py-2.5 text-right text-slate-500">—</td>
                            </tr>
                            {aggregatedTotals.discounts > 0 && (
                              <tr>
                                <td className="px-3 py-2.5">
                                  <span className="font-mono text-[11px] text-[#5EEAD4]">4102</span>{' '}
                                  {locale === 'id' ? 'Potongan Penjualan' : 'Sales Discounts'}
                                </td>
                                <td className="px-3 py-2.5 text-right font-semibold text-white">
                                  {formatIdr(aggregatedTotals.discounts)}
                                </td>
                                <td className="px-3 py-2.5 text-right text-slate-500">—</td>
                              </tr>
                            )}
                            <tr>
                              <td className="px-3 py-2.5">
                                <span className="font-mono text-[11px] text-[#5EEAD4]">4101</span>{' '}
                                {locale === 'id' ? 'Pendapatan Penjualan' : 'Sales Revenue'}
                              </td>
                              <td className="px-3 py-2.5 text-right text-slate-500">—</td>
                              <td className="px-3 py-2.5 text-right font-semibold text-white">
                                {formatIdr(aggregatedTotals.grossSales)}
                              </td>
                            </tr>
                            <tr>
                              <td className="px-3 py-2.5">
                                <span className="font-mono text-[11px] text-[#5EEAD4]">5101</span>{' '}
                                {locale === 'id' ? 'Harga Pokok (HPP)' : 'Cost of Goods Sold'}
                              </td>
                              <td className="px-3 py-2.5 text-right font-semibold text-white">
                                {formatIdr(aggregatedTotals.cogs)}
                              </td>
                              <td className="px-3 py-2.5 text-right text-slate-500">—</td>
                            </tr>
                            <tr>
                              <td className="px-3 py-2.5">
                                <span className="font-mono text-[11px] text-[#5EEAD4]">1301</span>{' '}
                                {locale === 'id' ? 'Persediaan Barang' : 'Merchandise Inventory'}
                              </td>
                              <td className="px-3 py-2.5 text-right text-slate-500">—</td>
                              <td className="px-3 py-2.5 text-right font-semibold text-white">
                                {formatIdr(aggregatedTotals.cogs)}
                              </td>
                            </tr>
                          </tbody>
                          <tfoot className="border-t border-slate-700 bg-slate-900 font-bold text-[#5EEAD4] tabular-nums">
                            <tr>
                              <td className="px-3 py-2.5">Total</td>
                              <td className="px-3 py-2.5 text-right">
                                {formatIdr(
                                  aggregatedTotals.revenue +
                                    aggregatedTotals.discounts +
                                    aggregatedTotals.cogs
                                )}
                              </td>
                              <td className="px-3 py-2.5 text-right">
                                {formatIdr(aggregatedTotals.grossSales + aggregatedTotals.cogs)}
                              </td>
                            </tr>
                          </tfoot>
                        </table>
                      </div>
                    )}
                  </div>

                  {/* Gross Margin Snapshot */}
                  <div className="mt-4 grid grid-cols-2 gap-3 border-t border-slate-800 pt-4 text-xs">
                    <div className="rounded-lg bg-slate-900/90 p-3">
                      <span className="text-slate-400">
                        {locale === 'id' ? 'Omzet Terbukukan' : 'Booked Revenue'}
                      </span>
                      <p className="mt-1 text-base font-bold text-white tabular-nums">
                        {formatIdr(aggregatedTotals.revenue)}
                      </p>
                    </div>
                    <div className="rounded-lg bg-slate-900/90 p-3">
                      <span className="text-slate-400">
                        {locale === 'id' ? 'Laba Kotor Estimasi' : 'Estimated Gross Profit'}
                      </span>
                      <p className="mt-1 text-base font-bold text-[#5EEAD4] tabular-nums">
                        {formatIdr(aggregatedTotals.revenue - aggregatedTotals.cogs)}
                      </p>
                    </div>
                  </div>
                </div>
              )}

              {/* Tab 2: Live Stock Ledger */}
              {activeRightTab === 'stock' && (
                <div className="overflow-hidden rounded-xl border border-slate-800 bg-slate-900/90">
                  <table className="w-full text-left text-xs">
                    <thead className="border-b border-slate-800 bg-slate-900 text-slate-400">
                      <tr>
                        <th className="px-3 py-2.5 font-semibold">{t.stockItemCol}</th>
                        <th className="px-3 py-2.5 text-right font-semibold">{t.stockDeltaCol}</th>
                        <th className="px-3 py-2.5 text-right font-semibold">{t.stockRemainCol}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-800/80 tabular-nums">
                      {SIM_PRODUCTS.map((p) => {
                        const remain = stockMap[p.id] ?? p.initialStock;
                        const delta = lastDeltaMap[p.id] ?? 0;
                        return (
                          <tr key={p.id}>
                            <td className="px-3 py-2.5">
                              <p className="font-medium text-slate-100">{p.name[locale]}</p>
                              <span className="font-mono text-[10px] text-slate-400">{p.sku}</span>
                            </td>
                            <td className="px-3 py-2.5 text-right font-mono">
                              {delta > 0 ? (
                                <span className="text-amber-300">-{delta}</span>
                              ) : (
                                <span className="text-slate-500">0</span>
                              )}
                            </td>
                            <td className="px-3 py-2.5 text-right font-semibold text-white">
                              {formatNumber(remain)} {p.unit}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}

              {/* Tab 3: 58mm Thermal Receipt Preview */}
              {activeRightTab === 'receipt' && (
                <div className="flex flex-1 flex-col items-center justify-center">
                  {!latestReceipt ? (
                    <div className="w-full rounded-xl border border-slate-800 bg-slate-900/80 px-4 py-10 text-center text-xs text-slate-400">
                      {t.journalEmpty}
                    </div>
                  ) : (
                    <div className="w-full max-w-[270px] rounded-xl bg-white p-4 font-mono text-[11px] text-slate-900 shadow-md">
                      <div className="border-b border-dashed border-slate-300 pb-2 text-center">
                        <p className="font-sans text-xs font-extrabold">{t.receiptStoreName}</p>
                        <p className="text-[10px] text-slate-500">SalamPOS ESC/POS 58mm</p>
                      </div>
                      <div className="my-2 flex justify-between text-[10px] text-slate-600">
                        <span>{latestReceipt.id}</span>
                        <span>{latestReceipt.timestamp}</span>
                      </div>
                      <div className="space-y-1 border-y border-dashed border-slate-300 py-2">
                        {latestReceipt.lines.map((line) => (
                          <div key={line.product.id} className="flex justify-between gap-2">
                            <span className="truncate">
                              {line.qty}x {line.product.name[locale]}
                            </span>
                            <span className="shrink-0 tabular-nums">
                              {formatNumber(line.product.price * line.qty)}
                            </span>
                          </div>
                        ))}
                      </div>
                      <div className="mt-2 space-y-1 tabular-nums">
                        {latestReceipt.discount > 0 && (
                          <div className="flex justify-between text-[10px] text-slate-600">
                            <span>Diskon</span>
                            <span>-{formatNumber(latestReceipt.discount)}</span>
                          </div>
                        )}
                        <div className="flex justify-between text-xs font-bold">
                          <span>TOTAL</span>
                          <span>{formatIdr(latestReceipt.total)}</span>
                        </div>
                        <div className="flex justify-between text-[10px] text-slate-500">
                          <span>Status</span>
                          <span>
                            {latestReceipt.synced ? 'Cloud Synced' : 'Offline Queue (IndexedDB)'}
                          </span>
                        </div>
                      </div>
                      <div className="mt-3 flex items-center justify-center gap-1.5 border-t border-dashed border-slate-300 pt-2 text-[10px] text-slate-500">
                        <Printer className="h-3 w-3" />
                        <span>{t.receiptPrinted}</span>
                      </div>
                    </div>
                  )}
                </div>
              )}
            </div>
          </div>
        </div>
      </div>
    </section>
  );
};
