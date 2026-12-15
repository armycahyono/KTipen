# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 8
## OMNICHANNEL DAN TOKO ONLINE SALAMPOS (COMMERCE ENGINE)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.1 (Terpadu dengan 5 Keputusan Operasional Resmi & 5 Penajaman Arsitektur)  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (Laravel 11+ / PHP 8.3+)  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** E-Commerce Storefront Tenant, Keranjang Belanja, Soft Reservation, Integrasi Marketplace (Shopee/Tokopedia/TikTok), WhatsApp Commerce, Pengiriman (BOPIS/Kurir/Ekspedisi), Shipping Variance, Promo Lintas Saluran, Webhook Idempotency, Enkripsi Kredensial API

---

# 1. TUJUAN & PRINSIP INTEGRITAS ARSITEKTUR

Modul 8 mengelola infrastruktur penjualan terpadu melalui berbagai saluran online dan eksternal dalam satu ekosistem SalamPOS 2.0.

Saluran penjualan yang didukung secara natif:
1. **POS / Kasir Toko Fisik:** Penjualan langsung di meja kasir (Modul 3).
2. **Toko Online Mandiri (*SalamPOS Online Store*):** Web storefront instan per tenant (`tokosaya.salampos.id`).
3. **Marketplace Eksternal:** Integrasi API pesanan dan katalog (Shopee, Tokopedia, TikTok Shop).
4. **WhatsApp Commerce:** Katalog interaktif, pemesanan via chat, dan bot notifikasi status pesanan.
5. **Social Commerce:** Tautan checkout produk (*Product Bio Links*) untuk media sosial.
6. **Pesanan Manual / Telepon:** Input pesanan oleh bagian penjualan/admin.

### 1.1. Prinsip Sumber Data Tunggal (*Single Source of Truth*)
Seluruh saluran penjualan menggunakan data inti bersama tanpa menduplikasi tabel:
* **Produk & Harga:** Master dari Modul 2.
* **Persediaan & Saldo:** Dikelola eksklusif oleh Modul 4.
* **Pelanggan & Alamat:** Master dari Modul 7.
* **Dokumen Penjualan & Pembayaran Resmi:** Dicatat di Modul 3.
* **Utang, Piutang & Jurnal Keuangan:** Dikelola di Modul 6.

> **Aturan Mutlak:** Modul 8 tidak membuat stok tandingan, tidak membuat pembayaran independen, dan tidak membuat dokumen `sales` sebelum pesanan resmi dikonfirmasi toko.

---

# 2. LIMA KEPUTUSAN OPERASIONAL RESMI TERKUNCI

Untuk memastikan arah implementasi v2.0 yang presisi dan realistis, lima keputusan operasional berikut resmi dikunci:

| No. | Aspek Operasional | Keputusan Resmi Baseline SalamPOS 2.0 |
|---|---|---|
| 1 | **Jumlah Storefront per Tenant** | **Database Multi-Storefront Ready; Default 1 Toko Utama per Tenant di v2.0.**<br>Tabel `online_stores` mendukung relasi `1-to-many` terhadap `tenants`. Pada rilis v2.0, paket standar mendapatkan 1 toko online utama; kemampuan membuat storefront tambahan dikontrol melalui kuota paket (*Feature Limit: max_online_stores*). |
| 2 | **Mode Konfirmasi Pesanan** | **Terkonfigurasi Fleksibel via `store_settings.order_confirmation_mode`:**<br>• `manual` (Default UMKM/WhatsApp): Staf toko memeriksa dan menyetujui pesanan manual sebelum dokumen `sales` terbit.<br>• `auto_on_payment` (Rekomendasi Toko Modern): Pesanan otomatis terkonfirmasi dan `sales` terbit begitu pembayaran gateway/QRIS berhasil diverifikasi.<br>• `always_auto`: Pesanan langsung terkonfirmasi otomatis (untuk ritel 24 jam dengan stok sangat disiplin). |
| 3 | **Penentuan Gudang Pengiriman** | **Gudang Default Toko dengan Hak Pengalihan Manual (*Admin Override*):**<br>Setiap toko online memiliki 1 gudang pemenuhan default (`store_settings.default_warehouse_id`). Pesanan otomatis mengarah ke gudang tersebut, namun Admin toko dapat mengalihkan (*override*) gudang sumber barang saat konfirmasi pesanan jika stok gudang default habis. *(Routing geolokasi otomatis dijadwalkan untuk rilis v2.1+)*. |
| 4 | **Strategi Payment Gateway** | **Model Hybrid di v2.0:**<br>• *Jalur Wajib Tanpa Syarat:* Transfer Bank Manual & QRIS Statis (Tenant memasukkan rekening/QRIS sendiri, pembeli upload bukti transfer/konfirmasi WhatsApp).<br>• *Jalur Otomatis Driver:* Arsitektur v2.0 menyertakan adapter Midtrans/Xendit lengkap dengan webhook idempotency. Tenant yang memiliki akun gateway tinggal memasukkan Server Key di dashboard. |
| 5 | **Kesiapan Integrasi Marketplace** | **Fondasi Data & Webhook Selesai Penuh di v2.0 (*Architecture Ready*):**<br>Seluruh skema database (`sales_channels`, `sales_channel_accounts`, `channel_sync_logs`), pemetaan SKU eksternal, penampung `external_order_id`, dan *Idempotency Constraint* telah terkunci 100%. Driver integrasi live API Shopee/Tokopedia/TikTok diaktifkan bertahap begitu sertifikasi developer resmi diperoleh tanpa mengubah struktur database. |

