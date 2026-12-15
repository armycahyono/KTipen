import React, { useMemo, useState } from 'react';
import {
  Type,
  Sun,
  Moon,
  KeyRound,
  Image as ImageIcon,
  EyeOff,
  LayoutGrid,
  List,
  SlidersHorizontal,
  Star,
  ArrowUp,
  ArrowDown,
  RotateCcw,
  Compass,
  BarChart3,
  Camera,
  CheckCircle2,
  Eye,
  User as UserIcon,
} from 'lucide-react';
import { apiClient } from '../../services/api/apiClient';
import { usePosStore } from '../../stores/usePosStore';
import { useExperience } from '../../hooks/useExperience';
import { getUnifiedNavigationItems } from '../../components/navigation/navigationConfig';
import { normalizeUserRole } from '../../utils/navigation';
import { updateCachedCurrentUser, uploadMyProfileAvatar } from '../../utils/userProfile';

const WIDGET_LABELS: Record<string, { label: string; desc: string }> = {
  today_sales: { label: 'Penjualan Hari Ini', desc: 'Ringkasan omzet penjualan pada periode terpilih' },
  transaction_count: { label: 'Jumlah Transaksi', desc: 'Total nota penjualan dan rata-rata belanja' },
  products_sold: { label: 'Barang Terjual', desc: 'Total unit barang yang terjual' },
  estimated_profit: { label: 'Perkiraan Laba Kotor', desc: 'Estimasi selisih penjualan dan modal barang' },
  recorded_expenses: { label: 'Pengeluaran Tercatat', desc: 'Total biaya operasional yang sudah dicatat' },
  gross_profit: { label: 'Laba Kotor Toko', desc: 'Ringkasan laba kotor dan HPP' },
  ar_ap_summary: { label: 'Ringkasan Piutang & Hutang', desc: 'Pemantauan kasbon pelanggan dan tagihan supplier' },
  branch_trends: { label: 'Tren Penjualan Cabang', desc: 'Grafik tren penjualan 7 hari terakhir' },
  top_products: { label: 'Produk Terlaris', desc: 'Daftar 5 produk dengan penjualan tertinggi' },
  low_stock: { label: 'Stok Menipis', desc: 'Peringatan barang yang mendekati batas minimum' },
  export_report: { label: 'Ekspor Laporan', desc: 'Tombol cepat unduh laporan Excel/PDF' },
  daily_summary: { label: 'Ringkasan Harian', desc: 'Panel ringkasan tutup kasir harian' },
};

