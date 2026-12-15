# PANDUAN PERBAIKAN UI/UX SALAMPOS BERTAHAP

| Item | Keterangan |
|---|---|
| Nomor dokumen | `FIX-SALAMPOS-UIUX-001` |
| Versi | 1.0 |
| Tanggal | 25 November 2026 |
| Status | Final — rencana eksekusi |
| Dokumen acuan | `Laporan_Audit_UIUX_SalamPOS_2026.md` |
| Cakupan | Frontend React/TypeScript, design system, alur POS, navigasi, aksesibilitas, responsivitas, PWA |
| Estimasi total | 6–8 minggu dengan 1 desainer, 2 frontend, 1 QA |
| Prinsip utama | Perbaiki kepercayaan dan fondasi sebelum mempercantik layar |

---

## 1. Tujuan dan Prinsip

Panduan ini menerjemahkan 65 temuan audit menjadi urutan pekerjaan yang dapat dieksekusi, diverifikasi, dan dirilis tanpa merusak alur bisnis yang sudah ada.

### 1.1 Tujuan

1. Menghilangkan UI yang menampilkan data/status palsu.
2. Membangun fondasi visual yang konsisten dan dapat dipakai ulang.
3. Menjamin alur transaksi POS aman secara ergonomi dan finansial.
4. Memenuhi WCAG 2.2 AA untuk alur kritis.
5. Menyiapkan PWA dan mobile shell yang benar-benar dapat dipakai.
6. Menjaga perubahan tetap kecil, terukur, dan dapat diuji.

### 1.2 Prinsip eksekusi

| Prinsip | Arti dalam praktik |
|---|---|
| **Truth before beauty** | Hapus/tandai data demo sebelum mengubah warna atau animasi |
| **Foundation before screens** | Token dan primitives lebih dulu; layar baru tidak boleh membuat tombol/input sendiri |
| **Trust is a feature** | Tidak ada “sukses” tanpa respons server yang valid |
| **Accessibility is done** | Keyboard, label, kontras, dan focus state adalah acceptance criteria, bukan backlog |
| **Small reversible changes** | Satu PR = satu tema; hindari refactor 20 layar sekaligus |
| **Measure, don’t guess** | Gunakan kontras terukur, task completion, dan error rate |
| **No orphan components** | Setiap komponen baru harus dipakai minimal di dua tempat atau punya alasan kuat |
| **Backend contract first** | Perbaikan UI yang bergantung data nyata menunggu kontrak API disepakati |

### 1.3 Bukan tujuan

- Redesign total identitas brand; teal dan Plus Jakarta Sans dipertahankan.
- Migrasi framework atau mengganti Zustand/React Query.
- Menambah fitur baru sebelum fondasi dan kepercayaan transaksi diperbaiki.
- Menghapus layar yang belum selesai tanpa keputusan produk.

---

## 2. Definisi Selesai (Definition of Done)

### 2.1 DoD global untuk setiap PR UI

- [ ] `npm run build` lulus di `frontend/`.
- [ ] Tidak ada error TypeScript baru.
- [ ] Tidak ada `console.log`, `alert()`, atau `confirm()` baru.
- [ ] Tidak ada kelas Tailwind yang tidak valid (`shadow-xs`, `shadow-2xs`, `backdrop-blur-xs`, `bottom-18`, `py-0.2`).
- [ ] Tidak ada hardcoded ID, nama kasir, nama toko, atau nominal finansial.
- [ ] Semua state data ditangani: loading, error, empty, success.
- [ ] Semua aksi destruktif memakai `ConfirmDialog`.
- [ ] Semua input memiliki label, `name`, dan `autoComplete` yang sesuai.
- [ ] Semua tombol/link memiliki focus state yang terlihat.
- [ ] Kontras teks ≥4,5:1; teks besar ≥3:1; komponen non-teks ≥3:1.
- [ ] Diuji pada 375px, 768px, dan 1440px.
- [ ] Diuji dengan keyboard: Tab, Shift+Tab, Enter, Space, Escape.
- [ ] Tidak ada overflow horizontal yang tidak disengaja.
- [ ] Screenshot before/after dilampirkan di PR untuk perubahan visual.

### 2.2 DoD untuk alur transaksi

- [ ] Tidak ada status sukses jika request gagal.
- [ ] Nominal uang memakai integer (minor unit) dan `tabular-nums`.
- [ ] Pajak memiliki satu kebijakan yang eksplisit: inklusif atau eksklusif.
- [ ] Subtotal, diskon, pajak, dan total dapat direkonsiliasi.
- [ ] Shift aktif wajib ada sebelum checkout.
- [ ] Semua default finansial kosong dan wajib diisi.
- [ ] Struk memakai identitas tenant/branch yang aktif.
- [ ] Antrean offline memiliki status yang dapat dilihat dan diaudit.

### 2.3 DoD untuk aksesibilitas

- [ ] Modal: `role="dialog"`/`<dialog>`, `aria-modal`, `aria-labelledby`, focus trap, Escape, restore focus.
- [ ] Form: `label` terhubung `htmlFor`/`id`; error memakai `aria-describedby` dan `aria-invalid`.
- [ ] Navigasi utama dapat dijangkau keyboard; ada skip link.
- [ ] Target sentuh minimal 24×24px (WCAG 2.5.8); target kasir 44–48px.
- [ ] `prefers-reduced-motion` dihormati.
- [ ] Tidak ada informasi yang disampaikan hanya dengan warna.
- [ ] Uji dengan 200% zoom dan lebar 320px.

---

## 3. Roadmap Ringkas

```
Fase 0  Stabilisasi & quick wins             3–4 hari
   ↓
Fase 1  Design system foundation             1 minggu
   ↓
Fase 2  Information architecture & shell     1 minggu
   ↓
Fase 3  POS transaction trust                1–2 minggu
   ↓
Fase 4  Dashboard & data modules             1–2 minggu
   ↓
Fase 5  A11y, mobile, PWA, performance, UAT  1–2 minggu
```

