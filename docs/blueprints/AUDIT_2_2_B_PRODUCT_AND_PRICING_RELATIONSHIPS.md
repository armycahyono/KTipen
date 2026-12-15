# SALAMPOS 2.0 — AUDIT RELASI 2.2-B: PRODUK, VARIAN, SATUAN, KOMPOSISI & HARGA
# PETA INTEGRITAS REFERENSIAL MASTER PRODUK & MULTI-PRICING ENGINE

**Proyek:** SalamPOS 2.0  
**Status:** DOKUMEN AUDIT ARSITEKTUR TAHAP 2.2-B  
**Lingkup:** Modul 2 (Tabel 20–38 pada Registry)  
**Prinsip Dasar:** *Multi-UOM Hierarchy, Base Unit Invariance, Multi-Barcode Determinism, 7-Tier Pricing Resolution, Composition Integrity.*

---

## 1. STRUKTUR HIERARKI DOMAIN PRODUK & MULTI-PRICING

```text
                                [tenants]
                                    │
       ┌────────────────────────────┼────────────────────────────┐
       ▼                            ▼                            ▼
 [product_categories]            [brands]                     [units]
       │                            │                            │
       └────────────────────────────┼────────────────────────────┘
                                    │
                                    ▼
                                [products] (Header Produk)
                                    │
                     ┌──────────────┴──────────────┐
                     ▼                             ▼
           [product_variants]             [product_attributes]
           (Unit Pencatatan Stok)                  │
                     │                             ▼
                     │                 [product_attribute_values]
                     │                             │
                     ├─────────────────────────────┘
                     ▼
  [product_variant_attribute_values]
                     │
       ┌─────────────┼─────────────┬─────────────┬─────────────┐
       ▼             ▼             ▼             ▼             ▼
[product_barcodes] [media]  [conversions]  [compositions] [channel_listings]
                                   │             │
                                   ▼             ▼
                                [units]   [product_recipes]
                             (Base Unit)         │
                                                 ▼
                                      [product_recipe_items]
                                                 │
                                                 ▼ (Bahan Baku)
                                         [product_variants]

══════════════════════════════════════════════════════════════════════════════
                         STRUKTUR MULTI-PRICING ENGINE
══════════════════════════════════════════════════════════════════════════════
                               [price_lists]
                                     │
                     ┌───────────────┴───────────────┐
                     ▼                               ▼
            [price_list_items]            [price_list_assignments]
            (Variant + Unit + Tier)       (Branch / Customer Group / Channel)
```

---

## 2. DAFTAR LENGKAP FOREIGN KEY & KARDINALITAS (BAGIAN 2.2-B)

