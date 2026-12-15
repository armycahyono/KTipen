# SALAMPOS 2.0 — MASTER TABLE REGISTRY (203 TABEL KANONIKAL)
# TAHAP 2.1: DAFTAR INVENTARIS RESMI, PEMILIK DOMAIN & BATAS KEPEMILIKAN (REVISI FINAL)

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — BASELINE MASTER REGISTRY TAHAP 2.1  
**Total Tabel:** Tepat 203 Tabel Kanonikal  
**Prinsip Tata Kelola:** *Single Source of Truth, Zero Ambiguity, Strict Bounded Context.*

---

## 1. PENETAPAN KEPUTUSAN KHUSUS & ENAM TEMUAN AUDIT 2.1 (RESMI)

1. **Temuan 2.1-A (Akses Penulisan `integration_outbox`):**  
   Tabel `integration_outbox` adalah infrastruktur bersama (M11) yang dapat **ditulis oleh SELURUH MODUL (M1 s.d. M11)** yang menghasilkan Domain Event bisnis. Penulisan wajib berada dalam transaksi database (`DB::transaction`) yang sama dengan mutasi data sumber.
2. **Temuan 2.1-B (Pemisahan Kas Laci M3 vs Rekening Keuangan M6):**  
   - `cash_registers` & `cash_movements` (M3) mencatat operasional kas laci fisik kasir.  
   - `financial_accounts` & `financial_transactions` (M6) mencatat mutasi rekening kas/bank legal usaha.  
   - Kas laci dipetakan ke rekening kas tertentu (`financial_accounts.id`); penerimaan kas dari kasir tidak otomatis menggandakan saldo kas riil, melainkan direkonsiliasi secara idempotent.
3. **Temuan 2.1-C (Pemisahan Dokumen Pengeluaran `expenses` vs Mutasi Kas `financial_transactions`):**  
   - `expenses` dan `expense_items` (M6) mencatat pengakuan akrual beban operasional.  
   - `financial_transactions` mencatat arus kas riil keluar saat beban tersebut benar-benar dibayar/dilunasi.
4. **Temuan 2.1-D (Aturan Integritas Alokasi Beban Kantor Pusat ke Cabang):**  
   `financial_transaction_items` menampung alokasi beban dengan aturan: `original_amount` mencatat total pengeluaran pusat, `allocation_percentage` dan `allocated_amount` mencatat beban per `branch_id`, $\sum \text{allocated\_amount} \le \text{original\_amount}$. Alokasi ini adalah pembebanan akuntansi dan tidak menggandakan mutasi arus kas.
5. **Temuan 2.1-E (Sifat Generik `approval_requests`):**  
   Tabel `approval_requests` (M3) dirancang sebagai wadah permohonan otorisasi dengan relasi polimorfik terikat (`source_type`, `source_id`), melayani kebutuhan kasir (diskon, void, refund) maupun kebutuhan pengadaan/keuangan yang melewati ambang batas nominal, diawasi oleh mesin workflow M11.
6. **Temuan 2.1-F (Pajak Berbasis Varian Produk):**  
   Tabel `product_taxes` (M9) mengikat relasi langsung ke `product_variant_id` (bukan hanya `product_id`) untuk mendukung perbedaan perlakuan pajak antar-ukuran/varian.
7. **Standarisasi Nama `tax_categories`:**  
   Menggunakan nama resmi `tax_categories` pada Modul 9 (bukan `tax_types`).

---

## 2. INVENTARIS LENGKAP 203 TABEL PER DOMAIN

```text
KATEGORI TABEL:
[M] = Master Data | [T] = Transaksional | [L] = Ledger / Buku Besar
[C] = Konfigurasi & Aturan | [P] = Proyeksi & Analitik | [S] = Shared Services & Infrastruktur
```

