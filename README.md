<p align="center">
  <a href="https://laravel.com" target="_blank">
    <img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo">
  </a>
</p>

<p align="center">
  <a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
  <a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
  <a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
  <a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

# SalamPOS - Modern Point of Sale System

SalamPOS adalah sistem Point of Sale (POS) modern dan komprehensif yang dirancang untuk kebutuhan manajemen penjualan, inventori, dan keuangan bisnis. Dibangun dengan arsitektur modular menggunakan Laravel dan frontend modern dengan Vite.

## Fitur Utama

- **Manajemen Penjualan**: Proses transaksi penjualan cepat dan efisien dengan dukungan barcode, diskon, dan pembayaran multiple
- **Inventori Canggih**: Pelacakan stok real-time dengan metode Moving Average Cost (MAC) dan manajemen kartu stok
- **Keuangan Terintegrasi**: Akuntansi berbasis SAK EMKM dengan jurnal double-entry otomatis
- **Multi-Platform**: Dukungan desktop dan mobile/tablet dengan responsivitas penuh
- **Kasir Ergonomis**: Desain UI/UX yang dioptimalkan untuk touchscreen dengan ukuran tombol yang nyaman
- **Shift Management**: Manajemen shift kasir dengan rekonsiliasi kas yang akurat
- **Laporan Komprehensif**: Berbagai laporan untuk analisis bisnis
- **Ketahanan Offline**: Dukungan PWA untuk operasi meskipun tanpa koneksi internet

## Arsitektur Teknis

### Backend
- **Framework**: Laravel 13 dengan arsitektur Modular Monolith
- **Database**: MySQL/PostgreSQL dengan 203 tabel terstruktur
- **API**: RESTful API dengan standar RFC 7807 untuk error handling
- **Autentikasi**: Laravel Sanctum untuk API authentication

### Frontend
- **Build Tool**: Vite untuk build yang cepat dan efisien
- **CSS Framework**: Tailwind CSS dengan palet warna Teal Identity
- **Font**: Plus Jakarta Sans dengan tabular-nums untuk angka
- **Progressive Web App**: Dukungan offline dengan IndexedDB

### Struktur Modul
Aplikasi terbagi menjadi 11 modul independen:
- SaaS
- Platform
- Catalog
- Sales
- Inventory
- Finance
- CRM
- Procurement
- Omnichannel
- Tax
- Reporting

## Instalasi

### Prasyarat
- PHP 8.3 atau lebih tinggi
- Composer
- Node.js & npm
- MySQL/PostgreSQL

### Langkah-langkah

1. **Clone Repository**
   ```bash
   git clone https://github.com/your-username/salampos.git
   cd salampos
   ```

2. **Instalasi Dependencies Backend**
   ```bash
   composer install
   ```

3. **Instalasi Dependencies Frontend**
   ```bash
   cd frontend
   npm install
   cd ..
   ```

4. **Konfigurasi Environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Edit file `.env` untuk mengatur konfigurasi database dan aplikasi.

5. **Migrasi Database**
   ```bash
   php artisan migrate --seed
   ```

6. **Build Frontend**
   ```bash
   npm run build
   ```

7. **Jalankan Aplikasi**
   ```bash
   php artisan serve
   ```

## Panduan Penggunaan

### Keyboard Shortcuts
- `F2`: Fokus ke pencarian / scan barcode
- `F3`: Pilih Pelanggan (Customer Modal)
- `F4`: Diskon Transaksi (Discount Modal)
- `F8`: Bayar Transaksi (Payment Modal)
- `F9`: Tahan Nota / Daftar Nota Ditahan (Hold / Recall Orders)
- `Esc`: Tutup modal / dialog aktif

### Manajemen Shift
1. Buka shift baru dengan modal awal yang ditentukan
2. Proses transaksi selama shift berlangsung
3. Catat semua mutasi kas (masuk/keluar)
4. Rekonselesi saat menutup shift untuk menghitung selisih kas

### Inventori
- Gunakan metode FIFO untuk penilaian stok
- Pantau mutasi stok secara real-time
- Manajemen pembelian dan pengadaan barang

## Kontribusi

Silakan baca [AGENTS.md](AGENTS.md) untuk panduan pengembangan lengkap termasuk standar UI/UX, arsitektur kode, dan alur bisnis.

## Lisensi

SalamPOS dilisensikan di bawah [MIT license](https://opensource.org/licenses/MIT).

