# Master Audit SaaS Multi-Tenant SalamPOS 2.0

> **Repository:** `https://github.com/salamposid/salampos`  
> **Metode:** Audit statis menyeluruh 6 tahap (pelaksanaan perbaikan dilakukan bertahap setelah temuan terpetakan).  
> **Progres Pembenahan:** Fase 1–5 (`SEC-01`–`04`, `SEC-08`–`15`, `SEC-17`–`20`, `POS-01`–`04`, `POS-06`–`09`, `INV-01`–`06`, `FIN-01`–`05`, `FIN-07`–`08`, `SP-05`, `SP-08`, `SP-10`, `1.2`, `1.6`) selesai & terverifikasi (**59 passed / 483 assertions**).  
> **3 Syarat Kelayakan Komersial:** (1) Keamanan multi-tenant, (2) Integritas transaksi & akuntansi, (3) Keandalan offline POS.

---

## Ringkasan Awal Repository (`SP-01` s.d. `SP-11`)

- **Stack:** Laravel 13, PHP 8.3, MySQL/PostgreSQL, React 18 + TypeScript, Tailwind CSS, Vite, Laravel Sanctum, IndexedDB + Dexie.
- **Arsitektur:** Modular Monolith — 11 modul (`SaaS`, `Platform`, `Catalog`, `Sales`, `Inventory`, `Finance`, `CRM`, `Procurement`, `Omnichannel`, `Tax`, `Reporting`).

| ID | Temuan Awal | Prioritas |
| :--- | :--- | :---: |
| **SP-01** | `TenantContext` & `TenantScope` kondisional — tidak otomatis membatasi query jika konteks tenant belum terbentuk | **Kritis** |
| **SP-02** | Fallback `$user->tenant_id ?? 1` di `PosCashierController` & controller lain — harus ditolak jika tenant tidak valid | **Kritis** |
| **SP-03** | Middleware tenant belum konsisten pada seluruh route bisnis modul (mis. `SalesServiceProvider`) | **Kritis** |
| **SP-04** | `PosOfflineSyncController` memakai raw `DB::table()` alih-alih `PosSalesService` & `InventoryService` | **Kritis** |
| **SP-05** | Idempotency offline (`offline_sale_uuid` digenerate ulang jika bukan UUID) & data sukses langsung dihapus dari IndexedDB | **Tinggi** |
| **SP-06** | Race condition pembukaan shift kasir pada register yang sama | **Tinggi** |
| **SP-07** | Konsistensi kas fisik `CashierShiftService` untuk split payment, refund, pembatalan, & non-tunai | **Tinggi** |
| **SP-08** | Dokumentasi (`README`/`AGENTS.md`) menyebut FIFO, implementasi memakai `MovingAverageCostService` | **Tinggi** |
| **SP-09** | Keandalan Outbox, atomisitas transaksi, & pemantauan worker jurnal asinkron | **Kritis** |
| **SP-10** | Penumpukan file build lama di `public/assets/` & strategi cache Service Worker | **Menengah** |
| **SP-11** | Sebagian Feature Test bergantung pada data demo (`tenant_id = 1`, `branch_id = 1`, `warehouse_id = 1`) | **Menengah** |

---

## Tahap 1: Arsitektur & Database (Selesai — Audit Statis)

### A. Temuan Tahap 1 (Bagian 1)