### DOMAIN 1: SAAS PLATFORM, TENANCY & RBAC (MODUL 1 — 19 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 1 | `tenants` | [M] | Master identitas entitas usaha / badan hukum tenant | Read-only via TenantContext |
| 2 | `tenant_settings` | [C] | Konfigurasi preferensi bisnis fleksibel per tenant | Read-only via SettingsService |
| 3 | `tenant_domains` | [C] | Subdomain resmi tenant (`slug.salampos.id`) & custom domain | Read-only |
| 4 | `subscription_plans` | [M] | Master paket langganan platform SalamPOS | Read-only |
| 5 | `plan_entitlements` | [C] | Batasan kuota paket (maks cabang, user, gudang, offline) | Read-only via EntitlementService |
| 6 | `tenant_subscriptions` | [T] | Status aktif dan masa berlaku langganan tenant | Read-only |
| 7 | `modules` | [M] | Master katalog modul fungsional platform | Read-only |
| 8 | `plan_modules` | [C] | Pemetaan modul bawaan per paket langganan | Read-only |
| 9 | `tenant_modules` | [C] | Modul yang diaktifkan secara nyata untuk tenant | Read-only via ModuleGate |
| 10 | `users` | [M] | Akun identitas global pengguna platform | Read-only via AuthContext |
| 11 | `tenant_users` | [M] | Pivot keanggotaan pengguna di dalam organisasi tenant | Read-only |
| 12 | `branches` | [M] | Master cabang operasional toko milik tenant | Read-only via BranchService |
| 13 | `warehouses` | [M] | Master gudang penyimpanan (cabang maupun gudang pusat) | Read-only via WarehouseService |
| 14 | `permissions` | [M] | Kamus hak akses teknis sistem | Read-only |
| 15 | `roles` | [M] | Master peran pengguna yang dapat dikustomisasi per tenant | Read-only |
| 16 | `role_permissions` | [C] | Pivot relasi role dan izin hak akses | Read-only |
| 17 | `user_role_assignments` | [C] | Penugasan role ke user dengan batasan scope cabang | Read-only |
| 18 | `user_branch_access` | [C] | Daftar cabang yang diizinkan untuk dibuka oleh staf | Read-only |
| 19 | `pos_terminals` | [M] | Master komputer kasir/tablet kasir terdaftar per cabang | Read-only di Modul 3 |

### DOMAIN 2: MASTER PRODUK, VARIAN & MULTI-PRICING (MODUL 2 — 19 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 20 | `product_categories` | [M] | Kategori produk berjenjang (*hierarchical categories*) | Read-only di M3, M8, M10 |
| 21 | `brands` | [M] | Master data merek dagang produk tenant | Read-only di M3, M8, M10 |
| 22 | `products` | [M] | Master induk produk (Goods, Service, Raw Material, Package) | Read-only di M3, M4, M5, M8, M10 |
| 23 | `product_variants` | [M] | Varian produk spesifik (unit SKU & pelacakan stok utama) | Read-only di M3, M4, M5, M8, M10 |
| 24 | `product_attributes` | [M] | Master nama atribut varian (Warna, Ukuran, Kapasitas) | Read-only |
| 25 | `product_attribute_values` | [M] | Pilihan nilai dari atribut produk (Merah, XL, 500ml) | Read-only |
| 26 | `product_variant_attribute_values` | [M] | Pivot relasi pengikat varian dengan nilai atributnya | Read-only |
| 27 | `units` | [M] | Master satuan pengukuran tenant (Pcs, Box, Dus, Kg) | Read-only di M3, M4, M5 |
| 28 | `product_unit_conversions` | [M] | Nilai konversi ke Base Unit per satuan per varian produk | Read-only di M3, M4, M5 |
| 29 | `product_barcodes` | [M] | Multi-barcode per varian dan per satuan produk | Read-only di M3 (Scanner POS) |
| 30 | `product_media` | [M] | Galeri foto, banner varian, dan berkas media katalog | Read-only di M3, M8 |
| 31 | `price_lists` | [M] | Master daftar harga (Retail, Grosir, Cabang, Marketplace) | Read-only di M3, M8 |
| 32 | `price_list_items` | [M] | Rincian harga per produk, satuan, dan tier kuantitas grosir | Read-only via PricingEngine |
| 33 | `price_list_assignments` | [C] | Penugasan daftar harga ke cabang, grup pelanggan, kanal | Read-only via PricingEngine |
| 34 | `branch_product_codes` | [M] | Kode tombol pencarian cepat lokal spesifik cabang toko (PLU) | Read-only di M3 |
| 35 | `product_channel_listings` | [M] | Etalase online, judul SEO, deskripsi khusus kanal e-commerce | Read-only di M8 |
| 36 | `product_compositions` | [M] | Master identifikasi paket bundle, resep F&B, dan manufaktur | Read-only di M3 |
| 37 | `product_recipes` | [M] | Versi formula komposisi bahan baku (*Bill of Materials*) | Read-only di M3 |
| 38 | `product_recipe_items` | [M] | Rincian kebutuhan kuantitas bahan baku per versi resep | Read-only di M3 |

