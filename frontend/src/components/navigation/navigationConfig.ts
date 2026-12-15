import {
  ShoppingBag,
  Receipt,
  BarChart3,
  Package,
  Boxes,
  Landmark,
  Users,
  UserCog,
  Printer,
  Sliders,
  Truck,
  Store,
  ShieldCheck,
  LifeBuoy,
  FileBarChart2,
  LayoutDashboard,
  Circle,
  type LucideIcon,
} from 'lucide-react';
import type { BusinessTab } from '../../App';
import type {
  ExperienceConfiguration,
  ExperienceNavItem,
} from '../../services/api/experienceService';
import { canAccessBusinessTab, type UserRole } from '../../utils/navigation';

export interface UnifiedNavItem extends ExperienceNavItem {
  IconComponent: LucideIcon;
}

export interface UnifiedNavGroup {
  key: string;
  title: string;
  items: UnifiedNavItem[];
}

const ICON_MAP: Record<string, LucideIcon> = {
  'shopping-bag': ShoppingBag,
  receipt: Receipt,
  'bar-chart-3': BarChart3,
  'layout-dashboard': LayoutDashboard,
  package: Package,
  boxes: Boxes,
  landmark: Landmark,
  users: Users,
  'user-cog': UserCog,
  printer: Printer,
  sliders: Sliders,
  truck: Truck,
  store: Store,
  'shield-check': ShieldCheck,
  'life-buoy': LifeBuoy,
  'file-bar-chart-2': FileBarChart2,
};

export function resolveNavIcon(iconKey?: string): LucideIcon {
  if (!iconKey) return Circle;
  return ICON_MAP[iconKey] || Circle;
}

/**
 * Definisi tunggal navigasi operasional KTipen untuk Desktop, Tablet, Mobile, dan Command Palette.
 */