| No | Prioritas | Area | Temuan & Rekomendasi |
| :---: | :---: | :--- | :--- |
| **1.1** | **Kritis** | Relasi lintas tenant | `sales` (`tenant_id`, `branch_id`, `warehouse_id`, `customer_id`, `user_id`) hanya memakai FK ID tunggal, belum composite FK `(tenant_id, ...)` meski `branches`/`warehouses` sudah punya `UNIQUE (tenant_id, id)`. |
| **1.2** | **Kritis** | Penerima barang | `create_customer_recipients_table.php` memiliki `tenant_id->default(1)` dan `customer_id` tanpa composite FK bertenant. Hapus `default(1)`, wajibkan dari `TenantContext`. |
| **1.3** | **Tinggi** | Cabang tanpa gudang | `sales.warehouse_id` wajib (`restrictOnDelete`). Perlu aturan jelas untuk cabang tanpa gudang / produk tanpa pelacakan stok sebelum mengubah `nullable`. |
| **1.4** | **Tinggi** | Detail transaksi | `sale_items`, `payment_allocations`, `sales_return_items`, `inventory_transaction_items`, `purchase_order_items`, `journal_entry_lines` masih pakai FK tunggal tanpa jaminan kesamaan tenant induk-detail. |
| **1.5** | **Tinggi** | Jurnal akuntansi | `journal_entry_lines` belum menjamin kesamaan tenant jurnal, COA, dan cabang; status default `posted` harus dipastikan hanya terbentuk setelah validasi debit = kredit. |
| **1.6** | **Tinggi** | Idempotency offline | `sales.offline_sale_uuid` dan `payments.idempotency_key` baru `index` biasa, bukan `unique` per tenant. |
| **1.7** | **Sedang–Tinggi** | Inventory & HPP | Verifikasi `available_qty = on_hand_qty - reserved_qty`, saldo ganda, row locking penjualan bersamaan, & konsistensi Moving Average. |
| **1.8** | **Sedang** | Histori penerima | Snapshot `recipient_name` di `sales` sudah tepat; pastikan `recipient_id` terikat ke pelanggan terpilih & aman saat penerima dihapus. |

### B. Temuan Lanjutan Tahap 1 (Bagian 2)

| No | Prioritas | Area | Temuan |
| :---: | :---: | :--- | :--- |
| **1.9** | **Kritis** | Hak akses pengguna | `user_role_assignments` & `user_branch_access` (`tenant_id`, `user_id`, `role_id`, `branch_id`) memakai FK biasa tanpa jaminan seluruh referensi berasal dari tenant yang sama. |
| **1.10** | **Tinggi** | Hak akses cabang | Unique `(tenant_id, user_id, role_id, branch_id)` tidak mencegah duplikasi role global karena MySQL mengizinkan multiple `NULL` pada unique index. |
| **1.11** | **Tinggi** | Persediaan | `inventory_balances` punya unique index dengan `warehouse_location_id` nullable → MySQL mengizinkan banyak baris `NULL` identik (risiko saldo ganda). |
| **1.12** | **Tinggi** | Lokasi gudang | `warehouse_locations.parent_id` dan relasi lokasi di tabel saldo/transaksi tidak menjamin lokasi berada di gudang yang sama. |
| **1.13** | **Tinggi** | Transfer stok | `stock_transfers` tidak menjamin di level DB bahwa gudang asal & tujuan milik tenant sama dan bukan gudang yang sama. |
| **1.14** | **Tinggi** | Akuntansi | `account_mappings.account_id` dan `chart_of_accounts.parent_id` belum menjamin akun berasal dari tenant yang sama. |
| **1.15** | **Tinggi** | Periode akuntansi | Belum ada constraint pencegah rentang tanggal tumpang tindih antar `accounting_periods` terbuka. |
| **1.16** | **Tinggi** | Offline sync | `offline_sync_batches.batch_uuid` unik global, `offline_sync_items.item_uuid` hanya unik per batch — perlu jaminan retry tidak memproses ulang di batch berbeda. |
| **1.17** | **Tinggi** | Pembayaran | `payment_allocations` memakai relasi polimorfik tanpa FK — wajib validasi kesamaan tenant antara pembayaran, alokasi, dan target transaksi. |
| **1.18** | **Tinggi** | Retur penjualan | `sales_return_items` menghubungkan retur, item penjualan, & produk dengan FK biasa tanpa jaminan satu transaksi & satu tenant. |

### C. Penilaian Sementara Tahap 1