### DOMAIN 3: SALES, POS TERMINAL, SHIFT KASIR, PEMBAYARAN & RETUR (MODUL 3 — 24 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 39 | `sales` | [T] | Header transaksi penjualan omnichannel (POS, Order Pickup) | Read-only di M4, M6, M7, M10 |
| 40 | `sale_items` | [T] | Rincian item produk yang dijual beserta snapshot historis | Read-only di M4, M6, M10 |
| 41 | `sale_item_components` | [T] | Snapshot bahan/komponen bundle & resep yang terpotong | Read-only di M4 (potong stok) |
| 42 | `sale_item_taxes` | [T] | Snapshot rincian pajak per baris item belanjaan | Read-only di M6, M10 |
| 43 | `sale_discounts` | [T] | Rincian diskon item dan voucher promosi transaksi | Read-only di M6, M10 |
| 44 | `sale_additional_charges` | [T] | Snapshot biaya tambahan transaksi (service charge, ongkir) | Read-only di M6, M10 |
| 45 | `sale_additional_charge_taxes` | [T] | Snapshot rincian pajak atas biaya tambahan | Read-only di M6, M10 |
| 46 | `sale_number_sequences` | [C] | Counter urutan nomor faktur struk per cabang/terminal | Private M3 |
| 47 | `payment_methods` | [M] | Master metode pembayaran yang diaktifkan tenant | Read-only di M6, M8 |
| 48 | `payments` | [L] | **Universal Payment Ledger:** Arus uang riil (Tender, Change, Net) | Read-only di M6, M10 |
| 49 | `payment_allocations` | [T] | Alokasi pembayaran ke dokumen tagihan (`Sale`, `Receivable`) | Read-only di M6 |
| 50 | `payment_gateway_transactions` | [T] | Webhook payload, signature, dan raw status gateway bayar | Private M3 |
| 51 | `payment_refunds` | [T] | Dokumen otorisasi refund uang keluar kepada pelanggan | Memicu mutasi `payments` |
| 52 | `cash_registers` | [M] | Master laci kasir fisik meja kasir (*Hardware Register*) | Read-only di M6 |
| 53 | `cashier_shifts` | [T] | Sesi shift kerja kasir (buka, tutup, modal awal, selisih kas) | Read-only di M6, M10 |
| 54 | `cashier_shift_payments` | [T] | Rekapitulasi pembayaran non-tunai per metode per shift | Read-only di M6 (rekonsiliasi) |
| 55 | `cash_movements` | [L] | Mutasi uang masuk/keluar laci di luar penjualan kasir | Read-only di M6 |
| 56 | `sales_returns` | [T] | Header dokumen retur penjualan (merujuk ke `sales.id`) | Read-only di M4, M6, M7, M10 |
| 57 | `sales_return_items` | [T] | Rincian barang belanjaan yang diretur | Read-only di M4, M6 |
| 58 | `sales_return_inspections` | [T] | Catatan kondisi fisik barang retur (*sellable, quarantine, damaged*) | M4 membaca via InventoryService |
| 59 | `approval_requests` | [T] | **Permohonan otorisasi supervisor generik** (POS, PO, Expense, Adjust) | Dikelola Workflow M11 |
| 60 | `offline_sync_batches` | [S] | Pelacakan batch transaksi yang dikirim POS offline PWA | Private M3 |
| 61 | `offline_sync_items` | [S] | Status pemrosesan item per transaksi offline per batch | Private M3 |
| 62 | `pos_terminal_sync_states` | [S] | Status versi cache lokal dan timestamp sinkronisasi terminal | Private M3 |

