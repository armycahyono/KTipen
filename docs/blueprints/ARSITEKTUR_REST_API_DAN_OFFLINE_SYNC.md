# ARSITEKTUR REST API, FORMAT PAYLOAD & PROTOKOL OFFLINE SYNC
# SALAMPOS 2.0 API & PWA OFFLINE SYNCHRONIZATION SPECIFICATION

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — BASELINE RESMI (CANONICAL ALIGNED)  
**Tujuan Dokumen:** Menetapkan standar komunikasi API (REST, JSON envelope, status code, error RFC 7807), autentikasi JWT/Sanctum, struktur payload Domain Event baku, serta protokol sinkronisasi offline-to-online dua arah untuk React PWA POS.

---

# BAGIAN I — STANDAR ARSITEKTUR REST API

## 1. Konvensi Endpoint & Versi API

Seluruh endpoint API SalamPOS 2.0 menggunakan prefix versi `/api/v2/`.
Format URL menggunakan *kebab-case* jamak (*plural*):
- `GET    /api/v2/pos/products`
- `POST   /api/v2/pos/sales`
- `GET    /api/v2/inventory/balances`
- `POST   /api/v2/purchases/orders`

Header wajib pada setiap HTTP Request:
```http
Accept: application/json
Content-Type: application/json
Authorization: Bearer <TOKEN>
X-Tenant-ID: <TENANT_UUID_OR_ID>
X-Branch-ID: <BRANCH_ID>
X-Client-Version: 2.0.0-pwa
```

---

## 2. Format Response Standar (JSend-Extended Envelope)

### A. Response Berhasil (Success: 200 OK, 201 Created)
```json
{
  "status": "success",
  "message": "Transaksi berhasil disimpan.",
  "data": {
    "id": 10254,
    "invoice_number": "POS/20261123/0012",
    "grand_total": 125000.00,
    "paid_amount": 150000.00,
    "change_amount": 25000.00,
    "created_at": "2026-11-23T14:30:00Z"
  },
  "meta": {
    "server_time": "2026-11-23T14:30:01Z",
    "request_id": "req_01JMWXYZ7890ABC"
  }
}
```

### B. Response Berhasil dengan Paginasi (Paginated List)
```json
{
  "status": "success",
  "message": "Data produk berhasil diambil.",
  "data": [
    { "id": 1, "sku": "BRG-001", "name": "Beras Premium 5kg", "selling_price": 75000.00 }
  ],
  "meta": {
    "pagination": {
      "current_page": 1,
      "per_page": 20,
      "total": 154,
      "total_pages": 8
    },
    "server_time": "2026-11-23T14:30:01Z",
    "request_id": "req_01JMWXYZ7890ABC"
  }
}
```

### C. Response Error Terstandar (RFC 7807 Problem Details)
Format error untuk HTTP 400, 401, 403, 404, 422, dan 500:
```json
{
  "status": "error",
  "type": "https://api.salampos.id/errors/validation-failed",
  "title": "Unprocessable Content",
  "status_code": 422,
  "message": "Validasi data transaksi kasir gagal.",
  "errors": {
    "payments.0.amount": [
      "Nilai pembayaran tidak boleh lebih kecil dari nol."
    ],
    "items.1.quantity": [
      "Stok produk SKU-88 tidak mencukupi untuk cabang ini."
    ]
  },
  "error_code": "ERR_INSUFFICIENT_STOCK",
  "request_id": "req_01JMWXYZ7890ABC",
  "timestamp": "2026-11-23T14:30:01Z"
}
```

---

# BAGIAN II — PROTOKOL SINKRONISASI PWA POS OFFLINE-TO-ONLINE

Aplikasi kasir SalamPOS dirancang dengan prinsip **Offline-First Resilience**: kasir tetap dapat melayani antrean transaksi, cetak struk via bluetooth/thermal printer, dan menerima uang tunai saat internet terputus.