| No. | Tabel Sumber (Child) | Kolom FK | Tabel Tujuan (Parent) | Kolom PK Induk | Kardinalitas | Nullable? | Aturan ON DELETE | Mekanisme Relasi & Validasi Integritas |
|---|---|---|---|---|---|---|---|---|
| 1 | `product_categories` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Kategori milik tenant. |
| 2 | `product_categories` | `parent_id` | `product_categories`| `id` | 1:N | **NULLABLE** | **RESTRICT** | Self-referencing kategori berjenjang (*Adjacency List*). Parent wajib milik tenant yang sama. |
| 3 | `brands` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Merek dagang produk. |
| 4 | `products` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Master induk produk. |
| 5 | `products` | `category_id` | `product_categories`| `id` | N:1 | **NULLABLE** | **RESTRICT** | Kategori produk. Hapus kategori dilarang jika ada produk terikat. |
| 6 | `products` | `brand_id` | `brands` | `id` | N:1 | **NULLABLE** | **RESTRICT** | Merek produk. Hapus merek dilarang jika ada produk terikat. |
| 7 | `product_variants` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Varian produk spesifik. |
| 8 | `product_variants` | `product_id` | `products` | `id` | 1:N | **NOT NULL** | **CASCADE** | Master varian wajib terikat ke induk produk. Induk draft dihapus menghapus variannya. |
| 9 | `product_variants` | `primary_unit_id` | `units` | `id` | N:1 | **NOT NULL** | **RESTRICT** | **Base Unit:** Satuan dasar terkecil penyimpanan stok fisik. Tidak boleh dihapus jika dipakai varian. |
| 10 | `product_attributes` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Master nama atribut (Warna, Ukuran). |
| 11 | `product_attribute_values` | `attribute_id`| `product_attributes`| `id` | 1:N | **NOT NULL** | **CASCADE** | Nilai atribut (Merah, XL). |
| 12 | `product_variant_attribute_values` | `variant_id`| `product_variants` | `id` | N:1 | **NOT NULL** | **CASCADE** | Pivot varian-atribut. |
| 13 | `product_variant_attribute_values` | `attribute_value_id`| `product_attribute_values`| `id` | N:1 | **NOT NULL** | **RESTRICT** | Nilai atribut tidak boleh dihapus jika terpasang pada varian aktif. |
| 14 | `units` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Master satuan pengukuran tenant. |
| 15 | `product_unit_conversions` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Konversi satuan multi-UOM. |
| 16 | `product_unit_conversions` | `product_variant_id`| `product_variants`| `id` | N:1 | **NOT NULL** | **CASCADE** | Varian pemilik satuan bertingkat. |
| 17 | `product_unit_conversions` | `unit_id` | `units` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Satuan yang dikonversi (misal: Dus). |
| 18 | `product_barcodes` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Multi-barcode per varian dan satuan. |
| 19 | `product_barcodes` | `product_variant_id`| `product_variants`| `id` | N:1 | **NOT NULL** | **CASCADE** | Varian pemilik barcode. |
| 20 | `product_barcodes` | `unit_id` | `units` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Satuan yang terkait barcode tersebut. |
| 21 | `product_media` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Galeri berkas foto/media. |
| 22 | `product_media` | `product_id` | `products` | `id` | N:1 | **NOT NULL** | **CASCADE** | Induk produk pemilik media. |
| 23 | `product_media` | `product_variant_id`| `product_variants`| `id` | N:1 | **NULLABLE** | **CASCADE** | Varian spesifik (jika foto untuk warna/varian tertentu). |
| 24 | `price_lists` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Master daftar harga. |
| 25 | `price_list_items` | `price_list_id`| `price_lists` | `id` | N:1 | **NOT NULL** | **CASCADE** | Rincian harga per varian. |
| 26 | `price_list_items` | `product_variant_id`| `product_variants`| `id` | N:1 | **NOT NULL** | **RESTRICT** | Varian produk yang diberi harga. |
| 27 | `price_list_items` | `unit_id` | `units` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Satuan harga (Pcs / Dus). |
| 28 | `price_list_assignments`| `price_list_id`| `price_lists` | `id` | N:1 | **NOT NULL** | **CASCADE** | Penugasan daftar harga. |
| 29 | `price_list_assignments`| `branch_id` | `branches` | `id` | N:1 | **NULLABLE** | **CASCADE** | Cabang spesifik penerima daftar harga. |
| 30 | `price_list_assignments`| `customer_group_id`| `customer_groups`| `id` | N:1 | **NULLABLE** | **CASCADE** | Grup pelanggan (Member VIP / Grosir). |
| 31 | `price_list_assignments`| `sales_channel_id`| `sales_channels`| `id` | N:1 | **NULLABLE** | **CASCADE** | Kanal penjualan (Shopee / Online Store / POS). |
| 32 | `branch_product_codes` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Alias kode tombol kasir lokal cabang (PLU). |
| 33 | `branch_product_codes` | `branch_id` | `branches` | `id` | N:1 | **NOT NULL** | **CASCADE** | Cabang pemilik kode lokal. |
| 34 | `branch_product_codes` | `product_variant_id`| `product_variants`| `id` | N:1 | **NOT NULL** | **CASCADE** | Varian yang diwakili kode lokal tersebut. |
| 35 | `product_channel_listings`| `tenant_id`| `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Listing katalog e-commerce / marketplace. |
| 36 | `product_channel_listings`| `product_variant_id`| `product_variants`| `id` | N:1 | **NOT NULL** | **CASCADE** | Varian produk yang dilisting. |
| 37 | `product_channel_listings`| `online_store_id`| `online_stores` | `id` | N:1 | **NULLABLE** | **CASCADE** | Toko online tenant (Modul 8). |
| 38 | `product_channel_listings`| `sales_channel_account_id`| `sales_channel_accounts`| `id` | N:1 | **NULLABLE** | **CASCADE** | Akun toko marketplace (Modul 8). |
| 39 | `product_compositions` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Master komposisi bundle / resep / manufaktur. |
| 40 | `product_compositions` | `product_variant_id`| `product_variants`| `id` | 1:1 | **NOT NULL** | **CASCADE** | Varian produk barang jadi / menu F&B. Unique: `(tenant_id, product_variant_id)`. |
| 41 | `product_recipes` | `product_composition_id`| `product_compositions`| `id` | 1:N | **NOT NULL** | **CASCADE** | Versi formula resep (*versioned BOM*). |
| 42 | `product_recipe_items` | `product_recipe_id`| `product_recipes`| `id` | N:1 | **NOT NULL** | **CASCADE** | Rincian bahan baku resep. |
| 43 | `product_recipe_items` | `component_variant_id`| `product_variants`| `id` | N:1 | **NOT NULL** | **RESTRICT** | Varian bahan baku (*raw material*). Wajib ada di master varian. |
| 44 | `product_recipe_items` | `unit_id` | `units` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Satuan pemakaian bahan baku. |

---

## 3. ATURAN INTEGRITAS BISNIS KHUSUS 2.2-B

### 1. Invariansi Satuan Dasar (*Base Unit Invariance*)
- Setiap varian produk memiliki `primary_unit_id` yang menjadi **Base Unit (Satuan Terkecil)** mutlak untuk persediaan.
- Pada tabel `product_unit_conversions`, baris dengan `unit_id = product_variants.primary_unit_id` memiliki `conversion_factor = 1.000000` (terkunci otomatis).
- Satuan bertingkat lainnya (misal: 1 Box = 12 Pcs, 1 Dus = 144 Pcs) wajib memiliki `conversion_factor > 1.000000` yang merujuk langsung ke Base Unit.
- Seluruh mutasi persediaan di Modul 4 selalu dicatat dalam kuantitas Base Unit untuk mencegah kesalahan pembulatan desimal.

### 2. Keunikan Multi-Barcode per Satuan (*Barcode Determinism*)
- Skema indeks wajib: `UNIQUE KEY uq_barcode_tenant (tenant_id, barcode)`.
- Satu barcode hanya boleh menunjuk tepat ke satu kombinasi `(product_variant_id, unit_id)`.
- *Logika Scanner POS Kasir:* Ketika barcode dipindai kasir, sistem langsung mengetahui varian dan satuan jualnya (misal memindai barcode karton otomatis memasukkan kuantitas 1 Dus, bukan 1 Pcs).

### 3. Evaluasi Harga Bertingkat 7-Tier (*Deterministic Pricing Engine*)
Query resolusi harga kasir dan e-commerce mengevaluasi tabel `price_list_assignments` dan `price_list_items` dengan urutan prioritas строго:
1. `customer_id` terisi AND `sales_channel_id` terisi (Prioritas 1 - Tertinggi)
2. `customer_id` terisi saja (Prioritas 2)
3. `customer_group_id` terisi AND `sales_channel_id` terisi (Prioritas 3)
4. `customer_group_id` terisi saja (Prioritas 4 - Member VIP)
5. `sales_channel_id` terisi saja (Prioritas 5 - Khusus Online / Marketplace)
6. `branch_id` terisi saja (Prioritas 6 - Khusus Cabang Bandara / Mall)
7. Fallback Default Tenant: Daftar harga retail utama tenant (Prioritas 7 - Terendah)

### 4. Integritas Resep & Bahan Baku (*Versioned BOM*)
- Tabel `product_recipe_items.component_variant_id` dilarang mereferensikan dirinya sendiri (`component_variant_id != product_compositions.product_variant_id`) untuk mencegah rekursi sirkular tak terhingga.
- Ketika menu restoran atau paket bundle terjual di kasir, sistem tidak mengubah master resep, melainkan menyalin snapshot resep aktif ke tabel `sale_item_components` di Modul 3.