| Fase | Fokus | Exit criteria | Dependensi |
|---|---|---|---|
| 0 | Kontras, tipografi kritis, kelas mati, modal, data palsu, PWA, touch target | Tidak ada pelanggaran kontras kritis; tidak ada demo data di alur nyata; PWA install | Tidak ada |
| 1 | Token, primitives, tipografi, form, table, modal, toast | Semua layar baru memakai primitives; token tunggal | Fase 0 |
| 2 | Routing, role-based nav, header, sidebar, bottom nav, page header | Semua modul punya URL; menu sesuai peran | Fase 1 |
| 3 | Katalog, keranjang, diskon, shift, pembayaran, struk, offline | Tidak ada sukses palsu; transaksi dapat direkonsiliasi | Fase 1; backend POS |
| 4 | Dashboard, katalog CRUD, DataTable, platform console | Data chart/filter nyata; tabel siap data besar | Fase 3; backend reporting |
| 5 | WCAG, mobile, PWA offline, performa, motion, UAT | Lolos gate a11y; UAT kasir; Lighthouse PWA | Fase 0–4 |

**Catatan:** Fase 1 dan 2 boleh tumpang tindih terbatas jika desainer sudah menetapkan token dan route map. Fase 3 tidak boleh dimulai sebelum kontrak data transaksi disepakati.

---

## 4. Fase 0 — Stabilisasi & Quick Wins

**Tujuan:** menghentikan kerusakan kepercayaan dan kegagalan aksesibilitas yang paling terlihat, tanpa menunggu redesign.

### 4.1 Daftar pekerjaan

| ID | Tugas | Temuan terkait | Estimasi | Acceptance criteria |
|---|---|---|---:|---|
| `FIX-001` | Tambahkan quality scripts: lint, typecheck, test runner, dan aturan grep kelas terlarang | Semua | 0,5 hari | `npm run lint`, `npm run typecheck`, `npm run test` tersedia dan lulus |
| `FIX-002` | Ganti warna primer teks/fill ke `#0F766E`; ganti `slate-400` teks ke `slate-600` | FND-01, FND-04, A11Y-06 | 1 hari | Semua pasangan teks utama ≥4,5:1; tombol utama ≥4,5:1 |
| `FIX-003` | Terapkan type floor: body 14px, input 16px, caption 12px; hapus 9/10px | FND-02 | 1 hari | Tidak ada teks <12px; input 16px; hierarchy terlihat |
| `FIX-004` | Ganti kelas Tailwind mati; definisikan atau hapus animasi | FND-07, FND-12 | 0,5 hari | 0 `shadow-xs`, `shadow-2xs`, `backdrop-blur-xs`; animasi berjalan |
| `FIX-005` | Buat `Modal`/`ConfirmDialog` primitive; migrasikan login, pembayaran, shift, diskon | A11Y-03, A11Y-02 | 1 hari | Focus trap, Escape, restore focus, `aria-labelledby`; tidak ada modal `<div>` di alur kritis |
| `FIX-006` | Hapus kredensial prefill dan tombol demo Super Admin dari build produksi | AUTH-01, COPY-04 | 0,5 hari | Login kosong; demo hanya dengan `VITE_DEMO_MODE=true` dan banner |
| `FIX-007` | Hapus fallback produk/KPI dan status offline palsu; tambahkan empty/error state | POS-01, DATA-02, POS-16 | 1 hari | Tidak ada data demo di alur nyata; error tidak membuka struk sukses |
| `FIX-008` | Perbaiki favicon, manifest link, ikon 192/512, dan precache service worker | AUTH-05 | 0,5 hari | Lighthouse PWA installable; tidak ada 404 aset; SW aktif |
| `FIX-009` | Naikkan target sentuh POS: stepper, trash, quick cash, close | POS-05, POS-10, A11Y-05 | 0,5 hari | Semua aksi kasir ≥44px; tidak ada target <24px |
| `FIX-010` | Kosongkan default finansial; konfirmasi tutup shift; hapus placeholder PIN | POS-14, POS-15, POS-08 | 1 hari | Nominal wajib diisi; tutup shift menampilkan ringkasan; tidak ada PIN di placeholder |
| `FIX-011` | Hapus `select-none` root; tambahkan `:focus-visible` global | A11Y-02, A11Y-07 | 0,5 hari | Semua elemen interaktif punya focus ring; teks bisa diseleksi |
| `FIX-012` | Audit copy palsu: “12 transaksi offline”, “203 tabel”, “Dokumen Induk” | COPY-01, COPY-04, DATA-08 | 0,5 hari | Tidak ada status internal palsu di UI |

**Total:** ±9,5 person-days; dengan 2 frontend + 1 desainer dapat selesai **3–4 hari kerja**.

### 4.2 Urutan eksekusi Fase 0

1. `FIX-002` dan `FIX-003` bersamaan; ini memberi dampak visual terbesar.
2. `FIX-005` modal; dibutuhkan oleh `FIX-006`, `FIX-010`, dan `FIX-007`.
3. `FIX-007` menghapus data palsu; berkoordinasi dengan backend untuk state yang benar.
4. `FIX-008` PWA dan `FIX-011` focus dapat berjalan paralel.
5. `FIX-009` dan `FIX-010` terakhir, lalu uji alur kasir end-to-end.

### 4.3 Gate Fase 0

- [ ] 0 pelanggaran kontras pada teks utama di POS, login, dan tabel.
- [ ] 0 `alert()`/`confirm()` di alur kritis.
- [ ] 0 data demo di alur produksi.
- [ ] 0 tombol aksi kasir <44px.
- [ ] Modal kritis dapat ditutup dengan Escape dan fokus kembali ke pemicu.
- [ ] PWA lolos install prompt di Chrome Android.
- [ ] `npm run build` lulus.

---

## 5. Fase 1 — Design System Foundation