| Area | Penilaian | Area | Penilaian |
| :--- | :--- | :--- | :--- |
| Struktur modular & pemisahan modul | **Baik** | Perhitungan HPP & implementasi akuntansi | **Belum terverifikasi** |
| Model multi-tenant & relasi DB | **Perlu penguatan** | Offline sync (idempotency) | **Perlu pemeriksaan** |
| Struktur inventory, penjualan, & akuntansi | **Baik** (perlu cek integritas) | Integritas data lintas tenant | **Risiko tinggi** |

**Catatan Pemeriksaan Lanjutan:**
- **Hak akses backend:** Wajib verifikasi keanggotaan user di tenant aktif, kepemilikan role oleh tenant, kepemilikan cabang oleh tenant, dan pendaftaran terminal POS pada cabang/tenant yang sesuai.
- **Akuntansi (7 cek service):** Pembuatan jurnal otomatis saat penjualan selesai, pemetaan akun tunai/transfer/QRIS, pemisahan pajak dari pendapatan, pencatatan HPP & persediaan bersamaan, imutabilitas jurnal `posted`, penolakan transaksi pada periode tertutup, dan sumber data Laba Rugi/Neraca.

---

## Tahap 2: Keamanan SaaS & Multi-Tenant (Bagian 1 — Audit Statis)

### A. Temuan Kritis (`SEC-01` s.d. `SEC-03`)

| ID | Prioritas | Lokasi | Temuan & Rekomendasi |
| :--- | :---: | :--- | :--- |
| **SEC-01** | **Kritis** | `TenantScope.php`, `TenantContext.php` | `TenantScope` hanya memfilter `tenant_id` jika `$context->hasTenant()` bernilai `true`. Jika konteks belum aktif, query Eloquent berjalan tanpa filter tenant (risiko kebocoran lintas tenant). **Rekomendasi:** Wajibkan konteks tenant untuk model tenant-scoped (lempar exception jika tidak ada konteks). |
| **SEC-02** | **Kritis** | `bootstrap/app.php`, `IdentifyTenant.php`, `SalesServiceProvider.php`, `Sales/Routes/api.php` | `IdentifyTenant` baru didaftarkan sebagai alias `'tenant'`, belum otomatis terpasang pada grup route bisnis (`auth:sanctum`). Middleware global `ValidateTenantHeader` hanya memvalidasi header, bukan mengisi `TenantContext`. |
| **SEC-03** | **Kritis** | `app/Models/User.php` | Terdapat fallback `$tenantId ?? 1` dan `$branchId ?? 1`. ID `1` bukan default aman pada SaaS multi-tenant. **Rekomendasi:** Hapus fallback ID `1`; hentikan operasi bila tenant/cabang tidak valid dari konteks request. |

### B. Temuan Keamanan Penting Lainnya (`SEC-04` s.d. `SEC-07`)

| ID | Prioritas | Lokasi | Temuan & Rekomendasi |
| :--- | :---: | :--- | :--- |
| **SEC-04** | **Tinggi** | `ValidateTenantHeader.php` | `super_admin` langsung `return true` sebelum memastikan cabang benar-benar ada dan milik tenant yang diminta. **Rekomendasi:** Tetap validasi eksistensi tenant/cabang/objek dan catat dalam audit trail. |
| **SEC-05** | **Tinggi** | `AuthController.php` | Fallback role ke `'cashier'` jika role assignment tidak ditemukan. **Rekomendasi:** Tolak login operasional bila tidak ada role assignment yang sah pada tenant/cabang terkait. |
| **SEC-06** | **Tinggi** | Login & RBAC | `user_branch_access` dan `user_role_assignments.branch_id` adalah dua sumber berbeda. Perlu dipastikan konsistensi role global vs cabang, efek langsung saat akses cabang dicabut, dan pencabutan token lama saat user dikeluarkan dari tenant. |
| **SEC-07** | **Tinggi** | `AuthController.php` | Tiket impersonasi platform (`90s`, `Cache::pull()`) menghasilkan token ber-ability `['platform:admin', 'role:super_admin']`, bukan token terbatas pada tenant tujuan. Pastikan pembatasan support mode, penutupan sesi, dan audit trail penuh. |