```text
  ┌─────────────────────────────────────────────────────────┐
  │                 REACT PWA CLIENT (BROWSER)              │
  │                                                         │
  │  [UI Kasir] ──▶ [IndexedDB: Local Cache]                │
  │                       │ (Offline Queue)                 │
  └───────────────────────┼─────────────────────────────────┘
                          │
                   (Network Online)
                          │ Handshake & Batch Sync
                          ▼
  ┌─────────────────────────────────────────────────────────┐
  │                 SALAMPOS BACKEND (LARAVEL)              │
  │                                                         │
  │  [POST /api/v2/pos/sync/batch]                          │
  │          │                                              │
  │          ▼                                              │
  │  [Idempotency Validator (UUID v7 & pos_session_id)]     │
  │          │                                              │
  │          ├─▶ [Duplicate Detected] ──▶ Return 200 OK     │
  │          │                            (Existing Invoice)│
  │          │                                              │
  │          └─▶ [Fresh Transaction] ───▶ DB::transaction   │
  │                                       Insert Sales,     │
  │                                       Stock & Ledger    │
  └─────────────────────────────────────────────────────────┘
```

## 1. Struktur Data Lokal di IndexedDB Klien (Client Storage)
1. `products_cache`: Katalog produk, varian, harga jual, dan barcode untuk pencarian instan lokal.
2. `customers_cache`: Data pelanggan loyalitas dan nomor telepon untuk lookup kasir.
3. `active_shift`: ID shift kasir aktif, saldo awal modal laci (*opening cash*).
4. `offline_sales_queue`: Antrean transaksi penjualan yang selesai saat offline.
5. `sync_status`: Penanda timestamp sinkronisasi master data terakhir (*delta sync timestamp*).

---

## 2. Struktur Payload Idempotent Offline Sale
Setiap transaksi yang dibuat saat offline di-generate menggunakan **UUID v7** (berurutan berdasarkan waktu dan unik global).

```json
{
  "sync_batch_id": "batch_01JMWXYZ789012345678",
  "terminal_id": 3,
  "cashier_shift_uuid": "019349b1-5e87-7312-8e31-89ab12cd34ef",
  "transactions": [
    {
      "offline_sale_uuid": "019349b2-1111-7312-8e31-89ab12cd34ef",
      "local_created_at": "2026-11-23T13:45:12Z",
      "branch_id": 2,
      "customer_id": 15,
      "items": [
        {
          "product_variant_id": 105,
          "uom_id": 1,
          "quantity": 2.000,
          "unit_price": 25000.00,
          "discount_amount": 0.00,
          "tax_id": 1,
          "subtotal": 50000.00
        }
      ],
      "calculation": {
        "subtotal": 50000.00,
        "discount_total": 0.00,
        "tax_total": 5500.00,
        "additional_charges_total": 0.00,
        "rounding_total": 0.00,
        "grand_total": 55500.00
      },
      "payments": [
        {
          "payment_method_id": 1,
          "tender_amount": 60000.00,
          "change_amount": 4500.00,
          "net_amount": 55500.00,
          "reference_number": null
        }
      ]
    }
  ]
}
```

---

## 3. Resolusi Konflik Sinkronisasi (Conflict Resolution Rules)

1. **Idempotency Guarantee:**
   Backend memeriksa kolom `sales.offline_uuid`. Jika UUID sudah tersimpan (akibat pengiriman ulang jaringan terputus), backend tidak membuat record baru, melainkan mengembalikan status `200 OK` beserta nomor invoice yang sudah ada.
2. **Mitigasi Stok Negatif (Negative Stock Mitigation):**
   Jika saat sinkronisasi stok fisik di server ternyata kurang dari jumlah yang terjual saat offline, sistem **TIDAK MEMBATALKAN** penjualan (karena barang riil sudah dibawa pulang pembeli).
   - Penjualan tetap sah dan dicatat sebagai `completed`.
   - `inventory_balances.quantity_on_hand` diperbolehkan berkurang hingga negatif (atau dicatat selisih variansi).
   - Sistem menerbitkan alert anomali otomatis ke `system_notifications` dan `system_error_logs` kategori `inventory_deficit_after_sync`.
3. **Penyelarasan Shift Kasir:**
   Jika shift kasir dibuka saat offline dan ditutup saat offline, total penjualan offline dicocokkan dengan setoran fisik uang tunai saat koneksi kembali pulih.
4. **Pembaruan Katalog Master (Delta Sync):**
   Klien POS mengirimkan header `If-Modified-Since: <TIMESTAMP>` saat online. Server hanya mengembalikan rekaman produk atau harga yang mengalami perubahan sejak timestamp tersebut (*incremental delta*), menghemat bandwidth hingga 95%.
