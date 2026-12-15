import React, { useEffect, useRef, useState } from 'react';
import {
  omnichannelService,
  type PublicStorefrontBundle,
  type PublicStoreProduct,
} from '../../services/api/omnichannelService';
import { StoreTemplateRenderer } from './templates/StoreTemplateRenderer';
import { LoadingState, ErrorState } from './storefront-ds';
import { generateUuidV4, normalizeIndonesianPhone } from '../../utils/phoneNormalizer';
import { reconcileStorefrontCart } from '../../utils/storefrontCartReconciler';
import type { StorefrontCartItem } from './templates/types';

interface PublicStorefrontPageProps {
  storeSlug: string;
}

export const PublicStorefrontPage: React.FC<PublicStorefrontPageProps> = ({ storeSlug }) => {
  const [bundle, setBundle] = useState<PublicStorefrontBundle | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const [trackCode, setTrackCode] = useState<string | null>(() => {
    try {
      const q = new URLSearchParams(window.location.search).get('track');
      return q ? q.trim() : null;
    } catch {
      return null;
    }
  });
  const [trackLoading, setTrackLoading] = useState(false);
  const [trackError, setTrackError] = useState<string | null>(null);
  const [trackData, setTrackData] = useState<any | null>(null);

  useEffect(() => {
    if (!trackCode) return;
    let active = true;
    setTrackLoading(true);
    setTrackError(null);
    omnichannelService
      .trackPublicByWaybill(storeSlug, trackCode)
      .then((res) => {
        if (!active) return;
        setTrackData(res);
      })
      .catch((err: any) => {
        if (!active) return;
        setTrackError(
          err?.message || 'Resi tidak ditemukan atau masa aktif pelacakan telah berakhir.'
        );
      })
      .finally(() => {
        if (active) setTrackLoading(false);
      });
    return () => {
      active = false;
    };
  }, [storeSlug, trackCode]);

  const cartStorageKey = `salampos_storefront_cart_${storeSlug}`;
  const orderStorageKey = `salampos_storefront_last_order_${storeSlug}`;
  const [selectedCategory, setSelectedCategory] = useState<string>('Semua');
  const [searchQuery, setSearchQuery] = useState('');
  const [cart, setCart] = useState<StorefrontCartItem[]>(() => {
    try {
      const saved = window.localStorage.getItem(`salampos_storefront_cart_${storeSlug}`);
      if (!saved) return [];
      const parsed = JSON.parse(saved);
      return Array.isArray(parsed) ? parsed : [];
    } catch {
      return [];
    }
  });
  const [isCartOpen, setIsCartOpen] = useState(false);

  useEffect(() => {
    try {
      window.localStorage.setItem(cartStorageKey, JSON.stringify(cart));
    } catch {
      // Abaikan jika storage penuh / private browsing
    }
  }, [cart, cartStorageKey]);

  // Checkout form state (Storefront Business Engine)
  const [customerName, setCustomerName] = useState('');
  const [customerPhone, setCustomerPhone] = useState('');
  const [deliveryMethod, setDeliveryMethod] = useState<'pickup' | 'delivery'>('pickup');
  const [shippingAddress, setShippingAddress] = useState('');
  const [shippingCity, setShippingCity] = useState('');
  const [shippingRateId, setShippingRateId] = useState<number | null>(null);
  const [paymentMethod, setPaymentMethod] = useState<'transfer' | 'qris' | 'cod_pickup' | 'whatsapp'>('transfer');
  const [notes, setNotes] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [checkoutError, setCheckoutError] = useState<string | null>(null);
  const [cartNotices, setCartNotices] = useState<string[]>([]);
  const [orderSuccess, setOrderSuccess] = useState<any | null>(() => {
    try {
      const key = `salampos_storefront_last_order_${storeSlug}`;
      const saved = window.localStorage.getItem(key);
      if (!saved) return null;
      const parsed = JSON.parse(saved);
      if (!parsed || !parsed.order?.order_number) {
        window.localStorage.removeItem(key);
        return null;
      }
      if (typeof parsed.expires_at === 'number' && Date.now() > parsed.expires_at) {
        window.localStorage.removeItem(key);
        return null;
      }
      return parsed;
    } catch {
      return null;
    }
  });
  const checkoutAttemptKeyRef = useRef<string | null>(null);

  useEffect(() => {
    try {
      if (orderSuccess && orderSuccess.order?.order_number) {
        const expiresAt =
          typeof orderSuccess.expires_at === 'number'
            ? orderSuccess.expires_at
            : Date.now() + 24 * 60 * 60 * 1000;
        const minimalSnapshot = {
          order: {
            order_number: orderSuccess.order.order_number,
            customer_name: orderSuccess.order.customer_name,
            customer_phone: orderSuccess.order.customer_phone,
            payment_method: orderSuccess.order.payment_method,
            payment_status: orderSuccess.order.payment_status,
            status: orderSuccess.order.status,
            subtotal: orderSuccess.order.subtotal,
            shipping_cost: orderSuccess.order.shipping_cost,
            delivery_method: orderSuccess.order.delivery_method,
            shipping_service_name: orderSuccess.order.shipping_service_name,
            grand_total: orderSuccess.order.grand_total,
            items: Array.isArray(orderSuccess.order.items) ? orderSuccess.order.items : [],
          },
          reservation_ttl_minutes: orderSuccess.reservation_ttl_minutes ?? 30,
          store_phone: orderSuccess.store_phone ?? null,
          payment_instructions: orderSuccess.payment_instructions ?? null,
          latest_payment_proof: orderSuccess.latest_payment_proof ?? null,
          expires_at: expiresAt,
        };
        window.localStorage.setItem(orderStorageKey, JSON.stringify(minimalSnapshot));
      } else {
        window.localStorage.removeItem(orderStorageKey);
      }
    } catch {
      // Abaikan jika storage penuh / private browsing
    }
  }, [orderSuccess, orderStorageKey]);

  // Sinkronkan status pesanan & bukti bayar terbaru dari server setelah halaman dimuat ulang
  useEffect(() => {
    if (!bundle || !orderSuccess?.order?.order_number || !orderSuccess?.order?.customer_phone) {
      return;
    }
    let active = true;
    omnichannelService
      .trackPublicOrder(storeSlug, orderSuccess.order.order_number, orderSuccess.order.customer_phone)
      .then((tracked) => {
        if (!active || !tracked) return;
        setOrderSuccess((prev: any) => {
          if (!prev || prev.order?.order_number !== tracked.order_number) return prev;
          return {
            ...prev,
            order: {
              ...prev.order,
              status: tracked.status ?? prev.order.status,
              payment_status: tracked.payment_status ?? prev.order.payment_status,
              payment_method: tracked.payment_method ?? prev.order.payment_method,
              subtotal: tracked.subtotal ?? prev.order.subtotal,
              shipping_cost: tracked.shipping_cost ?? prev.order.shipping_cost,
              delivery_method: tracked.delivery_method ?? prev.order.delivery_method,
              shipping_service_name: tracked.shipping_service_name ?? prev.order.shipping_service_name,
              grand_total: tracked.grand_total ?? prev.order.grand_total,
              items: Array.isArray(tracked.items) && tracked.items.length > 0 ? tracked.items : prev.order.items,
            },
            latest_payment_proof: tracked.latest_payment_proof ?? prev.latest_payment_proof ?? null,
            payment_instructions: tracked.payment_instructions ?? prev.payment_instructions,
          };
        });
      })
      .catch((err: any) => {
        if (!active) return;
        if (err?.status === 403 || err?.status === 404) {
          setOrderSuccess(null);
        }
      });
    return () => {
      active = false;
    };
  }, [bundle, storeSlug]);

  // Rotate idempotency key whenever the customer changes cart or form payload
  useEffect(() => {
    checkoutAttemptKeyRef.current = null;
  }, [cart, customerName, customerPhone, deliveryMethod, shippingAddress, shippingCity, shippingRateId, paymentMethod, notes]);

  useEffect(() => {
    let active = true;
    setIsLoading(true);
    setErrorMessage(null);
    omnichannelService
      .getPublicStore(storeSlug)
      .then((res) => {
        if (!active) return;
        setBundle(res);
        setCart((prevCart) => {
          const reconciled = reconcileStorefrontCart(prevCart, res.products || []);
          if (reconciled.notices.length > 0) {
            setCartNotices(reconciled.notices);
          }
          return reconciled.changed ? reconciled.items : prevCart;
        });
        if (!res.settings.pickup_in_store_enabled && res.settings.delivery_enabled) {
          setDeliveryMethod('delivery');
        }
        const shipOpts = res.settings.shipping_options || [];
        if (shipOpts.length > 0) {
          setShippingRateId((prev) =>
            prev && shipOpts.some((o) => o.id === prev) ? prev : shipOpts[0].id
          );
        } else {
          setShippingRateId(null);
        }
        const pi = res.settings.payment_instructions;
        const allowedMethods: Array<'transfer' | 'qris' | 'cod_pickup' | 'whatsapp'> = [];
        if (pi?.bank_transfer_enabled !== false) allowedMethods.push('transfer');
        if (pi?.qris_enabled !== false) allowedMethods.push('qris');
        allowedMethods.push('cod_pickup', 'whatsapp');
        setPaymentMethod((prev) => (allowedMethods.includes(prev) ? prev : allowedMethods[0]));
      })
      .catch((err: any) => {
        if (!active) return;
        setErrorMessage(err.message || 'Storefront toko online tidak ditemukan atau sedang nonaktif.');
      })
      .finally(() => {
        if (active) setIsLoading(false);
      });
    return () => {
      active = false;
    };
  }, [storeSlug]);

  const formatRupiah = (val: number) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

  const addToCart = (product: PublicStoreProduct) => {
    if (product.stock_available <= 0 || Number(product.price || 0) <= 0) return;
    setCart((prev) => {
      const existing = prev.find((i) => i.product.product_variant_id === product.product_variant_id);
      if (existing) {
        if (existing.quantity >= product.stock_available) return prev;
        return prev.map((i) =>
          i.product.product_variant_id === product.product_variant_id
            ? { ...i, quantity: i.quantity + 1 }
            : i
        );
      }
      return [...prev, { product, quantity: 1 }];
    });
  };

  const updateCartQty = (variantId: number, delta: number) => {
    setCart((prev) =>
      prev
        .map((item) => {
          if (item.product.product_variant_id !== variantId) return item;
          const next = item.quantity + delta;
          if (next <= 0) return null;
          if (next > item.product.stock_available) return item;
          return { ...item, quantity: next };
        })
        .filter(Boolean) as StorefrontCartItem[]
    );
  };

  const removeFromCart = (variantId: number) => {
    setCart((prev) => prev.filter((c) => c.product.product_variant_id !== variantId));
  };

  const cartCount = cart.reduce((sum, i) => sum + i.quantity, 0);
  const cartSubtotal = cart.reduce((sum, i) => sum + i.quantity * i.product.price, 0);
  const shippingOptions = bundle?.settings?.shipping_options || [];
  const selectedShippingOption =
    deliveryMethod === 'delivery'
      ? shippingOptions.find((o) => o.id === shippingRateId) || null
      : null;
  const estimatedShippingCost = selectedShippingOption ? Number(selectedShippingOption.shipping_cost || 0) : 0;

  const handleCheckout = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!bundle) return;
    setCheckoutError(null);

    if (bundle.settings.min_order_amount > 0 && cartSubtotal < bundle.settings.min_order_amount) {
      setCheckoutError(
        `Minimal belanja di toko ini adalah ${formatRupiah(bundle.settings.min_order_amount)}.`
      );
      return;
    }

    const normalizedPhone = normalizeIndonesianPhone(customerPhone);
    if (!normalizedPhone) {
      setCheckoutError(
        'Format nomor telepon tidak valid. Gunakan nomor HP Indonesia yang valid (mis. 081234567890 atau +6281234567890).'
      );
      return;
    }

    if (!checkoutAttemptKeyRef.current) {
      checkoutAttemptKeyRef.current = generateUuidV4();
    }
    const idempotencyKey = checkoutAttemptKeyRef.current;

    setIsSubmitting(true);
    try {
      const res = await omnichannelService.checkoutPublicStore(storeSlug, {
        idempotency_key: idempotencyKey,
        customer_name: customerName.trim(),
        customer_phone: normalizedPhone,
        delivery_method: deliveryMethod,
        shipping_address: deliveryMethod === 'delivery' ? shippingAddress.trim() : undefined,
        shipping_city: deliveryMethod === 'delivery' ? shippingCity.trim() : undefined,
        shipping_rate_id: deliveryMethod === 'delivery' && shippingRateId ? shippingRateId : undefined,
        payment_method: paymentMethod,
        notes: notes.trim() || undefined,
        items: cart.map((i) => ({
          product_variant_id: i.product.product_variant_id,
          quantity: i.quantity,
        })),
      });
      checkoutAttemptKeyRef.current = null;
      setOrderSuccess(res);
      setCart([]);
      setIsCartOpen(false);
    } catch (err: any) {
      if (err?.status === 409 || err?.error_code === 'ERR_IDEMPOTENCY_CONFLICT') {
        checkoutAttemptKeyRef.current = null;
      }
      setCheckoutError(err.message || 'Gagal mengirim pesanan. Periksa kembali data Anda.');
    } finally {
      setIsSubmitting(false);
    }
  };

  if (isLoading) {
    return <LoadingState message="Memuat etalase toko online..." />;
  }

  if (errorMessage || !bundle) {
    return (
      <ErrorState
        title="Storefront Tidak Tersedia"
        message={errorMessage || 'Toko online tidak ditemukan atau sedang nonaktif.'}
      />
    );
  }

  const categories = ['Semua', ...bundle.categories];
  const filteredProducts = bundle.products.filter((p) => {
    const matchCat = selectedCategory === 'Semua' || p.category === selectedCategory;
    const q = searchQuery.toLowerCase().trim();
    const matchSearch =
      !q ||
      p.product_name.toLowerCase().includes(q) ||
      (p.variant_name || '').toLowerCase().includes(q) ||
      p.sku.toLowerCase().includes(q);
    return matchCat && matchSearch;
  });

  const buildWhatsAppLink = () => {
    if (!orderSuccess?.order) return null;
    const rawPhone = (orderSuccess.store_phone || '').replace(/[^0-9]/g, '');
    if (!rawPhone) return null;
    const phone = rawPhone.startsWith('0') ? '62' + rawPhone.slice(1) : rawPhone;
    const text = encodeURIComponent(
      `Halo ${bundle.store.name}, saya baru membuat pesanan online *${orderSuccess.order.order_number}* total *${formatRupiah(orderSuccess.order.grand_total)}* atas nama ${orderSuccess.order.customer_name}. Mohon konfirmasinya.`
    );
    return `https://wa.me/${phone}?text=${text}`;
  };

  const closeTrackingView = () => {
    setTrackCode(null);
    setTrackData(null);
    setTrackError(null);
    try {
      const url = new URL(window.location.href);
      url.searchParams.delete('track');
      window.history.replaceState({}, '', url.toString());
    } catch {
      // Abaikan
    }
  };

  if (trackCode) {
    const primaryColor = trackData?.store?.primary_color || '#0D9488';
    const formatTrackTime = (iso?: string | null) => {
      if (!iso) return null;
      const d = new Date(iso);
      if (Number.isNaN(d.getTime())) return null;
      return d.toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      });
    };
    const steps = trackData
      ? [
          { label: 'Pesanan Dibuat', time: formatTrackTime(trackData.timeline?.created_at), done: true },
          {
            label: 'Dipacking',
            time: formatTrackTime(trackData.timeline?.packed_at),
            done: ['processing', 'shipped', 'delivered'].includes(trackData.status),
          },
          {
            label: `Dikirim (${trackData.courier_name || 'Kurir'})`,
            time: formatTrackTime(trackData.timeline?.shipped_at),
            done: ['shipped', 'delivered'].includes(trackData.status),
          },
          {
            label: 'Diterima (Selesai)',
            time: formatTrackTime(trackData.timeline?.delivered_at),
            done: trackData.status === 'delivered',
          },
        ]
      : [];

    return (
      <div className="min-h-screen bg-slate-50 flex flex-col items-center justify-center p-4 font-sans">
        <div className="w-full max-w-md bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="p-5 text-white" style={{ background: primaryColor }}>
            <p className="text-[11px] font-bold uppercase tracking-wider opacity-85">
              Pelacakan Pengiriman
            </p>
            <h1 className="text-lg font-black mt-0.5">
              {trackData?.store?.name || bundle?.store?.name || 'Toko Online'}
            </h1>
          </div>

          <div className="p-5 space-y-4">
            {trackLoading ? (
              <p className="text-xs font-semibold text-slate-500 text-center py-8">
                Memuat status pengiriman...
              </p>
            ) : trackError ? (
              <div className="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700 text-center space-y-2">
                <p>{trackError}</p>
              </div>
            ) : trackData ? (
              <>
                <div className="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
                  <div className="flex items-center justify-between gap-2">
                    <div>
                      <p className="text-[10px] font-bold text-slate-400 uppercase">No. Resi</p>
                      <p className="text-sm font-black font-mono text-slate-900">
                        {trackData.tracking_number}
                      </p>
                    </div>
                    <span
                      className="px-3 py-1 rounded-full text-xs font-extrabold text-white"
                      style={{ background: primaryColor }}
                    >
                      {trackData.status_label}
                    </span>
                  </div>
                  <div className="grid grid-cols-2 gap-2 pt-2 border-t border-slate-200 text-xs">
                    <div>
                      <p className="text-[10px] text-slate-400 font-bold">Kurir</p>
                      <p className="font-bold text-slate-800">{trackData.courier_name}</p>
                    </div>
                    <div>
                      <p className="text-[10px] text-slate-400 font-bold">Saluran</p>
                      <p className="font-bold text-slate-800">{trackData.channel_name}</p>
                    </div>
                    <div>
                      <p className="text-[10px] text-slate-400 font-bold">Penerima</p>
                      <p className="font-bold text-slate-800">{trackData.recipient_masked}</p>
                    </div>
                    <div>
                      <p className="text-[10px] text-slate-400 font-bold">Kota Tujuan</p>
                      <p className="font-bold text-slate-800">{trackData.shipping_city || '-'}</p>
                    </div>
                  </div>
                </div>

                <div className="space-y-2.5">
                  <p className="text-xs font-extrabold text-slate-800">Riwayat Pengiriman</p>
                  {steps.map((st, idx) => (
                    <div key={idx} className="flex items-start gap-3">
                      <div
                        className={`w-2.5 h-2.5 rounded-full mt-1 shrink-0 ${
                          st.done ? 'bg-[#0D9488]' : 'bg-slate-200'
                        }`}
                      />
                      <div className="flex-1 min-w-0">
                        <p
                          className={`text-xs font-bold ${
                            st.done ? 'text-slate-900' : 'text-slate-400'
                          }`}
                        >
                          {st.label}
                        </p>
                        {st.time && (
                          <p className="text-[11px] text-slate-400 tabular-nums">{st.time}</p>
                        )}
                      </div>
                    </div>
                  ))}
                </div>

                {trackData.expires_at && (
                  <p className="text-[11px] text-slate-400 text-center">
                    Halaman pelacakan aktif hingga{' '}
                    {formatTrackTime(trackData.expires_at)}.
                  </p>
                )}
              </>
            ) : null}

            <button
              type="button"
              onClick={closeTrackingView}
              className="w-full py-2.5 rounded-xl bg-slate-900 text-white text-xs font-bold"
            >
              Lihat Etalase Toko
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <StoreTemplateRenderer
      bundle={bundle}
      selectedCategory={selectedCategory}
      onSelectCategory={setSelectedCategory}
      categories={categories}
      searchQuery={searchQuery}
      onSearchChange={setSearchQuery}
      filteredProducts={filteredProducts}
      cart={cart}
      cartCount={cartCount}
      cartSubtotal={cartSubtotal}
      isCartOpen={isCartOpen}
      onOpenCart={() => setIsCartOpen(true)}
      onCloseCart={() => setIsCartOpen(false)}
      onAddToCart={addToCart}
      onUpdateCartQty={updateCartQty}
      onRemoveFromCart={removeFromCart}
      checkoutForm={{
        customerName,
        setCustomerName,
        customerPhone,
        setCustomerPhone,
        deliveryMethod,
        setDeliveryMethod,
        shippingAddress,
        setShippingAddress,
        shippingCity,
        setShippingCity,
        shippingRateId,
        setShippingRateId,
        estimatedShippingCost,
        paymentMethod,
        setPaymentMethod,
        notes,
        setNotes,
        isSubmitting,
        checkoutError,
        cartNotices,
        onDismissCartNotices: () => setCartNotices([]),
        onSubmit: handleCheckout,
      }}
      orderSuccess={orderSuccess}
      onOrderUpdated={setOrderSuccess}
      onDismissOrderSuccess={() => setOrderSuccess(null)}
      whatsAppLink={buildWhatsAppLink()}
      formatRupiah={formatRupiah}
    />
  );
};