### C. Aspek yang Sudah Baik & Penilaian Sementara
- **Sudah baik:** Laravel Hash, Sanctum API auth, cek status user & keanggotaan `tenant_users` saat login, pencabutan token perangkat lama, logout hapus token aktif, tiket impersonasi acak sekali pakai, dan audit login (`TenantAuditLogger`).
- **Penilaian sementara:** Belum layak untuk produksi SaaS multi-tenant sebelum **SEC-01 s.d. SEC-03** ditelusuri dan diselesaikan.

### D. Lanjutan Pemeriksaan Tahap 2
1. Seluruh controller yang membaca `tenant_id` dan `branch_id`.
2. Implementasi authorization & permission pada endpoint.
3. Endpoint publik & endpoint yang hanya memakai `auth:sanctum`.
4. Pengelolaan file & dokumen antar-tenant.
5. Webhook Midtrans/Xendit & validasi signature.
6. Pembatasan token Sanctum & pencabutan akses.
7. Potensi IDOR pada transaksi, pelanggan, produk, dan laporan.

### D. Temuan Lanjutan Tahap 2 (`SEC-08` s.d. `SEC-14`)

| ID | Prioritas | Lokasi | Temuan & Rekomendasi |
| :--- | :---: | :--- | :--- |
| **SEC-08** | **Kritis** | `Platform/Routes/api.php`, `PlatformBillingController.php` | `gatewayWebhook()` langsung mengaktifkan langganan jika status `settlement`/`capture`/`paid`/`success` tanpa validasi signature provider, token webhook, verifikasi ke API provider, maupun cek kecocokan nominal `total_payable`. |
| **SEC-09** | **Kritis** | `PlatformBillingController.php` | `gatewayWebhook()` & `markInvoicePaidAndActivate()` tidak mengecek status invoice sudah `paid` sebelumnya, sehingga retry webhook berpotensi memperpanjang langganan berkali-kali. Wajib idempotent dengan kunci transaksi provider, lock invoice, & DB transaction. |
| **SEC-10** | **Tinggi** | `StoreSettingsController::index()` | Mengembalikan daftar cabang, karyawan, email/telepon, role, status akun, dan `last_login_at` tanpa `isAdminRole()`, sehingga kasir bisa mengakses data internal karyawan & pengaturan toko. |
| **SEC-11** | **Kritis** | `PosCashierController.php` | Pola berulang `$user->tenant_id ?? 1` dan `$validated['branch_id'] ?? $user->branch_id ?? 1` pada shift, mutasi kas, checkout, & riwayat; menerima `branch_id` dari payload/query tanpa cek hak cabang user. |
| **SEC-12** | **Tinggi** | `PlatformBillingController.php` | `tenantInvoices()`, `tenantCreateInvoice()`, `tenantUploadProof()` tidak membatasi role (seharusnya pembuatan invoice & upload bukti hanya untuk owner/admin). |
| **SEC-13** | **Tinggi** | `PosOfflineSyncController.php` | Endpoint sync membuat `PosTerminal` baru secara otomatis dari `device_id` payload / `X-Device-ID` / `'terminal-default'` tanpa otorisasi admin toko. |
| **SEC-14** | **Tinggi** | `PosOfflineSyncController.php` | Endpoint sync membuat gudang utama secara otomatis jika gudang cabang tidak ditemukan — bertentangan dengan desain cabang tanpa gudang & berisiko merusak integritas stok/akuntansi. |