### DOMAIN 4: PERSEDIAAN, MUTASI STOK, HPP & BATCH/LOT (MODUL 4 — 18 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 63 | `inventory_settings` | [C] | Konfigurasi umum inventori tenant (stok negatif, metode MAC) | Read-only via InventoryService |
| 64 | `inventory_warehouse_settings` | [C] | Konfigurasi per gudang (min/max stock, reorder point per varian) | Read-only |
| 65 | `warehouse_locations` | [M] | Struktur area, rak, lorong, dan bin penyimpanan bertingkat | Read-only |
| 66 | `inventory_balances` | [L] | **Satu-satunya tabel saldo stok fisik (On Hand, Reserved, Available)** | Read-only via InventoryService |
| 67 | `inventory_transactions` | [T] | Header transaksi mutasi persediaan beserta alasan bisnis | Read-only di M10 |
| 68 | `inventory_transaction_items` | [L] | **Buku besar fisik persediaan:** Rincian mutasi kuantitas, cost, lot | Read-only di M6, M10 |
| 69 | `inventory_cost_balances` | [L] | Saldo nilai buku persediaan dan HPP Moving Average (MAC) | Read-only di M6, M10 |
| 70 | `inventory_cost_adjustments` | [L] | Penyesuaian nilai persediaan dan rekonsiliasi variansi HPP | Memicu jurnal HPP M6 |
| 71 | `inventory_reservations` | [T] | Alokasi reservasi stok untuk pesanan omnichannel (TTL 30 mnt) | M8 memicu via service |
| 72 | `stock_transfers` | [T] | Header dokumen mutasi transfer antargudang | Read-only di M10 |
| 73 | `stock_transfer_items` | [T] | Rincian barang transfer (jumlah dikirim vs jumlah diterima) | Read-only di M10 |
| 74 | `stock_transfer_receipts` | [T] | Riwayat konfirmasi penerimaan fisik transfer bertahap di tujuan | Private M4 |
| 75 | `stock_counts` | [T] | Sesi stok opname fisik dan snapshot waktu opname berjalan | Read-only di M10 |
| 76 | `stock_count_items` | [T] | Rincian komparasi fisik vs sistem dengan formula rekonsiliasi | Private M4 |
| 77 | `stock_count_adjustments` | [T] | Penyesuaian persediaan hasil persetujuan opname | Memicu mutasi M4 & jurnal M6 |
| 78 | `inventory_lots` | [M] | Master data nomor batch dan tanggal kedaluwarsa (FEFO/FIFO) | Read-only di M3, M5 |
| 79 | `inventory_lot_balances` | [L] | Saldo persediaan yang tersisa per batch/lot per lokasi | Read-only via InventoryService |
| 80 | `inventory_serials` | [M] | Master nomor seri individual (*Serial Number Tracking*) | Read-only di M3, M5 |

### DOMAIN 5: PENGADAAN, SUPPLIER, PO & PENERIMAAN (MODUL 5 — 23 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 81 | `suppliers` | [M] | Master data rekanan pemasok barang dan penyedia jasa | Read-only di M6, M10 |
| 82 | `supplier_contacts` | [M] | Daftar PIC dan kontak personal di perusahaan pemasok | Read-only |
| 83 | `supplier_categories` | [M] | Kategori klasifikasi pemasok (Distributor, Grosir, Pabrik) | Read-only |
| 84 | `supplier_category_assignments`| [M] | Pemetaan multi-kategori rekanan pemasok | Read-only |
| 85 | `purchase_requisitions` | [T] | Header usulan permintaan pembelian internal (PR) | Private M5 |
| 86 | `purchase_requisition_items` | [T] | Rincian komoditas barang PR | Private M5 |
| 87 | `purchase_quotations` | [T] | Header permintaan penawaran harga rekanan (RFQ) | Private M5 |
| 88 | `purchase_quotation_items` | [T] | Rincian penawaran harga dan diskon dari supplier | Private M5 |
| 89 | `purchase_orders` | [T] | Header pesanan resmi pembelian ke pemasok (PO) | Read-only di M6, M10 |
| 90 | `purchase_order_items` | [T] | Rincian komoditas barang/jasa yang dipesan ke supplier | Read-only di M6, M10 |
| 91 | `goods_receipts` | [T] | Bukti fisik penerimaan barang di gudang (*Goods Receipt*) | Memicu mutasi stok M4 |
| 92 | `goods_receipt_items` | [T] | Rincian fisik barang yang diterima, status QC, dan batch/lot | M4 mencatat ke ledger |
| 93 | `supplier_invoices` | [T] | Header faktur tagihan resmi supplier (*Accounts Payable*) | Memicu `payables` di M6 |
| 94 | `supplier_invoice_items` | [T] | Rincian tagihan faktur, diskon, dan PPN Masukan | Read-only di M6, M10 |
| 95 | `supplier_invoice_receipts` | [T] | Relasi many-to-many faktur tagihan dan bukti penerimaan fisik | Read-only di M6 |
| 96 | `supplier_advances` | [T] | **Pelacakan uang muka pembelian terhadap PO & sisa saldo DP** | Read-only di M6 |
| 97 | `supplier_advance_allocations` | [T] | **Alokasi pemotongan uang muka ke faktur tagihan supplier** | Read-only di M6 |
| 98 | `purchase_landed_costs` | [T] | Header komponen biaya tambahan pengadaan (ongkir, bea cukai) | Read-only di M6 |
| 99 | `purchase_landed_cost_allocations` | [T] | **Alokasi biaya landed cost ke goods_receipt_items (update MAC)** | M4 mengonsumsi via service |
| 100| `purchase_returns` | [T] | Header dokumen pengembalian barang cacat/rusak ke pemasok | Memicu mutasi keluar M4 |
| 101| `purchase_return_items` | [T] | Rincian barang retur beserta alasan audit | Read-only di M4, M6 |
| 102| `supplier_credit_notes` | [T] | **Klaim nota kredit supplier (retur maupun diskon non-retur)** | Memicu pemotongan utang M6 |
| 103| `supplier_product_prices` | [M] | Ringkasan katalog harga beli terakhir dan supplier prioritas | Read-only |