const KTIPEN_NAV_ITEMS: ExperienceNavItem[] = [
  {
    id: 'dashboard',
    code: 'dashboard',
    group: 'operasional',
    group_label: 'Operasional',
    label: 'Beranda',
    short_label: 'Beranda',
    description: 'Ringkasan penjualan, laba kotor, pengeluaran, dan peringatan stok',
    route: '#/dashboard',
    icon: 'bar-chart-3',
    sort_order: 10,
    visible: true,
    required_entitlement: null,
  },
  {
    id: 'pos',
    code: 'pos',
    group: 'operasional',
    group_label: 'Operasional',
    label: 'Kasir',
    short_label: 'Kasir',
    description: 'Layar kasir utama, scan barcode, shift, dan pembayaran',
    route: '#/pos',
    icon: 'shopping-bag',
    sort_order: 20,
    visible: true,
    required_entitlement: 'pos_sales',
  },
  {
    id: 'sales_history',
    code: 'sales_history',
    group: 'operasional',
    group_label: 'Operasional',
    label: 'Transaksi',
    short_label: 'Transaksi',
    description: 'Riwayat transaksi penjualan, cetak ulang struk, dan retur',
    route: '#/sales-history',
    icon: 'receipt',
    sort_order: 30,
    visible: true,
    required_entitlement: 'pos_sales',
  },
  {
    id: 'catalog',
    code: 'catalog',
    group: 'produk_stok',
    group_label: 'Produk & Stok',
    label: 'Produk',
    short_label: 'Produk',
    description: 'Daftar produk, kategori, varian, satuan, barcode, dan harga jual',
    route: '#/catalog',
    icon: 'package',
    sort_order: 40,
    visible: true,
    required_entitlement: 'catalog',
  },
  {
    id: 'inventory',
    code: 'inventory',
    group: 'produk_stok',
    group_label: 'Produk & Stok',
    label: 'Persediaan',
    short_label: 'Stok',
    description: 'Saldo stok per gudang, mutasi, transfer, penyesuaian, dan opname',
    route: '#/inventory',
    icon: 'boxes',
    sort_order: 50,
    visible: true,
    required_entitlement: 'inventory',
  },
  {
    id: 'procurement',
    code: 'procurement',
    group: 'produk_stok',
    group_label: 'Produk & Stok',
    label: 'Pembelian',
    short_label: 'Pembelian',
    description: 'Pembelian supplier, penerimaan barang, retur beli, dan pembayaran',
    route: '#/procurement',
    icon: 'truck',
    sort_order: 60,
    visible: true,
    required_entitlement: 'procurement',
  },
  {
    id: 'crm',
    code: 'crm',
    group: 'usaha',
    group_label: 'Usaha & Keuangan',
    label: 'Pelanggan',
    short_label: 'Pelanggan',
    description: 'Daftar pelanggan dan riwayat kontak pelanggan',
    route: '#/crm',
    icon: 'users',
    sort_order: 70,
    visible: true,
    required_entitlement: 'crm',
  },
  {
    id: 'organization',
    code: 'organization',
    group: 'usaha',
    group_label: 'Usaha & Keuangan',
    label: 'Karyawan',
    short_label: 'Karyawan',
    description: 'Kelola cabang, gudang bersama, karyawan, role & hak akses',
    route: '#/organization',
    icon: 'user-cog',
    sort_order: 80,
    visible: true,
    required_entitlement: null,
  },
  {
    id: 'finance',
    code: 'finance',
    group: 'usaha',
    group_label: 'Usaha & Keuangan',
    label: 'Pengeluaran',
    short_label: 'Biaya',
    description: 'Catatan pengeluaran operasional toko dan kategori biaya',
    route: '#/finance',
    icon: 'landmark',
    sort_order: 90,
    visible: true,
    required_entitlement: 'finance_sak',
  },
  {
    id: 'reports',
    code: 'reports',
    group: 'usaha',
    group_label: 'Usaha & Keuangan',
    label: 'Laporan',
    short_label: 'Laporan',
    description: 'Laporan penjualan, laba kotor, produk, persediaan, pembelian & shift',
    route: '#/reports',
    icon: 'file-bar-chart-2',
    sort_order: 100,
    visible: true,
    required_entitlement: null,
  },
  {
    id: 'store_settings',
    code: 'store_settings',
    group: 'pengaturan',
    group_label: 'Pengaturan',
    label: 'Pengaturan',
    short_label: 'Pengaturan',
    description: 'Profil toko, metode pembayaran, aturan kasir & langganan',
    route: '#/store-settings',
    icon: 'store',
    sort_order: 110,
    visible: true,
    required_entitlement: null,
  },
  {
    id: 'devices',
    code: 'devices',
    group: 'pengaturan',
    group_label: 'Pengaturan',
    label: 'Perangkat Kasir',
    short_label: 'Perangkat',
    description: 'Pengaturan printer thermal 58/80mm, laci kas, dan scanner',
    route: '#/devices',
    icon: 'printer',
    sort_order: 120,
    visible: true,
    required_entitlement: null,
  },
  {
    id: 'audit_logs',
    code: 'audit_logs',
    group: 'pengaturan',
    group_label: 'Pengaturan',
    label: 'Log Aktivitas',
    short_label: 'Audit',
    description: 'Catatan aktivitas operasional toko',
    route: '#/audit-logs',
    icon: 'shield-check',
    sort_order: 130,
    visible: true,
    required_entitlement: null,
  },
  {
    id: 'support_tickets',
    code: 'support_tickets',
    group: 'pengaturan',
    group_label: 'Pengaturan',
    label: 'Bantuan',
    short_label: 'Bantuan',
    description: 'Tiket bantuan dan dukungan operasional KTipen',
    route: '#/support-tickets',
    icon: 'life-buoy',
    sort_order: 140,
    visible: true,
    required_entitlement: null,
  },
  {
    id: 'preferences',
    code: 'preferences',
    group: 'pengaturan',
    group_label: 'Pengaturan',
    label: 'Preferensi',
    short_label: 'Preferensi',
    description: 'Skala huruf, tema tampilan, dan preferensi pribadi',
    route: '#/preferences',
    icon: 'sliders',
    sort_order: 150,
    visible: true,
    required_entitlement: null,
  },
];

