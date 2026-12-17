import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  Barcode,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ChevronUp,
  Edit2,
  FolderTree,
  Layers,
  Package,
  Plus,
  Power,
  Ruler,
  Search,
  Trash2,
  X,
} from 'lucide-react';
import {
  ktipenCatalogService,
  type CatalogCapacityInfo,
  type CatalogCategory,
  type CatalogProduct,
  type CatalogUnit,
} from '../../services/api/ktipenCatalogService';
import { ktipenInventoryService } from '../../services/api/ktipenInventoryService';
import { organizationService, type WarehouseItem } from '../../services/api/organizationService';
import { useExperience } from '../../hooks/useExperience';

type CatalogTab = 'products' | 'categories' | 'units';

const formatIdr = (val: string | number | null | undefined): string => {
  const num = Number(val ?? 0);
  if (!Number.isFinite(num)) return '0';
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(num));
};

const resolveProductImgUrl = (path?: string | null): string | null => {
  if (!path) return null;
  const t = path.trim();
  if (!t) return null;
  if (t.startsWith('http://') || t.startsWith('https://')) return t;
  return `/storage/${t.replace(/^\/+/, '')}`;
};

const parseIdrInput = (raw: string): string => {
  const digits = raw.replace(/[^\d]/g, '');
  if (!digits) return '';
  return new Intl.NumberFormat('id-ID').format(Number(digits));
};

const toNumericValue = (formatted: string): number => {
  const digits = formatted.replace(/[^\d]/g, '');
  return digits ? Number(digits) : 0;
};

const extractError = (err: any, fallback: string): string => {
  const data = err?.response?.data;
  if (data?.errors && typeof data.errors === 'object') {
    const first = Object.values(data.errors).flat()[0];
    if (typeof first === 'string' && first.trim()) return first;
  }
  return data?.detail || data?.message || err?.message || fallback;
};