### DOMAIN 6: TWO-TIER FINANCE & AKUNTANSI SAK (MODUL 6 — 24 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 104| `financial_accounts` | [M] | Master rekening kas, bank, e-wallet usaha (`branch_id NULL` = pusat) | Read-only di M3 |
| 105| `financial_transactions` | [L] | **Buku Mutasi Kas/Bank Tunggal (Idempotent dari Payments/Expenses)** | Read-only di M10 |
| 106| `financial_transaction_items` | [L] | Rincian alokasi biaya & **pembebanan alokasi kantor pusat ke cabang** | Read-only di M10 |
| 107| `financial_transfers` | [T] | Pencatatan transfer saldo pemindahan antarkas dan bank (+ biaya admin) | Read-only di M10 |
| 108| `receivables` | [T] | Buku pembantu piutang pelanggan (AR) dari transaksi penjualan tempo | Read-only di M7, M10 |
| 109| `receivable_adjustments` | [T] | Penyesuaian, koreksi selisih, dan penghapusan piutang (*Bad Debt*) | Read-only di M10 |
| 110| `payables` | [T] | Buku pembantu utang pemasok (AP) dari faktur supplier tempo | Read-only di M5, M10 |
| 111| `payable_adjustments` | [T] | Penyesuaian utang dan kompensasi nota kredit pemasok | Read-only di M10 |
| 112| `financial_advances` | [T] | Subledger uang muka umum (uang muka pelanggan B2B & operasional) | Read-only di M7 |
| 113| `financial_advance_allocations` | [T] | Alokasi pemotongan uang muka umum ke dokumen faktur | Read-only |
| 114| `expense_categories` | [M] | Kategori klasifikasi biaya operasional bertingkat | Read-only |
| 115| `expenses` | [T] | Header dokumen pengeluaran dan biaya operasional usaha | Read-only di M10 |
| 116| `expense_items` | [T] | Rincian baris pemecahan biaya dalam satu dokumen pengeluaran | Read-only di M10 |
| 117| `income_categories` | [M] | Kategori pendapatan di luar penjualan produk | Read-only |
| 118| `other_incomes` | [T] | Header bukti penerimaan kas non-operasional | Read-only di M10 |
| 119| `financial_reconciliations` | [T] | Sesi rekonsiliasi berkala buku bank vs rekening koran | Private M6 |
| 120| `financial_reconciliation_items` | [T] | Rincian pencocokan baris transaksi rekonsiliasi (*cleared items*) | Private M6 |
| 121| `currencies` | [M] | Master kode mata uang platform yang didukung | Read-only |
| 122| `exchange_rates` | [M] | Riwayat kurs konversi harian terhadap mata uang dasar tenant | Read-only |
| 123| `chart_of_accounts` | [M] | Daftar bagan akun standar akuntansi bertingkat (*COA*) | Read-only |
| 124| `journal_entries` | [T] | Header jurnal umum dan jurnal otomatis sistem (*Double-Entry*) | Read-only di M10 |
| 125| `journal_entry_lines` | [L] | Rincian debit dan kredit jurnal beserta penanda cabang (`branch_id`) | Read-only di M10 |
| 126| `account_mappings` | [C] | Konfigurasi pemetaan otomatis event bisnis ke akun COA | Private M6 |
| 127| `accounting_periods` | [C] | Manajemen periode pembukuan bulanan/tahunan dan kunci tutup buku | Private M6 |