**Tujuan:** menciptakan satu bahasa visual dan komponen yang dapat dipakai ulang, sehingga perbaikan berikutnya tidak lagi dilakukan per layar.

### 5.1 Deliverable

1. `frontend/src/styles/tokens.css` — token warna, tipografi, spacing, radius, elevasi, motion.
2. `frontend/tailwind.config.js` — mapping token ke utility Tailwind.
3. `frontend/src/components/ui/` — primitives.
4. `frontend/src/components/ui/index.ts` — barrel export.
5. Halaman demo internal (`/dev/ui`) untuk visual check.
6. Dokumentasi singkat pemakaian di `frontend/src/components/ui/README.md`.

### 5.2 Token warna yang disarankan

| Token | Nilai | Pemakaian | Catatan kontras |
|---|---|---|---|
| `--canvas` | `#F8FAFC` | Background aplikasi | — |
| `--surface` | `#FFFFFF` | Kartu, modal, tabel | — |
| `--ink` | `#0F172A` | Teks utama | ±16:1 di putih |
| `--ink-muted` | `#475569` | Teks sekunder | ±7:1 di putih |
| `--ink-subtle` | `#64748B` | Metadata | ±4,8:1; hanya teks ≥12px |
| `--line` | `#E2E8F0` | Border | Non-teks; pastikan 3:1 bila bermakna |
| `--primary` | `#0F766E` | Tombol utama, link | 5,47:1 dengan putih |
| `--primary-hover` | `#115E59` | Hover/pressed | Lebih gelap |
| `--primary-soft` | `#CCFBF1` | Highlight | Gunakan teks `--primary-soft-ink` |
| `--primary-soft-ink` | `#115E59` | Teks di highlight | Uji ≥4,5:1 |
| `--success` | `#047857` | Status sukses | Teks putih di atasnya harus diuji |
| `--success-soft` | `#ECFDF5` | Background sukses | — |
| `--warning` | `#B45309` | Peringatan | Jangan pakai sebagai teks 12px tanpa uji |
| `--warning-soft` | `#FFFBEB` | Background peringatan | — |
| `--danger` | `#B91C1C` | Error/destruktif | Uji dengan putih |
| `--danger-soft` | `#FEF2F2` | Background error | — |
| `--info` | `#1D4ED8` | Informasi | Uji dengan putih |
| `--info-soft` | `#EFF6FF` | Background info | — |
| `--focus` | `#0F766E` | Focus ring | 3:1 terhadap permukaan |

**Aturan:** `#0D9488` boleh tetap menjadi warna brand untuk grafik/ikon non-teks, tetapi **bukan** untuk teks normal atau tombol berteks putih. Jika ingin mempertahankannya sebagai primary, naikkan berat/ukuran teks atau ubah latar; secara praktis, `#0F766E` lebih aman.

### 5.3 Skala tipografi

| Token | Ukuran / line-height | Weight | Pemakaian |
|---|---|---|---:|
| `display` | 32 / 40 | 700 | Angka utama dashboard, total besar |
| `h1` | 28 / 36 | 700 | Judul halaman |
| `h2` | 24 / 32 | 600 | Judul seksi |
| `h3` | 20 / 28 | 600 | Judul kartu/modal |
| `body` | 14 / 22 | 400 | Teks umum, tabel |
| `body-sm` | 13 / 20 | 400 | Tabel padat, helper |
| `caption` | 12 / 16 | 500 | Metadata, label kecil |
| `input` | 16 / 24 | 400 | Semua input (mencegah iOS zoom) |
| `numeric-xl` | 28 / 32 | 700 | Total transaksi, `tabular-nums` |
| `numeric-md` | 20 / 28 | 600 | Harga, subtotal, `tabular-nums` |

**Larangan:** `text-[9px]`, `text-[10px]`, `text-[11px]` untuk informasi penting. Weight 900 tidak dimuat; gunakan 700/800 atau tambahkan face 900 secara sengaja.

### 5.4 Spacing, radius, elevasi

| Skala | Nilai | Pemakaian |
|---|---|---|
| Spacing | 4, 8, 12, 16, 24, 32, 48, 64 | Grid 4px; kartu 16/24; section 32/48 |
| Radius | 8 (small), 12 (control), 16 (card/modal), full (pill) | Kartu maksimum 16px; hindari 24px |
| Elevasi | `shadow-1` 0 1 2; `shadow-2` 0 4 12; `shadow-3` 0 12 32 | Jangan gabung border 1px + shadow blur ≥16px sebagai dekorasi |
| Z-index | dropdown 10, sticky 20, backdrop 40, modal 50, toast 60, tooltip 70 | Buat konstanta; jangan 999/9999 |

### 5.5 Komponen primitif

| Komponen | Varian/ukuran | State wajib | A11y wajib |
|---|---|---|---|
| `Button` | primary, secondary, ghost, danger; sm/md/lg/icon | default, hover, active, focus, disabled, loading | `<button>`, focus ring, spinner `aria-hidden`, label saat loading |
| `IconButton` | 40/44/48 | sama | `aria-label` wajib |
| `Input` | text, number, password, search | default, focus, error, disabled, readOnly | label, `name`, `autoComplete`, error `aria-describedby` |
| `Select` | native/custom | default, focus, error, disabled | label, keyboard, jangan custom tanpa alasan |
| `Textarea` | 3–5 baris | default, focus, error | label, resize |
| `Checkbox`/`Radio` | — | default, checked, focus, error | label klik area, keyboard |
| `Modal` | sm 400, md 560, lg 720 | open/close, loading | `<dialog>`/focus trap, ESC, restore focus |
| `ConfirmDialog` | danger/normal | idle, loading | judul, konsekuensi, tombol eksplisit |
| `Toast` | success/error/info/warning | enter/exit, dismiss | `role="status"`/`alert`, tidak menutupi aksi |
| `InlineError` | — | — | teks + ikon, `aria-live` bila dinamis |
| `Badge` | neutral/success/warning/danger/info | — | jangan hanya warna; sediakan teks |
| `Tabs` | underline/pill | active, focus | `role="tablist"`, panah, `aria-selected` |
| `DataTable` | compact/comfortable | loading, empty, error, sorted | header scope, caption, pagination |
| `PageHeader` | — | — | satu `h1`, aksi utama jelas |
| `EmptyState` | — | — | teks kontras, aksi pemulihan |
| `ErrorState` | — | — | pesan + retry |
| `Skeleton` | text/card/table | — | `aria-hidden`, `aria-busy` pada container |