### E. 7 Standar Otorisasi Backend Terpusat (Target Perbaikan)
1. Tenant harus selalu teridentifikasi dari konteks request tervalidasi.
2. Branch harus selalu tervalidasi jika operasi membutuhkan cabang.
3. Pengguna harus memiliki membership aktif pada tenant terkait.
4. Role dan permission diperiksa pada tenant yang sedang aktif.
5. Semua objek bisnis diperiksa kepemilikan tenant-nya (cegah IDOR).
6. Endpoint sensitif wajib tercatat di audit trail.
7. Tidak ada fallback `tenant_id` atau `branch_id` ke ID tertentu (`1`).

### F. Temuan Modul Bisnis Tahap 2 (`SEC-15` s.d. `SEC-23`)

| ID | Prioritas | Lokasi | Temuan & Rekomendasi |
| :--- | :---: | :--- | :--- |
| **SEC-15** | **Kritis** | `OmnichannelOrderController::handleWebhook()` | Menerima `tenant_id` dari payload (`?? 1`) dan langsung menandai `'payment_status' => 'paid'` tanpa validasi signature webhook, secret per akun marketplace, verifikasi eksternal, atau idempotency ID pesanan. |
| **SEC-16** | **Tinggi** | `InventoryController::adjust()` | Menerima `warehouse_id` dan `product_variant_id` dari klien tanpa validasi kepemilikan tenant eksplisit di controller (perlu dipastikan/diwajibkan di `InventoryService`). |
| **SEC-17** | **Tinggi** | `Finance/Routes/api.php`, `AccountingController` | Endpoint sensitif (`POST /journals`, Laba Rugi, Neraca, AR/AP, biaya, rekonsiliasi) hanya memakai `auth:sanctum` tanpa pembatasan role keuangan/akuntan. |
| **SEC-18** | **Tinggi** | `Procurement/Routes/api.php` | PO, penerimaan barang, landed cost, & tagihan supplier hanya memakai `auth:sanctum` tanpa permission pembelian/gudang. |
| **SEC-19** | **Tinggi** | `ProductCatalogController.php` | Fallback `tenant_id ?? 1` di `index()`, `store()`, `uploadImage()`, `saveBranchPrice()`, `resolvePrice()`, serta `branch_id` query tanpa cek hak akses cabang. |
| **SEC-20** | **Tinggi** | `CustomerController::kycPhoto()` | Foto KTP/selfie KYC hanya memeriksa keanggotaan tenant, belum membatasi role verifikator/admin maupun mencatat audit aksesnya. |
| **SEC-21** | **Tinggi** | Procurement & Omnichannel | Harga item (`items.*.unit_price`) berasal dari payload klien. POS internal wajib hitung server-side; marketplace wajib diverifikasi terhadap data pesanan eksternal & batas toleransi. |
| **SEC-22** | **Rendah–Menengah** | `ProductCatalogController::showImage()` | Endpoint publik `/products/{id}/image` mengambil file by `product_id` tanpa cek tenant — pastikan hanya menyajikan gambar katalog publik, bukan file internal. |
| **SEC-23** | **Tinggi** | `InventoryController` (`createWarehouse`, `updateWarehouse`) | Menerima `branch_id` dari request tanpa validasi eksplisit bahwa cabang tersebut milik tenant yang sama. |

### G. Arsitektur Keamanan Target (5 Lapisan Standar Backend)
Setiap endpoint bisnis wajib melewati urutan:
1. **Authentication** (`auth:sanctum` tervalidasi)
2. **Tenant Context** (tenant aktif & membership tervalidasi)
3. **Branch Context** (hak akses cabang bila operasi berbasis cabang)
4. **Permission** (RBAC sesuai modul & aksi)
5. **Resource Ownership** (validasi kepemilikan tenant pada seluruh entitas terkait)

---

## Tahap 3: Transaksi POS & Kasir (Selesai — Audit Statis)

### A. Temuan Tahap 3 (`POS-01` s.d. `POS-09`)