### DOMAIN 7: PELANGGAN, PROFIL KREDIT & CRM LOYALITAS (MODUL 7 — 14 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 128| `customers` | [M] | Master data pelanggan perorangan B2C & korporat B2B | Read-only di M3, M6, M8, M10 |
| 129| `customer_addresses` | [M] | Multi-alamat pengiriman barang pesanan pelanggan | Read-only di M3, M8 |
| 130| `customer_groups` | [M] | Master kelompok segmentasi pelanggan & penetapan harga khusus | Read-only di M2, M3 |
| 131| `customer_group_assignments` | [M] | Relasi multi-kelompok untuk tiap pelanggan | Read-only |
| 132| `customer_contacts` | [M] | Multi-PIC kontak badan usaha pelanggan B2B (Purchasing, Finance) | Read-only |
| 133| `customer_accounts` | [M] | Kredensial login akun pembeli di portal web toko online | Read-only di M8 |
| 134| `customer_credit_profiles` | [C] | Batasan plafon kredit, limit saldo piutang, dan termin bayar tempo | M3 memeriksa limit |
| 135| `loyalty_programs` | [M] | Master skema aturan perolehan dan penukaran poin reward | Read-only di M3 |
| 136| `loyalty_accounts` | [L] | **Akun dan saldo poin aktif akumulasi per pelanggan** | Read-only di M3 |
| 137| `loyalty_transactions` | [L] | Buku besar mutasi perolehan, penukaran, dan *clawback* retur poin | M3 memicu via service |
| 138| `customer_rfm_segments` | [P] | Tabel proyeksi segmentasi perilaku belanja asinkron (RFM Worker) | Read-only di M3, M10 |
| 139| `customer_merge_logs` | [S] | Audit trail riwayat penggabungan akun pelanggan duplikat | Private M7 |
| 140| `customer_activities` | [T] | Catatan interaksi penjualan B2B, log kunjungan, komplain CRM | Read-only di M10 |
| 141| `customer_consents` | [C] | Rekaman izin komunikasi pemasaran (WhatsApp/Email Opt-in UU PDP) | Private M7 |

### DOMAIN 8: OMNICHANNEL, TOKO ONLINE & MARKETPLACE (MODUL 8 — 19 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 142| `online_stores` | [M] | Identitas dan konfigurasi subdomain toko online tenant | Read-only |
| 143| `store_settings` | [C] | Pengaturan checkout, jam operasional, dan durasi reservasi stok | Read-only |
| 144| `store_categories` | [M] | **Kategori produk tampilan visual khusus etalase toko online** | Read-only |
| 145| `store_category_products` | [M] | **Pemetaan produk katalog ke kategori toko online** | Read-only |
| 146| `carts` | [T] | Keranjang belanja pembeli terdaftar maupun pengunjung tamu (*Guest*) | Private M8 |
| 147| `cart_items` | [T] | Rincian komoditas produk dan varian di dalam keranjang belanja | Private M8 |
| 148| `sales_orders` | [T] | Dokumen pesanan masuk sebelum dikonfirmasi menjadi transaksi sales | Memicu `sales` di M3 |
| 149| `sales_order_items` | [T] | Rincian komoditas barang pesanan online beserta snapshot harga | Disalin ke `sale_items` M3 |
| 150| `order_fulfillments` | [T] | Unit kerja pemenuhan pesanan gudang (siap diambil vs dikirim) | Read-only di M4 |
| 151| `shipments` | [T] | Surat jalan pengiriman, nomor resi kurir, dan biaya ongkir riil | Read-only di M3 |
| 152| `shipping_providers` | [M] | Master integrasi kurir pengiriman (JNE, J&T, SiCepat, Kurir Toko) | Read-only |
| 153| `shipping_rates` | [C] | Tabel tarif pengiriman (zona asal/tujuan, berat, jarak flat) | Read-only |
| 154| `sales_channels` | [M] | Master jenis saluran penjualan (POS, Web Store, Shopee, Tokopedia) | Read-only di M2, M3 |
| 155| `sales_channel_accounts` | [M] | **Akun toko tenant di masing-masing saluran eksternal** | Read-only |
| 156| `channel_sync_logs` | [S] | Buku log audit sinkronisasi stok, katalog, dan pesanan marketplace | Read-only di M10 |
| 157| `promotions` | [C] | Program promosi diskon dengan batasan saluran (*applicable_channels*) | Read-only di M9 |
| 158| `coupons` | [C] | Master kode kupon voucher promosi | Read-only di M3, M9 |
| 159| `promotion_usages` | [T] | Log audit riwayat pemakaian kupon belanja oleh pelanggan | Read-only di M3 |
| 160| `webhook_events` | [S] | **Tabel pengaman idempotensi webhook masuk marketplace/eksternal** | Private M8 |