export const MyPreferencesScreen: React.FC<{ currentUser?: any }> = ({ currentUser }) => {
  const {
    showProductPhotos,
    setShowProductPhotos,
    catalogViewMode,
    setCatalogViewMode,
  } = usePosStore();

  const {
    config: experienceConfig,
    dashboard,
    userPreferences,
    isUpdating,
    updatePreferences,
    resetPreferences,
  } = useExperience();

  const user = currentUser || {
    name: 'Pengguna KTipen',
    email: 'user@ktipen.id',
    role: 'Kasir',
    store: 'Toko KTipen',
  };

  const userRole = normalizeUserRole(user?.role, user?.email);
  const unifiedNavItems = useMemo(
    () => getUnifiedNavigationItems(experienceConfig, userRole),
    [experienceConfig, userRole]
  );

  const fontScale = userPreferences?.font_scale ?? 'base';
  const isDarkMode = (userPreferences?.theme ?? 'light') === 'dark';
  const uiDensity = userPreferences?.ui_density ?? 'comfortable';
  const defaultTab = userPreferences?.effective_default_tab ?? '';
  const favoriteSet = useMemo(
    () => new Set<string>(userPreferences?.effective_favorite_menus ?? []),
    [userPreferences?.effective_favorite_menus]
  );

  const allowedWidgets = useMemo(() => dashboard?.widgets ?? [], [dashboard?.widgets]);
  const orderedWidgets = useMemo(() => {
    const order = userPreferences?.dashboard_widget_order ?? [];
    const result: string[] = [];
    for (const w of order) {
      if (allowedWidgets.includes(w) && !result.includes(w)) result.push(w);
    }
    for (const w of allowedWidgets) {
      if (!result.includes(w)) result.push(w);
    }
    return result;
  }, [allowedWidgets, userPreferences?.dashboard_widget_order]);

  const hiddenWidgetSet = useMemo(
    () => new Set<string>(userPreferences?.hidden_dashboard_widgets ?? []),
    [userPreferences?.hidden_dashboard_widgets]
  );

  const [prefToast, setPrefToast] = useState<string | null>(null);
  const [profileName, setProfileName] = useState<string>(() => user?.name || '');
  const [profilePhone, setProfilePhone] = useState<string>(() => user?.phone || '');
  const [isSavingProfile, setIsSavingProfile] = useState(false);
  const [isUploadingAvatar, setIsUploadingAvatar] = useState(false);
  const [profileMessage, setProfileMessage] = useState<{ text: string; type: 'success' | 'error' } | null>(null);
  const [oldPassword, setOldPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [passwordMessage, setPasswordMessage] = useState<{ text: string; type: 'success' | 'error' | 'info' } | null>(null);

  const handleAvatarUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setIsUploadingAvatar(true);
    setProfileMessage(null);
    try {
      await uploadMyProfileAvatar(file);
      setProfileMessage({ text: 'Foto profil berhasil diperbarui.', type: 'success' });
    } catch (err: any) {
      setProfileMessage({
        text: err?.response?.data?.message || err?.message || 'Gagal mengunggah foto profil.',
        type: 'error',
      });
    } finally {
      setIsUploadingAvatar(false);
      e.target.value = '';
    }
  };

  const handleSaveProfileInfo = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!profileName.trim() || isSavingProfile) return;
    setIsSavingProfile(true);
    setProfileMessage(null);
    try {
      const res: any = await apiClient.put('/auth/me', {
        name: profileName.trim(),
        phone: profilePhone.trim() || null,
      });
      const updatedUser = res?.data?.data?.user || res?.data?.user;
      updateCachedCurrentUser(
        updatedUser || { name: profileName.trim(), phone: profilePhone.trim() || null }
      );
      setProfileMessage({ text: 'Profil akun berhasil diperbarui.', type: 'success' });
    } catch (err: any) {
      setProfileMessage({
        text: err?.response?.data?.message || err?.message || 'Gagal memperbarui profil.',
        type: 'error',
      });
    } finally {
      setIsSavingProfile(false);
    }
  };

  const showPrefToast = (msg: string) => {
    setPrefToast(msg);
    setTimeout(() => setPrefToast(null), 2600);
  };

  const savePrefs = async (payload: Parameters<typeof updatePreferences>[0], successMsg: string) => {
    try {
      await updatePreferences(payload);
      showPrefToast(successMsg);
    } catch {
      showPrefToast('Gagal menyimpan preferensi.');
    }
  };

  const handleToggleFavoriteMenu = async (menuId: string) => {
    const current = [...(userPreferences?.favorite_menus ?? [])];
    const exists = current.includes(menuId);
    const next = exists ? current.filter((id) => id !== menuId) : [...current, menuId];
    await savePrefs(
      { favorite_menus: next },
      exists ? 'Menu dihapus dari Favorit.' : 'Menu ditambahkan ke Favorit.'
    );
  };

  const handleMoveMenu = async (index: number, direction: -1 | 1) => {
    const ids = unifiedNavItems.map((item) => item.id);
    const target = index + direction;
    if (target < 0 || target >= ids.length) return;
    const next = [...ids];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);
    await savePrefs({ menu_order: next }, 'Urutan menu diperbarui.');
  };

  const handleToggleWidget = async (widgetId: string) => {
    const current = [...(userPreferences?.hidden_dashboard_widgets ?? [])];
    const isHidden = current.includes(widgetId);
    const next = isHidden ? current.filter((w) => w !== widgetId) : [...current, widgetId];
    await savePrefs(
      { hidden_dashboard_widgets: next },
      isHidden ? 'Widget ditampilkan di Dashboard.' : 'Widget disembunyikan dari Dashboard.'
    );
  };

  const handleMoveWidget = async (index: number, direction: -1 | 1) => {
    const target = index + direction;
    if (target < 0 || target >= orderedWidgets.length) return;
    const next = [...orderedWidgets];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);
    await savePrefs({ dashboard_widget_order: next }, 'Urutan widget dashboard diperbarui.');
  };

  const handleResetAll = async () => {
    if (!window.confirm('Kembalikan seluruh preferensi pribadi (tampilan, menu favorit, dan dashboard) ke pengaturan awal?')) {
      return;
    }
    try {
      await resetPreferences();
      showPrefToast('Seluruh preferensi pribadi dikembalikan ke default.');
    } catch {
      showPrefToast('Gagal mereset preferensi.');
    }
  };

  const handlePasswordChange = (e: React.FormEvent) => {
    e.preventDefault();
    if (!oldPassword || !newPassword) {
      setPasswordMessage({ text: 'Mohon isi semua bidang kata sandi.', type: 'error' });
      return;
    }
    if (newPassword !== confirmPassword) {
      setPasswordMessage({ text: 'Konfirmasi kata sandi tidak cocok.', type: 'error' });
      return;
    }
    if (newPassword.length < 6) {
      setPasswordMessage({ text: 'Kata sandi minimal 6 karakter.', type: 'error' });
      return;
    }

    setPasswordMessage({
      text: 'Permintaan perubahan kata sandi telah dicatat. Hubungi Administrator Toko/Platform untuk verifikasi keamanan.',
      type: 'info',
    });
    setOldPassword('');
    setNewPassword('');
    setConfirmPassword('');
    setTimeout(() => setPasswordMessage(null), 5000);
  };

  const userInitial = (user.name || 'S').trim().charAt(0).toUpperCase();

  return (
    <div className="flex-1 overflow-y-auto p-4 sm:p-6 bg-slate-50">
      <div className="max-w-6xl mx-auto space-y-5">
        {/* Header */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-slate-200">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 flex items-center justify-center shrink-0">
              <SlidersHorizontal className="w-5 h-5 text-[#0D9488]" />
            </div>
            <div>
              <h1 className="text-lg sm:text-xl font-black text-slate-900 tracking-tight">
                Preferensi Saya
              </h1>
              <p className="text-xs text-slate-500 mt-0.5">
                Sesuaikan tampilan, menu favorit, dan dashboard pribadi Anda tanpa mengubah aturan toko.
              </p>
            </div>
          </div>
          <button
            type="button"
            disabled={isUpdating}
            onClick={handleResetAll}
            className="min-h-[44px] px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 inline-flex items-center justify-center gap-2 cursor-pointer shrink-0"
          >
            <RotateCcw className="w-4 h-4 text-slate-500" />
            <span>Reset Semua ke Default</span>
          </button>
        </div>

        {prefToast && (
          <div className="bg-teal-900 text-white px-4 py-2.5 rounded-2xl text-xs font-bold flex items-center gap-2 shadow-sm">
            <CheckCircle2 className="w-4 h-4 text-teal-300 shrink-0" />
            <span>{prefToast}</span>
          </div>
        )}

        {/* Profil Ringkas */}
        <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5">
          <div className="flex flex-col lg:flex-row lg:items-center gap-4">
            <div className="flex items-center gap-3 shrink-0 lg:pr-5 lg:border-r lg:border-slate-200">
              <div className="w-11 h-11 rounded-full bg-[#0D9488] text-white font-black text-base flex items-center justify-center shadow-xs">
                {userInitial}
              </div>
              <div>
                <div className="flex items-center gap-2">
                  <span className="text-sm font-extrabold text-slate-900">{user.name}</span>
                  <span className="text-[11px] font-bold px-2 py-0.5 bg-teal-100 text-teal-900 rounded-md">
                    {user.role || 'Staff'}
                  </span>
                </div>
                <span className="text-xs text-slate-500 block mt-0.5">{user.email}</span>
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 flex-1">
              <div className="px-3.5 py-2.5 bg-slate-50 rounded-xl border border-slate-200/80">
                <span className="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">
                  Toko Aktif
                </span>
                <span className="text-xs font-bold text-teal-800 mt-0.5 block truncate">
                  {experienceConfig?.tenant?.name || user.store || 'Toko KTipen'}
                </span>
              </div>
              <div className="px-3.5 py-2.5 bg-slate-50 rounded-xl border border-slate-200/80">
                <span className="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">
                  Catatan Hak Akses
                </span>
                <span className="text-[11px] font-medium text-slate-600 mt-0.5 block">
                  Preferensi tersimpan per akun &amp; toko. Mode toko dan izin akses dikelola oleh Pemilik/Admin.
                </span>
              </div>
            </div>
          </div>
        </div>

        {/* Main 2-Column Grid */}
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
          {/* Left Column: Tampilan Aplikasi + Navigasi & Menu Favorit */}
          <div className="lg:col-span-7 space-y-5">
            {/* 1. Tampilan Aplikasi */}
            <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
              <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                <h2 className="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2">
                  <span className="w-2.5 h-2.5 rounded-full bg-[#0D9488]" />
                  <span>Tampilan Aplikasi</span>
                </h2>
                <span className="text-[11px] font-semibold text-slate-400">Tersimpan ke akun</span>
              </div>

              {/* Foto Produk Kasir */}
              <div>
                <label className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                  <ImageIcon className="w-4 h-4 text-[#0D9488]" />
                  <span>Foto Produk di Layar Kasir</span>
                </label>
                <p className="text-[11px] text-slate-500 mt-0.5 mb-2">
                  Aktifkan untuk usaha makanan/minuman atau matikan agar daftar barang lebih cepat dipindai.
                </p>
                <div className="grid grid-cols-2 gap-2.5">
                  <button
                    type="button"
                    onClick={() => {
                      setShowProductPhotos(true);
                      savePrefs({ show_product_photos: true }, 'Foto produk diaktifkan.');
                    }}
                    className={`min-h-[44px] py-2 px-3 text-xs font-bold rounded-xl border flex items-center justify-center gap-2 cursor-pointer ${
                      showProductPhotos
                        ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    <ImageIcon className="w-4 h-4 text-[#0D9488] shrink-0" />
                    <span>Tampilkan Foto</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setShowProductPhotos(false);
                      savePrefs({ show_product_photos: false }, 'Tampilan kasir tanpa foto.');
                    }}
                    className={`min-h-[44px] py-2 px-3 text-xs font-bold rounded-xl border flex items-center justify-center gap-2 cursor-pointer ${
                      !showProductPhotos
                        ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    <EyeOff className="w-4 h-4 text-slate-500 shrink-0" />
                    <span>Tanpa Foto</span>
                  </button>
                </div>
              </div>

              {/* Mode Daftar Barang */}
              <div className="pt-3 border-t border-slate-100">
                <label className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                  <LayoutGrid className="w-4 h-4 text-[#0D9488]" />
                  <span>Tampilan Katalog Kasir</span>
                </label>
                <div className="grid grid-cols-2 gap-2.5 mt-2">
                  <button
                    type="button"
                    onClick={() => {
                      setCatalogViewMode('card');
                      savePrefs({ catalog_view_mode: 'card' }, 'Katalog diatur ke Kartu Visual.');
                    }}
                    className={`min-h-[44px] py-2 px-3 text-xs font-bold rounded-xl border flex items-center justify-center gap-2 cursor-pointer ${
                      catalogViewMode === 'card'
                        ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    <LayoutGrid className="w-4 h-4 text-[#0D9488] shrink-0" />
                    <span>Kartu Visual</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setCatalogViewMode('list');
                      savePrefs({ catalog_view_mode: 'list' }, 'Katalog diatur ke Detail Daftar.');
                    }}
                    className={`min-h-[44px] py-2 px-3 text-xs font-bold rounded-xl border flex items-center justify-center gap-2 cursor-pointer ${
                      catalogViewMode === 'list'
                        ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    <List className="w-4 h-4 text-[#0D9488] shrink-0" />
                    <span>Detail Daftar</span>
                  </button>
                </div>
              </div>

              {/* Ukuran Tulisan & Kepadatan */}
              <div className="pt-3 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="text-xs font-bold text-slate-800 mb-2 flex items-center gap-1.5">
                    <Type className="w-4 h-4 text-slate-500" />
                    <span>Ukuran Tulisan</span>
                  </label>
                  <div className="grid grid-cols-3 gap-2">
                    {[
                      { id: 'sm', label: 'Kecil' },
                      { id: 'base', label: 'Normal' },
                      { id: 'lg', label: 'Besar' },
                    ].map((item) => (
                      <button
                        key={item.id}
                        type="button"
                        onClick={() => savePrefs({ font_scale: item.id as any }, `Ukuran tulisan: ${item.label}.`)}
                        className={`min-h-[42px] py-2 px-2 text-xs font-bold rounded-xl border text-center cursor-pointer ${
                          fontScale === item.id
                            ? 'bg-teal-50 border-[#0D9488] text-teal-900 font-extrabold shadow-xs'
                            : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                        }`}
                      >
                        {item.label}
                      </button>
                    ))}
                  </div>
                </div>

                <div>
                  <label className="text-xs font-bold text-slate-800 mb-2 flex items-center gap-1.5">
                    <SlidersHorizontal className="w-4 h-4 text-slate-500" />
                    <span>Kepadatan Tampilan</span>
                  </label>
                  <div className="grid grid-cols-2 gap-2">
                    {[
                      { id: 'comfortable', label: 'Nyaman' },
                      { id: 'compact', label: 'Ringkas' },
                    ].map((item) => (
                      <button
                        key={item.id}
                        type="button"
                        onClick={() => savePrefs({ ui_density: item.id as any }, `Kepadatan tampilan: ${item.label}.`)}
                        className={`min-h-[42px] py-2 px-2 text-xs font-bold rounded-xl border text-center cursor-pointer ${
                          uiDensity === item.id
                            ? 'bg-teal-50 border-[#0D9488] text-teal-900 font-extrabold shadow-xs'
                            : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                        }`}
                      >
                        {item.label}
                      </button>
                    ))}
                  </div>
                </div>
              </div>

              {/* Tema Terang / Gelap */}
              <div className="pt-3 border-t border-slate-100">
                <label className="text-xs font-bold text-slate-800 mb-2 flex items-center gap-1.5">
                  {isDarkMode ? <Moon className="w-4 h-4 text-slate-500" /> : <Sun className="w-4 h-4 text-slate-500" />}
                  <span>Tema Layar</span>
                </label>
                <div className="grid grid-cols-2 gap-2.5">
                  <button
                    type="button"
                    onClick={() => savePrefs({ theme: 'light' }, 'Tema diatur ke Mode Terang.')}
                    className={`min-h-[42px] py-2 px-3 text-xs font-bold rounded-xl border flex items-center justify-center gap-2 cursor-pointer ${
                      !isDarkMode
                        ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    <Sun className="w-4 h-4 text-amber-500 shrink-0" />
                    <span>Mode Terang</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => savePrefs({ theme: 'dark' }, 'Tema diatur ke Mode Gelap.')}
                    className={`min-h-[42px] py-2 px-3 text-xs font-bold rounded-xl border flex items-center justify-center gap-2 cursor-pointer ${
                      isDarkMode
                        ? 'bg-slate-900 border-slate-700 text-white shadow-xs'
                        : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                    }`}
                  >
                    <Moon className="w-4 h-4 text-indigo-400 shrink-0" />
                    <span>Mode Gelap</span>
                  </button>
                </div>
              </div>
            </div>

            {/* 2. Navigasi & Menu Favorit */}
            <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <div>
                  <h2 className="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2">
                    <Compass className="w-4 h-4 text-[#0D9488]" />
                    <span>Navigasi &amp; Menu Favorit</span>
                  </h2>
                  <p className="text-[11px] text-slate-500 mt-0.5">
                    Tandai menu favorit dan atur urutan menu sesuai kebiasaan kerja Anda.
                  </p>
                </div>
                <button
                  type="button"
                  disabled={isUpdating}
                  onClick={() => savePrefs({ favorite_menus: [], menu_order: [], default_tab: null }, 'Urutan & favorit menu dikembalikan ke default.')}
                  className="text-xs font-bold text-[#0D9488] hover:text-[#0F766E] cursor-pointer"
                >
                  Reset Menu
                </button>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-800 mb-1.5">Halaman Awal Saat Masuk</label>
                <select
                  value={defaultTab}
                  disabled={isUpdating}
                  onChange={(e) => savePrefs({ default_tab: e.target.value || null }, 'Halaman awal diperbarui.')}
                  className="w-full min-h-[42px] px-3 py-2 border border-slate-300 rounded-xl bg-white text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0D9488]"
                >
                  <option value="">Default Sistem (Kasir)</option>
                  {unifiedNavItems.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="divide-y divide-slate-100 border border-slate-200 rounded-2xl overflow-hidden">
                {unifiedNavItems.map((item, idx) => {
                  const isFav = favoriteSet.has(item.id);
                  const Icon = item.IconComponent;
                  return (
                    <div key={item.id} className="flex items-center justify-between gap-2 px-3.5 py-2.5 bg-white">
                      <div className="flex items-center gap-2.5 min-w-0">
                        <Icon className="w-4 h-4 text-[#0D9488] shrink-0" />
                        <span className="text-xs font-bold text-slate-800 truncate">{item.label}</span>
                      </div>
                      <div className="flex items-center gap-1 shrink-0">
                        <button
                          type="button"
                          disabled={isUpdating}
                          onClick={() => handleToggleFavoriteMenu(item.id)}
                          aria-label={`Favoritkan ${item.label}`}
                          className={`min-h-[38px] min-w-[38px] rounded-xl flex items-center justify-center border cursor-pointer ${
                            isFav
                              ? 'bg-amber-50 border-amber-300 text-amber-600'
                              : 'bg-slate-50 border-slate-200 text-slate-400 hover:text-amber-500'
                          }`}
                        >
                          <Star className={`w-4 h-4 ${isFav ? 'fill-amber-400' : ''}`} />
                        </button>
                        <button
                          type="button"
                          disabled={isUpdating || idx === 0}
                          onClick={() => handleMoveMenu(idx, -1)}
                          aria-label={`Naikkan ${item.label}`}
                          className="min-h-[38px] min-w-[38px] rounded-xl bg-slate-50 border border-slate-200 text-slate-600 hover:bg-slate-100 disabled:opacity-40 flex items-center justify-center cursor-pointer"
                        >
                          <ArrowUp className="w-3.5 h-3.5" />
                        </button>
                        <button
                          type="button"
                          disabled={isUpdating || idx === unifiedNavItems.length - 1}
                          onClick={() => handleMoveMenu(idx, 1)}
                          aria-label={`Turunkan ${item.label}`}
                          className="min-h-[38px] min-w-[38px] rounded-xl bg-slate-50 border border-slate-200 text-slate-600 hover:bg-slate-100 disabled:opacity-40 flex items-center justify-center cursor-pointer"
                        >
                          <ArrowDown className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          </div>

          {/* Right Column: Dashboard & Keamanan */}
          <div className="lg:col-span-5 space-y-5">
            {/* 3. Personalisasi Dashboard */}
            <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
              <div className="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <div>
                  <h2 className="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2">
                    <BarChart3 className="w-4 h-4 text-[#0D9488]" />
                    <span>Dashboard</span>
                  </h2>
                  <p className="text-[11px] text-slate-500 mt-0.5">
                    Pilih dan urutkan ringkasan yang ingin Anda lihat di Beranda.
                  </p>
                </div>
                <button
                  type="button"
                  disabled={isUpdating}
                  onClick={() => savePrefs({ hidden_dashboard_widgets: [], dashboard_widget_order: [] }, 'Tampilan dashboard dikembalikan ke default.')}
                  className="text-xs font-bold text-[#0D9488] hover:text-[#0F766E] cursor-pointer shrink-0"
                >
                  Reset Dashboard
                </button>
              </div>

              {orderedWidgets.length === 0 ? (
                <p className="text-xs text-slate-400 text-center py-4">
                  Widget dashboard tidak tersedia untuk akun Anda.
                </p>
              ) : (
                <div className="divide-y divide-slate-100 border border-slate-200 rounded-2xl overflow-hidden">
                  {orderedWidgets.map((widgetId, idx) => {
                    const meta = WIDGET_LABELS[widgetId] || { label: widgetId, desc: '' };
                    const isHidden = hiddenWidgetSet.has(widgetId);
                    return (
                      <div key={widgetId} className="flex items-center justify-between gap-2 px-3.5 py-2.5 bg-white">
                        <div className="min-w-0">
                          <div className={`text-xs font-bold truncate ${isHidden ? 'text-slate-400 line-through' : 'text-slate-800'}`}>
                            {meta.label}
                          </div>
                          {meta.desc && (
                            <div className="text-[11px] text-slate-400 truncate">{meta.desc}</div>
                          )}
                        </div>
                        <div className="flex items-center gap-1 shrink-0">
                          <button
                            type="button"
                            disabled={isUpdating}
                            onClick={() => handleToggleWidget(widgetId)}
                            className={`min-h-[36px] px-2.5 rounded-xl text-[11px] font-bold border inline-flex items-center gap-1 cursor-pointer ${
                              !isHidden
                                ? 'bg-teal-50 border-teal-200 text-[#0F766E]'
                                : 'bg-slate-50 border-slate-200 text-slate-500'
                            }`}
                          >
                            {!isHidden ? <Eye className="w-3.5 h-3.5" /> : <EyeOff className="w-3.5 h-3.5" />}
                            <span>{!isHidden ? 'Tampil' : 'Sembunyi'}</span>
                          </button>
                          <button
                            type="button"
                            disabled={isUpdating || idx === 0}
                            onClick={() => handleMoveWidget(idx, -1)}
                            aria-label={`Naikkan ${meta.label}`}
                            className="min-h-[36px] min-w-[36px] rounded-xl bg-slate-50 border border-slate-200 text-slate-600 hover:bg-slate-100 disabled:opacity-40 flex items-center justify-center cursor-pointer"
                          >
                            <ArrowUp className="w-3.5 h-3.5" />
                          </button>
                          <button
                            type="button"
                            disabled={isUpdating || idx === orderedWidgets.length - 1}
                            onClick={() => handleMoveWidget(idx, 1)}
                            aria-label={`Turunkan ${meta.label}`}
                            className="min-h-[36px] min-w-[36px] rounded-xl bg-slate-50 border border-slate-200 text-slate-600 hover:bg-slate-100 disabled:opacity-40 flex items-center justify-center cursor-pointer"
                          >
                            <ArrowDown className="w-3.5 h-3.5" />
                          </button>
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>

            {/* 4. Foto & Profil Akun + Keamanan */}
            <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
              <div className="pb-3 border-b border-slate-100">
                <h2 className="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2">
                  <span className="w-2.5 h-2.5 rounded-full bg-[#0D9488]" />
                  <span>Foto &amp; Profil Akun</span>
                </h2>
              </div>

              <div className="flex items-center gap-3.5">
                <div className="w-16 h-16 rounded-full bg-teal-50 border-2 border-teal-200 overflow-hidden flex items-center justify-center shrink-0">
                  {user?.avatar_url ? (
                    <img
                      src={user.avatar_url}
                      alt={user?.name || 'Profil'}
                      className="w-full h-full object-cover"
                    />
                  ) : (
                    <UserIcon className="w-7 h-7 text-[#0D9488]" />
                  )}
                </div>
                <div className="flex-1 min-w-0 space-y-1.5">
                  <p className="text-xs font-bold text-slate-800 truncate">{user?.name}</p>
                  <label className="min-h-[36px] px-3 py-1.5 rounded-xl bg-teal-50 border border-teal-200 text-xs font-bold text-[#0F766E] inline-flex items-center gap-1.5 cursor-pointer hover:bg-teal-100 transition-colors">
                    <Camera className="w-3.5 h-3.5" />
                    <span>
                      {isUploadingAvatar
                        ? 'Mengunggah...'
                        : user?.avatar_url
                        ? 'Ganti Foto Profil'
                        : 'Tambah Foto Profil'}
                    </span>
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      className="hidden"
                      disabled={isUploadingAvatar}
                      onChange={handleAvatarUpload}
                    />
                  </label>
                </div>
              </div>

              <form onSubmit={handleSaveProfileInfo} className="space-y-2.5">
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-2.5">
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap</label>
                    <input
                      type="text"
                      required
                      value={profileName}
                      onChange={(e) => setProfileName(e.target.value)}
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-[#0D9488] focus:border-[#0D9488] outline-none"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">No. HP</label>
                    <input
                      type="tel"
                      value={profilePhone}
                      onChange={(e) => setProfilePhone(e.target.value)}
                      placeholder="08xxxxxxxxxx"
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs tabular-nums focus:ring-2 focus:ring-[#0D9488] focus:border-[#0D9488] outline-none"
                    />
                  </div>
                </div>
                {profileMessage && (
                  <div
                    className={`p-2.5 rounded-xl text-xs font-bold border ${
                      profileMessage.type === 'success'
                        ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                        : 'bg-rose-50 border-rose-200 text-rose-600'
                    }`}
                  >
                    {profileMessage.text}
                  </div>
                )}
                <button
                  type="submit"
                  disabled={isSavingProfile}
                  className="w-full min-h-[42px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold transition-colors cursor-pointer disabled:opacity-60"
                >
                  {isSavingProfile ? 'Menyimpan...' : 'Simpan Profil'}
                </button>
              </form>

              <div className="pt-3 border-t border-slate-100">
                <h2 className="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2">
                  <span className="w-2.5 h-2.5 rounded-full bg-rose-500" />
                  <span>Preferensi Lainnya &amp; Keamanan</span>
                </h2>
              </div>

              <form onSubmit={handlePasswordChange} className="space-y-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Lama</label>
                  <input
                    type="password"
                    value={oldPassword}
                    onChange={(e) => setOldPassword(e.target.value)}
                    className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:border-[#0D9488] outline-none"
                    placeholder="Masukkan kata sandi lama"
                  />
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-3">
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Baru</label>
                    <input
                      type="password"
                      value={newPassword}
                      onChange={(e) => setNewPassword(e.target.value)}
                      className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:border-[#0D9488] outline-none"
                      placeholder="Minimal 6 karakter"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Konfirmasi Kata Sandi Baru</label>
                    <input
                      type="password"
                      value={confirmPassword}
                      onChange={(e) => setConfirmPassword(e.target.value)}
                      className="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:border-[#0D9488] outline-none"
                      placeholder="Ulangi kata sandi baru"
                    />
                  </div>
                </div>

                {passwordMessage && (
                  <div
                    className={`p-2.5 rounded-xl text-xs font-bold border ${
                      passwordMessage.type === 'success'
                        ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                        : passwordMessage.type === 'info'
                        ? 'bg-blue-50 border-blue-200 text-blue-700'
                        : 'bg-rose-50 border-rose-200 text-rose-600'
                    }`}
                  >
                    {passwordMessage.text}
                  </div>
                )}

                <button
                  type="submit"
                  className="w-full min-h-[44px] px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold flex items-center justify-center gap-2 shadow-xs transition-colors cursor-pointer"
                >
                  <KeyRound className="w-4 h-4 text-teal-400 shrink-0" />
                  <span>Simpan Kata Sandi Baru</span>
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};
