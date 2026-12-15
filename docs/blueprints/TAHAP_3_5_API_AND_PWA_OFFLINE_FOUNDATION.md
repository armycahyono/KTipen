# SALAMPOS 2.0 — TECHNICAL IMPLEMENTATION BLUEPRINT
# TAHAP 3.5: API ARCHITECTURE, SANCTUM, OUTBOX DISPATCHER & REACT PWA OFFLINE FOUNDATION

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — MASTER API & FRONTEND BLUEPRINT (TAHAP 3.5)  
**Lingkup:** REST API v2, Token Sanctum Multi-Cabang, Transactional Outbox Worker, dan Mesin Sinkronisasi React PWA (Dexie.js)  
**Prinsip Desain:** *Stateless REST, RFC 7807 Error Standard, Zero Data Loss Outbox, Offline-First Resilience.*

---

# BAGIAN 1: ARSITEKTUR REST API & OTENTIKASI SANCTUM

## 1. Otentikasi Multi-Tenant dengan Laravel Sanctum

Otentikasi pengguna kasir dan staf menggunakan Laravel Sanctum dengan menyematkan konteks tenant dan cabang ke dalam token metadata:

```text
[POST /api/v2/auth/login]
Payload: { email, password, branch_id, device_identifier }
          │
          ▼
1. Validasi kredensial pengguna global (tabel `users`).
2. Periksa keanggotaan aktif di `tenant_users`.
3. Validasi hak akses cabang di `user_branch_access`.
4. Terbitkan Sanctum Token dengan abilities ber-scope:
   `["tenant:1", "branch:2", "role:cashier"]`
```

### Konvensi Header HTTP Wajib Seluruh Endpoint:
```http
Authorization: Bearer <SANCTUM_TOKEN>
X-Tenant-ID: <TENANT_UUID_OR_SLUG>
X-Branch-ID: <BRANCH_ID>
X-Device-ID: <DEVICE_UUID>
Accept: application/json
Content-Type: application/json
```

---

## 2. Standar Respons JSON & Penanganan Error (RFC 7807)

### A. Format Sukses Universal
```json
{
  "status": "success",
  "message": "Data berhasil diproses.",
  "data": { ... },
  "meta": {
    "server_time": "2026-11-23T15:40:00Z",
    "request_id": "req_01JMWXYZ7890ABC"
  }
}
```

### B. Format Error Terstandar RFC 7807 (4xx & 5xx)
```json
{
  "status": "error",
  "type": "https://api.salampos.id/errors/insufficient-stock",
  "title": "Stok Persediaan Tidak Mencukupi",
  "status_code": 422,
  "message": "Transaksi ditolak karena stok fisik di gudang cabang tidak mencukupi.",
  "errors": {
    "items.0.product_variant_id": [
      "Sisa stok varian BRG-001 di Gudang Toko hanya 2 unit, diminta 5 unit."
    ]
  },
  "error_code": "ERR_INSUFFICIENT_STOCK",
  "request_id": "req_01JMWXYZ7890ABC",
  "timestamp": "2026-11-23T15:40:00Z"
}
```

---

# BAGIAN 2: TRANSACTIONAL OUTBOX DISPATCHER (REDIS QUEUE WORKER)

Untuk memastikan Domain Event bisnis tidak pernah hilang jika antrean atau server sempat mengalami gangguan:

```text
[Aplikasi Kasir / Operasional] ──(DB::transaction)──▶ [Simpan Transaksi + Tulis Event ke integration_outbox]
                                                                        │
                                                              (Cron / Daemon 1 Detik)
                                                                        ▼
                                                       [OutboxDispatcher Worker]
                                                                        │
                                                                        ├── 1. Kunci baris outbox (status = 'processing')
                                                                        ├── 2. Dispatch ke Redis Queue
                                                                        └── 3. Tandai status = 'published'
                                                                        │
                                                                        ▼
                                                       [Redis Queue Worker Listeners]
                                                                        │
                                        ┌───────────────────────────────┼───────────────────────────────┐
                                        ▼                               ▼                               ▼
                          [Modul 6: Akuntansi]             [Modul 11: Webhook Keluar]      [Modul 11: WhatsApp/Email]
                          Posting Jurnal SAK               Kirim HMAC ke Endpoint Mitra    Kirim Struk ke Pelanggan
```