### DOMAIN 9: PAJAK, DISKON & PERHITUNGAN TRANSAKSI (MODUL 9 — 11 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 161| `tax_categories` | [M] | **Master kategori jenis pajak (PPN, PBJT Resto, Pajak Jasa)** | Read-only di M3, M5 |
| 162| `tax_rates` | [M] | Komponen tarif pajak persentase (11%, 10%) dan tanggal berlaku | Read-only di M3, M5 |
| 163| `tax_rules` | [C] | Aturan penerapan pajak per cabang/wilayah, scope jual/beli, inklusif/eksklusif | Digunakan Pipeline M9 |
| 164| `product_taxes` | [C] | **Pemetaan pajak langsung ke product_variant_id (termasuk bebas pajak)**| Digunakan Pipeline M9 |
| 165| `tax_settings` | [C] | Konfigurasi umum perpajakan tenant (status PKP/Non-PKP, default inklusif) | Digunakan Pipeline M9 |
| 166| `discount_rules` | [C] | Kebijakan diskon manual kasir (plafon persentase & nominal maksimal) | Digunakan di M3 |
| 167| `discount_approval_rules` | [C] | Ambang batas diskon yang mewajibkan otorisasi supervisor/PIN | Digunakan di M3 |
| 168| `additional_charge_types` | [M] | Master klasifikasi biaya tambahan (service charge, biaya packing, ongkir) | Digunakan di M3 |
| 169| `calculation_settings` | [C] | Pengaturan pipeline perhitungan (presisi desimal, mode kalkulasi baris) | Private M9 |
| 170| `calculation_rounding_rules`| [C] | Aturan pembulatan transaksi kasir (Floor, Ceiling, Nearest ke Rp100/500) | Digunakan di M3 |
| 171| `tax_exemptions` | [C] | Pengecualian dan fasilitas bebas pajak (SKB PPN, diplomatik, ekspor) | Digunakan Pipeline M9 |

