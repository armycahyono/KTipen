# SALAMPOS 2.0 — TRANSACTION LIFECYCLE & MULTI-DIMENSIONAL STATE MACHINE (REVISI KANONIKAL)
# TAHAP 2.4: STANDARISASI SIKLUS HIDUP DATA, TRANSISI STATUS, REVERSAL & LIFECYCLE PAYMENT/AKUNTANSI

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — MASTER LIFECYCLE & STATE MACHINE STANDARDS  
**Lingkup:** Seluruh Dokumen Bisnis Transaksional SalamPOS 2.0 (203 Tabel Kanonikal)  
**Prinsip Utama:** *Multi-Dimensional State Separation, Explicit State Transitions, Immutable Posted Records, Coordinated Cross-Module Reversal.*

---

## 1. PEMISAHAN MULTI-DIMENSI STATUS OPERASIONAL

SalamPOS 2.0 secara resmi **MENOLAK pemaksaan status universal ke dalam satu kolom tunggal**. Setiap dokumen bisnis operasional memisahkan statusnya ke dalam dimensi-dimensi independen berikut:

```text
┌────────────────────────────────────────────────────────────────────────┐
│ 1. DOCUMENT STATUS (Kondisi Fisik & Keabsahan Dokumen)                 │
│    - Menunjukkan apakah dokumen masih konsep, sah dibukukan, batal.    │
│    - Nilai: draft, posted, void, cancelled.                            │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│ 2. APPROVAL STATUS (Proses Otorisasi Supervisor / Manajemen)           │
│    - Menunjukkan apakah dokumen memerlukan izin batas plafon/diskon.   │
│    - Nilai: none, pending_approval, approved, rejected.                │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│ 3. PAYMENT STATUS (Status Finansial & Arus Kas)                        │
│    - Menunjukkan posisi pelunasan tagihan secara terpisah.             │
│    - Nilai: unpaid, partially_paid, paid, overpaid.                    │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│ 4. FULFILLMENT / INVENTORY STATUS (Realisasi Fisik Barang)             │
│    - Menunjukkan pergerakan logistik penyerahan atau penerimaan barang.│
│    - Nilai: unfulfilled, partially_fulfilled, fulfilled, in_transit.  │
└────────────────────────────────────────────────────────────────────────┘
```

> **Contoh Kasus Riil:**  
> Sebuah transaksi penjualan kredit tempo (Modul 3) memiliki status:  
> `document_status = 'posted'` (Sah dibukukan, memotong stok fisik),  
> `payment_status = 'unpaid'` (Uang belum masuk, dicatat di `receivables`),  
> `fulfillment_status = 'fulfilled'` (Barang sudah diserahkan di kasir).

---

## 2. STATE MACHINE RESMI PER DOKUMEN OPERASIONAL UTAMA

---

### A. MODUL 3: PENJUALAN KASIR POS & OMNICHANNEL (`sales`)

#### 1. Tiga Dimensi Status Penjualan:
- **`document_status`:** `draft` -> `posted` -> `void` (atau `cancelled` jika batal saat draft).
- **`approval_status`:** `none` (normal) -> `pending_approval` (diskon/harga override kasir) -> `approved` / `rejected`.
- **`payment_status`:** `unpaid` (tempo / COD) -> `partially_paid` (DP / cicil) -> `paid` (lunas).
- **`fulfillment_status`:** `unfulfilled` (pesanan online) -> `partially_fulfilled` -> `fulfilled` (barang diserahkan).

#### 2. Aturan Pembatalan & Void (Situasi A vs Situasi B):
- **Situasi A — Barang Belum Diserahkan (`fulfillment_status = 'unfulfilled'`):**  
  Penjualan dapat di-`void` dengan otorisasi supervisor via `approval_requests`.  
  Sistem menerbitkan mutasi pembalik stok di `inventory_transaction_items`, membalik jurnal pendapatan di Modul 6, dan membatalkan piutang di `receivables`. Jika uang sudah terlanjur diterima, refund dana dicatat melalui `payment_refunds` di Modul 3.
- **Situasi B — Barang Sudah Diserahkan (`fulfillment_status = 'fulfilled'`):**  
  **DILARANG MENGGUNAKAN VOID.**  
  Pengembalian barang setelah diserahkan ke tangan konsumen merupakan peristiwa bisnis baru dan **WAJIB menggunakan dokumen `sales_returns`** yang disertai pemeriksaan kondisi fisik di `sales_return_inspections` (*sellable, quarantine, damaged*).

---

### B. MODUL 3: UNIVERSAL PAYMENT LEDGER (`payments`)