export const CatalogManagementScreen: React.FC = () => {
  const { businessProfile } = useExperience();
  const [activeTab, setActiveTab] = useState<CatalogTab>('products');
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  // Reference data
  const [categories, setCategories] = useState<CatalogCategory[]>([]);
  const [units, setUnits] = useState<CatalogUnit[]>([]);

  // Products state
  const [products, setProducts] = useState<CatalogProduct[]>([]);
  const [capacity, setCapacity] = useState<CatalogCapacityInfo | null>(null);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [totalProducts, setTotalProducts] = useState(0);
  const [search, setSearch] = useState('');
  const [filterCategory, setFilterCategory] = useState('');
  const [filterStatus, setFilterStatus] = useState<'all' | 'active' | 'inactive'>('all');
  const [loadingProducts, setLoadingProducts] = useState(false);

  // Product modal state
  const [productModalOpen, setProductModalOpen] = useState(false);
  const [editingProduct, setEditingProduct] = useState<CatalogProduct | null>(null);
  const [savingProduct, setSavingProduct] = useState(false);
  const [showAdvanced, setShowAdvanced] = useState(false);
  const [expandedVariantProductIds, setExpandedVariantProductIds] = useState<number[]>([]);

  const toggleVariantExpand = (productId: number) => {
    setExpandedVariantProductIds((prev) =>
      prev.includes(productId) ? prev.filter((id) => id !== productId) : [...prev, productId]
    );
  };

  // Product form fields
  const [pName, setPName] = useState('');
  const [pCode, setPCode] = useState('');
  const [pSku, setPSku] = useState('');
  const [pBarcode, setPBarcode] = useState('');
  const [pCategoryId, setPCategoryId] = useState('');
  const [pType, setPType] = useState<'goods' | 'service'>('goods');
  const [pUnitId, setPUnitId] = useState('');
  const [pPrice, setPPrice] = useState('');
  const [pCost, setPCost] = useState('');
  const [pMinStock, setPMinStock] = useState('');
  const [pDesc, setPDesc] = useState('');
  const [pActive, setPActive] = useState(true);
  const [pImageFile, setPImageFile] = useState<File | null>(null);
  const [warehouses, setWarehouses] = useState<WarehouseItem[]>([]);
  const [pOpeningQty, setPOpeningQty] = useState('');
  const [pOpeningWarehouseId, setPOpeningWarehouseId] = useState('');
  const [showCreateConversions, setShowCreateConversions] = useState(false);
  const [draftConversions, setDraftConversions] = useState<
    Array<{ unit_id: string; conversion_factor: string; selling_price: string }>
  >([]);

  // Quick "Isi Stok" modal from product list
  const [quickStockProduct, setQuickStockProduct] = useState<CatalogProduct | null>(null);
  const [quickStockQty, setQuickStockQty] = useState('');
  const [quickStockCost, setQuickStockCost] = useState('');
  const [quickStockWarehouseId, setQuickStockWarehouseId] = useState('');
  const [savingQuickStock, setSavingQuickStock] = useState(false);

  // Progressive disclosure sub-forms (for editingProduct)
  const [vName, setVName] = useState('');
  const [vSku, setVSku] = useState('');
  const [vPrice, setVPrice] = useState('');
  const [vBarcode, setVBarcode] = useState('');

  const [cUnitId, setCUnitId] = useState('');
  const [cFactor, setCFactor] = useState('');
  const [cPrice, setCPrice] = useState('');

  const [bVariantId, setBVariantId] = useState('');
  const [bUnitId, setBUnitId] = useState('');
  const [bCode, setBCode] = useState('');

  // Category modal state
  const [catSearch, setCatSearch] = useState('');
  const [catModalOpen, setCatModalOpen] = useState(false);
  const [editingCat, setEditingCat] = useState<CatalogCategory | null>(null);
  const [catName, setCatName] = useState('');
  const [catParentId, setCatParentId] = useState('');
  const [catSortOrder, setCatSortOrder] = useState('0');
  const [catDesc, setCatDesc] = useState('');
  const [catActive, setCatActive] = useState(true);
  const [savingCat, setSavingCat] = useState(false);

  // Unit modal state
  const [unitSearch, setUnitSearch] = useState('');
  const [unitModalOpen, setUnitModalOpen] = useState(false);
  const [editingUnit, setEditingUnit] = useState<CatalogUnit | null>(null);
  const [uSymbol, setUSymbol] = useState('');
  const [uName, setUName] = useState('');
  const [uCategory, setUCategory] = useState('quantity');
  const [uActive, setUActive] = useState(true);
  const [savingUnit, setSavingUnit] = useState(false);

  const showToast = useCallback((type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    window.setTimeout(() => {
      setToast((prev) => (prev?.text === text ? null : prev));
    }, 4000);
  }, []);

  const loadCategories = useCallback(async () => {
    try {
      const data = await ktipenCatalogService.listCategories();
      setCategories(data);
    } catch (err) {
      showToast('error', extractError(err, 'Gagal memuat daftar kategori.'));
    }
  }, [showToast]);

  const loadUnits = useCallback(async () => {
    try {
      const data = await ktipenCatalogService.listUnits();
      setUnits(data);
    } catch (err) {
      showToast('error', extractError(err, 'Gagal memuat daftar satuan.'));
    }
  }, [showToast]);

  const loadProducts = useCallback(async () => {
    setLoadingProducts(true);
    try {
      const res = await ktipenCatalogService.listProducts({
        search: search.trim() || undefined,
        category_id: filterCategory || undefined,
        status: filterStatus,
        page,
        per_page: 20,
      });
      setProducts(res.items || []);
      setPage(res.pagination?.current_page || 1);
      setLastPage(res.pagination?.last_page || 1);
      setTotalProducts(res.pagination?.total || 0);
      setCapacity(res.capacity || null);
    } catch (err) {
      showToast('error', extractError(err, 'Gagal memuat daftar produk.'));
    } finally {
      setLoadingProducts(false);
    }
  }, [search, filterCategory, filterStatus, page, showToast]);

  useEffect(() => {
    loadCategories();
    loadUnits();
    organizationService
      .listWarehouses()
      .then((list) => {
        const active = (list || []).filter((w) => w.status === 'active');
        setWarehouses(active);
        const def = active.find((w) => w.is_default) || active[0];
        if (def) {
          setPOpeningWarehouseId((prev) => prev || String(def.id));
          setQuickStockWarehouseId((prev) => prev || String(def.id));
        }
      })
      .catch(() => {});
  }, [loadCategories, loadUnits]);

  useEffect(() => {
    loadProducts();
  }, [loadProducts]);

  const openCreateProduct = () => {
    setEditingProduct(null);
    setPName('');
    setPCode('');
    setPSku('');
    setPBarcode('');
    setPCategoryId(categories[0]?.id ? String(categories[0].id) : '');
    setPType(businessProfile?.recommended_defaults?.default_product_type ?? 'goods');
    setPUnitId(units[0]?.id ? String(units[0].id) : '');
    setPPrice('');
    setPCost('');
    setPMinStock('');
    setPDesc('');
    setPActive(true);
    setPImageFile(null);
    setPOpeningQty('');
    const defWh = warehouses.find((w) => w.is_default) || warehouses[0];
    setPOpeningWarehouseId(defWh ? String(defWh.id) : '');
    setShowCreateConversions(false);
    setDraftConversions([]);
    setShowAdvanced(false);
    setProductModalOpen(true);
  };

  const openEditProduct = async (prod: CatalogProduct) => {
    try {
      const fresh = await ktipenCatalogService.getProduct(prod.id);
      const def = fresh.variants?.find((v) => v.is_default) || fresh.variants?.[0];
      const primaryBc = def?.barcodes?.find((b) => b.is_primary) || def?.barcodes?.[0];
      setEditingProduct(fresh);
      setPName(fresh.product_name);
      setPCode(fresh.product_code);
      setPSku(def?.sku || '');
      setPBarcode(primaryBc?.barcode || '');
      setPCategoryId(fresh.category_id ? String(fresh.category_id) : '');
      setPType(fresh.product_type || 'goods');
      setPUnitId(fresh.base_unit_id ? String(fresh.base_unit_id) : '');
      setPPrice(def ? formatIdr(def.selling_price) : '0');
      setPCost(def && Number(def.cost_price) > 0 ? formatIdr(def.cost_price) : '');
      setPMinStock(def && Number(def.min_stock_qty) > 0 ? formatIdr(def.min_stock_qty) : '');
      setPDesc(fresh.description || '');
      setPActive(fresh.is_active);
      setPImageFile(null);
      setBVariantId(def?.id ? String(def.id) : '');
      setShowAdvanced(false);
      setProductModalOpen(true);
    } catch (err) {
      showToast('error', extractError(err, 'Gagal memuat detail produk.'));
    }
  };

  const handleSaveProduct = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!pName.trim()) {
      showToast('error', 'Nama produk wajib diisi.');
      return;
    }
    setSavingProduct(true);
    try {
      const formData = new FormData();
      formData.append('product_name', pName.trim());
      if (pCode.trim()) formData.append('product_code', pCode.trim());
      if (pSku.trim()) formData.append('sku', pSku.trim());
      formData.append('barcode', pBarcode.trim());
      if (pCategoryId) formData.append('category_id', pCategoryId);
      formData.append('product_type', pType);
      formData.append('track_inventory', pType === 'service' ? '0' : '1');
      if (pUnitId) formData.append('base_unit_id', pUnitId);
      formData.append('selling_price', String(toNumericValue(pPrice)));
      formData.append('cost_price', String(toNumericValue(pCost)));
      formData.append('min_stock_qty', pType === 'service' ? '0' : String(toNumericValue(pMinStock)));
      formData.append('description', pDesc.trim());
      formData.append('is_active', pActive ? '1' : '0');
      if (pImageFile) formData.append('image', pImageFile);

      if (editingProduct) {
        const updated = await ktipenCatalogService.updateProduct(editingProduct.id, formData);
        setEditingProduct(updated);
        showToast('success', 'Produk berhasil diperbarui.');
      } else {
        const openQty = toNumericValue(pOpeningQty);
        if (pType === 'goods' && openQty > 0) {
          formData.append('opening_stock_qty', String(openQty));
          if (pOpeningWarehouseId) formData.append('opening_stock_warehouse_id', pOpeningWarehouseId);
          formData.append('opening_stock_cost', String(toNumericValue(pCost)));
        }
        draftConversions
          .filter((c) => c.unit_id && Number(c.conversion_factor) > 0)
          .forEach((c, idx) => {
            formData.append(`unit_conversions[${idx}][unit_id]`, c.unit_id);
            formData.append(`unit_conversions[${idx}][conversion_factor]`, c.conversion_factor);
            if (c.selling_price.trim()) {
              formData.append(`unit_conversions[${idx}][selling_price]`, String(toNumericValue(c.selling_price)));
            }
          });

        await ktipenCatalogService.createProduct(formData);
        showToast(
          'success',
          openQty > 0
            ? 'Produk & stok awal berhasil disimpan. Siap dijual di Kasir!'
            : 'Produk berhasil ditambahkan.'
        );
        setProductModalOpen(false);
      }
      await loadProducts();
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menyimpan produk.'));
    } finally {
      setSavingProduct(false);
    }
  };

  const openQuickStock = (prod: CatalogProduct) => {
    const def = prod.variants?.find((v) => v.is_default) || prod.variants?.[0];
    setQuickStockProduct(prod);
    setQuickStockQty('');
    setQuickStockCost(def && Number(def.cost_price) > 0 ? formatIdr(def.cost_price) : '');
    const defWh = warehouses.find((w) => w.is_default) || warehouses[0];
    setQuickStockWarehouseId((prev) => prev || (defWh ? String(defWh.id) : ''));
  };

  const handleSaveQuickStock = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!quickStockProduct || !quickStockWarehouseId) return;
    const qty = Number(quickStockQty);
    if (!qty || qty <= 0) {
      showToast('error', 'Jumlah stok harus lebih dari 0.');
      return;
    }
    const defVar = quickStockProduct.variants?.find((v) => v.is_default) || quickStockProduct.variants?.[0];
    if (!defVar) return;

    setSavingQuickStock(true);
    try {
      await ktipenInventoryService.createOpeningStock({
        warehouse_id: Number(quickStockWarehouseId),
        product_id: quickStockProduct.id,
        product_variant_id: defVar.id,
        quantity: qty,
        unit_cost: toNumericValue(quickStockCost),
        notes: 'Isi stok cepat dari daftar Produk',
      });
      showToast('success', `Stok awal ${quickStockProduct.product_name} (+${qty}) berhasil disimpan.`);
      setQuickStockProduct(null);
      await loadProducts();
    } catch (err) {
      showToast('error', extractError(err, 'Gagal mengisi stok awal.'));
    } finally {
      setSavingQuickStock(false);
    }
  };

  const handleToggleProductStatus = async (prod: CatalogProduct) => {
    try {
      await ktipenCatalogService.updateProductStatus(prod.id, !prod.is_active);
      showToast('success', `Produk ${!prod.is_active ? 'diaktifkan' : 'dinonaktifkan'}.`);
      await loadProducts();
    } catch (err) {
      showToast('error', extractError(err, 'Gagal mengubah status produk.'));
    }
  };

  const handleDeleteProduct = async (prod: CatalogProduct) => {
    if (!window.confirm(`Hapus produk "${prod.product_name}"?`)) return;
    try {
      await ktipenCatalogService.deleteProduct(prod.id);
      showToast('success', 'Produk berhasil dihapus.');
      await loadProducts();
    } catch (err) {
      showToast('error', extractError(err, 'Produk tidak dapat dihapus.'));
    }
  };

  const handleAddVariant = async () => {
    if (!editingProduct || !vName.trim()) return;
    try {
      await ktipenCatalogService.createVariant(editingProduct.id, {
        variant_name: vName.trim(),
        sku: vSku.trim() || undefined,
        selling_price: toNumericValue(vPrice),
        barcode: vBarcode.trim() || undefined,
      });
      setVName('');
      setVSku('');
      setVPrice('');
      setVBarcode('');
      const refreshed = await ktipenCatalogService.getProduct(editingProduct.id);
      setEditingProduct(refreshed);
      showToast('success', 'Varian berhasil ditambahkan.');
      await loadProducts();
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menambah varian.'));
    }
  };

  const handleDeleteVariant = async (variantId: number) => {
    if (!editingProduct) return;
    try {
      await ktipenCatalogService.deleteVariant(editingProduct.id, variantId);
      const refreshed = await ktipenCatalogService.getProduct(editingProduct.id);
      setEditingProduct(refreshed);
      showToast('success', 'Varian berhasil dihapus.');
      await loadProducts();
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menghapus varian.'));
    }
  };

  const handleAddConversion = async () => {
    if (!editingProduct || !cUnitId || !cFactor) return;
    try {
      await ktipenCatalogService.createUnitConversion(editingProduct.id, {
        unit_id: Number(cUnitId),
        conversion_factor: Number(cFactor),
        selling_price: cPrice.trim() ? toNumericValue(cPrice) : null,
      });
      setCUnitId('');
      setCFactor('');
      setCPrice('');
      const refreshed = await ktipenCatalogService.getProduct(editingProduct.id);
      setEditingProduct(refreshed);
      showToast('success', 'Satuan alternatif berhasil ditambahkan.');
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menambah satuan alternatif.'));
    }
  };

  const handleDeleteConversion = async (conversionId: number) => {
    if (!editingProduct) return;
    try {
      await ktipenCatalogService.deleteUnitConversion(editingProduct.id, conversionId);
      const refreshed = await ktipenCatalogService.getProduct(editingProduct.id);
      setEditingProduct(refreshed);
      showToast('success', 'Satuan alternatif berhasil dihapus.');
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menghapus satuan alternatif.'));
    }
  };

  const handleAddBarcode = async () => {
    if (!editingProduct || !bCode.trim()) return;
    try {
      await ktipenCatalogService.createBarcode(editingProduct.id, {
        product_variant_id: bVariantId ? Number(bVariantId) : undefined,
        unit_id: bUnitId ? Number(bUnitId) : null,
        barcode: bCode.trim(),
      });
      setBCode('');
      setBUnitId('');
      const refreshed = await ktipenCatalogService.getProduct(editingProduct.id);
      setEditingProduct(refreshed);
      showToast('success', 'Barcode berhasil ditambahkan.');
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menambah barcode.'));
    }
  };

  const handleDeleteBarcode = async (barcodeId: number) => {
    if (!editingProduct) return;
    try {
      await ktipenCatalogService.deleteBarcode(editingProduct.id, barcodeId);
      const refreshed = await ktipenCatalogService.getProduct(editingProduct.id);
      setEditingProduct(refreshed);
      showToast('success', 'Barcode berhasil dihapus.');
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menghapus barcode.'));
    }
  };

  // Category CRUD
  const openCategoryModal = (cat?: CatalogCategory) => {
    if (cat) {
      setEditingCat(cat);
      setCatName(cat.name);
      setCatParentId(cat.parent_id ? String(cat.parent_id) : '');
      setCatSortOrder(String(cat.sort_order ?? 0));
      setCatDesc(cat.description || '');
      setCatActive(cat.is_active);
    } else {
      setEditingCat(null);
      setCatName('');
      setCatParentId('');
      setCatSortOrder('0');
      setCatDesc('');
      setCatActive(true);
    }
    setCatModalOpen(true);
  };

  const handleSaveCategory = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!catName.trim()) return;
    setSavingCat(true);
    try {
      const payload = {
        name: catName.trim(),
        parent_id: catParentId ? Number(catParentId) : null,
        sort_order: Number(catSortOrder) || 0,
        description: catDesc.trim() || undefined,
        is_active: catActive,
      };
      if (editingCat) {
        await ktipenCatalogService.updateCategory(editingCat.id, payload);
        showToast('success', 'Kategori berhasil diperbarui.');
      } else {
        await ktipenCatalogService.createCategory(payload);
        showToast('success', 'Kategori berhasil ditambahkan.');
      }
      setCatModalOpen(false);
      await loadCategories();
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menyimpan kategori.'));
    } finally {
      setSavingCat(false);
    }
  };

  const handleToggleCategory = async (cat: CatalogCategory) => {
    try {
      await ktipenCatalogService.updateCategoryStatus(cat.id, !cat.is_active);
      showToast('success', `Kategori ${!cat.is_active ? 'diaktifkan' : 'dinonaktifkan'}.`);
      await loadCategories();
    } catch (err) {
      showToast('error', extractError(err, 'Gagal mengubah status kategori.'));
    }
  };

  const handleDeleteCategory = async (cat: CatalogCategory) => {
    if (!window.confirm(`Hapus kategori "${cat.name}"?`)) return;
    try {
      await ktipenCatalogService.deleteCategory(cat.id);
      showToast('success', 'Kategori berhasil dihapus.');
      await loadCategories();
    } catch (err) {
      showToast('error', extractError(err, 'Kategori tidak dapat dihapus.'));
    }
  };

  // Unit CRUD
  const openUnitModal = (unit?: CatalogUnit) => {
    if (unit) {
      setEditingUnit(unit);
      setUSymbol(unit.symbol);
      setUName(unit.name);
      setUCategory(unit.category || 'quantity');
      setUActive(unit.is_active);
    } else {
      setEditingUnit(null);
      setUSymbol('');
      setUName('');
      setUCategory('quantity');
      setUActive(true);
    }
    setUnitModalOpen(true);
  };

  const handleSaveUnit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!uSymbol.trim() || !uName.trim()) return;
    setSavingUnit(true);
    try {
      const payload = {
        symbol: uSymbol.trim().toUpperCase(),
        name: uName.trim(),
        category: uCategory,
        is_active: uActive,
      };
      if (editingUnit) {
        await ktipenCatalogService.updateUnit(editingUnit.id, payload);
        showToast('success', 'Satuan berhasil diperbarui.');
      } else {
        await ktipenCatalogService.createUnit(payload);
        showToast('success', 'Satuan berhasil ditambahkan.');
      }
      setUnitModalOpen(false);
      await loadUnits();
    } catch (err) {
      showToast('error', extractError(err, 'Gagal menyimpan satuan.'));
    } finally {
      setSavingUnit(false);
    }
  };

  const handleDeleteUnit = async (unit: CatalogUnit) => {
    if (!window.confirm(`Hapus satuan "${unit.name} (${unit.symbol})"?`)) return;
    try {
      await ktipenCatalogService.deleteUnit(unit.id);
      showToast('success', 'Satuan berhasil dihapus.');
      await loadUnits();
    } catch (err) {
      showToast('error', extractError(err, 'Satuan tidak dapat dihapus.'));
    }
  };

  const filteredCategories = useMemo(() => {
    const q = catSearch.trim().toLowerCase();
    if (!q) return categories;
    return categories.filter((c) => c.name.toLowerCase().includes(q) || c.slug.toLowerCase().includes(q));
  }, [categories, catSearch]);

  const filteredUnits = useMemo(() => {
    const q = unitSearch.trim().toLowerCase();
    if (!q) return units;
    return units.filter((u) => u.name.toLowerCase().includes(q) || u.symbol.toLowerCase().includes(q));
  }, [units, unitSearch]);

  return (
    <div className="min-h-full bg-slate-50 px-3 py-4 sm:px-6 sm:py-5 max-w-full overflow-x-hidden">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
        <div>
          <h1 className="text-[20px] font-bold text-slate-900 leading-tight">Katalog & Produk</h1>
          <p className="text-[13px] text-slate-500 mt-0.5">
            Kelola produk, kategori, satuan, varian, dan barcode KTipen
          </p>
        </div>

        <div className="flex items-center gap-2 flex-wrap">
          {capacity && (
            <span className="inline-flex items-center px-2.5 py-1 rounded-lg text-[12px] font-medium bg-teal-50 text-teal-800 border border-teal-200 tabular-nums">
              Produk: {formatIdr(capacity.used)} / {capacity.unlimited ? '∞' : formatIdr(capacity.limit)}
            </span>
          )}
          {activeTab === 'products' && (
            <button
              type="button"
              onClick={openCreateProduct}
              className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium inline-flex items-center gap-1.5 transition"
            >
              <Plus className="w-4 h-4" />
              <span>Tambah Produk</span>
            </button>
          )}
          {activeTab === 'categories' && (
            <button
              type="button"
              onClick={() => openCategoryModal()}
              className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium inline-flex items-center gap-1.5 transition"
            >
              <Plus className="w-4 h-4" />
              <span>Tambah Kategori</span>
            </button>
          )}
          {activeTab === 'units' && (
            <button
              type="button"
              onClick={() => openUnitModal()}
              className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium inline-flex items-center gap-1.5 transition"
            >
              <Plus className="w-4 h-4" />
              <span>Tambah Satuan</span>
            </button>
          )}
        </div>
      </div>

      {/* Toast */}
      {toast && (
        <div
          className={`mb-4 px-3.5 py-2.5 rounded-lg text-[13px] font-medium flex items-center justify-between border ${
            toast.type === 'success'
              ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
              : 'bg-rose-50 text-rose-800 border-rose-200'
          }`}
        >
          <span>{toast.text}</span>
          <button type="button" onClick={() => setToast(null)} className="ml-2 opacity-70 hover:opacity-100">
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* Tabs */}
      <div className="flex gap-1.5 bg-white p-1 rounded-xl border border-slate-200 mb-4 w-full sm:w-fit">
        {(
          [
            { key: 'products', label: 'Produk', icon: Package },
            { key: 'categories', label: 'Kategori', icon: FolderTree },
            { key: 'units', label: 'Satuan', icon: Ruler },
          ] as const
        ).map((tab) => {
          const Icon = tab.icon;
          const active = activeTab === tab.key;
          return (
            <button
              key={tab.key}
              type="button"
              onClick={() => setActiveTab(tab.key)}
              className={`flex-1 sm:flex-none h-10 px-3.5 rounded-lg text-[14px] font-medium inline-flex items-center justify-center gap-1.5 transition ${
                active ? 'bg-teal-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'
              }`}
            >
              <Icon className="w-4 h-4" />
              <span>{tab.label}</span>
            </button>
          );
        })}
      </div>

      {/* TAB 1: PRODUCTS */}
      {activeTab === 'products' && (
        <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
          {/* Filters */}
          <div className="p-3 border-b border-slate-200 flex flex-col sm:flex-row gap-2">
            <div className="relative flex-1">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setPage(1);
                }}
                placeholder="Cari nama produk, SKU, kode, atau barcode..."
                className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[14px] focus:outline-none focus:border-teal-600"
              />
            </div>
            <select
              value={filterCategory}
              onChange={(e) => {
                setFilterCategory(e.target.value);
                setPage(1);
              }}
              className="h-10 px-3 rounded-lg border border-slate-300 text-[14px] bg-white focus:outline-none focus:border-teal-600"
            >
              <option value="">Semua Kategori</option>
              {categories.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
            <select
              value={filterStatus}
              onChange={(e) => {
                setFilterStatus(e.target.value as 'all' | 'active' | 'inactive');
                setPage(1);
              }}
              className="h-10 px-3 rounded-lg border border-slate-300 text-[14px] bg-white focus:outline-none focus:border-teal-600"
            >
              <option value="all">Semua Status</option>
              <option value="active">Aktif</option>
              <option value="inactive">Nonaktif</option>
            </select>
          </div>

          {loadingProducts ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Memuat katalog produk...</div>
          ) : products.length === 0 ? (
            <div className="p-8 text-center">
              <Package className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-[14px] font-medium text-slate-700">Belum ada produk</p>
              <p className="text-[13px] text-slate-500 mt-0.5">Tambahkan produk pertama untuk mulai berjualan.</p>
            </div>
          ) : (
            <>
              {/* Desktop Table */}
              <div className="hidden md:block overflow-x-auto">
                <table className="w-full text-left border-collapse">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[12px] font-semibold text-slate-600">
                      <th className="py-2.5 px-3 w-12 text-center">No</th>
                      <th className="py-2.5 px-3 w-16">Foto</th>
                      <th className="py-2.5 px-3">Produk</th>
                      <th className="py-2.5 px-3">SKU</th>
                      <th className="py-2.5 px-3">Kategori</th>
                      <th className="py-2.5 px-3 text-right">Harga Beli Rata²</th>
                      <th className="py-2.5 px-3 text-right">Harga Jual</th>
                      <th className="py-2.5 px-3">Stok</th>
                      <th className="py-2.5 px-3">Status</th>
                      <th className="py-2.5 px-3 text-right">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 text-[14px]">
                    {products.map((prod, idx) => {
                      const def = prod.variants?.find((v) => v.is_default) || prod.variants?.[0];
                      const variantCount = prod.variants?.length || 1;
                      const avgCost = Number(prod.average_cost) > 0 ? prod.average_cost : (def?.cost_price ?? 0);
                      const baseUnitSym = prod.base_unit?.symbol || 'PCS';
                      const activeUnits = (prod.unit_conversions || []).filter((u) => u.is_active !== false);
                      const variants = prod.variants || [];
                      const isExpanded = expandedVariantProductIds.includes(prod.id);
                      const rowNumber = (page - 1) * 20 + idx + 1;
                      const imgUrl = resolveProductImgUrl(prod.image_path);
                      return (
                        <React.Fragment key={prod.id}>
                          <tr className="hover:bg-slate-50/70">
                            <td className="py-2.5 px-3 text-center text-[13px] font-semibold text-slate-500 tabular-nums">
                              {rowNumber}
                            </td>
                            <td className="py-2.5 px-3">
                              <div className="w-10 h-10 rounded-lg bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center">
                                {imgUrl ? (
                                  <img
                                    src={imgUrl}
                                    alt={prod.product_name}
                                    onError={(e) => {
                                      e.currentTarget.style.display = 'none';
                                    }}
                                    className="w-full h-full object-cover"
                                  />
                                ) : (
                                  <Package className="w-4 h-4 text-slate-300" />
                                )}
                              </div>
                            </td>
                            <td className="py-2.5 px-3">
                              <div className="font-medium text-slate-900">{prod.product_name}</div>
                              <div className="text-[12px] text-slate-500 flex items-center gap-2">
                                <span>{prod.product_code}</span>
                                <span>•</span>
                                <span>{prod.product_type === 'service' ? 'Jasa' : 'Barang'}</span>
                                {variantCount > 1 && (
                                  <button
                                    type="button"
                                    onClick={() => toggleVariantExpand(prod.id)}
                                    className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-teal-50 hover:bg-teal-100 text-teal-700 border border-teal-200 text-[11px] font-semibold cursor-pointer"
                                    title="Klik untuk lihat detail harga & stok semua varian"
                                  >
                                    {isExpanded ? <ChevronDown className="w-3 h-3" /> : <ChevronRight className="w-3 h-3" />}
                                    <span>{variantCount} varian</span>
                                  </button>
                                )}
                              </div>
                            </td>
                          <td className="py-2.5 px-3 text-[13px] text-slate-700 font-mono">{def?.sku || '-'}</td>
                          <td className="py-2.5 px-3 text-[13px] text-slate-600">{prod.category?.name || '-'}</td>
                          <td className="py-2.5 px-3 text-right text-[13px] font-medium text-slate-700 tabular-nums">
                            {prod.product_type === 'service' ? '-' : `Rp ${formatIdr(avgCost)}`}
                          </td>
                          <td className="py-2.5 px-3 text-right tabular-nums">
                            <div className="font-semibold text-slate-900">
                              Rp {formatIdr(def?.selling_price)}{' '}
                              <span className="text-[11px] font-normal text-slate-500">/ {baseUnitSym}</span>
                            </div>
                            {activeUnits.length > 0 && (
                              <div className="mt-1 space-y-0.5">
                                {activeUnits.map((u) => {
                                  const factor = Math.max(1, Number(u.conversion_factor || 1));
                                  const hasCustomPrice = u.selling_price !== null && Number(u.selling_price) > 0;
                                  const unitPrice = hasCustomPrice
                                    ? Number(u.selling_price)
                                    : Number(def?.selling_price ?? 0) * factor;
                                  const perBasePrice = Math.round(unitPrice / factor);
                                  return (
                                    <div key={u.id} className="text-[11px] text-slate-500 flex items-center justify-end gap-1.5">
                                      <span>
                                        {u.unit?.symbol || u.unit?.name || 'Unit'} ({formatIdr(factor)} {baseUnitSym}):
                                      </span>
                                      <span className={`font-semibold ${hasCustomPrice ? 'text-teal-700' : 'text-slate-400'}`}>
                                        Rp {formatIdr(unitPrice)}
                                      </span>
                                      {hasCustomPrice && (
                                        <span className="text-[10px] text-slate-400">
                                          (@ Rp {formatIdr(perBasePrice)})
                                        </span>
                                      )}
                                    </div>
                                  );
                                })}
                              </div>
                            )}
                          </td>
                          <td className="py-2.5 px-3 text-[13px] text-slate-600 tabular-nums">
                            {prod.product_type === 'service' || !prod.track_inventory ? (
                              <span className="text-sky-700 text-[12px] font-medium">Jasa</span>
                            ) : (
                              <span
                                className={`px-2 py-0.5 rounded text-[12px] font-semibold ${
                                  Number(prod.total_stock ?? 0) <= 0
                                    ? 'bg-amber-50 text-amber-800 border border-amber-200'
                                    : 'bg-slate-100 text-slate-700'
                                }`}
                              >
                                {formatIdr(prod.total_stock ?? 0)} {prod.base_unit?.symbol || 'PCS'}
                              </span>
                            )}
                          </td>
                          <td className="py-2.5 px-3">
                            <span
                              className={`inline-flex px-2 py-0.5 rounded-full text-[12px] font-medium ${
                                prod.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'
                              }`}
                            >
                              {prod.is_active ? 'Aktif' : 'Nonaktif'}
                            </span>
                          </td>
                          <td className="py-2.5 px-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              {prod.product_type === 'goods' && prod.track_inventory && (
                                <button
                                  type="button"
                                  onClick={() => openQuickStock(prod)}
                                  title="Tambah Stok"
                                  className="h-9 px-2.5 rounded-lg bg-teal-50 text-teal-700 hover:bg-teal-100 border border-teal-200 text-[12px] font-bold inline-flex items-center cursor-pointer"
                                >
                                  + Stok
                                </button>
                              )}
                              <button
                                type="button"
                                onClick={() => openEditProduct(prod)}
                                title="Edit"
                                className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-600 hover:bg-slate-100"
                              >
                                <Edit2 className="w-4 h-4" />
                              </button>
                              <button
                                type="button"
                                onClick={() => handleToggleProductStatus(prod)}
                                title={prod.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-600 hover:bg-slate-100"
                              >
                                <Power className="w-4 h-4" />
                              </button>
                              <button
                                type="button"
                                onClick={() => handleDeleteProduct(prod)}
                                title="Hapus"
                                className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-rose-600 hover:bg-rose-50"
                              >
                                <Trash2 className="w-4 h-4" />
                              </button>
                            </div>
                          </td>
                        </tr>
                        {isExpanded && variantCount > 1 && (
                          <tr className="bg-slate-50/80">
                            <td colSpan={10} className="px-4 py-2.5">
                              <div className="rounded-lg border border-slate-200 bg-white overflow-hidden">
                                <table className="w-full text-left border-collapse text-[12px]">
                                  <thead>
                                    <tr className="bg-slate-100/80 border-b border-slate-200 text-slate-600 font-semibold">
                                      <th className="py-1.5 px-3">Nama Varian</th>
                                      <th className="py-1.5 px-3">SKU</th>
                                      <th className="py-1.5 px-3 text-right">Harga Beli Rata²</th>
                                      <th className="py-1.5 px-3 text-right">Harga Jual</th>
                                      <th className="py-1.5 px-3 text-right">Stok</th>
                                      <th className="py-1.5 px-3 text-center">Status</th>
                                    </tr>
                                  </thead>
                                  <tbody className="divide-y divide-slate-100">
                                    {variants.map((v) => {
                                      const vAvgCost = Number(v.average_cost) > 0 ? v.average_cost : (v.cost_price ?? 0);
                                      return (
                                        <tr key={v.id} className="hover:bg-slate-50/60">
                                          <td className="py-1.5 px-3 font-medium text-slate-900">
                                            {v.variant_name}
                                            {v.is_default && (
                                              <span className="ml-1.5 px-1.5 py-0.5 rounded bg-teal-50 text-teal-700 text-[10px] font-bold">
                                                Utama
                                              </span>
                                            )}
                                          </td>
                                          <td className="py-1.5 px-3 font-mono text-slate-600">{v.sku || '-'}</td>
                                          <td className="py-1.5 px-3 text-right tabular-nums text-slate-700">
                                            {prod.product_type === 'service' ? '-' : `Rp ${formatIdr(vAvgCost)}`}
                                          </td>
                                          <td className="py-1.5 px-3 text-right tabular-nums font-semibold text-teal-700">
                                            Rp {formatIdr(v.selling_price)}
                                          </td>
                                          <td className="py-1.5 px-3 text-right tabular-nums font-semibold text-slate-700">
                                            {prod.product_type === 'service' || !prod.track_inventory
                                              ? 'Jasa'
                                              : `${formatIdr(v.stock ?? 0)} ${v.base_unit?.symbol || baseUnitSym}`}
                                          </td>
                                          <td className="py-1.5 px-3 text-center">
                                            <span
                                              className={`inline-flex px-1.5 py-0.5 rounded-full text-[10px] font-medium ${
                                                v.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'
                                              }`}
                                            >
                                              {v.is_active ? 'Aktif' : 'Nonaktif'}
                                            </span>
                                          </td>
                                        </tr>
                                      );
                                    })}
                                  </tbody>
                                </table>
                              </div>
                            </td>
                          </tr>
                        )}
                      </React.Fragment>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              {/* Mobile Compact List */}
              <div className="md:hidden divide-y divide-slate-100">
                {products.map((prod) => {
                  const def = prod.variants?.find((v) => v.is_default) || prod.variants?.[0];
                  return (
                    <div key={prod.id} className="p-3 flex items-center justify-between gap-2">
                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-1.5">
                          <span className="font-medium text-[14px] text-slate-900 truncate">{prod.product_name}</span>
                          <span
                            className={`shrink-0 px-1.5 py-0.5 rounded text-[11px] font-medium ${
                              prod.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'
                            }`}
                          >
                            {prod.is_active ? 'Aktif' : 'Nonaktif'}
                          </span>
                        </div>
                        <div className="text-[12px] text-slate-500 truncate mt-0.5">
                          {def?.sku || prod.product_code} • {prod.category?.name || 'Tanpa Kategori'} • {prod.base_unit?.symbol || '-'}
                        </div>
                        <div className="text-[14px] font-semibold text-teal-700 tabular-nums mt-0.5">
                          Rp {formatIdr(def?.selling_price)}
                        </div>
                      </div>
                      <div className="flex items-center gap-1 shrink-0">
                        {prod.product_type === 'goods' && prod.track_inventory && (
                          <button
                            type="button"
                            onClick={() => openQuickStock(prod)}
                            className="h-10 px-2.5 rounded-lg bg-teal-50 text-teal-700 border border-teal-200 text-[11px] font-bold inline-flex items-center"
                          >
                            + Stok
                          </button>
                        )}
                        <button
                          type="button"
                          onClick={() => openEditProduct(prod)}
                          className="h-10 w-10 rounded-lg inline-flex items-center justify-center text-slate-600 bg-slate-100"
                        >
                          <Edit2 className="w-4 h-4" />
                        </button>
                        <button
                          type="button"
                          onClick={() => handleToggleProductStatus(prod)}
                          className="h-10 w-10 rounded-lg inline-flex items-center justify-center text-slate-600 bg-slate-100"
                        >
                          <Power className="w-4 h-4" />
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>

              {/* Pagination */}
              <div className="px-3 py-2.5 border-t border-slate-200 flex items-center justify-between text-[13px] text-slate-600">
                <span className="tabular-nums">Total {formatIdr(totalProducts)} produk</span>
                <div className="flex items-center gap-1.5">
                  <button
                    type="button"
                    disabled={page <= 1}
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                    className="h-9 px-2.5 rounded-lg border border-slate-300 disabled:opacity-40 inline-flex items-center"
                  >
                    <ChevronLeft className="w-4 h-4" />
                  </button>
                  <span className="tabular-nums px-1">
                    {page} / {lastPage}
                  </span>
                  <button
                    type="button"
                    disabled={page >= lastPage}
                    onClick={() => setPage((p) => Math.min(lastPage, p + 1))}
                    className="h-9 px-2.5 rounded-lg border border-slate-300 disabled:opacity-40 inline-flex items-center"
                  >
                    <ChevronRight className="w-4 h-4" />
                  </button>
                </div>
              </div>
            </>
          )}
        </div>
      )}

      {/* TAB 2: CATEGORIES */}
      {activeTab === 'categories' && (
        <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
          <div className="p-3 border-b border-slate-200">
            <div className="relative max-w-md">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={catSearch}
                onChange={(e) => setCatSearch(e.target.value)}
                placeholder="Cari kategori..."
                className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[14px] focus:outline-none focus:border-teal-600"
              />
            </div>
          </div>
          {filteredCategories.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Belum ada kategori produk.</div>
          ) : (
            <div className="divide-y divide-slate-100">
              {filteredCategories.map((cat) => (
                <div key={cat.id} className="px-3 py-2.5 flex items-center justify-between gap-2">
                  <div className="min-w-0">
                    <div className="flex items-center gap-2">
                      <span className="font-medium text-[14px] text-slate-900 truncate">{cat.name}</span>
                      <span
                        className={`px-2 py-0.5 rounded-full text-[11px] font-medium ${
                          cat.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'
                        }`}
                      >
                        {cat.is_active ? 'Aktif' : 'Nonaktif'}
                      </span>
                    </div>
                    <div className="text-[12px] text-slate-500">
                      Urutan: {cat.sort_order} • {cat.parent ? `Induk: ${cat.parent.name} • ` : ''}
                      {formatIdr(cat.products_count ?? 0)} produk
                    </div>
                  </div>
                  <div className="flex items-center gap-1 shrink-0">
                    <button
                      type="button"
                      onClick={() => openCategoryModal(cat)}
                      className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-600 hover:bg-slate-100"
                    >
                      <Edit2 className="w-4 h-4" />
                    </button>
                    <button
                      type="button"
                      onClick={() => handleToggleCategory(cat)}
                      className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-600 hover:bg-slate-100"
                    >
                      <Power className="w-4 h-4" />
                    </button>
                    <button
                      type="button"
                      onClick={() => handleDeleteCategory(cat)}
                      className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-rose-600 hover:bg-rose-50"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* TAB 3: UNITS */}
      {activeTab === 'units' && (
        <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
          <div className="p-3 border-b border-slate-200">
            <div className="relative max-w-md">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={unitSearch}
                onChange={(e) => setUnitSearch(e.target.value)}
                placeholder="Cari satuan (mis. PCS, DUS, KG)..."
                className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[14px] focus:outline-none focus:border-teal-600"
              />
            </div>
          </div>
          {filteredUnits.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Belum ada satuan produk.</div>
          ) : (
            <div className="divide-y divide-slate-100">
              {filteredUnits.map((unit) => (
                <div key={unit.id} className="px-3 py-2.5 flex items-center justify-between gap-2">
                  <div className="min-w-0">
                    <div className="flex items-center gap-2">
                      <span className="px-2 py-0.5 rounded bg-teal-50 text-teal-800 text-[12px] font-bold">
                        {unit.symbol}
                      </span>
                      <span className="font-medium text-[14px] text-slate-900">{unit.name}</span>
                    </div>
                    <div className="text-[12px] text-slate-500 mt-0.5">
                      Dipakai di {formatIdr(unit.products_count ?? 0)} produk • {formatIdr(unit.conversions_count ?? 0)} konversi
                    </div>
                  </div>
                  <div className="flex items-center gap-1 shrink-0">
                    <button
                      type="button"
                      onClick={() => openUnitModal(unit)}
                      className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-600 hover:bg-slate-100"
                    >
                      <Edit2 className="w-4 h-4" />
                    </button>
                    <button
                      type="button"
                      onClick={() => handleDeleteUnit(unit)}
                      className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-rose-600 hover:bg-rose-50"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* MODAL: PRODUCT FORM */}
      {productModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-xl rounded-t-2xl sm:rounded-xl max-h-[90vh] flex flex-col overflow-hidden">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[18px] font-bold text-slate-900">
                {editingProduct ? 'Edit Produk' : 'Tambah Produk Baru'}
              </h2>
              <button
                type="button"
                onClick={() => setProductModalOpen(false)}
                className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-500 hover:bg-slate-100"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleSaveProduct} className="p-4 overflow-y-auto space-y-3">
              <div>
                <label className="block text-[13px] font-medium text-slate-700 mb-1">Nama Produk *</label>
                <input
                  type="text"
                  required
                  value={pName}
                  onChange={(e) => setPName(e.target.value)}
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] focus:outline-none focus:border-teal-600"
                  placeholder="Contoh: Air Mineral 600ml"
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">SKU</label>
                  <input
                    type="text"
                    value={pSku}
                    onChange={(e) => setPSku(e.target.value)}
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] focus:outline-none focus:border-teal-600"
                    placeholder="Otomatis jika kosong"
                  />
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Barcode Utama</label>
                  <input
                    type="text"
                    value={pBarcode}
                    onChange={(e) => setPBarcode(e.target.value)}
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] focus:outline-none focus:border-teal-600"
                    placeholder="Scan / ketik barcode"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Kategori</label>
                  <select
                    value={pCategoryId}
                    onChange={(e) => setPCategoryId(e.target.value)}
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] bg-white focus:outline-none focus:border-teal-600"
                  >
                    <option value="">Tanpa Kategori</option>
                    {categories.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Jenis Produk</label>
                  <select
                    value={pType}
                    onChange={(e) => setPType(e.target.value as 'goods' | 'service')}
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] bg-white focus:outline-none focus:border-teal-600"
                  >
                    <option value="goods">Barang</option>
                    <option value="service">Jasa</option>
                  </select>
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Satuan Dasar</label>
                  <select
                    value={pUnitId}
                    onChange={(e) => setPUnitId(e.target.value)}
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] bg-white focus:outline-none focus:border-teal-600"
                  >
                    <option value="">Default (PCS)</option>
                    {units.map((u) => (
                      <option key={u.id} value={u.id}>
                        {u.symbol} - {u.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Harga Jual (Rp) *</label>
                  <input
                    type="text"
                    inputMode="numeric"
                    required
                    value={pPrice}
                    onChange={(e) => setPPrice(parseIdrInput(e.target.value))}
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums focus:outline-none focus:border-teal-600"
                    placeholder="0"
                  />
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Harga Modal Awal (Rp)</label>
                  <input
                    type="text"
                    inputMode="numeric"
                    value={pCost}
                    onChange={(e) => setPCost(parseIdrInput(e.target.value))}
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums focus:outline-none focus:border-teal-600"
                    placeholder="Opsional"
                  />
                </div>
              </div>

              {pType === 'goods' && (
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label className="block text-[13px] font-medium text-slate-700 mb-1">Kode Produk</label>
                    <input
                      type="text"
                      value={pCode}
                      onChange={(e) => setPCode(e.target.value)}
                      className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] focus:outline-none focus:border-teal-600"
                      placeholder="Otomatis jika kosong"
                    />
                  </div>
                  <div>
                    <label className="block text-[13px] font-medium text-slate-700 mb-1">Stok Minimum</label>
                    <input
                      type="text"
                      inputMode="numeric"
                      value={pMinStock}
                      onChange={(e) => setPMinStock(parseIdrInput(e.target.value))}
                      className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums focus:outline-none focus:border-teal-600"
                      placeholder="0"
                    />
                  </div>
                </div>
              )}

              <div>
                <label className="block text-[13px] font-medium text-slate-700 mb-1">Deskripsi Singkat</label>
                <textarea
                  rows={2}
                  value={pDesc}
                  onChange={(e) => setPDesc(e.target.value)}
                  className="w-full px-3 py-2 rounded-lg border border-slate-300 text-[14px] focus:outline-none focus:border-teal-600"
                  placeholder="Opsional"
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Foto Produk (Opsional)</label>
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    onChange={(e) => setPImageFile(e.target.files?.[0] || null)}
                    className="text-[12px] text-slate-600 w-full"
                  />
                </div>
                <label className="inline-flex items-center gap-2 text-[14px] text-slate-700 cursor-pointer pt-2">
                  <input
                    type="checkbox"
                    checked={pActive}
                    onChange={(e) => setPActive(e.target.checked)}
                    className="w-4 h-4 accent-teal-600"
                  />
                  <span>Produk Aktif</span>
                </label>
              </div>

              {pType === 'goods' && !editingProduct && (
                <div className="p-3 rounded-xl bg-teal-50/70 border border-teal-200 space-y-2.5">
                  <div className="flex items-center justify-between">
                    <span className="text-[13px] font-bold text-teal-900">
                      Stok Awal Saat Ini (Opsional)
                    </span>
                    <span className="text-[11px] text-teal-700">
                      Isi jika barang sudah ada di rak/gudang
                    </span>
                  </div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <label className="block text-[12px] font-medium text-slate-700 mb-1">
                        Jumlah Stok Awal
                      </label>
                      <input
                        type="text"
                        inputMode="numeric"
                        value={pOpeningQty}
                        onChange={(e) => setPOpeningQty(parseIdrInput(e.target.value))}
                        className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px] tabular-nums focus:outline-none focus:border-teal-600"
                        placeholder="0 (kosongkan jika belum ada)"
                      />
                    </div>
                    <div>
                      <label className="block text-[12px] font-medium text-slate-700 mb-1">
                        Gudang Tujuan
                      </label>
                      <select
                        value={pOpeningWarehouseId}
                        onChange={(e) => setPOpeningWarehouseId(e.target.value)}
                        className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px] focus:outline-none focus:border-teal-600"
                      >
                        {warehouses.map((w) => (
                          <option key={w.id} value={w.id}>
                            {w.name}
                          </option>
                        ))}
                      </select>
                    </div>
                  </div>
                </div>
              )}

              {!editingProduct && (
                <div className="border-t border-slate-200 pt-3 space-y-2">
                  <button
                    type="button"
                    onClick={() => setShowCreateConversions((v) => !v)}
                    className="text-[13px] font-semibold text-teal-700 hover:underline inline-flex items-center gap-1"
                  >
                    <Plus className="w-4 h-4" />
                    <span>
                      {showCreateConversions
                        ? 'Tutup Satuan Alternatif'
                        : 'Tambah Satuan Alternatif (mis. Dus / Pak) — Opsional'}
                    </span>
                  </button>
                  {showCreateConversions && (
                    <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                      {draftConversions.map((conv, idx) => (
                        <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                          <select
                            value={conv.unit_id}
                            onChange={(e) =>
                              setDraftConversions((prev) =>
                                prev.map((c, i) => (i === idx ? { ...c, unit_id: e.target.value } : c))
                              )
                            }
                            className="col-span-4 h-9 px-2 rounded-lg border border-slate-300 bg-white text-[13px]"
                          >
                            <option value="">Pilih Satuan</option>
                            {units.map((u) => (
                              <option key={u.id} value={u.id}>
                                {u.symbol} - {u.name}
                              </option>
                            ))}
                          </select>
                          <input
                            type="number"
                            min="0.01"
                            step="any"
                            value={conv.conversion_factor}
                            onChange={(e) =>
                              setDraftConversions((prev) =>
                                prev.map((c, i) => (i === idx ? { ...c, conversion_factor: e.target.value } : c))
                              )
                            }
                            placeholder="Isi (mis. 12)"
                            className="col-span-3 h-9 px-2 rounded-lg border border-slate-300 bg-white text-[13px] tabular-nums"
                          />
                          <input
                            type="text"
                            inputMode="numeric"
                            value={conv.selling_price}
                            onChange={(e) =>
                              setDraftConversions((prev) =>
                                prev.map((c, i) =>
                                  i === idx ? { ...c, selling_price: parseIdrInput(e.target.value) } : c
                                )
                              )
                            }
                            placeholder="Harga jual satuan ini"
                            className="col-span-4 h-9 px-2 rounded-lg border border-slate-300 bg-white text-[13px] tabular-nums"
                          />
                          <button
                            type="button"
                            onClick={() =>
                              setDraftConversions((prev) => prev.filter((_, i) => i !== idx))
                            }
                            className="col-span-1 h-9 rounded-lg text-rose-600 hover:bg-rose-50 inline-flex items-center justify-center"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        </div>
                      ))}
                      <button
                        type="button"
                        onClick={() =>
                          setDraftConversions((prev) => [
                            ...prev,
                            { unit_id: '', conversion_factor: '12', selling_price: '' },
                          ])
                        }
                        className="h-8 px-3 rounded-lg border border-teal-300 bg-white text-teal-700 text-[12px] font-semibold inline-flex items-center gap-1"
                      >
                        <Plus className="w-3.5 h-3.5" /> Baris Satuan
                      </button>
                    </div>
                  )}
                </div>
              )}

              {/* Progressive Disclosure: Variants, Unit Conversions, Barcodes */}
              {editingProduct && (
                <div className="border-t border-slate-200 pt-3">
                  <button
                    type="button"
                    onClick={() => setShowAdvanced((v) => !v)}
                    className="w-full h-10 px-3 rounded-lg bg-slate-100 hover:bg-slate-200/70 text-[13px] font-semibold text-slate-700 flex items-center justify-between"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <Layers className="w-4 h-4 text-teal-700" />
                      <span>Pengaturan Lanjutan (Varian, Satuan Alternatif & Barcode)</span>
                    </span>
                    {showAdvanced ? <ChevronUp className="w-4 h-4" /> : <ChevronDown className="w-4 h-4" />}
                  </button>

                  {showAdvanced && (
                    <div className="mt-3 space-y-4">
                      {/* Variants */}
                      <div className="p-3 rounded-lg border border-slate-200 bg-slate-50/50 space-y-2">
                        <div className="text-[13px] font-semibold text-slate-800">Varian Produk</div>
                        <div className="space-y-1.5">
                          {(editingProduct.variants || []).map((v) => (
                            <div
                              key={v.id}
                              className="px-2.5 py-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between text-[13px]"
                            >
                              <div>
                                <span className="font-medium text-slate-900">{v.variant_name}</span>
                                <span className="text-slate-500 ml-2 font-mono">{v.sku}</span>
                                <span className="text-teal-700 font-semibold ml-2 tabular-nums">
                                  Rp {formatIdr(v.selling_price)}
                                </span>
                              </div>
                              {(editingProduct.variants?.length || 0) > 1 && (
                                <button
                                  type="button"
                                  onClick={() => handleDeleteVariant(v.id)}
                                  className="text-rose-600 hover:bg-rose-50 p-1 rounded"
                                >
                                  <Trash2 className="w-3.5 h-3.5" />
                                </button>
                              )}
                            </div>
                          ))}
                        </div>
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1">
                          <input
                            type="text"
                            placeholder="Nama varian"
                            value={vName}
                            onChange={(e) => setVName(e.target.value)}
                            className="h-9 px-2.5 rounded-lg border border-slate-300 text-[13px] bg-white"
                          />
                          <input
                            type="text"
                            placeholder="SKU varian"
                            value={vSku}
                            onChange={(e) => setVSku(e.target.value)}
                            className="h-9 px-2.5 rounded-lg border border-slate-300 text-[13px] bg-white"
                          />
                          <input
                            type="text"
                            inputMode="numeric"
                            placeholder="Harga jual"
                            value={vPrice}
                            onChange={(e) => setVPrice(parseIdrInput(e.target.value))}
                            className="h-9 px-2.5 rounded-lg border border-slate-300 text-[13px] bg-white tabular-nums"
                          />
                          <button
                            type="button"
                            onClick={handleAddVariant}
                            className="h-9 px-3 rounded-lg bg-teal-600 text-white text-[13px] font-medium"
                          >
                            + Varian
                          </button>
                        </div>
                      </div>

                      {/* Unit Conversions */}
                      <div className="p-3 rounded-lg border border-slate-200 bg-slate-50/50 space-y-2">
                        <div className="text-[13px] font-semibold text-slate-800">
                          Satuan Alternatif (Konversi ke {editingProduct.base_unit?.symbol || 'Satuan Dasar'})
                        </div>
                        <div className="space-y-1.5">
                          {(editingProduct.unit_conversions || []).map((c) => (
                            <div
                              key={c.id}
                              className="px-2.5 py-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between text-[13px]"
                            >
                              <div className="tabular-nums">
                                1 <strong>{c.unit?.symbol}</strong> = {Number(c.conversion_factor)}{' '}
                                {editingProduct.base_unit?.symbol || ''}
                                {c.selling_price !== null && (
                                  <span className="ml-2 text-teal-700 font-semibold">
                                    • Rp {formatIdr(c.selling_price)}
                                  </span>
                                )}
                              </div>
                              <button
                                type="button"
                                onClick={() => handleDeleteConversion(c.id)}
                                className="text-rose-600 hover:bg-rose-50 p-1 rounded"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                              </button>
                            </div>
                          ))}
                        </div>
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1">
                          <select
                            value={cUnitId}
                            onChange={(e) => setCUnitId(e.target.value)}
                            className="h-9 px-2 rounded-lg border border-slate-300 text-[13px] bg-white"
                          >
                            <option value="">Pilih Satuan</option>
                            {units
                              .filter((u) => u.id !== editingProduct.base_unit_id)
                              .map((u) => (
                                <option key={u.id} value={u.id}>
                                  {u.symbol} - {u.name}
                                </option>
                              ))}
                          </select>
                          <input
                            type="number"
                            step="any"
                            min="0.0001"
                            placeholder="Isi (mis. 24)"
                            value={cFactor}
                            onChange={(e) => setCFactor(e.target.value)}
                            className="h-9 px-2.5 rounded-lg border border-slate-300 text-[13px] bg-white tabular-nums"
                          />
                          <input
                            type="text"
                            inputMode="numeric"
                            placeholder="Harga opsional"
                            value={cPrice}
                            onChange={(e) => setCPrice(parseIdrInput(e.target.value))}
                            className="h-9 px-2.5 rounded-lg border border-slate-300 text-[13px] bg-white tabular-nums"
                          />
                          <button
                            type="button"
                            onClick={handleAddConversion}
                            className="h-9 px-3 rounded-lg bg-teal-600 text-white text-[13px] font-medium"
                          >
                            + Konversi
                          </button>
                        </div>
                      </div>

                      {/* Additional Barcodes */}
                      <div className="p-3 rounded-lg border border-slate-200 bg-slate-50/50 space-y-2">
                        <div className="text-[13px] font-semibold text-slate-800 flex items-center gap-1.5">
                          <Barcode className="w-4 h-4 text-teal-700" />
                          <span>Daftar Barcode</span>
                        </div>
                        <div className="space-y-1.5">
                          {(editingProduct.variants || []).flatMap((v) =>
                            (v.barcodes || []).map((b) => (
                              <div
                                key={b.id}
                                className="px-2.5 py-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between text-[13px]"
                              >
                                <div>
                                  <span className="font-mono font-medium text-slate-900">{b.barcode}</span>
                                  <span className="text-slate-500 ml-2">({v.variant_name})</span>
                                  {b.unit && <span className="text-slate-500 ml-1">• {b.unit.symbol}</span>}
                                </div>
                                <button
                                  type="button"
                                  onClick={() => handleDeleteBarcode(b.id)}
                                  className="text-rose-600 hover:bg-rose-50 p-1 rounded"
                                >
                                  <Trash2 className="w-3.5 h-3.5" />
                                </button>
                              </div>
                            ))
                          )}
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1">
                          <select
                            value={bVariantId}
                            onChange={(e) => setBVariantId(e.target.value)}
                            className="h-9 px-2 rounded-lg border border-slate-300 text-[13px] bg-white"
                          >
                            {(editingProduct.variants || []).map((v) => (
                              <option key={v.id} value={v.id}>
                                {v.variant_name}
                              </option>
                            ))}
                          </select>
                          <input
                            type="text"
                            placeholder="Kode barcode baru"
                            value={bCode}
                            onChange={(e) => setBCode(e.target.value)}
                            className="h-9 px-2.5 rounded-lg border border-slate-300 text-[13px] bg-white"
                          />
                          <button
                            type="button"
                            onClick={handleAddBarcode}
                            className="h-9 px-3 rounded-lg bg-teal-600 text-white text-[13px] font-medium"
                          >
                            + Barcode
                          </button>
                        </div>
                      </div>
                    </div>
                  )}
                </div>
              )}

              <div className="pt-3 border-t border-slate-200 flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setProductModalOpen(false)}
                  className="h-10 px-4 rounded-lg border border-slate-300 text-[14px] font-medium text-slate-700"
                >
                  Tutup
                </button>
                <button
                  type="submit"
                  disabled={savingProduct}
                  className="h-10 px-4 rounded-lg bg-teal-600 hover:bg-teal-700 disabled:opacity-50 text-white text-[14px] font-medium"
                >
                  {savingProduct ? 'Menyimpan...' : 'Simpan Produk'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: CATEGORY */}
      {catModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-xl overflow-hidden">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[18px] font-bold text-slate-900">
                {editingCat ? 'Edit Kategori' : 'Tambah Kategori'}
              </h2>
              <button type="button" onClick={() => setCatModalOpen(false)} className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-500">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form onSubmit={handleSaveCategory} className="p-4 space-y-3">
              <div>
                <label className="block text-[13px] font-medium text-slate-700 mb-1">Nama Kategori *</label>
                <input
                  type="text"
                  required
                  value={catName}
                  onChange={(e) => setCatName(e.target.value)}
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]"
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Kategori Induk</label>
                  <select
                    value={catParentId}
                    onChange={(e) => setCatParentId(e.target.value)}
                    className="w-full h-10 px-2.5 rounded-lg border border-slate-300 text-[14px] bg-white"
                  >
                    <option value="">Tidak ada</option>
                    {categories
                      .filter((c) => !editingCat || c.id !== editingCat.id)
                      .map((c) => (
                        <option key={c.id} value={c.id}>
                          {c.name}
                        </option>
                      ))}
                  </select>
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Urutan Tampilan</label>
                  <input
                    type="number"
                    min="0"
                    value={catSortOrder}
                    onChange={(e) => setCatSortOrder(e.target.value)}
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums"
                  />
                </div>
              </div>
              <div>
                <label className="block text-[13px] font-medium text-slate-700 mb-1">Deskripsi</label>
                <input
                  type="text"
                  value={catDesc}
                  onChange={(e) => setCatDesc(e.target.value)}
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]"
                />
              </div>
              <label className="inline-flex items-center gap-2 text-[14px] text-slate-700">
                <input type="checkbox" checked={catActive} onChange={(e) => setCatActive(e.target.checked)} className="w-4 h-4 accent-teal-600" />
                <span>Kategori Aktif</span>
              </label>
              <div className="pt-2 border-t border-slate-200 flex justify-end gap-2">
                <button type="button" onClick={() => setCatModalOpen(false)} className="h-10 px-4 rounded-lg border border-slate-300 text-[14px]">
                  Batal
                </button>
                <button type="submit" disabled={savingCat} className="h-10 px-4 rounded-lg bg-teal-600 text-white text-[14px] font-medium">
                  {savingCat ? 'Menyimpan...' : 'Simpan'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: UNIT */}
      {unitModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-xl overflow-hidden">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[18px] font-bold text-slate-900">
                {editingUnit ? 'Edit Satuan' : 'Tambah Satuan'}
              </h2>
              <button type="button" onClick={() => setUnitModalOpen(false)} className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-500">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form onSubmit={handleSaveUnit} className="p-4 space-y-3">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Simbol *</label>
                  <input
                    type="text"
                    required
                    value={uSymbol}
                    onChange={(e) => setUSymbol(e.target.value)}
                    placeholder="PCS / DUS / KG"
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] uppercase"
                  />
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Nama Satuan *</label>
                  <input
                    type="text"
                    required
                    value={uName}
                    onChange={(e) => setUName(e.target.value)}
                    placeholder="Botol / Dus / Kilogram"
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]"
                  />
                </div>
              </div>
              <div>
                <label className="block text-[13px] font-medium text-slate-700 mb-1">Kelompok Satuan</label>
                <select
                  value={uCategory}
                  onChange={(e) => setUCategory(e.target.value)}
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] bg-white"
                >
                  <option value="quantity">Kuantitas (Pcs, Botol, Dus)</option>
                  <option value="weight">Berat (Kg, Gram)</option>
                  <option value="volume">Volume (Liter, Ml)</option>
                  <option value="length">Panjang (Meter, Cm)</option>
                </select>
              </div>
              <div className="pt-2 border-t border-slate-200 flex justify-end gap-2">
                <button type="button" onClick={() => setUnitModalOpen(false)} className="h-10 px-4 rounded-lg border border-slate-300 text-[14px]">
                  Batal
                </button>
                <button type="submit" disabled={savingUnit} className="h-10 px-4 rounded-lg bg-teal-600 text-white text-[14px] font-medium">
                  {savingUnit ? 'Menyimpan...' : 'Simpan'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* QUICK ISI STOK MODAL */}
      {quickStockProduct && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-xl overflow-hidden shadow-2xl">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <div>
                <h2 className="text-[16px] font-bold text-slate-900">Isi Stok Awal</h2>
                <p className="text-[12px] text-slate-500">{quickStockProduct.product_name}</p>
              </div>
              <button type="button" onClick={() => setQuickStockProduct(null)} className="h-8 w-8 inline-flex items-center justify-center text-slate-500">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form onSubmit={handleSaveQuickStock} className="p-4 space-y-3">
              <div>
                <label className="block text-[13px] font-medium text-slate-700 mb-1">Gudang Tujuan *</label>
                <select
                  required
                  value={quickStockWarehouseId}
                  onChange={(e) => setQuickStockWarehouseId(e.target.value)}
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] bg-white"
                >
                  {warehouses.map((w) => (
                    <option key={w.id} value={w.id}>
                      {w.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-[13px] font-medium text-slate-700 mb-1">
                  Jumlah Stok ({quickStockProduct.base_unit?.symbol || 'PCS'}) *
                </label>
                <input
                  type="number"
                  required
                  min="0.01"
                  step="any"
                  value={quickStockQty}
                  onChange={(e) => setQuickStockQty(e.target.value)}
                  placeholder="Contoh: 24"
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums"
                  autoFocus
                />
              </div>
              <div>
                <label className="block text-[13px] font-medium text-slate-700 mb-1">Harga Modal per Satuan (Rp)</label>
                <input
                  type="text"
                  inputMode="numeric"
                  value={quickStockCost}
                  onChange={(e) => setQuickStockCost(parseIdrInput(e.target.value))}
                  placeholder="0"
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums"
                />
              </div>
              <div className="pt-2 border-t border-slate-200 flex justify-end gap-2">
                <button type="button" onClick={() => setQuickStockProduct(null)} className="h-10 px-4 rounded-lg border border-slate-300 text-[14px]">
                  Batal
                </button>
                <button type="submit" disabled={savingQuickStock} className="h-10 px-4 rounded-lg bg-teal-600 text-white text-[14px] font-bold">
                  {savingQuickStock ? 'Menyimpan...' : 'Simpan Stok'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