### DOMAIN 10: LAPORAN, ANALITIK & DASHBOARD BISNIS (MODUL 10 — 16 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 172| `report_categories` | [M] | Klasifikasi kategori laporan (`sales`, `inventory`, `finance`, `procurement`) | Private M10 |
| 173| `report_definitions` | [M] | Kamus master laporan bawaan, sumber data, dan format ekspor | Private M10 |
| 174| `report_permissions` | [C] | Pemetaan izin akses laporan spesifik ke role pengguna | Private M10 |
| 175| `report_schedules` | [C] | Master jadwal pembuatan otomatis laporan (harian/mingguan/bulanan) | Private M10 |
| 176| `report_subscriptions` | [C] | Daftar penerima laporan terjadwal (Email/WhatsApp) beserta filternya | Private M10 |
| 177| `dashboard_definitions` | [M] | Master template dashboard per peran (Dashboard Owner, Kasir, Gudang) | Private M10 |
| 178| `dashboard_widgets` | [M] | Katalog komponen widget analitik (Grafik Omzet, Top 5 Produk, Saldo Kas) | Private M10 |
| 179| `user_dashboard_preferences` | [C] | Pengaturan personal pengguna (tata letak X/Y widget, status aktif/sembunyi) | Private M10 |
| 180| `report_exports` | [S] | Pelacakan proses pembuatan file ekspor asinkron (Excel/CSV via streaming worker) | Private M10 |
| 181| `report_snapshots` | [P] | Penyimpanan laporan statis resmi yang telah dibekukan (misal Laporan Tahunan) | Read-only |
| 182| `analytics_daily_sales` | [P] | Proyeksi agregasi omzet harian, diskon, HPP, laba kotor per cabang | Read-only |
| 183| `analytics_daily_products` | [P] | Agregasi performa penjualan produk dan margin harian | Read-only |
| 184| `analytics_daily_branches` | [P] | Agregasi komparasi performa harian antarcabang | Read-only |
| 185| `analytics_daily_customers` | [P] | Agregasi metrik belanja harian per kelompok pelanggan | Read-only |
| 186| `analytics_inventory_snapshots` | [P] | **Snapshot analitik:** Posisi saldo dan valuasi persediaan akhir hari | Read-only |
| 187| `analytics_refresh_logs` | [S] | Log audit proses pembaruan inkremental data agregat analitik | Private M10 |

### DOMAIN 11: NOTIFIKASI, AUDIT TRAIL, WORKFLOW & INTEGRASI (MODUL 11 — 16 TABEL)
| No. | Nama Tabel Kanonikal | Tipe | Tanggung Jawab Utama | Akses Modul Lain |
|---|---|---|---|---|
| 188| `system_notifications` | [S] | Notifikasi in-app dan status pengiriman pesan multi-kanal per user | Dipanggil oleh semua modul |
| 189| `notification_templates` | [C] | Templat pesan dinamis berbasis slug (WhatsApp, Email, In-app) | Read-only |
| 190| `user_notification_preferences`| [C] | Preferensi opt-in/opt-out notifikasi per kategori dan kanal | Read-only |
| 191| `audit_logs` | [S] | **Log audit mutasi data teknis (before/after diff), append-only, sanitasi rahasia** | Dipanggil oleh semua modul |
| 192| `activity_logs` | [S] | Narasi kronologis aktivitas bisnis pengguna (*human-readable action audit*) | Dipanggil oleh semua modul |
| 193| `workflow_definitions` | [M] | Definisi master alur persetujuan per tipe dokumen operasional | Read-only |
| 194| `workflow_steps` | [C] | Tahapan hirarkis persetujuan (*approval chain*), limit nominal, dan SLA | Read-only |
| 195| `approval_logs` | [S] | Jejak riwayat audit persetujuan/penolakan approval | Terikat ke `approval_requests` M3 |
| 196| `automation_rules` | [C] | Aturan Event-Condition-Action (ECA) dengan daftar aksi aman (*whitelisted*) | Private M11 |
| 197| `automation_execution_logs` | [S] | Riwayat eksekusi otomatisasi, status sukses/gagal, dan waktu eksekusi | Read-only di M10 |
| 198| `outbound_webhooks` | [C] | Registrasi endpoint webhook keluar, filter event, dan secret HMAC | Read-only |
| 199| `webhook_deliveries` | [S] | Log pengiriman webhook keluar, response code HTTP, dan retry backoff | Private M11 |
| 200| `api_keys` | [M] | Manajemen API key internal tenant untuk integrasi pihak ketiga (hash salted) | Auth middleware |
| 201| `external_service_credentials` | [C] | Vault kredensial terenkripsi simetris (token WA gateway, SMTP, kurir) | Private M11 |
| 202| `system_error_logs` | [S] | Observabilitas error tingkat tinggi, kegagalan integrasi, dan DLQ | Private M11 |
| 203| `integration_outbox` | [S] | **Pola Transactional Outbox:** Menjamin reliabilitas pengiriman event asinkron | **Ditulis oleh seluruh modul (M1 s.d. M11)** |

---

## 3. REKAPITULASI RESMI
- **Total Tabel:** Tepat **203 Tabel Kanonikal**.
- **Status Registrasi:** Baseline resmi disahkan, siap masuk ke Audit 2.2-A.