| ID | Prioritas | Lokasi | Temuan & Rekomendasi |
| :--- | :---: | :--- | :--- |
| **POS-01** | **Kritis** | `PosSalesService.php` | Transaksi bisa selesai (`completed`, `partially_paid`) saat `paidAmount < grandTotal` tanpa ditandai tempo dan tanpa membuat piutang (AR). Wajib lunas atau masuk skema kredit/AR valid dengan pelanggan. |
| **POS-02** | **Kritis** | `PosOfflineSyncController.php` | `syncBatch()` menulis langsung lewat `DB::table()` dan melewati `PosSalesService`, `TransactionCalculationPipeline`, `InventoryService`, `Payment`, AR, Loyalty, shift, & Outbox. Wajib disamakan ke jalur checkout utama. |
| **POS-03** | **Kritis** | `SalesReturnService.php` | Retur memanggil `recordStockIn()` dengan `unitCost: 0` sehingga `MovingAverageCostService` menurunkan HPP rata-rata secara keliru. Wajib gunakan HPP historis barang terjual & pisahkan barang layak jual vs rusak. |
| **POS-04** | **Tinggi–Kritis** | `SalesReturnService.php` | Refund dihitung `returnQty * unitPrice` tanpa alokasi ulang diskon/pajak, dan membuat `PaymentRefund` berstatus `completed` tanpa eksekusi mutasi kas/bank/gateway aktual. |
| **POS-05** | **Tinggi** | `PosSalesService.php`, `InventoryService.php` | Checkout belum meneruskan kebijakan stok minus (`$allowNegative = false`), padahal kebijakan bisnis SalamPOS mengizinkan penjualan dengan peringatan jika diatur aktif per tenant. |
| **POS-06** | **Tinggi** | `PosSalesService.php` | Nomor invoice memakai `count() + 1` per hari — rentan bentrok pada checkout bersamaan. Gunakan sequence/penomoran atomik per tenant/cabang/tanggal. |
| **POS-07** | **Tinggi** | `PosSalesService.php`, `PosOfflineSyncController.php` | `offline_sale_uuid` belum punya unique constraint `(tenant_id, offline_sale_uuid)`, dan UUID tidak valid digenerate ulang (`Str::uuid()`) saat sync sehingga retry berisiko duplikasi. |
| **POS-08** | **Tinggi** | `SalesReturnService.php` | `processReturn()` menjumlahkan `SalesReturnItem` tanpa mengecualikan retur berstatus `cancelled` (berbeda dengan `lookupSaleForReturn()`). |
| **POS-09** | **Tinggi** | `CashierShiftService.php` | Cek & pembuatan shift aktif belum dilindungi locking/unique constraint sehingga dua request bersamaan di register sama bisa membuka 2 shift. |

### B. Fondasi yang Sudah Baik & Prinsip Alur Ideal
- **Sudah baik:** Checkout utama pakai DB transaction, `lockForUpdate()` pada shift & stok, pemisahan `Payment`/`PaymentAllocation`, `TransactionCalculationPipeline`, `MovingAverageCostService`, reserve/release stok, dan domain event ke Outbox.
- **Prinsip utama:** Semua sumber penjualan (POS online, POS offline sync, Web Storefront, Marketplace terverifikasi, Penjualan tempo) harus bermuara ke satu pipeline checkout resmi agar stok, pembayaran, kas, HPP, dan jurnal selalu konsisten.
- **Urutan prioritas perbaikan Tahap 3:** `POS-02` → `POS-03` → `POS-01` → `POS-04` → `POS-05` → `POS-07` → `POS-06` → `POS-08` → `POS-09`.

---

## Tahap 4: Inventory & Procurement (Selesai — Audit Statis)

### A. Temuan Tahap 4 (`INV-01` s.d. `INV-08`)