### 5.6 Contoh token CSS

```css
/* frontend/src/styles/tokens.css */
:root {
  color-scheme: light;

  --canvas: #f8fafc;
  --surface: #ffffff;
  --ink: #0f172a;
  --ink-muted: #475569;
  --ink-subtle: #64748b;
  --line: #e2e8f0;

  --primary: #0f766e;
  --primary-hover: #115e59;
  --primary-soft: #ccfbf1;
  --primary-soft-ink: #115e59;

  --success: #047857;
  --success-soft: #ecfdf5;
  --warning: #b45309;
  --warning-soft: #fffbeb;
  --danger: #b91c1c;
  --danger-soft: #fef2f2;
  --info: #1d4ed8;
  --info-soft: #eff6ff;
  --focus: #0f766e;

  --radius-sm: 8px;
  --radius-md: 12px;
  --radius-lg: 16px;

  --shadow-1: 0 1px 2px rgb(15 23 42 / 0.06);
  --shadow-2: 0 4px 12px rgb(15 23 42 / 0.08);
  --shadow-3: 0 12px 32px rgb(15 23 42 / 0.12);
}
```

```js
// frontend/tailwind.config.js — bagian extend
colors: {
  canvas: 'var(--canvas)',
  surface: 'var(--surface)',
  ink: {
    DEFAULT: 'var(--ink)',
    muted: 'var(--ink-muted)',
    subtle: 'var(--ink-subtle)',
  },
  line: 'var(--line)',
  primary: {
    DEFAULT: 'var(--primary)',
    hover: 'var(--primary-hover)',
    soft: 'var(--primary-soft)',
    'soft-ink': 'var(--primary-soft-ink)',
  },
  success: { DEFAULT: 'var(--success)', soft: 'var(--success-soft)' },
  warning: { DEFAULT: 'var(--warning)', soft: 'var(--warning-soft)' },
  danger: { DEFAULT: 'var(--danger)', soft: 'var(--danger-soft)' },
  info: { DEFAULT: 'var(--info)', soft: 'var(--info-soft)' },
  focus: 'var(--focus)',
},
borderRadius: {
  sm: 'var(--radius-sm)',
  md: 'var(--radius-md)',
  lg: 'var(--radius-lg)',
},
```

### 5.7 Contoh `Button`

```tsx
// frontend/src/components/ui/Button.tsx
import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger';
type Size = 'sm' | 'md' | 'lg' | 'icon';

interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: Variant;
  size?: Size;
  loading?: boolean;
}

const sizes: Record<Size, string> = {
  sm: 'h-9 px-3 text-sm',
  md: 'h-10 px-4 text-sm',
  lg: 'h-12 px-5 text-base',
  icon: 'h-11 w-11',
};

const variants: Record<Variant, string> = {
  primary: 'bg-primary text-white hover:bg-primary-hover',
  secondary: 'border border-line bg-surface text-ink hover:bg-canvas',
  ghost: 'text-ink hover:bg-primary-soft',
  danger: 'bg-danger text-white hover:brightness-90',
};

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}

export function Button({
  variant = 'primary',
  size = 'md',
  loading = false,
  disabled,
  className,
  children,
  ...props
}: ButtonProps) {
  return (
    <button
      type="button"
      className={cn(
        'inline-flex items-center justify-center gap-2 rounded-md font-semibold',
        'transition-colors focus-visible:outline-none focus-visible:ring-2',
        'focus-visible:ring-focus focus-visible:ring-offset-2',
        'disabled:cursor-not-allowed disabled:opacity-50',
        sizes[size],
        variants[variant],
        className,
      )}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      {...props}
    >
      {loading && <span className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true" />}
      {children}
    </button>
  );
}
```

### 5.8 Contoh `Modal` berbasis `<dialog>`

```tsx
// frontend/src/components/ui/Modal.tsx
import { useEffect, useId, useRef } from 'react';
import { X } from 'lucide-react';

interface ModalProps {
  open: boolean;
  onClose: () => void;
  title: string;
  children: React.ReactNode;
  footer?: React.ReactNode;
  size?: 'sm' | 'md' | 'lg';
}

export function Modal({ open, onClose, title, children, footer, size = 'md' }: ModalProps) {
  const ref = useRef<HTMLDialogElement>(null);
  const titleId = useId();
  const widths = { sm: 'max-w-sm', md: 'max-w-lg', lg: 'max-w-2xl' };

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    if (open && !dialog.open) dialog.showModal();
    if (!open && dialog.open) dialog.close();
  }, [open]);

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      onCancel={(event) => {
        event.preventDefault();
        onClose();
      }}
      onClose={onClose}
      className={`w-[calc(100%-2rem)] rounded-lg border border-line bg-surface p-0 text-ink shadow-3 backdrop:bg-slate-950/50 ${widths[size]}`}
    >
      <div className="flex items-start justify-between gap-4 border-b border-line p-6">
        <h2 id={titleId} className="text-lg font-semibold">{title}</h2>
        <button
          type="button"
          onClick={onClose}
          aria-label="Tutup dialog"
          className="inline-flex h-11 w-11 items-center justify-center rounded-md text-ink-muted hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
        >
          <X className="h-5 w-5" aria-hidden="true" />
        </button>
      </div>
      <div className="max-h-[70dvh] overflow-y-auto p-6">{children}</div>
      {footer && <div className="flex justify-end gap-3 border-t border-line p-4">{footer}</div>}
    </dialog>
  );
}
```

