# SALAMPOS 2.0 — AUDIT RELASI 2.2-D: PERSEDIAAN, MUTASI, HPP & LOT
# PETA INTEGRITAS REFERENSIAL INVENTORY & COSTING ENGINE

**Proyek:** SalamPOS 2.0  
**Status:** DOKUMEN AUDIT ARSITEKTUR TAHAP 2.2-D  
**Lingkup:** Modul 4 (Tabel 63–80 pada Registry)  
**Prinsip Dasar:** *Single Multi-Dimensional Balance Table, Physical Stock Ledger, Moving Average Costing, In-Transit Transfer Control, Active Stock Count Reconciliation, Lot Expiry Tracking.*

---

## 1. STRUKTUR HIERARKI DOMAIN PERSEDIAAN & HPP

```text
                                [tenants]
                                    │
            ┌───────────────────────┼───────────────────────┐
            ▼                       ▼                       ▼
       [warehouses]       [product_variants]        [warehouse_locations]
            │                       │                       │
            ├───────────────────────┴───────────────────────┤
            ▼                                               ▼
   [inventory_settings]                            [inventory_balances]
            │                                   (On Hand/Reserved/Available)
            ▼                                               │
 [inventory_warehouse_settings]                             │
                                                            │
════════════════════════════════════════════════════════════╧══════════════════
                      BUKU BESAR MUTASI & HPP (COSTING)
══════════════════════════════════════════════════════════════════════════════
                                    │
       ┌────────────────────────────┼────────────────────────────┐
       ▼                            ▼                            ▼
 [transactions]              [cost_balances]             [reservations]
       │                        (MAC HPP)                (Omnichannel TTL)
       ▼                            │
[transaction_items] ──▶ (Item Ledger)│
       │                            ▼
       │                    [cost_adjustments]
       │                   (Rekonsiliasi Retroaktif)
       │
       ├────────────────────────────┬────────────────────────────┐
       ▼                            ▼                            ▼
[inventory_lots]          [inventory_lot_balances]      [inventory_serials]
 (FEFO / Expiry)                 (Saldo Lot)              (Nomor Seri Unik)

══════════════════════════════════════════════════════════════════════════════
                      TRANSFER ANTARGUDANG & OPNAME
══════════════════════════════════════════════════════════════════════════════
      [stock_transfers]                                [stock_counts]
             │                                                │
             ├──────────────────┐                             ├──────────────────┐
             ▼                  ▼                             ▼                  ▼
   [stock_transfer_items] [transfer_receipts]        [count_items]    [count_adjustments]
                               (Penerimaan Bertahap)  (Komparasi)      (Penyesuaian Fisik)
```

---

## 2. DAFTAR LENGKAP FOREIGN KEY & KARDINALITAS (BAGIAN 2.2-D)

