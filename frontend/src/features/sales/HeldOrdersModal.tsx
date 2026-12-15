import React from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { Clock, Play, Trash2, X, ShoppingBag, PauseCircle } from 'lucide-react';

export const HeldOrdersModal: React.FC = () => {
  const {
    cart,
    customerName,
    recipientName,
    recipientMode,
    enableRecipients,
    getGrandTotal,
    holdCurrentOrder,
    heldOrders,
    isHeldOrdersModalOpen,
    setIsHeldOrdersModalOpen,
    recallOrder,
    removeHeldOrder,
  } = usePosStore();

  if (!isHeldOrdersModalOpen) return null;

  const handleHoldNow = () => {
    if (cart.length === 0) return;
    holdCurrentOrder();
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-fade-in">
      <div className="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-100 flex flex-col max-h-[85vh]">
        {/* Header */}
        <div className="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
          <div className="flex items-center space-x-2.5">
            <div className="w-9 h-9 rounded-xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center font-bold">
              <Clock className="w-5 h-5" />
            </div>
            <div>
              <h3 className="text-base font-black text-slate-900">Daftar Transaksi Ditahan (Hold / Recall)</h3>
              <p className="text-xs text-slate-500 font-medium">Tekan tombol 'Lanjutkan' untuk memuat kembali nota transaksi.</p>
            </div>
          </div>
          <button
            onClick={() => setIsHeldOrdersModalOpen(false)}
            className="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-200/50"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Content List */}
        <div className="p-5 overflow-y-auto space-y-3 flex-1">
          {/* Aksi Tahan Nota Aktif (disatukan di dalam modal Tahan) */}
          {cart.length > 0 && (
            <div className="p-4 rounded-2xl border-2 border-amber-300 bg-amber-50/70 flex items-center justify-between gap-3">
              <div className="min-w-0 flex-1">
                <p className="text-[11px] font-extrabold uppercase tracking-wider text-amber-800">
                  Nota Aktif Saat Ini
                </p>
                <p className="text-xs font-bold text-slate-900 truncate mt-0.5">
                  {customerName}
                  {recipientMode !== 'off' && enableRecipients && recipientName
                    ? ` → Penerima: ${recipientName}`
                    : ''}
                </p>
                <p className="text-[11px] text-slate-600 tabular-nums">
                  {cart.reduce((acc, i) => acc + i.quantity, 0)} item • Rp {getGrandTotal().toLocaleString('id-ID')}
                </p>
              </div>
              <button
                type="button"
                onClick={handleHoldNow}
                className="px-3.5 py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-xs transition-colors shrink-0 cursor-pointer"
              >
                <PauseCircle className="w-4 h-4" />
                <span>Tahan Nota Ini</span>
              </button>
            </div>
          )}

          {heldOrders.length === 0 ? (
            <div className="py-12 text-center text-slate-400">
              <ShoppingBag className="w-12 h-12 mx-auto stroke-1 text-slate-300 mb-2" />
              <p className="text-sm font-bold text-slate-500">Tidak ada transaksi yang sedang ditahan.</p>
              <p className="text-xs text-slate-400 mt-0.5">Gunakan tombol 'Tahan Transaksi' atau tombol [F9] pada kasir.</p>
            </div>
          ) : (
            heldOrders.map((order) => (
              <div
                key={order.id}
                className="p-4 rounded-2xl border border-slate-200 bg-white hover:border-teal-300 hover:shadow-xs transition-all flex items-center justify-between gap-4"
              >
                <div className="flex-1 min-w-0">
                  <div className="flex items-center space-x-2">
                    <span className="text-xs font-black text-teal-800 bg-teal-50 px-2 py-0.5 rounded-md border border-teal-200">
                      {order.id}
                    </span>
                    <span className="text-xs font-bold text-slate-500 flex items-center space-x-1">
                      <Clock className="w-3 h-3" />
                      <span>{order.createdAt}</span>
                    </span>
                  </div>
                  <h4 className="text-sm font-black text-slate-900 mt-1 truncate">
                    {order.customerName}
                    {recipientMode !== 'off' && enableRecipients && order.recipientName
                      ? ` → ${order.recipientName}`
                      : ''}
                  </h4>
                  <p className="text-xs text-slate-500 font-medium">
                    {order.items.length} jenis item ({order.items.reduce((acc, i) => acc + i.quantity, 0)} pcs)
                  </p>
                  <p className="text-xs font-black text-[#0D9488] mt-0.5">
                    Total: Rp {order.totalAmount.toLocaleString('id-ID')}
                  </p>
                </div>

                <div className="flex items-center space-x-2 shrink-0">
                  <button
                    onClick={() => recallOrder(order.id)}
                    className="px-3.5 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-xs transition-colors"
                  >
                    <Play className="w-3.5 h-3.5 fill-current" />
                    <span>Lanjutkan</span>
                  </button>
                  <button
                    onClick={() => removeHeldOrder(order.id)}
                    className="p-2 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-xl transition-colors"
                    title="Hapus Nota Tahan"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </div>
              </div>
            ))
          )}
        </div>
      </div>
    </div>
  );
};