**Catatan implementasi:** uji `showModal()` di browser target. Jika target lama tidak mendukung `<dialog>`, gunakan portal + focus trap manual, tetapi pertahankan kontrak ARIA yang sama.

### 5.9 Migrasi bertahap

1. POS (tombol, input, modal pembayaran/shift/diskon).
2. Login dan form auth.
3. Shell (header, sidebar, bottom nav).
4. Dashboard dan tabel.
5. Layar platform.

**Larangan:** mengganti 308 tombol sekaligus dalam satu PR. Migrasikan per layar, dengan screenshot before/after.

---

## 6. Fase 2 — Information Architecture & Shell

### 6.1 Peta route

| Route | Layar | Akses minimum |
|---|---|---|
| `/login` | Login | Publik |
| `/pos` | Kasir POS | Kasir |
| `/sales/history` | Riwayat transaksi | Kasir/supervisor |
| `/omnichannel/orders` | Pesanan omnichannel | Kasir/supervisor |
| `/dashboard` | Ringkasan bisnis | Supervisor/owner |
| `/catalog/products` | Katalog produk | Admin toko |
| `/inventory` | Inventori | Admin toko |
| `/procurement` | Pengadaan | Admin toko |
| `/finance` | Keuangan | Owner/admin |
| `/crm` | Pelanggan | Kasir/supervisor |
| `/devices` | Perangkat | Admin toko |
| `/settings` | Preferensi | Semua peran |
| `/platform/tenants` | Daftar tenant | Super admin |
| `/platform/subscriptions` | Langganan | Super admin |
| `/platform/modules` | Modul | Super admin |
| `/platform/users` | Pengguna platform | Super admin |
| `/platform/settings` | Pengaturan platform | Super admin |
| `/platform/announcements` | Pengumuman | Super admin |

**Aturan:** setiap menu harus memiliki route unik. Tidak boleh ada dua menu yang menuju layar yang sama tanpa penjelasan.

### 6.2 Matriks peran (usulan)

| Modul | Kasir | Supervisor | Admin Toko | Owner | Super Admin |
|---|---|---|---|---|---|
| POS | ✅ | ✅ | ✅ | ✅ | — |
| Riwayat | ✅ | ✅ | ✅ | ✅ | — |
| Omnichannel | ✅ | ✅ | ✅ | ✅ | — |
| Dashboard | — | ✅ | ✅ | ✅ | — |
| Katalog | — | — | ✅ | ✅ | — |
| Inventori | — | ✅ | ✅ | ✅ | — |
| Pengadaan | — | — | ✅ | ✅ | — |
| Keuangan | — | — | — | ✅ | — |
| CRM | ✅ | ✅ | ✅ | ✅ | — |
| Perangkat | — | — | ✅ | ✅ | — |
| Preferensi | ✅ | ✅ | ✅ | ✅ | ✅ |
| Platform Console | — | — | — | — | ✅ |

**Catatan:** matriks ini harus dikonfirmasi product owner. Jangan mengandalkan substring email seperti `admin`/`owner`; gunakan role dari sesi.

### 6.3 Header

**Desktop (≤7 kontrol):** branch selector (jika >1 cabang), status shift, notifikasi nyata, toggle tema (jika berfungsi), menu profil.

**Mobile (≤4 kontrol):** branch/status, notifikasi, menu profil. Platform Console hanya muncul untuk super admin.

**Aturan:**
- Branch selector hanya jika data cabang >1; jika hanya satu, tampilkan teks statis.
- Notifikasi harus berasal dari API; badge hanya jika ada unread nyata.
- Jangan menampilkan “12 transaksi offline berhasil” tanpa data.
- Avatar menu memuat logout, preferensi, dan bantuan; logout memakai konfirmasi.

### 6.4 Sidebar dan bottom navigation

- Sidebar: 250px (atau 256px) konsisten; rail 72px; active state memakai background + ikon, bukan `border-l-4`.
- Bottom nav: maksimal 5 item; label 12px; tombol Kasir terangkat; safe-area padding; active state untuk semua halaman, termasuk drawer “Lainnya”.
- Drawer harus dapat ditutup dengan Escape dan mengembalikan fokus.
- Jangan menampilkan semua modul ke semua peran.

### 6.5 PageHeader

Setiap layar memakai satu komponen:

```
[breadcrumb opsional]
H1 judul halaman
Deskripsi 1 baris (opsional)
[aksi sekunder] [aksi utama]
```

**Aturan:** hanya satu `h1`; aksi utama maksimal satu; aksi destruktif tidak boleh bersebelahan langsung dengan aksi utama tanpa jarak.

### 6.6 Command palette

- Panah atas/bawah, Enter, Escape.
- Fokus tetap di input, tetapi item aktif terlihat.
- Aksi harus benar: “Tambah Produk” membuka modal; “Buka Shift” membuka shift, bukan sekadar pindah tab.
- Empty state: “Tidak ada hasil untuk ‘...’”.
- Hapus footer “Navigation Engine”.

---

## 7. Fase 3 — POS Transaction Trust

**Tujuan:** memastikan setiap transaksi yang terlihat sukses benar-benar tercatat, dan setiap kegagalan terlihat sebagai kegagalan.

### 7.1 State machine pembayaran

```
idle
  → validating (validasi item, shift, stok, nominal)
  → processing (request checkout)
      → success (respons valid) → receipt
      → offline_queued (jaringan mati, tersimpan lokal) → offline receipt/status
      → failed (validasi/server error) → error + retry
```

**Aturan:**
- `success` hanya jika server mengembalikan transaksi valid.
- `offline_queued` harus diberi label “Tersimpan di perangkat — belum terkirim”.
- `failed` tidak boleh membuka struk sukses.
- Jangan menangkap semua error sebagai offline. Bedakan network error, timeout, 4xx, 5xx.
- Simpan `offline_sale_uuid` dan tampilkan status antrean.