| ID | Prioritas | Lokasi | Temuan & Rekomendasi |
| :--- | :---: | :--- | :--- |
| **INV-01** | **Kritis** | `MovingAverageCostService.php`, `InventoryService.php` | `reduceOnOutbound()` memotong `total_quantity` ke `max(0.0, ...)` saat stok fisik minus, sehingga ketika stok masuk lagi, sistem menganggap saldo awal nol dan HPP kehilangan kesinambungan. Wajib kebijakan valuasi & rekonsiliasi stok minus. |
| **INV-02** | **Kritis** | `GoodsReceiptService.php` | Parameter `warehouseId` diterima langsung tanpa validasi kepemilikan tenant, status aktif, dan kesesuaian cabang dengan PO. |
| **INV-03** | **Kritis** | `GoodsReceiptService.php` | Query `PurchaseOrderItem` hanya memfilter `tenant_id` & `id`, belum memfilter `purchase_order_id = $po->id` — item dari PO lain berisiko masuk ke penerimaan PO aktif. |
| **INV-04** | **Tinggi–Kritis** | `GoodsReceiptService.php` | `received_qty + acceptedQty` belum dibatasi agar tidak melebihi `ordered_qty` (kecuali ada pengaturan toleransi & persetujuan eksplisit). |
| **INV-05** | **Tinggi** | `PurchaseOrderService.php` | PO baru langsung berstatus `approved` dengan `approved_by_user_id = $userId ?? 1`. Wajib alur `Draft → Submitted → Approved/Rejected → Partially/Fully Received` & pisahkan pembuat vs penyetuju. |
| **INV-06** | **Tinggi** | `StockOpnameService.php` | Snapshot opname memakai `available_qty` padahal stok fisik harus dibandingkan dengan `on_hand_qty` (reservasi tidak boleh dianggap selisih surplus). |
| **INV-07** | **Tinggi** | `StockOpnameService.php` | Snapshot opname belum membekukan/merekonsiliasi mutasi barang masuk/keluar yang terjadi setelah `snapshot_time`. |
| **INV-08** | **Tinggi** | `GoodsReceiptService.php`, `SupplierInvoiceService.php` | Landed cost tambahan setelah Goods Receipt perlu alokasi proporsional antara sisa stok (update HPP) dan barang yang sudah terjual (koreksi HPP/jurnal), bukan dibebankan seluruhnya ke stok tersisa. |

### B. Keputusan Arsitektur & Alur Pengadaan
- **Moving Average per gudang** sudah tepat (memungkinkan HPP cabang berbeda & transfer antargudang membawa nilai HPP asal, bukan 0/harga jual).
- **Pemisahan dokumen wajib:** `Purchase Order` (pesanan) ≠ `Goods Receipt` (diterima & tambah stok) ≠ `Supplier Invoice` (tagihan/utang).
- **Catatan lanjutan:** Transfer antargudang & retur pembelian masih perlu verifikasi detail pada tahap implementasi.
- **Urutan prioritas perbaikan Tahap 4:** `INV-01` → `INV-02` → `INV-03` → `INV-04` → `INV-06` → `INV-07` → `INV-05` → `INV-08`.

---

## Tahap 5: Finance & Accounting (Selesai — Audit Statis)

### A. Temuan Kritis (`FIN-01` s.d. `FIN-06`)

| ID | Prioritas | Fokus & Lokasi | Temuan & Rekomendasi |
| :--- | :---: | :--- | :--- |
| **FIN-01** | **P0 / Kritis** | `GeneralLedgerService::createSaleJournal()`, `AccountsReceivableService::createFromSale()` | Potensi pengakuan pendapatan & piutang ganda pada penjualan kredit/tempo jika kedua service dipanggil untuk transaksi sama. Tetapkan 1 sumber pengakuan pendapatan & pisahkan kas diterima vs piutang tersisa. |
| **FIN-02** | **P0 / Kritis** | `ExpenseService::createExpenseVoucher()` | Posting jurnal beban dibungkus `try-catch` lalu diabaikan hanya dengan warning log. Kegagalan jurnal wajib membatalkan seluruh transaksi DB (atomik). |
| **FIN-03** | **P0 / Kritis** | `GeneralLedgerService::postJournal()` | `account_id` dan `branch_id` pada `journal_entry_lines` belum divalidasi kepemilikan tenant, status aktif, dan izin postingnya. |
| **FIN-04** | **P0 / Kritis** | `GeneralLedgerService` | Belum ada idempotency posting jurnal berdasarkan sumber transaksi — retry berpotensi membuat jurnal ganda. |
| **FIN-05** | **Kritis** | `GeneralLedgerService` | Nomor jurnal memakai hitungan harian (`count`) sehingga dua transaksi bersamaan berpotensi bentrok. |
| **FIN-06** | **P0 / Kritis** | Kas/Bank vs GL | Saldo kas/bank operasional dan jurnal buku besar tidak selalu memakai pemetaan akun yang sama (risiko selisih saldo operasional vs neraca). |