| No. | Tabel Sumber (Child) | Kolom FK | Tabel Tujuan (Parent) | Kolom PK Induk | Kardinalitas | Nullable? | Aturan ON DELETE | Mekanisme Relasi & Validasi Integritas |
|---|---|---|---|---|---|---|---|---|
| 1 | `inventory_settings` | `tenant_id` | `tenants` | `id` | 1:1 | **NOT NULL** | **CASCADE** | Konfigurasi umum persediaan tingkat tenant. |
| 2 | `inventory_warehouse_settings`| `warehouse_id` | `warehouses` | `id` | 1:1 | **NOT NULL** | **CASCADE** | Konfigurasi batas stok per gudang. |
| 3 | `warehouse_locations` | `warehouse_id` | `warehouses` | `id` | 1:N | **NOT NULL** | **RESTRICT** | Struktur rak/bin penyimpanan bertingkat di dalam gudang. |
| 4 | `inventory_balances` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **RESTRICT** | **Satu-satunya tabel saldo stok fisik multi-dimensi**. |
| 5 | `inventory_balances` | `warehouse_id` | `warehouses` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Gudang fisik saldo barang. |
| 6 | `inventory_balances` | `warehouse_location_id`| `warehouse_locations`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Rak/bin spesifik lokasi penyimpanan. |
| 7 | `inventory_balances` | `product_variant_id`| `product_variants`| `id` | N:1 | **NOT NULL** | **RESTRICT** | Varian barang. Unique: `(warehouse_id, location_id, variant_id)`. |
| 8 | `inventory_transactions` | `warehouse_id` | `warehouses` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Header bukti transaksi mutasi barang. |
| 9 | `inventory_transaction_items`| `inventory_transaction_id`| `inventory_transactions`| `id`| 1:N | **NOT NULL**| **CASCADE**| Rincian mutasi fisik barang. |
| 10 | `inventory_transaction_items`| `product_variant_id`| `product_variants`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Varian yang bermutasi (dalam kuantitas Base Unit). |
| 11 | `inventory_transaction_items`| `warehouse_location_id`| `warehouse_locations`| `id`| N:1 | **NOT NULL**| **RESTRICT**| Lokasi rak asal/tujuan mutasi. |
| 12 | `inventory_transaction_items`| `inventory_lot_id`| `inventory_lots` | `id` | N:1 | **NULLABLE** | **RESTRICT** | Nomor batch/lot (wajib terisi jika barang berperekat lot). |
| 13 | `inventory_cost_balances`| `warehouse_id` | `warehouses` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Saldo nilai buku persediaan dan HPP Moving Average. |
| 14 | `inventory_cost_balances`| `product_variant_id`| `product_variants`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Varian produk. Unique: `(warehouse_id, variant_id)`. |
| 15 | `inventory_cost_adjustments`| `cost_balance_id`| `inventory_cost_balances`| `id`| 1:N | **NOT NULL**| **RESTRICT**| Penyesuaian HPP retroaktif dan variansi stok minus. |
| 16 | `inventory_reservations`| `warehouse_id` | `warehouses` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Gudang penyedia stok yang direservasi. |
| 17 | `inventory_reservations`| `product_variant_id`| `product_variants`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Varian produk yang dikunci (soft reservation). |
| 18 | `stock_transfers` | `source_warehouse_id`| `warehouses` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Gudang asal pengiriman barang. |
| 19 | `stock_transfers` | `destination_warehouse_id`| `warehouses`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Gudang tujuan penerimaan barang. |
| 20 | `stock_transfer_items`| `stock_transfer_id`| `stock_transfers`| `id`| 1:N | **NOT NULL** | **CASCADE** | Rincian komoditas barang yang ditransfer. |
| 21 | `stock_transfer_items`| `product_variant_id`| `product_variants`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Varian yang dipindahkan antargudang. |
| 22 | `stock_transfer_receipts`| `stock_transfer_id`| `stock_transfers`| `id`| 1:N | **NOT NULL** | **RESTRICT** | Konfirmasi penerimaan fisik transfer bertahap. |
| 23 | `stock_counts` | `warehouse_id` | `warehouses` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Gudang tempat sesi stok opname fisik berlangsung. |
| 24 | `stock_count_items` | `stock_count_id` | `stock_counts` | `id` | 1:N | **NOT NULL** | **CASCADE** | Rincian komparasi fisik vs sistem per varian per lokasi. |
| 25 | `stock_count_items` | `product_variant_id`| `product_variants`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Varian yang dihitung fisik saat opname. |
| 26 | `stock_count_adjustments`| `stock_count_id`| `stock_counts` | `id` | 1:1 | **NOT NULL** | **RESTRICT** | Dokumen penyesuaian selisih stok opname yang disahkan. |
| 27 | `inventory_lots` | `product_variant_id`| `product_variants`| `id`| 1:N | **NOT NULL** | **RESTRICT** | Master nomor batch dan tanggal kedaluwarsa. |
| 28 | `inventory_lot_balances`| `inventory_lot_id` | `inventory_lots` | `id` | N:1 | **NOT NULL** | **CASCADE** | Saldo sisa kuantitas per batch/lot. |
| 29 | `inventory_lot_balances`| `warehouse_location_id`| `warehouse_locations`| `id`| N:1 | **NOT NULL**| **RESTRICT**| Lokasi rak penyimpanan lot bersangkutan. |
| 30 | `inventory_serials` | `product_variant_id`| `product_variants`| `id`| 1:N | **NOT NULL** | **RESTRICT** | Master nomor seri unik individual (*Serial Number*). |

---

## 3. ATURAN INTEGRITAS BISNIS KHUSUS 2.2-D

### 1. Integritas Saldo Tunggal Multi-Dimensi (`inventory_balances`)
- Seluruh saldo fisik barang disimpan secara terpusat pada tabel `inventory_balances` dengan komposit unik:
  `UNIQUE KEY uq_balance_loc (tenant_id, warehouse_id, warehouse_location_id, product_variant_id)`.
- Rumus ketersediaan stok kasir & e-commerce:
  $$\text{Available Qty} = \text{On Hand Qty} - \text{Reserved Qty}$$
- Saldo tingkat gudang dihitung sebagai agregasi langsung `SUM(on_hand_qty)` per `warehouse_id`.

### 2. Pencegahan Balapan Mutasi (*Concurrency Control*)
- Setiap kali transaksi kasir atau pesanan online memotong stok, sistem wajib melakukan **Pessimistic Locking (`lockForUpdate`)** pada baris `inventory_balances` terkait di dalam blok `DB::transaction`.
- Diproteksi pula oleh *Atomic Conditional Decrement* di level SQL:
  `WHERE id = :balance_id AND (on_hand_qty - reserved_qty) >= :qty_needed`.

### 3. Rumus HPP Bergerak (*Moving Average Cost — MAC*)
- Saldo biaya tersimpan di `inventory_cost_balances`. Saat penerimaan barang (*Goods Receipt*) diposting di Modul 5:
  $$\text{New MAC} = \frac{(\text{Current Qty} \times \text{Current MAC}) + (\text{Incoming Qty} \times \text{Effective Unit Cost})}{\text{Current Qty} + \text{Incoming Qty}}$$
- *Effective Unit Cost* memperhitungkan harga beli faktur ditambah alokasi biaya pengiriman (*Landed Cost*).

### 4. Rekonsiliasi Stok Opname Berjalan (*Active Store Stock Take*)
- Penghitungan fisik saat toko tetap buka didukung tanpa bias transaksi menggunakan formula:
  $$\text{Discrepancy} = \text{Counted Qty} - (\text{System Snapshot Qty} + \Delta \text{Mutasi Pasca-Snapshot})$$
- Selisih disahkan supervisor melalui `stock_count_adjustments` yang menerbitkan mutasi masuk/keluar di `inventory_transaction_items` dan memicu jurnal selisih persediaan di Modul 6.