### 7.2 Pekerjaan per alur

| ID | Tugas | Temuan | Acceptance criteria |
|---|---|---|---|
| `FIX-101` | Katalog: hapus fallback; loading/empty/error; data unit/kategori dari API | POS-01, POS-03 | Tidak ada produk demo; state jelas; unit tampil benar |
| `FIX-102` | Kartu produk: `<button>`, keyboard, gambar/placeholder | POS-02 | Enter/Space memilih produk; fokus terlihat |
| `FIX-103` | Keranjang: stepper 44–48px, trash 44px, clear cart confirm | POS-05, POS-08 | Semua target ≥44px; clear cart meminta konfirmasi |
| `FIX-104` | Pajak: satu kebijakan inklusif/eksklusif; tampilkan dasar pajak | POS-06, POS-13 | Subtotal + pajak = total; label eksplisit |
| `FIX-105` | Shift: default kosong, validasi, ringkasan, konfirmasi tutup | POS-15 | Tidak bisa tutup dengan kas aktual kosong; selisih dihitung |
| `FIX-106` | Diskon: hapus PIN placeholder, approval akun, edit nominal, total akhir | POS-14 | Tidak ada PIN di UI; diskon dapat dikoreksi; approval tercatat |
| `FIX-107` | Pembayaran: reset tender, quick cash 44px, split simetris, referensi | POS-10, POS-11 | State reset; dua arah; referensi tersimpan |
| `FIX-108` | Struk: tenant/branch nyata, matematika konsisten, print 58/80mm | POS-13 | Nama/alamat benar; subtotal/pajak/total konsisten |
| `FIX-109` | Offline: kontrak sync, status antrean, retry, rekonsiliasi | POS-16 | Tidak ada sukses palsu; antrean dapat dilihat |
| `FIX-110` | Hardcoded ID: ambil dari sesi/shift/tenant | POS-12 | Tidak ada `branch_id: 1`, `warehouse_id: 1`, nama kasir hardcoded |
| `FIX-111` | Mobile cart bar: `100dvh`, spacing valid, safe-area | POS-09, A11Y-08 | Tidak overlap; aman di iPhone/Android |

### 7.3 Kontrak data minimum

Sebelum Fase 3 dimulai, backend harus menyediakan:

- `GET /me` atau sesi yang memuat `tenant_id`, `branch_id`, `warehouse_id`, `role`, `cashier_id`.
- `GET /shifts/active` dengan register dan kas awal.
- `POST /sales/checkout` yang memvalidasi harga, diskon, stok, shift, dan mengembalikan `sale_id`, `receipt_number`, `totals`.
- `POST /sales/offline-sync` dengan `batch_id`, `offline_sale_uuid`, dan status per transaksi.
- `GET /products` dengan `unit`, `category`, `min_stock`, `image_url`.
- `GET /branches`, `GET /notifications`.
- `GET /dashboard?from&to` untuk chart/KPI.

**Jika kontrak belum siap:** jangan tampilkan data palsu; tampilkan empty state “Data belum tersedia” dan blokir aksi yang membutuhkan data.

### 7.4 Uji alur kasir

1. Buka shift dengan kas awal 500.000.
2. Cari produk, tambah 3 item, ubah quantity, hapus satu item.
3. Terapkan diskon 10% dengan supervisor; ubah nominal diskon.
4. Bayar split: tunai 100.000 + QRIS sisanya; isi referensi.
5. Cetak struk; cocokkan subtotal, diskon, pajak, total.
6. Tutup shift dengan kas aktual; cocokkan selisih.
7. Ulangi saat offline; pastikan label “belum terkirim”.
8. Sinkronkan; pastikan stok dan jurnal benar.

---

## 8. Fase 4 — Dashboard & Modul Data

### 8.1 Dashboard

| ID | Tugas | Acceptance criteria |
|---|---|---|
| `FIX-201` | Hubungkan chart dan KPI ke API nyata | Angka sama dengan sumber data; ada timestamp |
| `FIX-202` | Filter periode mengubah query `from`/`to` | 4 filter menghasilkan data berbeda; URL menyimpan filter |
| `FIX-203` | Hapus fallback; tampilkan loading/error/empty | Error tidak menampilkan angka demo |
| `FIX-204` | Chart accessible: label, axis, tabel alternatif | Nilai terbaca tanpa hover; keyboard/screen reader |
| `FIX-205` | KPI hierarchy: 1 metrik utama, 3 pendukung | Tidak ada 4 kartu identik; warna semantik |

### 8.2 Katalog dan tabel

| ID | Tugas | Acceptance criteria |
|---|---|---|
| `FIX-206` | Katalog CRUD: tambah/edit/hapus/detail | Aksi berfungsi; konfirmasi hapus |
| `FIX-207` | Pencarian server-side, sorting, pagination | 100+ produk tetap responsif |
| `FIX-208` | Form produk: unit/kategori dari API, validasi inline | Tidak ada hardcoded ID; error di field |
| `FIX-209` | `DataTable` rollout ke inventori, keuangan, CRM | Header, density, empty/error konsisten |
| `FIX-210` | Mobile table: mode kartu atau horizontal scroll yang jelas | 375px tidak memotong kolom penting |
| `FIX-211` | Platform console: route unik, uptime nyata/hapus, tenant wajib | 10 menu = 10 layar; tidak ada status palsu |
| `FIX-212` | Hapus “203 tabel”, “Dokumen Induk”, nama toko fiktif | Tidak ada detail internal di UI |

### 8.3 Standar `DataTable`

- Header 12px/600, bukan 10px.
- Baris 44–48px; padding 12–16px.
- Angka rata kanan dan `tabular-nums`.
- Sort indicator yang jelas.
- Pagination 25/50/100; total count.
- Loading skeleton, empty state, error retry.
- Aksi baris melalui menu, bukan 4 ikon berjajar.
- Sticky header untuk data panjang.
- `scope="col"` pada `<th>`; caption/tabel label.