---

# 3. TOKO ONLINE TENANT (STOREFRONT INSTAN)

Setiap tenant berhak memiliki etalase web toko online dengan subdomain unik.

### 3.1. Tabel `online_stores`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik toko |
| `store_name` | VARCHAR(150) | Nama toko online |
| `slug` | VARCHAR(100) UNIQUE | Subdomain unik global (`tokosaya.salampos.id`) |
| `description` | TEXT NULL | Deskripsi profil toko |
| `logo_path` | VARCHAR(255) NULL | Path logo toko |
| `banner_path` | VARCHAR(255) NULL | Banner utama etalase |
| `contact_phone` | VARCHAR(30) | Nomor WhatsApp pemesanan |
| `contact_email` | VARCHAR(100) NULL | Email toko |
| `address` | TEXT NULL | Alamat toko fisik pengirim |
| `primary_color` | VARCHAR(20) DEFAULT '#0d6efd' | Warna tema etalase |
| `status` | ENUM('draft', 'published', 'maintenance', 'suspended') DEFAULT 'published' | Status toko |
| `published_at` | DATETIME NULL | Waktu rilis publik |

### 3.2. Tabel `store_settings`
Menyimpan konfigurasi fleksibel toko online:
* `store_mode`: `catalog_only` (hanya pamer produk, checkout via WhatsApp), `full_ecommerce` (checkout dan pembayaran mandiri), atau `hybrid`.
* `guest_checkout_enabled`: Mengizinkan belanja tanpa daftar akun.
* `order_confirmation_mode`: `manual`, `auto_on_payment`, `always_auto`.
* `default_warehouse_id`: Gudang pemenuhan utama toko online.
* `min_order_amount`: Batas belanja minimum.
* `reservation_timeout_minutes`: Batas waktu pembayaran sebelum reservasi stok dibatalkan otomatis (Default: 30 menit).
* `operational_hours`, `return_policy`, `notification_settings` (JSON).

---

# 4. ETALASE PRODUK & KATEGORI TOKO ONLINE

Kategori tampilan di toko online dipisahkan dari kategori persediaan internal POS.

* `store_categories`: Kategori khusus etalase (`Promo Minggu Ini`, `Paket Hemat`, `Best Seller`).
* `store_category_products`: Relasi produk/varian ke kategori toko dengan urutan tampilan (`sort_order`, `is_featured`).
* `product_channel_listings`: Dari Modul 2; menyimpan judul online, deskripsi SEO, dan foto produk khusus saluran e-commerce.

---

# 5. KERANJANG BELANJA & SOFT RESERVATION STOK

Keranjang belanja (*Cart*) tidak memotong stok fisik. Pengamanan stok dilakukan melalui mekanisme **Reservasi Sementara (*Soft Reservation*)**.

### 5.1. Tabel `carts` & `cart_items`
* `carts`: Menampung keranjang belanja milik `customer_id` atau pengunjung tamu (`guest_token`, `session_id`, `expires_at`).
* `cart_items`: Rincian item (`product_variant_id`, `unit_id`, `quantity`, `price_snapshot`, `notes`).
* *Aturan Harga:* Harga pada keranjang divalidasi ulang saat checkout untuk memastikan tidak ada perubahan harga mendadak.