export function getUnifiedNavigationItems(
  _config: ExperienceConfiguration | null,
  userRole: UserRole
): UnifiedNavItem[] {
  return KTIPEN_NAV_ITEMS
    .filter((item) => item.visible && canAccessBusinessTab(userRole, item.id))
    .slice()
    .sort((a, b) => (a.sort_order ?? 0) - (b.sort_order ?? 0))
    .map((item) => ({
      ...item,
      IconComponent: resolveNavIcon(item.icon),
    }));
}

export function getEntitledBusinessTabIds(
  _config: ExperienceConfiguration | null,
  userRole: UserRole
): Set<BusinessTab> {
  return new Set(
    KTIPEN_NAV_ITEMS
      .filter((item) => canAccessBusinessTab(userRole, item.id))
      .map((item) => item.id)
  );
}

export function groupUnifiedNavigation(items: UnifiedNavItem[]): UnifiedNavGroup[] {
  const groupsMap = new Map<string, UnifiedNavGroup>();

  for (const item of items) {
    const key = item.group || 'operasional';
    if (!groupsMap.has(key)) {
      groupsMap.set(key, {
        key,
        title: item.group_label || 'Operasional',
        items: [],
      });
    }
    groupsMap.get(key)!.items.push(item);
  }

  return Array.from(groupsMap.values()).filter((g) => g.items.length > 0);
}

/**
 * Membangun 5 item Bottom Navigation Mobile:
 * Slot 1: Beranda | Slot 2: Produk | Slot 3 (tengah terangkat): Kasir | Slot 4: Laporan | Slot 5: Lainnya
 * Otomatis menyesuaikan role (misal kasir -> Transaksi, Pelanggan, Kasir, Preferensi, Lainnya).
 */
export function buildMobileNavigationSlots(
  items: UnifiedNavItem[],
  _config: ExperienceConfiguration | null,
  userRole: UserRole,
  maxPrimarySlots = 3
): {
  primarySlots: UnifiedNavItem[];
  drawerItems: UnifiedNavItem[];
} {
  const byId = new Map<BusinessTab, UnifiedNavItem>();
  for (const item of items) {
    byId.set(item.id, item);
  }

  const preferredByRole: Record<string, BusinessTab[]> = {
    cashier: ['sales_history', 'crm', 'preferences'],
    supervisor: ['dashboard', 'sales_history', 'reports'],
    admin: ['dashboard', 'catalog', 'reports'],
    owner: ['dashboard', 'catalog', 'reports'],
    super_admin: ['dashboard', 'catalog', 'reports'],
  };

  const preferredIds = preferredByRole[userRole] || ['dashboard', 'catalog', 'reports'];
  const primarySlots: UnifiedNavItem[] = [];
  const usedIds = new Set<BusinessTab>(['pos']);

  for (const id of preferredIds) {
    if (primarySlots.length >= maxPrimarySlots) break;
    if (usedIds.has(id)) continue;
    const matched = byId.get(id);
    if (matched) {
      primarySlots.push(matched);
      usedIds.add(id);
    }
  }

  if (primarySlots.length < maxPrimarySlots) {
    for (const item of items) {
      if (primarySlots.length >= maxPrimarySlots) break;
      if (usedIds.has(item.id)) continue;
      primarySlots.push(item);
      usedIds.add(item.id);
    }
  }

  const drawerItems = items.filter((item) => !usedIds.has(item.id));

  return { primarySlots, drawerItems };
}

export function resolveUnifiedTabTitle(
  tab: BusinessTab,
  items: UnifiedNavItem[],
  fallbackTitles: Record<string, string>
): string {
  const matched = items.find((i) => i.id === tab);
  if (matched) {
    return matched.label;
  }
  return fallbackTitles[tab] || 'KTipen';
}