---

## 9. Fase 5 — Aksesibilitas, Mobile, PWA, Performa, Polish

### 9.1 Target WCAG 2.2 AA untuk alur kritis

| Kriteria | Target |
|---|---|
| 1.4.3 Contrast (Minimum) | Teks ≥4,5:1; teks besar ≥3:1 |
| 1.4.11 Non-text Contrast | Border/focus/ikon bermakna ≥3:1 |
| 1.4.10 Reflow | Tidak ada scroll horizontal pada 320px |
| 2.1.1 Keyboard | Semua fungsi dapat dioperasikan keyboard |
| 2.4.3 Focus Order | Urutan fokus logis |
| 2.4.7 Focus Visible | Focus selalu terlihat |
| 2.5.8 Target Size | Minimal 24×24px; target kasir 44–48px |
| 3.3.1 Error Identification | Error dijelaskan dan terhubung ke field |
| 3.3.2 Labels or Instructions | Semua input berlabel |
| 4.1.2 Name, Role, Value | Komponen interaktif punya nama/peran/nilai |

### 9.2 Pekerjaan

| ID | Tugas | Acceptance criteria |
|---|---|---|
| `FIX-301` | Audit axe di POS, login, dashboard, modal | 0 critical/serious; daftar sisa disetujui |
| `FIX-302` | Keyboard: skip link, tab order, focus trap, Escape | Semua alur kritis selesai tanpa mouse |
| `FIX-303` | Form: label, `autoComplete`, error `aria-describedby` | Screen reader membacakan nama field/error |
| `FIX-304` | Mobile: `100dvh`, safe-area, input 16px, card table | 320/375/390px tanpa overflow |
| `FIX-305` | PWA: manifest, ikon 192/512/maskable, SW, offline | Installable; offline page; cache valid |
| `FIX-306` | Performance: lazy route, self-host font, image optimization | Initial JS turun; LCP <2,5s pada 4G |
| `FIX-307` | Motion: 3–4 transisi, reduced-motion | Tidak ada animasi tanpa alternative |
| `FIX-308` | UAT kasir + visual regression | 5 tugas sukses; tidak ada regresi kritis |

### 9.3 Budget performa (usulan)

| Metrik | Target |
|---|---|
| LCP (4G, mid-tier Android) | <2,5 detik |
| CLS | <0,1 |
| INP | <200ms |
| Initial JS gzip | <250KB (sesuaikan setelah pengukuran baseline) |
| Font request | 1 sumber, `display=swap` |
| Image | WebP/AVIF, `loading="lazy"` untuk non-hero |

### 9.4 UAT script

| Skenario | Langkah | Kriteria lulus |
|---|---|---|
| Buka/tutup shift | Isi kas awal, transaksi, tutup shift | Kas awal/akhir/selisih benar; ada konfirmasi |
| Transaksi campuran | 3 item, diskon, split payment | Total benar; struk benar |
| Offline | Matikan jaringan, checkout | Label “tersimpan lokal”; tidak ada sukses palsu |
| Dashboard | Filter 7 hari vs 30 hari | Angka berubah dan cocok dengan data |
| Keyboard-only | Login → POS → modal → bayar | Semua langkah selesai; fokus tidak hilang |
| Mobile 375px | Navigasi, cart, bayar | Tidak overflow; target sentuh nyaman |

---

## 10. Backlog, Estimasi, dan Urutan

### 10.1 Ringkasan estimasi

| Fase | Estimasi | Output utama |
|---|---:|---|
| 0 | 9,5 pd | Stabilisasi, kontras, modal, data truth, PWA |
| 1 | 8,5 pd | Token + primitives + dokumentasi |
| 2 | 6,5 pd | Router + shell + role nav |
| 3 | 11 pd | POS trust + offline |
| 4 | 8,5 pd | Dashboard + tabel + platform |
| 5 | 10 pd | A11y + mobile + PWA + UAT |
| **Total** | **±54 pd** | **6–8 minggu dengan tim kecil** |

**Asumsi:** 1 desainer, 2 frontend, 1 QA; backend tersedia untuk kontrak data; tidak ada perubahan scope besar. Estimasi bukan komitmen; validasi setelah Fase 0.

### 10.2 Urutan sprint yang disarankan

| Sprint | Fokus | Demonstrasi |
|---|---|---|
| Sprint 1 | Fase 0 | POS tidak menampilkan produk demo; kontras/tombol aman |
| Sprint 2 | Fase 1 | Halaman demo primitives; POS memakai Button/Input/Modal |
| Sprint 3 | Fase 2 | URL per modul; menu sesuai peran; header mobile rapi |
| Sprint 4 | Fase 3 (bagian 1) | Katalog/keranjang/diskon/shift aman |
| Sprint 5 | Fase 3 (bagian 2) | Pembayaran/struk/offline benar |
| Sprint 6 | Fase 4 | Dashboard nyata; katalog CRUD; DataTable |
| Sprint 7 | Fase 5 | Lolos a11y gate; PWA; UAT kasir |

### 10.3 Traceability temuan → fase

| Fase | Temuan yang diselesaikan |
|---|---|
| 0 | FND-01, FND-02, FND-04, FND-07, FND-12; POS-01, POS-05, POS-10, POS-14, POS-15, POS-16; AUTH-01, AUTH-02, AUTH-05; DATA-02; A11Y-02, A11Y-05, A11Y-06; COPY-04 |
| 1 | FND-03, FND-05, FND-06, FND-08, FND-09, FND-10, FND-11; A11Y-03, A11Y-04, A11Y-07; COPY-03 |
| 2 | NAV-01 s.d. NAV-09; AUTH-07 sebagian |
| 3 | POS-02, POS-03, POS-04, POS-06, POS-07, POS-08, POS-09, POS-11, POS-12, POS-13; A11Y-08 |
| 4 | DATA-01, DATA-03, DATA-04, DATA-05, DATA-06, DATA-07, DATA-08; COPY-01, COPY-02 |
| 5 | A11Y-01, A11Y-07; AUTH-04, AUTH-06; FND-12; COPY-05; sisa polish |