### 5.2. Alur Soft Reservation & Pencegahan Overselling
Untuk mencegah kasir toko fisik dan pembeli online memperebutkan unit barang terakhir secara bersamaan:
1. Pembeli mengisi alamat dan memilih kurir di halaman checkout.
2. Pembeli menekan tombol *"Kirim Pesanan / Lanjut ke Pembayaran"*.
3. **Backend Service mengeksekusi pemeriksaan stok dan menerbitkan Reservasi Sementara (*Soft Reservation*)** melalui Inventory Service Modul 4 dengan batas waktu (default 30 menit).
4. Status pesanan masuk ke `awaiting_confirmation` / `awaiting_payment`.
5. **Kondisi A (Bayar Tepat Waktu):** Pembayaran berhasil diverifikasi -> Pesanan dikonfirmasi -> Dokumen `sales` resmi Modul 3 terbit -> Reservasi di Modul 4 disahkan menjadi pengeluaran stok riil.
6. **Kondisi B (Waktu Habis):** Pembayaran tidak masuk dalam batas waktu -> Background worker membatalkan pesanan (`cancelled`) dan **melepaskan reservasi di Modul 4** kembali ke stok tersedia (*Available Stock*) toko fisik.

---

# 6. DOKUMEN PESANAN (SALES ORDERS) & PEMISAHAN STATUS

Pesanan online baru berstatus **`sales_orders`** dan belum menjadi dokumen penjualan resmi.

> **Keputusan Mutlak:** Dokumen penjualan resmi (`sales` Modul 3) baru dibuat ketika pesanan dikonfirmasi oleh toko (atau terkonfirmasi otomatis via pembayaran lunas).

### 6.1. Tabel `sales_orders`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik data |
| `online_store_id` | BIGINT UNSIGNED NULL | ID toko online asal |
| `sales_channel_id` | BIGINT UNSIGNED FK | Jenis saluran penjualan |
| `sales_channel_account_id` | BIGINT UNSIGNED NULL FK | ID akun marketplace jika pesanan berasal dari eksternal |
| `external_order_id` | VARCHAR(100) NULL | ID pesanan unik dari Shopee/Tokopedia/TikTok |
| `order_number` | VARCHAR(100) UNIQUE | Nomor pesanan internal SalamPOS |
| `customer_id` | BIGINT UNSIGNED NULL | Pelanggan terdaftar |
| `customer_name_snapshot` | VARCHAR(150) | Nama pembeli saat checkout |
| `customer_phone_snapshot` | VARCHAR(30) | Nomor telepon pembeli |
| `customer_email_snapshot` | VARCHAR(100) NULL | Email pembeli |
| `branch_id` | BIGINT UNSIGNED | Cabang pemenuhan |
| `fulfillment_warehouse_id` | BIGINT UNSIGNED | Gudang sumber barang |
| `shipping_address_snapshot` | JSON | Snapshot lengkap alamat pengiriman |
| `billing_address_snapshot` | JSON NULL | Snapshot alamat penagihan |
| `subtotal` | DECIMAL(20,4) | Total harga produk |
| `discount_total` | DECIMAL(20,4) DEFAULT 0 | Total diskon kupon |
| `tax_total` | DECIMAL(20,4) DEFAULT 0 | Nilai pajak |
| `shipping_cost` | DECIMAL(20,4) DEFAULT 0 | Ongkos kirim yang ditagihkan ke pembeli |
| `grand_total` | DECIMAL(20,4) | Total tagihan pesanan |
| `status` | ENUM('draft', 'submitted', 'awaiting_confirmation', 'confirmed', 'rejected', 'cancelled') DEFAULT 'submitted' | Status administrasi pesanan |
| `confirmed_sale_id` | BIGINT UNSIGNED NULL FK | Referensi ke dokumen `sales.id` Modul 3 setelah konfirmasi |
| `submitted_at`, `confirmed_at`, `cancelled_at` | DATETIME NULL | Waktu siklus pesanan |

*Index Wajib & Idempotency Constraint:*
* `UNIQUE KEY uq_external_channel_order (tenant_id, sales_channel_account_id, external_order_id)`
* `INDEX (tenant_id, status, submitted_at)`

### 6.2. Tabel `sales_order_items`
Menyimpan rincian item produk (`product_variant_id`, `product_name_snapshot`, `sku_snapshot`, `unit_id`, `unit_name_snapshot`, `quantity`, `unit_price`, `discount_amount`, `tax_amount`, `line_total`).

