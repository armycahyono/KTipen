import React, { useEffect, useState } from 'react';
import {
  ShoppingBag,
  X,
  CheckCircle2,
  Clock,
  Globe,
  MapPin,
  Store,
  Loader2,
  RefreshCw,
} from 'lucide-react';
import { omnichannelService, type OmnichannelOrder } from '../../services/api/omnichannelService';
import { posService, type ApiPaymentMethod } from '../../services/api/posService';
import { usePosStore } from '../../stores/usePosStore';

interface OnlineOrdersCashierModalProps {
  isOpen: boolean;
  onClose: () => void;
  orders: OmnichannelOrder[];
  defaultWarehouseId: number;
  defaultBranchId: number;
  pickupWarehouse?: {
    id: number;
    name: string;
    warehouse_code: string;
    address?: string | null;
  } | null;
  onOrdersUpdated: () => void;
}

export const OnlineOrdersCashierModal: React.FC<OnlineOrdersCashierModalProps> = ({
  isOpen,
  onClose,
  orders,
  defaultWarehouseId,
  defaultBranchId,
  pickupWarehouse,
  onOrdersUpdated,
}) => {
  const { activeBranchId, activeShift } = usePosStore();
  const [paymentMethods, setPaymentMethods] = useState<ApiPaymentMethod[]>([]);
  const [selectedMethodByOrder, setSelectedMethodByOrder] = useState<Record<number, number>>({});
  const [processingId, setProcessingId] = useState<number | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    setMessage(null);
    posService.getPaymentMethods().then(setPaymentMethods).catch(() => {});
  }, [isOpen]);

  if (!isOpen) return null;

  const formatRupiah = (val: number) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

  const handleConfirm = async (order: OmnichannelOrder) => {
    const fallbackMethod = paymentMethods[0];
    const paymentMethodId = selectedMethodByOrder[order.id] || fallbackMethod?.id || 0;
    if (!paymentMethodId) {
      setMessage('Metode pembayaran toko belum tersedia. Muat ulang halaman.');
      return;
    }
    const selectedMethod = paymentMethods.find((m) => m.id === paymentMethodId) || fallbackMethod;
    const isCashMethod = Boolean(selectedMethod?.is_cash || selectedMethod?.type === 'cash' || selectedMethod?.code === 'CASH');
    setProcessingId(order.id);
    setMessage(null);
    try {
      await omnichannelService.confirmOrder(
        order.id,
        defaultWarehouseId || 1,
        activeBranchId || defaultBranchId || 1,
        paymentMethodId,
        isCashMethod ? activeShift?.id : undefined
      );
      setMessage(`Pesanan ${order.order_number} berhasil dikonfirmasi & masuk faktur penjualan.`);
      onOrdersUpdated();
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
    } catch (err: any) {
      alert(err.message || 'Gagal mengonfirmasi pesanan online.');
    } finally {
      setProcessingId(null);
    }
  };

  const handleCancel = async (order: OmnichannelOrder) => {
    if (!confirm(`Batalkan pesanan ${order.order_number}? Reservasi stok akan dilepaskan.`)) return;
    setProcessingId(order.id);
    try {
      await omnichannelService.cancelOrder(order.id);
      setMessage(`Pesanan ${order.order_number} dibatalkan.`);
      onOrdersUpdated();
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
    } catch (err: any) {
      alert(err.message || 'Gagal membatalkan pesanan.');
    } finally {
      setProcessingId(null);
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 font-sans">
      <div className="bg-white rounded-3xl shadow-2xl max-w-2xl w-full max-h-[88vh] flex flex-col overflow-hidden border border-slate-100 animate-scale-in">
        {/* Header */}
        <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
          <div className="flex items-center space-x-3">
            <div className="p-2 bg-white/15 rounded-xl">
              <ShoppingBag className="w-5 h-5 text-teal-100" />
            </div>
            <div>
              <h3 className="text-base font-black tracking-tight">Antrean Pesanan Online Masuk</h3>
              <p className="text-xs text-teal-100 mt-0.5 tabular-nums">
                {orders.length} pesanan menunggu konfirmasi kasir
              </p>
            </div>
          </div>
          <div className="flex items-center space-x-2">
            <button
              type="button"
              onClick={onOrdersUpdated}
              className="p-1.5 rounded-full hover:bg-white/20 text-white cursor-pointer"
              title="Segarkan Antrean"
            >
              <RefreshCw className="w-4 h-4" />
            </button>
            <button
              type="button"
              onClick={onClose}
              className="p-1.5 rounded-full hover:bg-white/20 text-white cursor-pointer"
            >
              <X className="w-5 h-5" />
            </button>
          </div>
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto p-5 space-y-4">
          {pickupWarehouse && (
            <div className="p-3 bg-teal-50 border border-teal-200 rounded-xl text-xs text-teal-900 flex items-start gap-2">
              <MapPin className="w-4 h-4 text-[#0D9488] shrink-0 mt-0.5" />
              <div>
                <span className="font-bold">Gudang Penyedia &amp; Alamat Pickup Kurir: </span>
                <span>
                  {pickupWarehouse.name} ({pickupWarehouse.warehouse_code})
                  {pickupWarehouse.address ? ` — ${pickupWarehouse.address}` : ''}
                </span>
              </div>
            </div>
          )}

          {message && (
            <div className="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800 flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{message}</span>
            </div>
          )}

          {orders.length === 0 ? (
            <div className="py-12 text-center text-slate-500 space-y-2">
              <ShoppingBag className="w-10 h-10 text-slate-300 mx-auto" />
              <p className="text-sm font-bold text-slate-700">Tidak Ada Pesanan Online Menunggu</p>
              <p className="text-xs">Semua pesanan dari Storefront &amp; Marketplace sudah diproses.</p>
            </div>
          ) : (
            orders.map((order) => (
              <div
                key={order.id}
                className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3 text-xs"
              >
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <span className="font-mono font-black text-slate-900 text-sm">
                      {order.order_number}
                    </span>
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-bold">
                      <Globe className="w-3 h-3" />
                      <span>{order.onlineStore || order.online_store ? 'Storefront' : 'Marketplace'}</span>
                    </span>
                  </div>
                  <span className="text-[11px] text-slate-500 inline-flex items-center gap-1 tabular-nums">
                    <Clock className="w-3 h-3" />
                    {order.created_at?.slice(0, 16).replace('T', ' ')}
                  </span>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                  <div>
                    <span className="font-bold text-slate-900">{order.customer_name}</span>
                    {order.customer_phone && (
                      <span className="text-slate-500 ml-1.5 tabular-nums">({order.customer_phone})</span>
                    )}
                  </div>
                  <div className="inline-flex items-center gap-1 text-slate-600">
                    {order.shipping_address ? (
                      <>
                        <MapPin className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                        <span className="truncate">{order.shipping_address}</span>
                      </>
                    ) : (
                      <>
                        <Store className="w-3.5 h-3.5 text-teal-600 shrink-0" />
                        <span className="font-semibold text-teal-800">Ambil di Toko (BOPIS)</span>
                      </>
                    )}
                  </div>
                </div>

                {/* Items */}
                <div className="bg-white rounded-xl border border-slate-200 p-2.5 space-y-1">
                  {(order.items || []).map((it) => (
                    <div key={it.id} className="flex justify-between text-[11px]">
                      <span className="text-slate-700 font-medium">
                        {it.product_name} <span className="text-slate-400">x{it.quantity}</span>
                      </span>
                      <span className="font-bold text-slate-900 tabular-nums">
                        {formatRupiah(it.subtotal)}
                      </span>
                    </div>
                  ))}
                  <div className="pt-1.5 mt-1 border-t border-slate-100 flex justify-between font-black text-slate-900">
                    <span>Total Tagihan</span>
                    <span className="text-[#0D9488] tabular-nums">{formatRupiah(order.grand_total)}</span>
                  </div>
                </div>

                {/* Actions */}
                <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                  <select
                    value={selectedMethodByOrder[order.id] || 2}
                    onChange={(e) =>
                      setSelectedMethodByOrder({
                        ...selectedMethodByOrder,
                        [order.id]: Number(e.target.value),
                      })
                    }
                    className="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700"
                  >
                    {paymentMethods.map((pm) => (
                      <option key={pm.id} value={pm.id}>
                        {pm.name}
                      </option>
                    ))}
                  </select>

                  <div className="flex items-center gap-2">
                    <button
                      type="button"
                      disabled={processingId === order.id}
                      onClick={() => handleCancel(order)}
                      className="px-3 py-1.5 rounded-xl bg-white border border-rose-200 text-rose-700 hover:bg-rose-50 font-bold text-xs cursor-pointer disabled:opacity-50"
                    >
                      Batalkan
                    </button>
                    <button
                      type="button"
                      disabled={processingId === order.id}
                      onClick={() => handleConfirm(order)}
                      className="px-4 py-1.5 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold text-xs shadow-xs flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                      {processingId === order.id ? (
                        <Loader2 className="w-3.5 h-3.5 animate-spin" />
                      ) : (
                        <CheckCircle2 className="w-3.5 h-3.5" />
                      )}
                      <span>Konfirmasi &amp; Proses</span>
                    </button>
                  </div>
                </div>
              </div>
            ))
          )}
        </div>
      </div>
    </div>
  );
};