---

## 11. Verifikasi dan Release Gate

### 11.1 Perintah build

```powershell
cd frontend
npm run build
```

Saat ini `package.json` hanya memiliki `dev`, `build`, dan `preview`. Tambahkan:

```json
{
  "scripts": {
    "typecheck": "tsc --noEmit",
    "lint": "eslint src --max-warnings=0",
    "test": "vitest run",
    "test:e2e": "playwright test"
  }
}
```

**Catatan:** penambahan dependency ESLint/Vitest/Playwright harus disetujui dan dilakukan di PR terpisah.

### 11.2 Gate grep

```powershell
$files = Get-ChildItem frontend\src -Recurse -Include *.tsx,*.ts | Select-Object -ExpandProperty FullName

# Kelas Tailwind tidak valid
Select-String -Path $files -Pattern 'shadow-xs|shadow-2xs|backdrop-blur-xs|bottom-18|py-0\.2|bg-slate-850'

# Feedback native
Select-String -Path $files -Pattern '\balert\s*\(|\bconfirm\s*\('

# Aksesibilitas dasar
Select-String -Path $files -Pattern 'focus:outline-none' |
  Where-Object { $_.Line -notmatch 'focus-visible' }

# Data hardcoded yang berbahaya
Select-String -Path $files -Pattern 'branch_id:\s*1|warehouse_id:\s*1|Budi Santoso|SalamPOS Supermarket'
```

Target: semua pencarian di atas **0 hasil** sebelum rilis, kecuali `focus:outline-none` yang memiliki pasangan `focus-visible` pada elemen yang sama.

### 11.3 Gate visual

- [ ] 375px: tidak ada overflow; header muat; bottom nav aman.
- [ ] 768px: tablet POS; target sentuh nyaman.
- [ ] 1440px: konten tidak terlalu lebar; grid seimbang.
- [ ] 200% zoom: tidak ada teks terpotong.
- [ ] Keyboard: Tab order logis; focus terlihat.
- [ ] Screen reader: modal dan form terbaca.
- [ ] Reduced motion: animasi dimatikan.
- [ ] Print: struk 58/80mm tidak terpotong.

### 11.4 Gate rilis

| Gate | Kriteria |
|---|---|
| Build | `npm run build` lulus |
| Types | 0 error TypeScript baru |
| A11y | 0 critical/serious axe pada alur kritis |
| Kontras | 0 teks normal <4,5:1 |
| Data | 0 fallback demo di produksi |
| Transaksi | 0 “sukses” tanpa respons server valid |
| Mobile | Lulus 375px dan safe-area |
| PWA | Installable; offline page; SW aktif |

---

## 12. Risiko dan Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Backend belum menyediakan data nyata | Fase 3/4 tertahan | Kontrak API disepakati lebih dulu; UI menampilkan empty state, bukan demo |
| Refactor design system menghambat fitur | Roadmap molor | Token dulu; primitives bertahap; feature freeze terbatas |
| Tidak ada test UI | Regresi tidak terdeteksi | Tambah Vitest/Playwright/axe di Fase 0–1 |
| Scope creep “sekalian redesign” | Waktu habis | Patuhi 65 temuan; fitur baru masuk backlog terpisah |
| Perbedaan data tenant | Transaksi salah | Validasi tenant/shift di server; UI tidak mengirim ID hardcoded |
| Printer 58/80mm berbeda | Struk terpotong | Uji perangkat nyata; CSS print terpisah |
| Offline sync kompleks | Transaksi hilang | State machine, antrean terlihat, retry, audit |
| Tim tidak konsisten memakai primitives | Kembali ke pola lama | Lint rule, code review gate, halaman demo |

---

## 13. Lampiran

### 13.1 File yang paling sering disentuh

| Area | File |
|---|---|
| Token | `frontend/src/index.css`, `frontend/tailwind.config.js` |
| Shell | `frontend/src/App.tsx`, `frontend/src/components/navigation/*` |
| POS | `frontend/src/features/sales/*` |
| Dashboard | `frontend/src/features/reporting/ExecutiveDashboardScreen.tsx` |
| Katalog | `frontend/src/features/catalog/CatalogManagementScreen.tsx` |
| Auth | `frontend/src/features/auth/*` |
| Pengaturan | `frontend/src/features/settings/MyPreferencesScreen.tsx` |
| Platform | `frontend/src/features/platform/*` |
| PWA | `frontend/index.html`, `frontend/public/manifest.json`, `frontend/public/sw.js` |

### 13.2 Checklist PR singkat

- [ ] Satu masalah utama per PR.
- [ ] Screenshot before/after.
- [ ] `npm run build` lulus.
- [ ] Tidak ada data demo/hardcoded baru.
- [ ] State loading/error/empty.
- [ ] Keyboard + focus.
- [ ] Kontras.
- [ ] Mobile 375px.
- [ ] Test atau alasan tidak ada test.
- [ ] Rollback plan.

### 13.3 Referensi

- WCAG 2.2 AA — https://www.w3.org/TR/WCAG22/
- Tailwind CSS 3.4 — https://tailwindcss.com/docs
- React Accessibility — https://react.dev/learn/accessibility
- MDN `<dialog>` — https://developer.mozilla.org/docs/Web/HTML/Element/dialog
- web.dev PWA — https://web.dev/explore/progressive-web-apps

---

**Akhir panduan.** Gunakan dokumen ini bersama `Laporan_Audit_UIUX_SalamPOS_2026.md` dan `Checklist_QA_UIUX.md`. Jangan memulai Fase 3 sebelum kontrak data transaksi dan shift disepakati.