### B. Temuan Prioritas Tinggi (`FIN-07` s.d. `FIN-15`) & Laporan Keuangan

| ID | Prioritas | Temuan & Rekomendasi |
| :--- | :---: | :--- |
| **FIN-07** | **P1** | `postJournal()` baru memeriksa total debit = kredit; belum menolak nilai negatif, baris dengan debit & kredit sekaligus, atau baris nol-nol di level service. |
| **FIN-08** | **P1** | Jika `accounting_periods` tidak ditemukan, jurnal tetap diposting dengan `accounting_period_id = null`. Periode belum dibuka/dikonfigurasi seharusnya ditolak. |
| **FIN-09 & FIN-10** | **P1** | Pembayaran AR/AP belum memvalidasi `payment_method_id` milik tenant & kesesuaian akun kas/bank, belum punya idempotency pembayaran, dan pembayaran utang selalu mengkredit `cash_account` walau dana keluar dari rekening bank. |
| **FIN-11** | **P1** | `ExpenseService` mengambil akun tipe `expense` pertama untuk semua item alih-alih memakai pemetaan COA per `expense_category_id`. |
| **FIN-12** | **P1** | Rekonsiliasi bank baru membandingkan saldo buku vs saldo rekening koran, belum ada pencocokan mutasi bank per transaksi. |
| **FIN-13** | **Tinggi** | Akun keuangan contoh memakai nomor rekening statis (berisiko terbawa ke konfigurasi tenant). |
| **FIN-14** | **Tinggi** | Beberapa layanan masih memakai fallback `user_id = 1`. |
| **FIN-15** | **P1** | Route Finance hanya memakai `auth:sanctum` tanpa permission/RBAC khusus (jurnal, pengeluaran, pembayaran AR/AP). |

- **Laporan Keuangan (`FinancialReportService.php`):**
  - Laba rugi mengelompokkan HPP berdasarkan awalan kode `5-` (sebaiknya klasifikasi akun eksplisit).
  - Neraca menghitung laba berjalan dari awal tahun hingga tanggal laporan (selaraskan dengan periode fiskal & tutup buku).
  - Pastikan semua laporan bersumber dari jurnal tervalidasi yang sudah diposting, bukan menghitung ulang dari tabel operasional.
- **Fondasi yang sudah baik:** Double-entry GL, DB transaction, cek periode `closed`/`locked`, `lockForUpdate()` pada AR/AP & saldo rekening, outbox event, serta ketersediaan layanan COA & account mapping.

---

## Tahap 6: Frontend, Offline POS, PWA, dan Infrastruktur *(Berikutnya)*
1. **Frontend & UX:** Struktur React/TypeScript, responsivitas desktop/tablet/smartphone, alur kasir & navigasi, state & API.
2. **Offline POS:** IndexedDB/Dexie, antrean offline, sinkronisasi saat online, konflik data & duplikasi, keamanan token & data lokal.
3. **PWA:** Service Worker, instalasi aplikasi, cache & pembaruan versi, penanganan offline.
4. **Infrastruktur (Proxmox & Produksi):** Deployment, queue & scheduler, logging & monitoring, backup & pemulihan DB, pengamanan konfigurasi produksi.
