# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 2
## PRODUK, VARIAN, SATUAN, HARGA, DAN KOMPOSISI (PRODUCT & PRICING ENGINE)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.0  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (Laravel 11+ / PHP 8.3+)  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** Master Produk Global Tenant, 4 Jenis Produk, Varian & Atribut Dinamis, Kode Lokal Cabang, Kategori & Merk, Konversi Multi-Satuan (Base Unit), Multi-Barcode, Manajemen Media, 7-Tier Hierarki Harga, Listing Kanal Omnichannel, Komposisi (Bundle, Recipe, Manufactured), Snapshot Transaksi

---

# 1. TUJUAN & PRINSIP MASTER PRODUK TUNGGAL

Modul 2 mengelola seluruh data barang, jasa, bahan baku, dan paket bundling yang dijual atau digunakan oleh tenant.

Prinsip utamanya adalah:

> **Satu Master Produk untuk Seluruh Cabang dan Seluruh Kanal Penjualan.**

Produk yang sama digunakan bersama oleh:
* POS Kasir Toko Fisik (Modul 3).
* Toko Online Mandiri & Marketplace (Modul 8).
* Pemesanan WhatsApp & B2B Sales.

Dilarang keras menduplikasi master produk hanya karena produk dijual di cabang berbeda atau di saluran online yang berbeda.

---

# 2. KLASIFIKASI 4 JENIS PRODUK

| Jenis Produk (`product_type`) | Karakteristik Operasional | Contoh Nyata |
|---|---|---|
| **A. Goods** | Barang fisik yang dibeli, disimpan, memiliki stok fisik di gudang, dan dijual. | Sembako, Pakaian, Elektronik, Obat, Alat Tulis. |
| **B. Service** | Jasa atau layanan tenaga. Tidak memiliki stok fisik di Modul 4. | Jasa Servis AC, Ongkos Pasang, Konsultasi, Jahit. |
| **C. Raw Material** | Bahan baku murni yang digunakan untuk konsumsi resep atau manufaktur. | Tepung, Gula, Biji Kopi, Kayu, Kain Gulungan. |
| **D. Package** | Produk paket penjualan atau bundling dari beberapa produk barang. | Paket Sembako Murah, Paket Hemat Ritel, Hampers. |

---

# 3. MASTER PRODUK & VARIAN

Stok fisik selalu dihitung dan dicatat pada tingkat **Varian Produk**. Produk sederhana tanpa variasi tetap memiliki 1 varian default agar struktur basis data konsisten.

### 3.1. Tabel `products`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED FK | Pemilik data |
| `product_category_id` | BIGINT UNSIGNED FK | Kategori utama produk |
| `brand_id` | BIGINT UNSIGNED NULL FK | Merek produk |
| `product_code` | VARCHAR(50) | Kode unik produk per tenant |
| `product_name` | VARCHAR(200) | Nama umum produk |
| `slug` | VARCHAR(220) | Identitas URL produk untuk e-commerce |
| `product_type` | ENUM('goods', 'service', 'raw_material', 'package') | Klasifikasi jenis produk |
| `description` | TEXT NULL | Deskripsi lengkap produk |
| `has_variants` | BOOLEAN DEFAULT FALSE | True jika memiliki banyak varian atribut |
| `is_active` | BOOLEAN DEFAULT TRUE | Status aktif |
| `created_by` | BIGINT UNSIGNED FK (`users.id`) | Pengguna pembuat |
| `created_at`, `updated_at` | DATETIME | Timestamp |

*Index Wajib:* `UNIQUE (tenant_id, product_code)`, `INDEX (tenant_id, product_category_id)`

### 3.2. Tabel `product_variants`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED FK | Pemilik data |
| `product_id` | BIGINT UNSIGNED FK | Induk master produk |
| `variant_name` | VARCHAR(150) | Nama varian (contoh: "Merah - XL", "Default") |
| `sku` | VARCHAR(100) | SKU unik per tenant (digunakan lintas cabang & kanal) |
| `base_unit_id` | BIGINT UNSIGNED FK (`units.id`) | Satuan terkecil stok persediaan |
| `cost_method` | ENUM('moving_average') DEFAULT 'moving_average' | Metode HPP |
| `is_default` | BOOLEAN DEFAULT FALSE | True jika merupakan varian utama |
| `weight` | DECIMAL(10,3) DEFAULT 0 | Berat produk dalam gram |
| `length`, `width`, `height` | DECIMAL(10,2) DEFAULT 0 | Dimensi kemasan untuk ongkir ekspedisi |
| `is_active` | BOOLEAN DEFAULT TRUE | Status aktif varian |
| `created_at`, `updated_at` | DATETIME | Timestamp |

