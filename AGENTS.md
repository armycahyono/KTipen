# Pedoman & Aturan Pengembangan SalamPOS (v2.0)

Dokumen ini berisi standar wajib untuk seluruh perancangan antarmuka (UI/UX), arsitektur kode (engineering), dan alur bisnis (business logic) di **SalamPOS 2.0**.

---

## 1. Identitas Brand & Desain UI/UX
- **Nama Resmi:** Wajib menggunakan ejaan **SalamPOS** (bukan SalamPos atau salampOS).
- **Tipografi:** Wajib menggunakan font **Plus Jakarta Sans** (Google Fonts). Angka pada total tagihan, tabel laporan, dan mutasi stok wajib menerapkan `tabular-nums` agar sejajar secara presisi.
- **Format Penulisan Nilai & Angka (Separator Ribuan):** Seluruh penulisan nilai/nominal angka — baik **saat penulisan (input form)** maupun **hasil penulisan (tampilan tabel, kartu, simulator, struk, dan laporan)** — wajib menggunakan pemisah ribuan (*thousand separator* format lokal Indonesia `id-ID`, misal `10.000`, `1.500.000`).
- **Palet Warna Utama (Teal Identity):**
  - Primary: `#0D9488` (`teal-600`)
  - Hover / Darker: `#0F766E` (`teal-700`)
  - Deep / Header: `#115E59` (`teal-800`)
  - Soft / Highlight: `#CCFBF1` (`teal-100`)
  - Background: `#F8FAFC` (`slate-50`)
- **Ergonomi Kasir (Touch & Shortcuts):**
  - Ukuran tombol aksi utama kasir minimal $48 \times 48\text{ px}$ agar nyaman disentuh jari di layar POS touchscreen / tablet.
  - Wajib mendukung Global Keyboard Shortcuts:
    - `F2`: Fokus ke pencarian / scan barcode
    - `F3`: Pilih Pelanggan (Customer Modal)
    - `F4`: Diskon Transaksi (Discount Modal)
    - `F8`: Bayar Transaksi (Payment Modal)
    - `F9`: Tahan Nota / Daftar Nota Ditahan (Hold / Recall Orders)
    - `Esc`: Tutup modal / dialog aktif
- **Responsivitas:** Dukungan penuh untuk Desktop (Sidebar 250px / 72px) dan Mobile/Tablet (5-Item Bottom Navigation dengan tombol Kasir terangkat).

---

## 2. Arsitektur Kode & Database (Engineering Standards)
- **Modular Monolith Laravel:**
  - Kode backend dibagi ke dalam 11 modul independen di `app/Modules/`:
    `SaaS`, `Platform`, `Catalog`, `Sales`, `Inventory`, `Finance`, `CRM`, `Procurement`, `Omnichannel`, `Tax`, `Reporting`.
  - Service Layer Pattern: Controller hanya bertugas memvalidasi request dan memanggil Application Service. Logika bisnis tidak boleh ditulis langsung di Controller.
- **Integritas Database (203 Tabel Kanonikal):**
  - Database kanonikal `salampos_db` memiliki 203 tabel terindeks dengan prefix modul yang terstruktur.
  - Migrasi atau refactoring tidak boleh menghapus atau merusak skema 203 tabel ini.
- **Format Respons API & Error:**
  - Respons sukses wajib menggunakan helper standar `App\Core\Api\ApiResponse::success($data, $message, $code)`.
  - Respons error wajib mengikuti format **RFC 7807 (Problem Details)** dengan helper `ApiResponse::error(...)`.
- **Kualitas & Pengujian:**
  - Setiap endpoint baru wajib disertai pengujian otomatis di `tests/Feature/`.
  - Jalankan `php artisan test` untuk memastikan semua pengujian lulus (`PASS`).

---

## 3. Alur Bisnis POS & Keuangan (Business Logic)
- **Manajemen Shift Kasir:**
  - Transaksi kasir hanya dapat diproses bila ada shift yang berstatus `open`.
  - Modal kas awal (*opening cash*), mutasi kas masuk/keluar (*cash in / cash out*), dan penutupan shift (*reconciliation*) wajib tercatat dengan rekonsiliasi selisih kas (*cash difference*).
- **Inventori & Kartu Stok:**
  - Penilaian persediaan dan HPP menggunakan metode **Moving Average (Rata-Rata Bergerak)** per gudang.
  - Penjualan otomatis memotong stok di tabel `inventory_balances` dan mencatat riwayat mutasi di `inventory_transactions`.
- **Standar Akuntansi SAK EMKM:**
  - Setiap penjualan tunai atau tempo otomatis memicu posting jurnal *double-entry* (Debit Kas/Piutang, Kredit Penjualan & Hutang PPN) agar Laporan Laba Rugi dan Neraca selalu *balanced*.
- **Ketahanan Offline (PWA):**
  - Saat offline, transaksi disimpan sementara di *IndexedDB* lokal (prefix `OFF-`) dan disinkronkan ke server secara otomatis saat jaringan online kembali.
