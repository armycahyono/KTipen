import React, { useEffect, useState } from 'react';
import { Tags, Plus, Trash2, Users, Package, Loader2, Upload } from 'lucide-react';
import { catalogService } from '../../services/api/catalogService';
import { apiClient } from '../../services/api/apiClient';
import { DataImportExportModal } from '../../components/common/DataImportExportModal';

export const PriceListManagementPanel: React.FC = () => {
  const [priceLists, setPriceLists] = useState<any[]>([]);
  const [selectedList, setSelectedList] = useState<any | null>(null);
  const [products, setProducts] = useState<any[]>([]);
  const [customers, setCustomers] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [successMsg, setSuccessMsg] = useState<string | null>(null);
  const [showImportModal, setShowImportModal] = useState(false);

  // New price list form
  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [priority, setPriority] = useState('10');

  // New item form
  const [itemProductId, setItemProductId] = useState('');
  const [itemMinQty, setItemMinQty] = useState('1');
  const [itemPrice, setItemPrice] = useState('');

  // New assignment form
  const [assignCustomerId, setAssignCustomerId] = useState('');

  const loadData = async () => {
    setLoading(true);
    setErrorMsg(null);
    try {
      const [plRes, prodRes, custRes] = await Promise.all([
        catalogService.getPriceLists(),
        apiClient.get('/catalog/products', { params: { per_page: 200 } }),
        apiClient.get('/crm/customers', { params: { per_page: 200 } }),
      ]);
      const lists = Array.isArray(plRes) ? plRes : plRes?.data || [];
      setPriceLists(lists);
      const rawProds = (prodRes as any).data?.data || (prodRes as any).data || [];
      setProducts(Array.isArray(rawProds) ? rawProds : []);
      const rawCusts = (custRes as any).data?.data || (custRes as any).data || [];
      setCustomers(Array.isArray(rawCusts) ? rawCusts : []);

      if (selectedList) {
        const refreshed = await catalogService.getPriceList(selectedList.id);
        setSelectedList(refreshed);
      } else if (lists.length > 0) {
        const firstDetail = await catalogService.getPriceList(lists[0].id);
        setSelectedList(firstDetail);
      }
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal memuat daftar harga pelanggan.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleSelectList = async (id: number) => {
    setErrorMsg(null);
    try {
      const detail = await catalogService.getPriceList(id);
      setSelectedList(detail);
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal memuat detail price list.');
    }
  };

  const handleCreatePriceList = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setErrorMsg(null);
    setSuccessMsg(null);
    try {
      const created = await catalogService.createPriceList({
        name: name.trim(),
        code: (code.trim() || name.trim().toUpperCase().replace(/[^A-Z0-9]+/g, '-').slice(0, 30)),
        is_active: true,
      });
      setName('');
      setCode('');
      setSuccessMsg('Daftar harga berhasil dibuat.');
      await loadData();
      if (created?.id) {
        await handleSelectList(created.id);
      }
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal membuat daftar harga.');
    } finally {
      setSaving(false);
    }
  };

  const handleAddItem = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedList || !itemProductId || Number(itemPrice) <= 0) return;
    const selectedProd = products.find((p: any) => String(p.id) === itemProductId || String(p.product_variant_id) === itemProductId);
    const variantId = Number(selectedProd?.product_variant_id || selectedProd?.variants?.[0]?.id || itemProductId);
    setSaving(true);
    setErrorMsg(null);
    try {
      await catalogService.upsertPriceListItem(selectedList.id, {
        product_variant_id: variantId,
        min_quantity: Math.max(1, Number(itemMinQty) || 1),
        unit_price: Number(itemPrice),
      });
      setItemPrice('');
      setSuccessMsg('Harga produk khusus berhasil disimpan.');
      await handleSelectList(selectedList.id);
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal menyimpan item harga.');
    } finally {
      setSaving(false);
    }
  };

  const handleAssignCustomer = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedList || !assignCustomerId) return;
    setSaving(true);
    setErrorMsg(null);
    try {
      await catalogService.assignPriceList(selectedList.id, {
        customer_id: Number(assignCustomerId),
      });
      setAssignCustomerId('');
      setSuccessMsg('Pelanggan berhasil ditautkan ke daftar harga.');
      await handleSelectList(selectedList.id);
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal menautkan pelanggan.');
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return (
      <div className="flex items-center justify-center py-16 text-slate-500 gap-2">
        <Loader2 size={18} className="animate-spin text-teal-600" />
        <span className="text-sm">Memuat daftar harga khusus pelanggan...</span>
      </div>
    );
  }

  return (
    <div className="space-y-5">
      {errorMsg && (
        <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">{errorMsg}</div>
      )}
      {successMsg && (
        <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
          {successMsg}
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 className="text-base font-bold text-slate-900">Customer Price List</h3>
          <p className="text-xs text-slate-500">
            Atur harga khusus per pelanggan atau grup pelanggan untuk kasir POS & transaksi
          </p>
        </div>
        <button
          type="button"
          onClick={() => setShowImportModal(true)}
          className="px-3.5 py-2 rounded-xl border border-teal-600 text-teal-700 hover:bg-teal-50 text-xs font-semibold flex items-center gap-1.5"
        >
          <Upload size={14} /> Import / Export Price List CSV
        </button>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Kiri: Daftar Price List */}
        <div className="bg-white rounded-2xl border border-slate-200 p-4 space-y-4">
          <form onSubmit={handleCreatePriceList} className="space-y-2.5">
            <input
              type="text"
              required
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder="Nama Price List (mis: Harga Reseller)"
              className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl"
            />
            <div className="grid grid-cols-2 gap-2">
              <input
                type="text"
                value={code}
                onChange={(e) => setCode(e.target.value)}
                placeholder="Kode (opsional)"
                className="px-3 py-2 text-sm border border-slate-200 rounded-xl"
              />
              <input
                type="number"
                value={priority}
                onChange={(e) => setPriority(e.target.value)}
                placeholder="Prioritas"
                className="px-3 py-2 text-sm border border-slate-200 rounded-xl tabular-nums"
              />
            </div>
            <button
              type="submit"
              disabled={saving}
              className="w-full py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold flex items-center justify-center gap-1.5"
            >
              <Plus size={14} /> Buat Daftar Harga
            </button>
          </form>

          <div className="divide-y divide-slate-100 border border-slate-100 rounded-xl overflow-hidden">
            {priceLists.map((pl) => (
              <div
                key={pl.id}
                onClick={() => handleSelectList(pl.id)}
                className={`px-3.5 py-3 cursor-pointer flex items-center justify-between transition-colors ${
                  selectedList?.id === pl.id ? 'bg-teal-50/80 border-l-4 border-l-teal-600' : 'hover:bg-slate-50'
                }`}
              >
                <div>
                  <div className="text-sm font-semibold text-slate-800 flex items-center gap-1.5">
                    <Tags size={13} className="text-teal-600" /> {pl.name}
                  </div>
                  <div className="text-[11px] text-slate-500 mt-0.5 tabular-nums">
                    {pl.code} • {pl.is_active ? 'Aktif' : 'Nonaktif'}
                  </div>
                </div>
                {!pl.is_default && (
                  <button
                    type="button"
                    onClick={async (e) => {
                      e.stopPropagation();
                      if (!window.confirm('Hapus daftar harga ini?')) return;
                      await catalogService.deletePriceList(pl.id);
                      if (selectedList?.id === pl.id) setSelectedList(null);
                      await loadData();
                    }}
                    className="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50"
                  >
                    <Trash2 size={14} />
                  </button>
                )}
              </div>
            ))}
          </div>
        </div>

        {/* Kanan: Items & Assignments */}
        <div className="lg:col-span-2 space-y-5">
          {!selectedList ? (
            <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-400">
              Pilih daftar harga di sebelah kiri untuk mengelola harga produk dan pelanggan.
            </div>
          ) : (
            <>
              {/* Item Harga */}
              <div className="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <div className="flex items-center gap-2 text-sm font-bold text-slate-800">
                  <Package size={16} className="text-teal-600" /> Harga Produk — {selectedList.name}
                </div>
                <form onSubmit={handleAddItem} className="grid grid-cols-1 sm:grid-cols-4 gap-2.5">
                  <select
                    value={itemProductId}
                    onChange={(e) => setItemProductId(e.target.value)}
                    required
                    className="sm:col-span-2 px-3 py-2 text-sm border border-slate-200 rounded-xl bg-white"
                  >
                    <option value="">-- Pilih Produk --</option>
                    {products.map((p: any) => (
                      <option key={p.id} value={p.id}>
                        {p.name}
                      </option>
                    ))}
                  </select>
                  <input
                    type="number"
                    min="1"
                    value={itemMinQty}
                    onChange={(e) => setItemMinQty(e.target.value)}
                    placeholder="Min Qty"
                    className="px-3 py-2 text-sm border border-slate-200 rounded-xl tabular-nums"
                  />
                  <div className="flex gap-2">
                    <input
                      type="number"
                      min="1"
                      required
                      value={itemPrice}
                      onChange={(e) => setItemPrice(e.target.value)}
                      placeholder="Harga (Rp)"
                      className="flex-1 min-w-0 px-3 py-2 text-sm border border-slate-200 rounded-xl tabular-nums"
                    />
                    <button
                      type="submit"
                      disabled={saving}
                      className="px-3 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold"
                    >
                      Simpan
                    </button>
                  </div>
                </form>

                <div className="divide-y divide-slate-100 border border-slate-100 rounded-xl overflow-hidden">
                  {(selectedList.items || []).length === 0 ? (
                    <div className="p-4 text-center text-xs text-slate-400">Belum ada harga produk khusus.</div>
                  ) : (
                    (selectedList.items || []).map((item: any) => (
                      <div key={item.id} className="px-4 py-2.5 flex items-center justify-between text-sm">
                        <div>
                          <span className="font-medium text-slate-800">
                            {item.variant?.product?.product_name || item.variant?.sku || `Varian #${item.product_variant_id}`}
                          </span>
                          <span className="text-xs text-slate-500 ml-2 tabular-nums">
                            Min Qty: {item.min_quantity}
                          </span>
                        </div>
                        <div className="flex items-center gap-3">
                          <span className="font-bold text-teal-700 tabular-nums">
                            Rp {Number(item.unit_price || 0).toLocaleString('id-ID')}
                          </span>
                          <button
                            type="button"
                            onClick={async () => {
                              await catalogService.deletePriceListItem(selectedList.id, item.id);
                              await handleSelectList(selectedList.id);
                            }}
                            className="p-1 rounded text-slate-400 hover:text-rose-600"
                          >
                            <Trash2 size={14} />
                          </button>
                        </div>
                      </div>
                    ))
                  )}
                </div>
              </div>

              {/* Customer Assignments */}
              <div className="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <div className="flex items-center gap-2 text-sm font-bold text-slate-800">
                  <Users size={16} className="text-teal-600" /> Pelanggan Tertaut
                </div>
                <form onSubmit={handleAssignCustomer} className="flex gap-2.5">
                  <select
                    value={assignCustomerId}
                    onChange={(e) => setAssignCustomerId(e.target.value)}
                    required
                    className="flex-1 px-3 py-2 text-sm border border-slate-200 rounded-xl bg-white"
                  >
                    <option value="">-- Pilih Pelanggan --</option>
                    {customers.map((c: any) => (
                      <option key={c.id} value={c.id}>
                        {c.name} {c.phone ? `(${c.phone})` : ''}
                      </option>
                    ))}
                  </select>
                  <button
                    type="submit"
                    disabled={saving}
                    className="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold"
                  >
                    Tautkan
                  </button>
                </form>

                <div className="divide-y divide-slate-100 border border-slate-100 rounded-xl overflow-hidden">
                  {(selectedList.assignments || []).length === 0 ? (
                    <div className="p-4 text-center text-xs text-slate-400">Belum ada pelanggan yang ditautkan.</div>
                  ) : (
                    (selectedList.assignments || []).map((a: any) => (
                      <div key={a.id} className="px-4 py-2.5 flex items-center justify-between text-sm">
                        <span className="text-slate-700">
                          {a.customer_name || a.customer_group_name || `Assignment #${a.id}`}
                        </span>
                        <button
                          type="button"
                          onClick={async () => {
                            await catalogService.unassignPriceList(selectedList.id, a.id);
                            await handleSelectList(selectedList.id);
                          }}
                          className="p-1 rounded text-slate-400 hover:text-rose-600"
                        >
                          <Trash2 size={14} />
                        </button>
                      </div>
                    ))
                  )}
                </div>
              </div>
            </>
          )}
        </div>
      </div>

      <DataImportExportModal
        isOpen={showImportModal}
        onClose={() => setShowImportModal(false)}
        entity="customer_price_lists"
        title="Import / Export Customer Price List"
        onImportCompleted={loadData}
      />
    </div>
  );
};