*Index Wajib:* `UNIQUE (tenant_id, sku)`, `INDEX (tenant_id, product_id)`

### 3.3. Kode Produk Lokal Cabang (`branch_product_codes`)
Jika cabang tertentu memiliki kebiasaan menggunakan kode tombol kasir lokal:
* `id`, `tenant_id`, `branch_id`, `product_variant_id`, `local_code`.
* *Constraint:* `UNIQUE (tenant_id, branch_id, local_code)`.
* *Aturan:* Kode lokal berfungsi sebagai alias pencarian cepat di kasir cabang, **bukan** pengganti SKU utama dan bukan barcode resmi.

---

# 4. ATRIBUT PRODUK DINAMIS

Mendukung karakteristik produk bervariasi tanpa menambah kolom tabel secara kaku:
* `product_attributes`: Master nama atribut (`Warna`, `Ukuran`, `Rasa`, `Material`).
* `product_attribute_values`: Pilihan nilai (`Merah`, `Biru`, `S`, `M`, `L`, `XL`).
* `product_variant_attribute_values`: Pivot pengikat varian dengan nilai atributnya.

---

# 5. KATEGORI BERJENJANG & MEREK

* `product_categories`: Kategori hierarkis menggunakan `parent_id` (`Makanan -> Makanan Ringan -> Biskuit`).
* `brands`: Master merek dagang tenant (`brand_name`, `logo`, `description`).

---

# 6. SATUAN & KONVERSI MULTI-SATUAN (UOM)

SalamPOS mengelola satuan barang dengan prinsip mutlak:

> **Stok fisik selalu dihitung dan disimpan dalam Satuan Dasar (Base Unit). Satuan tingkat tinggi (Dus, Box, Lusin) selalu dikonversi ke Satuan Dasar.**

### 6.1. Tabel `units` (Master Satuan Tenant)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `unit_name` VARCHAR(50) (Piece, Dus, Karton, Kilogram, Liter, Meter)
* `unit_symbol` VARCHAR(15) (Pcs, Dus, Box, Kg, L, M)
* `unit_category` ENUM('quantity', 'weight', 'volume', 'length', 'area', 'time')
* `decimal_places` TINYINT DEFAULT 0 (0 untuk Pcs/Dus; 2-4 untuk Kg/Gram/Liter)
* `is_active` BOOLEAN DEFAULT TRUE

### 6.2. Tabel `product_unit_conversions`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `unit_id` BIGINT UNSIGNED FK
* `conversion_factor` DECIMAL(20,6) (Contoh: 1 Dus = 24 Pcs -> Faktor: 24.000000)
* `is_purchase_unit` BOOLEAN DEFAULT TRUE (Dapat digunakan saat PO Pembelian)
* `is_sales_unit` BOOLEAN DEFAULT TRUE (Dapat digunakan saat Penjualan Kasir)
* `is_default_purchase` BOOLEAN DEFAULT FALSE
* `is_default_sales` BOOLEAN DEFAULT FALSE

*Constraint:* `UNIQUE (product_variant_id, unit_id)`

---

# 7. MULTI-BARCODE PER VARIAN & SATUAN

Satu produk dapat memiliki barcode berbeda untuk satuan yang berbeda (Barcode kaleng eceran vs Barcode karton/dus).

### 7.1. Tabel `product_barcodes`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `unit_id` BIGINT UNSIGNED FK (`units.id`)
* `barcode` VARCHAR(100) (EAN-13, UPC, Code-128, QR Code)
* `barcode_type` VARCHAR(30) DEFAULT 'EAN13'
* `is_primary` BOOLEAN DEFAULT FALSE
* *Index Wajib:* `UNIQUE (tenant_id, barcode)`