### 6.3. Pemisahan Tripartit Status Pesanan
* **Status Pesanan (`sales_orders.status`):** `submitted`, `awaiting_confirmation`, `confirmed`, `rejected`, `cancelled`.
* **Status Pembayaran:** Mengikuti status pembayaran terpadu Modul 3 (`unpaid`, `partial`, `paid`, `refunded`).
* **Status Pemenuhan (*Fulfillment*):** Dikelola oleh tabel logistik pengiriman (`unfulfilled`, `processing`, `ready_for_pickup`, `shipped`, `delivered`, `completed`).

---

# 7. PENGELOLAAN PENGIRIMAN & ONGKOS KIRIM (SHIPPING VARIANCE)

Mendukung 3 metode pemenuhan pesanan:
1. **Pickup di Toko (*BOPIS - Buy Online Pickup In Store*):** Diambil di cabang dengan kode verifikasi PIN.
2. **Kurir Sendiri (*In-House Fleet*):** Pengantaran langsung oleh armada toko.
3. **Ekspedisi Pihak Ketiga (*3PL Carriers*):** JNE, J&T, SiCepat, Anteraja, dll.

### 7.1. Tabel `order_fulfillments` & `shipments`
* `order_fulfillments`: Unit kerja pemenuhan gudang (`sales_order_id`, `warehouse_id`, `fulfillment_type: pickup/courier/carrier`, `status`).
* `shipments` (Surat Jalan & Pengiriman):
  * `id`, `tenant_id`, `order_fulfillment_id`, `shipping_provider_id`
  * `tracking_number` VARCHAR(100) NULL (Nomor resi kurir)
  * **`charged_shipping_cost`** DECIMAL(20,4) (Biaya kirim yang dibayar pembeli)
  * **`actual_shipping_cost`** DECIMAL(20,4) (Biaya kirim riil yang ditagih pihak ekspedisi)
  * `recipient_name`, `recipient_phone`, `shipped_at`, `delivered_at`, `status`

### 7.2. Penanganan Selisih Biaya Kirim (*Shipping Variance*)
* Jika pembeli membayar ongkir Rp25.000, tetapi tagihan riil ekspedisi adalah Rp22.000:
  * Modul 6 mencatat penerimaan kas Rp25.000 dan kewajiban biaya ekspedisi Rp22.000.
  * Selisih Rp3.000 diakui sebagai margin/pendapatan selisih ongkir (*Shipping Variance Income*) secara transparan.

### 7.3. Tabel `shipping_providers` & `shipping_rates`
* `shipping_providers`: Master kurir rekanan (`provider_name`, `provider_type`, `credentials_reference`, `is_active`).
* `shipping_rates`: Tabel zonasi tarif flat lokal atau tarif dinamis berdasarkan berat/volume barang.

---

# 8. INTEGRASI MARKETPLACE & KEAMANAN WEBHOOK

### 8.1. Struktur Integrasi Marketplace
* `sales_channels`: Katalog jenis saluran (`pos`, `online_store`, `whatsapp`, `shopee`, `tokopedia`, `tiktok_shop`, `manual`, `api`).
* `sales_channel_accounts`: Akun toko tenant di masing-masing channel (`account_name`, `external_account_id`, `credentials_reference`, `connection_status`).
* `channel_sync_logs`: Catatan aktivitas pertukaran data (sinkronisasi stok, pembaruan harga, penarikan pesanan).

### 8.2. Idempotensi Webhook Marketplace & Payment Gateway
Untuk melindungi sistem dari webhook berulang (*at-least-once delivery*):

Tabel `webhook_events`:
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `provider` VARCHAR(50) (Contoh: `shopee`, `tokopedia`, `midtrans`, `xendit`)
* `external_event_id` VARCHAR(150) (ID notifikasi unik dari provider)
* `event_type` VARCHAR(100) (Contoh: `order.paid`, `order.cancelled`)
* `payload_hash` CHAR(64) (SHA-256 payload untuk integritas data)
* `processing_status` ENUM('pending', 'processed', 'ignored', 'failed') DEFAULT 'pending'
* `received_at`, `processed_at` DATETIME
* *Index Wajib:* `UNIQUE KEY uq_webhook_provider_event (tenant_id, provider, external_event_id)`

---

# 9. ENKRIPSI KREDENSIAL API EKSTERNAL

Seluruh kunci rahasia API eksternal pada:
* `sales_channel_accounts.credentials_reference`
* `shipping_providers.credentials_reference`

**Wajib dienkripsi menggunakan mekanisme enkripsi Laravel Crypt (`Crypt::encryptString`)**.

