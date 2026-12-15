# SALAMPOS 2.0 — ATOMICITY & ASYNCHRONOUS PROCESSING STANDARDS
# TAHAP 2.5: BOUNDARY MATRIX TRANSAKSI ATOMIK (ACID) VS EVENTUAL CONSISTENCY (OUTBOX)

**Proyek:** SalamPOS 2.0  
**Status:** DOKUMEN AUDIT ARSITEKTUR TAHAP 2.5 (CONCURRENCY & CONSISTENCY)  
**Lingkup:** Alur Kerja Transaksional & Integrasi Antarmodul  
**Tujuan Dokumen:** Menegakkan batasan yang tidak dapat ditawar antara proses yang wajib berada dalam satu blok transaksi database (`DB::transaction`) dan proses yang diproses secara asinkron melalui antrean (*queue worker*).

---

## 1. PRINSIP DUALITAS TRANSAKSI SALAMPOS 2.0

```text
┌────────────────────────────────────────────────────────────────────────┐
│                   TRANSAKSI INTRO-DATABASE (STRICT ACID)               │
│  "Semua perubahan status operasional lokal, fisik stok, uang laci, dan │
│   pembentukan outbox record WAJIB selesai dalam 1 transaksi database." │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │ Commit DB Berhasil
                                     ▼
┌────────────────────────────────────────────────────────────────────────┐
│               PEMROSESAN ASINKRON (EVENTUAL CONSISTENCY)               │
│  "Pencatatan jurnal akuntansi, pembaruan analitik, webhook keluar,     │
│   dan notifikasi WA/Email diproses via Redis Queue Worker."            │
└────────────────────────────────────────────────────────────────────────┘
```

---

## 2. MATRIKS KLASIFIKASI KONSISTENSI LENGKAP

| Proses Operasional Bisnis | Modul Terlibat | Mekanisme | Penjelasan Batasan Teknis |
|---|---|---|---|
| **Posting Penjualan Kasir POS (Online)** | M3, M4, M11 | **STRICT ACID** | Dalam 1 blok `DB::transaction()`: Simpan `sales`, `sale_items`, `payments`, kurangi stok via `InventoryService` dengan `lockForUpdate`, dan tulis event `sale.posted` ke `integration_outbox`. Jika stok kurang atau DB error, seluruhnya di-rollback. |
| **Penerimaan Uang Kasir (Split Payment)**| M3 | **STRICT ACID** | `payments` dan `payment_allocations` disimpan bersamaan dengan faktur struk penjualan. |
| **Posting Penerimaan Barang (GRN)** | M5, M4, M11 | **STRICT ACID** | Simpan `goods_receipts`, tambah saldo fisik di `inventory_balances` via `InventoryService`, hitung ulang Moving Average Cost di `inventory_cost_balances`, dan tulis event `goods_receipt.posted` ke `integration_outbox`. |
| **Transfer Antargudang — Pengiriman** | M4 | **STRICT ACID** | Ubah status `stock_transfers` menjadi `in_transit`, potong stok di gudang asal, catat saldo transit. |
| **Transfer Antargudang — Penerimaan** | M4 | **STRICT ACID** | Catat `stock_transfer_receipts`, tambah stok di gudang tujuan, selesaikan selisih jika ada. |
| **Otorisasi Supervisor Kasir (PIN)** | M3, M11 | **STRICT ACID** | Validasi PIN supervisor, setujui `approval_requests`, dan catat `approval_logs`. |
| **Posting Jurnal Akuntansi Double-Entry**| M6 | **EVENTUAL CONSISTENCY** | Worker membaca event dari outbox (`sale.posted`, `goods_receipt.posted`) dan membuat `journal_entries` & `journal_entry_lines`. Jika worker sempat terhenti, transaksi kasir toko tidak terganggu. |
| **Pembaruan Saldo Proyeksi Analitik** | M10 | **EVENTUAL CONSISTENCY** | Worker analitik mengagregasi data harian ke `analytics_daily_sales` dan `analytics_daily_products`. |
| **Pembaruan Skor & Segmen RFM Pelanggan**| M7 | **SCHEDULED CRON** | Dihitung berkala tengah malam via background worker; kasir hanya membaca hasil segmentasi instan. |
| **Pengiriman Notifikasi WhatsApp / Email**| M11 | **EVENTUAL CONSISTENCY** | Worker notifikasi memanggil API provider eksternal; kegagalan jaringan telko tidak membatalkan penjualan kasir. |
| **Pengiriman Outbound Webhook** | M11 | **EVENTUAL CONSISTENCY** | Worker webhook mengirim payload dengan HMAC-SHA256 signature dan retry backoff eksponensial. |
| **Sinkronisasi Transaksi POS Offline** | M3, M4, M11 | **BATCH IDEMPOTENT ASYNC** | Terminal PWA mengirim batch transaksi offline saat kembali terhubung ke internet. Server memproses per transaksi secara atomik dengan validasi idempotency (`offline_sale_uuid`). |

---

## 3. PROTOKOL PENJAMINAN RELIABILITAS OUTBOX (TRANSACTIONAL OUTBOX)

Untuk menjamin tidak ada event yang hilang antara transaksi database dan message broker:

```php
// CONTOH KONTRAK IMPLEMENTASI DI SERVICE LAYER LARAVEL
DB::transaction(function () use ($saleDTO) {
    // 1. Simpan Transaksi Penjualan (Modul 3)
    $sale = Sale::create($saleDTO->toHeaderArray());
    $sale->items()->createMany($saleDTO->toItemsArray());
    
    // 2. Potong Stok Fisik via Kontrak Service Modul 4 (Atomic Lock)
    app(InventoryServiceInterface::class)->deductStockForSale($sale);
    
    // 3. Simpan Pembayaran Kasir (Modul 3)
    $payment = Payment::create($saleDTO->toPaymentArray());
    $sale->allocations()->create(['payment_id' => $payment->id, 'amount' => $payment->net_amount]);
    
    // 4. Tulis Event Domain ke Transactional Outbox (Modul 11)
    IntegrationOutbox::create([
        'tenant_id' => $sale->tenant_id,
        'event_type' => 'sale.posted',
        'aggregate_type' => 'sale',
        'aggregate_id' => $sale->id,
        'payload' => (new SalePostedEventDTO($sale))->toArray(),
        'status' => 'pending'
    ]);
});
// 5. Worker Background (Queue Daemon) membaca outbox berstatus pending dan mendistribusikan ke listener M6, M7, M10, M11.
```