> **Logika Pemindaian Kasir:** Saat scanner kasir membaca barcode, sistem otomatis mengenali: (1) varian produk yang dimaksud, dan (2) satuan penjualan yang tepat (misal: otomatis memasukkan 1 Dus bukan 1 Pcs).

---

# 8. MEDIA PRODUK LINTAS SALURAN (`product_media`)

Menyimpan foto produk, banner varian, dan dokumen pendukung yang digunakan bersama oleh POS dan etalase toko online.
* `id`, `tenant_id`, `product_id`, `product_variant_id NULL`, `file_path`, `media_type: image/video/document`, `is_primary`, `sort_order`.

---

# 9. MANAJEMEN HARGA FLEKSIBEL (PRICING ENGINE)

Harga jual tidak dikunci pada tabel produk, melainkan dikelola melalui daftar harga (*Price Lists*) yang adaptif terhadap cabang, pelanggan, dan saluran penjualan.

### 9.1. Tabel Master Harga
* `price_lists`: Master daftar harga (`Retail Toko`, `Grosir Partai`, `Reseller VIP`, `Cabang Khusus Bali`, `Marketplace Shopee`).
* `price_list_items`:
  * `id`, `tenant_id`, `price_list_id`, `product_variant_id`, `unit_id`, `min_quantity`, `max_quantity NULL`, `unit_price`, `valid_from`, `valid_until`.
  * Mendukung harga bertingkat (*Tiered/Wholesale Pricing*), contoh: Beli 1-11 Pcs = Rp10.000; Beli $\ge 12$ Pcs = Rp8.500.
* `price_list_assignments`:
  * Mengikat daftar harga ke konteks spesifik: `branch_id NULL`, `customer_group_id NULL`, `customer_id NULL`, `sales_channel_id NULL`, `priority`.

### 9.2. Tujuh Tingkat Hirarki Prioritas Evaluasi Harga
Jika ditemukan lebih dari satu harga yang cocok pada saat transaksi kasir atau online, backend mengevaluasi harga dengan urutan prioritas resmi:

```text
1. Pelanggan Spesifik + Kanal Penjualan (Prioritas Tertinggi)
   │
2. Pelanggan Spesifik
   │
3. Kelompok Pelanggan + Kanal Penjualan
   │
4. Kelompok Pelanggan (misal: Harga Khusus Member VIP)
   │
5. Kanal Penjualan (misal: Harga Khusus Toko Online)
   │
6. Cabang Spesifik (misal: Harga Khusus Cabang Bandara)
   │
7. Harga Default Tenant (Prioritas Terendah / Fallback)
```

---

# 10. LISTING PRODUK KANAL E-COMMERCE (`product_channel_listings`)

Mengatur tampilan judul SEO, foto, dan deskripsi khusus untuk toko online atau marketplace tanpa merusak master produk internal:
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `online_store_id` BIGINT UNSIGNED NULL FK
* `sales_channel_account_id` BIGINT UNSIGNED NULL FK
* `channel_title` VARCHAR(255)
* `channel_description` TEXT NULL
* `channel_slug` VARCHAR(255) NULL
* `external_product_id` VARCHAR(100) NULL (ID produk di Shopee/Tokopedia)
* `listing_status` ENUM('draft', 'published', 'archived') DEFAULT 'published'

*Aturan:* Tepat satu dari `online_store_id` atau `sales_channel_account_id` wajib terisi.

---

# 11. KOMPOSISI PRODUK (BUNDLE, RESEP & MANUFAKTUR)

Mendukung 3 model komposisi produk terpadu:
1. **Bundle (Paket Retail):** Menjual paket yang langsung memotong stok komponen barang jadi saat terjual.
2. **Recipe (Formula F&B):** Menjual menu makanan/minuman yang memotong bahan baku (*raw material*) saat kasir menyelesaikan penjualan.
3. **Manufactured (Produksi Pabrikasi):** Proses kerja mengubah bahan baku menjadi barang jadi melalui surat perintah produksi.