---

# 10. MESIN PROMOSI & KUPON DISKON LINTAS SALURAN

Diskon dan voucher dikelola secara terpusat dan dapat dibatasi per saluran penjualan.

### 10.1. Tabel `promotions`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `promotion_name` VARCHAR(150)
* **`applicable_channels`** JSON DEFAULT ('["all"]') (Contoh: `["pos"]`, `["online_store"]`, `["whatsapp"]`)
* `promotion_type` ENUM('percentage', 'fixed_amount', 'special_price', 'buy_x_get_y', 'free_shipping', 'tiered_qty')
* `discount_type` ENUM('cart_discount', 'item_discount', 'shipping_discount')
* `discount_value` DECIMAL(20,4)
* `minimum_purchase` DECIMAL(20,4) DEFAULT 0
* `maximum_discount` DECIMAL(20,4) NULL
* `start_at`, `end_at` DATETIME
* `usage_limit` INT NULL
* `per_customer_limit` INT DEFAULT 1
* `status` ENUM('active', 'inactive', 'expired') DEFAULT 'active'

### 10.2. Tabel `coupons` & `promotion_usages`
* `coupons`: Kode kupon voucher (`coupon_code`, `usage_limit`, `valid_from`, `valid_until`, `is_active`).
* `promotion_usages`: Log audit pemakaian voucher (`promotion_id`, `coupon_id`, `customer_id`, `sale_id`, `used_at`) untuk mencegah eksploitasi voucher ganda.

---

# 11. DAFTAR 19 TABEL RESMI MODUL 8

| No. | Nama Tabel | Peran & Tanggung Jawab Utama |
|---:|---|---|
| 1 | `online_stores` | Identitas dan konfigurasi subdomain toko online tenant |
| 2 | `store_settings` | Pengaturan mode etalase, checkout, jam operasional, dan batas waktu reservasi |
| 3 | `store_categories` | Kategori tampilan visual khusus etalase online |
| 4 | `store_category_products` | Pemetaan produk unggulan ke kategori toko online |
| 5 | `carts` | Keranjang belanja pembeli terdaftar maupun pengunjung tamu (*Guest*) |
| 6 | `cart_items` | Rincian komoditas produk dan varian di dalam keranjang belanja |
| 7 | `sales_orders` | Dokumen pesanan masuk sebelum konfirmasi toko (membawa `external_order_id`) |
| 8 | `sales_order_items` | Rincian komoditas barang pesanan online beserta snapshot harga |
| 9 | `order_fulfillments` | Unit kerja pemenuhan pesanan gudang (pickup toko, kurir, ekspedisi) |
| 10 | `shipments` | Surat jalan pengiriman, nomor resi kurir, dan biaya ongkir riil |
| 11 | `shipping_providers` | Master integrasi kurir pengiriman (JNE, J&T, SiCepat, Internal) |
| 12 | `shipping_rates` | Tabel zonasi tarif flat wilayah atau tarif pengiriman toko |
| 13 | `sales_channels` | Master jenis saluran penjualan (POS, Online Store, Shopee, Tokopedia, TikTok, WhatsApp) |
| 14 | `sales_channel_accounts` | Akun toko tenant di masing-masing saluran eksternal |
| 15 | `channel_sync_logs` | Buku log audit sinkronisasi stok, katalog produk, dan pesanan marketplace |
| 16 | `promotions` | Program promosi diskon dengan batasan saluran (`applicable_channels`) |
| 17 | `coupons` | Master kode kupon voucher promosi |
| 18 | `promotion_usages` | Log riwayat pemakaian kupon belanja oleh pelanggan |
| 19 | `webhook_events` | Tabel pengaman idempotensi webhook marketplace dan payment gateway |

---

# 12. KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 8 RESMI DIKUNCI.**

Modul Omnichannel dan Toko Online SalamPOS 2.0 telah mengunci arah implementasi secara utuh:
- Mendukung multi-storefront secara struktural, dengan pembatasan kuota 1 storefront default di v2.0.
- Memberikan fleksibilitas konfirmasi pesanan (manual vs auto-on-paid).
- Mengarahkan pemenuhan pesanan ke gudang default toko dengan hak override oleh admin toko.
- Mengadopsi model pembayaran hybrid (Transfer/QRIS Statis wajib + Driver Payment Gateway siap pasang).
- Menuntaskan 100% arsitektur data & webhook marketplace, siap dihubungkan ke live API saat lisensi developer mitra terbit.