---

# BAGIAN 3: REACT PWA POS OFFLINE FOUNDATION (DEXIE.JS / INDEXEDDB)

Aplikasi kasir frontend beroperasi secara mandiri di browser kasir (Chrome / Edge / Safari PWA) dengan dukungan laci offline lokal:

## 1. Skema IndexedDB Lokal (`frontend-pwa/src/core/database/db.ts`)

```typescript
import Dexie, { Table } from 'dexie';

export interface LocalProduct {
  id: number;
  product_variant_id: number;
  sku: string;
  name: string;
  barcode: string;
  unit_name: string;
  unit_id: number;
  selling_price: number;
  stock_available: number;
  category_name: string;
}

export interface OfflineSaleTransaction {
  offline_sale_uuid: string;         // UUID v7 berurutan berbasis waktu
  terminal_id: number;
  cashier_shift_id: number;
  local_timestamp: string;
  payload: any;                      // Payload transaksi lengkap siap kirim
  sync_status: 'pending' | 'syncing' | 'synced' | 'failed';
  retry_count: number;
  error_message?: string;
}

export class SalamPosOfflineDatabase extends Dexie {
  products!: Table<LocalProduct, number>;
  offlineSales!: Table<OfflineSaleTransaction, string>;
  activeShift!: Table<{ key: string; value: any }, string>;

  constructor() {
    super('SalamPosLocalDB');
    this.version(1).stores({
      products: '++id, product_variant_id, sku, barcode, name',
      offlineSales: 'offline_sale_uuid, sync_status, local_timestamp',
      activeShift: 'key'
    });
  }
}

export const localDb = new SalamPosOfflineDatabase();
```

---

## 2. Logika Pemindaian Barcode Lokal Kasir (< 50 Milidetik)

Ketika scanner kasir membaca kode batang, React PWA mencari data secara instan di memori IndexedDB tanpa request jaringan:

```typescript
export async function lookupBarcodeLocal(barcode: string): Promise<LocalProduct | null> {
  // Pencarian deterministik menggunakan indeks barcode
  const item = await localDb.products.where('barcode').equals(barcode).first();
  if (item) return item;

  // Fallback ke pencarian SKU
  return await localDb.products.where('sku').equals(barcode).first() || null;
}
```

---

## 3. Daemon Sinkronisasi Batch Idempotent (`SyncEngine.ts`)

Ketika koneksi internet pulih, daemon sinkronisasi otomatis memicu pengiriman paket batch:

```typescript
export async function processOfflineSyncQueue(): Promise<void> {
  if (!navigator.onLine) return;

  const pendingSales = await localDb.offlineSales
    .where('sync_status')
    .equals('pending')
    .limit(50)
    .toArray();

  if (pendingSales.length === 0) return;

  try {
    const response = await apiClient.post('/api/v2/pos/sync/batch', {
      batch_id: generateUuidV7(),
      transactions: pendingSales.map(t => t.payload)
    });

    if (response.data.status === 'success') {
      // Tandai transaksi lokal sebagai tersinkronisasi
      const syncedUuids = pendingSales.map(t => t.offline_sale_uuid);
      await localDb.offlineSales.bulkDelete(syncedUuids);
    }
  } catch (error) {
    console.error('Sinkronisasi batch offline gagal, akan diulang pada iterasi berikutnya:', error);
  }
}
```

---

## 4. KESIMPULAN TAHAP 3.5
Seluruh spesifikasi arsitektur backend, middleware otentikasi Sanctum, worker Transactional Outbox, dan fondasi frontend React PWA offline telah lengkap, presisi, dan siap dijadikan cetak biru teknis bagi fase eksekusi koding.