### 11.1. Tabel Komposisi & Resep
* `product_compositions`: `id`, `tenant_id`, `product_variant_id`, `composition_type: bundle/recipe/manufactured`, `name`, `status`.
* `product_recipes`: Header formula versi resep (`product_composition_id`, `version`, `output_quantity`, `output_unit_id`, `effective_from`, `effective_until`).
* `product_recipe_items`: Rincian bahan (`product_recipe_id`, `component_variant_id`, `unit_id`, `quantity`, `wastage_percentage`).

### 11.2. Snapshot Komposisi Transaksi (`sale_item_components`)
Ketika produk paket atau resep terjual di Modul 3, rincian bahan yang dipotong dicatat ke tabel ini:
* `id`, `tenant_id`, `sale_item_id`, `component_variant_id`, `component_name_snapshot`, `quantity`, `base_quantity`, `unit_cost_snapshot`, `recipe_version`.
* *Jaminan Histori:* Jika bulan depan koki restoran mengubah takaran resep, riwayat HPP dan pemakaian bahan transaksi bulan lalu tetap 100% konsisten.

---

# 12. SNAPSHOT PRODUK PADA TRANSAKSI PENJUALAN

Setiap baris transaksi di Modul 3 **wajib menyimpan snapshot data produk**:
* `product_name_snapshot`
* `sku_snapshot`
* `barcode_snapshot`
* `unit_name_snapshot`
* `conversion_factor_snapshot`
* `unit_price`
* `cost_snapshot` (HPP)

> **Prinsip Immutability:** Perubahan nama barang, pembaruan SKU, perubahan harga master, atau pengeditan satuan di Modul 2 **tidak akan pernah** mengubah data transaksi finansial yang sudah terjadi di masa lalu.

---

# 13. DAFTAR 20 TABEL RESMI MODUL 2

| No. | Nama Tabel | Peran & Tanggung Jawab Utama |
|---:|---|---|
| 1 | `product_categories` | Kategori produk berjenjang (*Hierarchical Categories*) |
| 2 | `brands` | Master data merek dagang produk tenant |
| 3 | `products` | Master utama produk (Goods, Service, Raw Material, Package) |
| 4 | `product_variants` | Varian produk spesifik (unit pencatatan stok dan SKU unik) |
| 5 | `product_attributes` | Master nama atribut dinamis (Warna, Ukuran, Kapasitas) |
| 6 | `product_attribute_values` | Pilihan nilai dari atribut produk |
| 7 | `product_variant_attribute_values` | Relasi pengikat varian dengan nilai atributnya |
| 8 | `units` | Master satuan pengukuran tenant (Pcs, Box, Dus, Kg, Liter) |
| 9 | `product_unit_conversions` | Konversi satuan ke Base Unit per varian produk |
| 10 | `product_barcodes` | Multi-barcode per varian dan per satuan produk |
| 11 | `product_media` | Galeri foto, banner varian, dan berkas media katalog |
| 12 | `price_lists` | Master daftar harga (Retail, Grosir, Cabang, Marketplace) |
| 13 | `price_list_items` | Rincian harga per produk, satuan, dan tier kuantitas grosir |
| 14 | `price_list_assignments` | Penugasan daftar harga ke cabang, kelompok pelanggan, atau kanal |
| 15 | `branch_product_codes` | Kode tombol pencarian cepat lokal spesifik cabang toko |
| 16 | `product_channel_listings` | Tampilan etalase online, judul SEO, dan foto khusus kanal |
| 17 | `product_compositions` | Master identifikasi bundle, resep F&B, dan manufaktur |
| 18 | `product_recipes` | Versi formula komposisi bahan baku (*Bill of Materials*) |
| 19 | `product_recipe_items` | Rincian kebutuhan kuantitas bahan baku per versi resep |
| 20 | `sale_item_components` | Snapshot komponen/bahan baku yang dipotong saat penjualan |

---

# 14. KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 2 RESMI DIKUNCI.**

Modul 2 memberikan arsitektur produk yang sangat lentur namun disiplin:
- Satu produk digunakan bersama oleh POS kasir, e-commerce, dan marketplace.
- Konversi satuan multi-UOM berbasis Base Unit menjamin akurasi stok fisik di Modul 4.
- Evaluasi harga deterministik 7 tingkat menghilangkan kebingungan selisih harga.
- Snapshot transaksi menyeluruh menjamin integritas audit keuangan jangka panjang.