Pembayaran adalah entitas mandiri yang mencatat pergerakan uang riil. Status pembayaran pada tabel `payments`:

```text
┌───────────┐         Gateway Sukses / Verifikasi Fisik         ┌───────────┐
│  pending  │ ────────────────────────────────────────────────▶ │ confirmed │
└─────┬─────┘                                                   └─────┬─────┘
      │                                                               │
      ├──────────────────────────┐                                    ├──────────────────────────┐
      ▼ Gateway Timeout / Batal  ▼ Kartu Ditolak                      ▼ Refund Parsial           ▼ Refund Penuh
┌───────────┐              ┌───────────┐              ┌────────────────────┐       ┌───────────┐
│ cancelled │              │  failed   │              │ partially_refunded │       │ refunded  │
└───────────┘              └───────────┘              └────────────────────┘       └───────────┘
```

- `pending` -> Menunggu pembayaran QRIS dinamis / kartu / virtual account.
- `confirmed` -> Uang resmi diterima; memicu event `payment.received` ke outbox untuk pencatatan buku kas Modul 6.
- `failed` / `cancelled` -> Pembayaran gagal di gateway; tidak ada mutasi kas atau pelunasan tagihan.
- `refunded` / `partially_refunded` -> Pengembalian dana resmi ke pelanggan via `payment_refunds`.

---

### C. MODUL 4: MUTASI TRANSFER ANTARGUDANG (`stock_transfers`)

Mendukung penerimaan bertahap (*Partial Receipts*) dan penanganan barang rusak di jalan:

```text
┌───────────┐          Kirim Barang           ┌────────────┐
│   draft   │ ──────────────────────────────▶ │ in_transit │
└─────┬─────┘                                 └─────┬──────┘
      │ Batal                                       │
      ▼                                             ├──────────────────────────┐
┌───────────┐                                       ▼ Terima Sebagian          ▼ Terima Seluruhnya
│ cancelled │                             ┌────────────────────┐     ┌───────────┐
└───────────┘                             │ partially_received │ ──▶ │ completed │
                                          └────────────────────┘     └───────────┘
```

- `draft` -> Surat jalan disiapkan.
- `in_transit` -> Barang keluar dari gudang asal; saldo fisik gudang asal berkurang dan dicatat sebagai stok transit.
- `partially_received` -> Sebagian barang diterima gudang tujuan (tercatat di `stock_transfer_receipts`).
- `completed` -> Seluruh komoditas transfer telah diselesaikan secara fisik (termasuk pencatatan selisih barang hilang/rusak di perjalanan).

---

### D. MODUL 5: PESANAN PEMBELIAN & PENERIMAAN BARANG (`purchase_orders` & `goods_receipts`)

#### 1. Siklus Hidup Pesanan Pembelian (`purchase_orders`):
- `draft` -> Usulan pesanan pembelian dibuat oleh staf purchasing.
- `pending_approval` -> Nilai PO melebihi batas kewenangan staf; meminta approval manajer via Modul 11.
- `approved` -> PO disahkan dan dikirimkan secara resmi ke supplier.
- `partially_received` -> Barang tiba sebagian di gudang (tercatat bukti `goods_receipts`).
- `received` -> Seluruh kuantitas barang fisik telah lengkap diterima di gudang.
- `closed` -> **Penyelesaian Administratif Tuntas:** Seluruh tagihan `supplier_invoices` telah dicocokkan (3-Way Matching), uang muka telah dikompensasikan, atau sisa kuantitas yang tidak dapat dipenuhi supplier resmi dibatalkan.
- `cancelled` -> Dibatalkan sebelum ada penerimaan barang fisik.

#### 2. Siklus Hidup Penerimaan Barang Fisik (`goods_receipts`):
- `draft` -> Barang fisik tiba di area loading dock gudang; pemeriksaan Quality Control (QC) dan pencatatan nomor lot/batch berjalan.
- `posted` -> **Pengesahan Penerimaan Gudang:** Stok fisik resmi bertambah di `inventory_balances` via `InventoryService`, Moving Average Cost (MAC) diperbarui di `inventory_cost_balances`, dan event `goods_receipt.posted` diterbitkan ke outbox.

---

### E. MODUL 8: PESANAN TOKO ONLINE & MARKETPLACE (`sales_orders`)

Status pesanan online memisahkan konfirmasi toko dari status pelunasan pembayaran:

```text
┌──────────────────────┐         Disetujui Toko         ┌───────────┐
│ pending_confirmation │ ─────────────────────────────▶ │ confirmed │ (Memicu Sales M3)
└──────────┬───────────┘                                └─────┬─────┘
           │                                                  │
           ├──────────────────────────┐                       ▼
           ▼ Batal                    ▼ Timeout 30 Mnt  ┌───────────┐
     ┌───────────┐              ┌───────────┐           │processing │ (Gudang Menyiapkan)
     │ cancelled │              │  expired  │           └─────┬─────┘
     └───────────┘              └───────────┘                 │
                                                              ├──────────────────────────┐
                                                              ▼ Kirim Sebagian           ▼ Kirim Penuh
                                                    ┌────────────────────┐     ┌───────────┐
                                                    │ partially_fulfilled│ ──▶ │ fulfilled │
                                                    └────────────────────┘     └───────────┘
```

- `pending_confirmation` -> Pesanan masuk; sistem membuat *soft reservation* stok (durasi awal 30 menit).
- `confirmed` -> **Toko mengesahkan pesanan:** Dokumen `sales` resmi diterbitkan di Modul 3 (terlepas dari apakah bayar di muka, COD, atau tempo). Reservasi berubah menjadi komitmen pasti.
- `processing` -> Gudang menyiapkan pengepakan barang (`order_fulfillments`).
- `fulfilled` -> Barang diserahkan ke kurir atau diambil pembeli di toko (`shipments`).
- `cancelled` / `expired` -> Pesanan batal atau melewati batas waktu pembayaran; sistem melepaskan reservasi stok (*released*). Pembayaran yang terlambat tiba tidak boleh menghidupkan pesanan yang sudah *expired*.

---

### F. MODUL 6: JURNAL PEMBUKUAN AKUNTANSI (`journal_entries`)

Pencatatan akuntansi *Double-Entry* menganut aturan ketat SAK:

```text
┌───────────┐           Posting Jurnal Otomatis/Manual           ┌───────────┐
│   draft   │ ─────────────────────────────────────────────────▶ │  posted   │
└───────────┘                                                    └─────┬─────┘
                                                                       │ Koreksi Pembukuan
                                                                       ▼
                                                                 ┌───────────┐
                                                                 │ reversed  │
                                                                 └───────────┘
```

- `draft` -> Jurnal umum manual yang belum dibukukan (bebas diedit baris debit/kreditnya).
- `posted` -> **Jurnal telah sah dibukukan:**
  - Baris `journal_entry_lines` terkunci permanen (**DILARANG DIUBAH/DIHAPUS**).
  - Wajib memiliki total Debit = Total Kredit (seimbang).
  - Dilarang memposting ke periode akuntansi yang berstatus *locked* / tutup buku pada `accounting_periods`.
- `reversed` -> Jurnal yang dibatalkan karena pembatalan transaksi operasional asal.  
  *Aturan Reversal Jurnal:* Pembatalan tidak menghapus baris jurnal `posted`, melainkan menerbitkan **Jurnal Koreksi Pembalik (*Reversing Journal Entry*)** yang membalik posisi Debit dan Kredit dengan mereferensikan `reversal_of_entry_id = journal_entries.id`.

---

## 3. PROTOKOL KOORDINASI REVERSAL LINTAS MODUL (COORDINATED REVERSAL)

Ketika sebuah transaksi berstatus `posted` dibatalkan (misal Void Penjualan Kasir), sistem mengeksekusi koordinasi pembatalan lintas domain yang terikat dalam satu jejak audit lengkap:

```text
               AKSI VOID PENJUALAN (Modul 3: sales.status = 'void')
                                        │
           ┌────────────────────────────┼────────────────────────────┐
           ▼                            ▼                            ▼
[Modul 4: Inventori]          [Modul 6: Akuntansi]          [Modul 6: Piutang]
Terbitkan Mutasi Masuk        Terbitkan Jurnal Pembalik     Batalkan Piutang
(sale_void_reversal)          Debit Penjualan / Kredit Kas   (receivables = cancelled)
                                        │
                                        ▼ (Jika ada uang riil yang kembali)
                              [Modul 3: Payments]
                              Catat Dokumen Refund
                              (direction = 'outgoing')
```

### Data Rekonstruksi Audit Reversal:
Setiap kali pembatalan terjadi, sistem menyimpan metadata pelacakan lengkap tanpa membuat tabel baru:
- `voided_by` — ID pengguna yang mengeksekusi pembatalan.
- `voided_at` — Timestamp UTC saat pembatalan disahkan.
- `void_reason` — Alasan pembatalan resmi.
- `reversal_reference_id` — ID dokumen pembalik di modul persediaan dan jurnal akuntansi.
- Relasi ke `approval_requests.id` untuk membuktikan otorisasi supervisor via PIN/token.
