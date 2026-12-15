# SALAMPOS 2.0
## TAHAP 3.2 — STANDAR TENANCY DAN KOMUNIKASI ANTARMODUL

**Status:** DISETUJUI & DIKUNCI — MASTER BASELINE TAHAP 3.2  
**Backend:** Laravel 13 + PHP 8.3+  
**Arsitektur:** Modular Monolith  
**Database:** MySQL (salampos_db)  
**Autentikasi:** Laravel Sanctum  
**Komunikasi:** REST API (/api/v1/tenants/{tenant}/...), Application Service, Contract, Event, Transactional Outbox  

---

# 1. Tujuan dan Prinsip Dasar

Tahap ini menetapkan bagaimana SalamPOS mengelola banyak tenant, banyak cabang, banyak pengguna, dan komunikasi di antara 11 modul bisnis.

Prinsip yang wajib dipenuhi:

1. Satu akun pengguna dapat mengakses beberapa tenant.
2. Setiap tenant hanya dapat mengakses data miliknya sendiri.
3. Setiap pengguna hanya dapat mengakses cabang yang diizinkan.
4. Hak akses ditentukan oleh kombinasi tenant, role, permission, dan cakupan cabang.
5. Tenant context harus selalu diverifikasi oleh backend.
6. Tidak ada modul yang boleh sembarangan mengubah data milik modul lain.
7. Operasi lintas modul yang membutuhkan konsistensi harus dikoordinasikan melalui Application Service.
8. Proses asinkron menggunakan Event dan Transactional Outbox.
9. Queue Job harus membawa konteks tenant yang benar.
10. Tidak boleh ada kebocoran data antar-tenant, termasuk melalui cache, laporan, file, export, maupun API.

---

# 2. Struktur Konteks Pengguna

SalamPOS menggunakan tiga lapisan konteks:

```text
USER ACCOUNT (Global di platform, tabel users)
     │
     ▼
TENANT CONTEXT (Keanggotaan tenant, tabel tenant_users & tenants)
     │
     ▼
BRANCH CONTEXT (Lingkup operasional, tabel branches & user_branch_access)
     │
     ▼
PERMISSION / ROLE (user_role_assignments, roles, role_permissions, permissions)
     │
     ▼
RESOURCE ACCESS (Resource API & Data Bisnis)
```

## 2.1 User Account

Identitas pengguna bersifat global di tabel `users`.
Satu akun dapat menjadi anggota beberapa tenant melalui pivot `tenant_users`.

Contoh:
- Pengguna A adalah Owner di Tenant A, Manager di Tenant B, dan Kasir di Tenant C.
- Pengguna tetap memiliki satu akun login global dan tidak perlu membuat akun terpisah untuk setiap tenant.

## 2.2 Tenant Context

Tenant adalah batas kepemilikan dan isolasi data murni:
- Tabel terkait: `tenants`, `tenant_users`, `tenant_settings`, `tenant_modules`, `tenant_subscriptions`.
- Setiap operasi tenant wajib memiliki tenant context yang telah diverifikasi keabsahannya.

## 2.3 Branch Context

Cabang merupakan lingkup operasional fisik/logis di dalam tenant:
- Tabel terkait: `branches`, `user_branch_access`, `user_role_assignments`.
- Staf kasir hanya boleh mengakses cabang yang ditugaskan, sedangkan Owner dapat mengakses seluruh cabang.

---

# 3. Mekanisme Resolusi Tenant

## 3.1 Prinsip Resolusi

Backend tidak mempercayai `tenant_id` mentah yang dikirim oleh klien tanpa pemeriksaan.

Identitas tenant diverifikasi berdasarkan:
1. Tenant terdaftar di tabel `tenants`.
2. Status tenant adalah `active`.
3. Pengguna memiliki keanggotaan aktif di `tenant_users`.
4. Langganan tenant aktif di `tenant_subscriptions`.
5. Pengguna memiliki permission yang sesuai.

## 3.2 Standar Route Parameter Tenant

Route tenant-owned distandarkan dengan format:

```text
/api/v1/tenants/{tenant}/products
/api/v1/tenants/{tenant}/sales
/api/v1/tenants/{tenant}/inventory
/api/v1/tenants/{tenant}/customers
```

Parameter `{tenant}` menggunakan identifier publik stabil (**slug** tenant, misal: `toko-berkah`).

Alur Verifikasi Middleware:
```text
[Incoming Request: /api/v1/tenants/{tenant}/...]
                    │
                    ▼
          [Sanctum Authentication]
                    │
                    ▼
       [Resolve Tenant by Slug / ID]
                    │
                    ▼
     [Validate status == 'active']
                    │
                    ▼
     [Check Membership in tenant_users]
                    │
                    ▼
      [Bind to TenantContext Singleton]
                    │
                    ▼
            [Continue Pipeline]
```

Endpoint non-tenant (seperti `/api/v1/auth/login`, `/api/v1/auth/register`, `/api/v1/user/tenants`) berada di luar prefix `{tenant}`.

## 3.3 TenantContext Service

Disediakan di `App\Core\Tenancy\TenantContext` (Singleton):
- Menyimpan object `tenant`, `branch`, dan `user` aktif.
- Menyediakan accessor `id()`, `slug()`, `branchId()`, `user()`.
- Dibersihkan (*reset*) setelah request atau job selesai.

---

# 4. Mekanisme Branch Context

Branch context menentukan cabang operasional yang sedang dikelola:
- Ditentukan melalui Header **`X-Branch-ID: <id>`** atau parameter route.
- Backend memverifikasi:
  1. Cabang dengan ID tersebut milik tenant aktif (`branches.tenant_id = tenant.id`).
  2. Pengguna memiliki akses ke cabang tersebut di `user_branch_access` (atau berstatus Owner).
  3. Role dan permission mengizinkan tindakan tersebut.

### Data Tanpa Branch (`branch_id = NULL`)
Pada dokumen transaksi atau gudang, `branch_id = NULL` merepresentasikan transaksi pusat, gudang konsolidasi bersama, atau operasi antar-cabang. Nilai NULL **tidak boleh** ditafsirkan sebagai hak akses bebas tanpa izin.

---

# 5. Standar Tenant Isolation (Pertahanan 5 Lapisan)

1. **Lapisan 1: Tenant Context**  
   Request ditolak di middleware jika konteks tenant tidak valid.
2. **Lapisan 2: Eloquent Global Scope (`TenantScope`)**  
   Model tenant-owned secara otomatis diinjeksi klausul `WHERE tenant_id = current_tenant_id()`.
3. **Lapisan 3: Service Validation**  
   Service layer memvalidasi kesesuaian tenant pada seluruh entitas terkait (customer, produk, gudang, terminal kasir wajib berasal dari `tenant_id` yang sama).
4. **Lapisan 4: Database Constraints**  
   Composite index `UNIQUE (tenant_id, id)` pada master table dan composite Foreign Key `(tenant_id, parent_id)` pada child table mencegah integritas data tertembus di level MySQL engine.
5. **Lapisan 5: Authorization Policies**  
   Setiap aksi dikawal oleh Laravel Policy untuk memeriksa hak izin (*abilities*).

### Pengecualian Global Table
Tabel global platform murni tidak memiliki `tenant_id`:
`users`, `modules`, `subscription_plans`, `plan_entitlements`, `plan_modules`, `permissions`.

---

# 6. Standar Authorization dan Permission

* Master permission global di tabel `permissions` (`sales.create`, `inventory.adjust`, dll.).
* Role bersifat lokal milik tenant di tabel `roles` (`Owner`, `Manager`, `Kasir`).
* Penugasan role di `user_role_assignments` dengan scope cabang opsional (`branch_id NULL` = berlaku seluruh cabang tenant).
* Hak akses cabang di `user_branch_access`.
* **Super Admin Platform:** Mengelola operasional SaaS, aktivitasnya wajib tercatat di `audit_logs`, dan tidak otomatis menjadi pemilik data bisnis tenant.

---

# 7. Standar Komunikasi Antarmodul

1. **Application Service:** Panggilan langsung antarmodul untuk operasi bisnis (misal: Modul Sales memanggil `InventoryService::deductStock`). Modul dilarang melakukan query mutasi langsung ke tabel modul lain.
2. **Contract (Interface):** Terletak di `App\Modules\<ModuleName>\Domain\Contracts\` sebagai batas publik modul.
3. **Domain Event:** Pemberitahuan kejadian bisnis selesai (`sale.posted`, `payment.received`, `goods_receipt.posted`).

---

# 8. Standar Transaction Management (ACID)

Operasi lintas modul yang membutuhkan konsistensi instan wajib berjalan dalam satu transaksi database tunggal:

```php
DB::transaction(function () use ($command) {
    // 1. Modul Sales mencatat sale & sale_items
    $sale = $this->salesRepository->create($command);

    // 2. Modul Inventory memvalidasi & memotong stok fisik
    $this->inventoryService->deductStockForSale($sale);

    // 3. Modul Finance/Sales mencatat pembayaran lunas
    $this->paymentService->recordPayment($sale);

    // 4. Catat event ke Transactional Outbox
    $this->outboxService->record('sale.posted', $sale);
});
```

Aturan:
- Modul internal yang dipanggil tidak boleh membuka transaksi baru yang merusak rollback.
- Dilarang memanggil HTTP API eksternal di dalam transaksi database.
- Dilarang mem-publish event ke Redis sebelum transaksi database berhasil di-commit.

---

# 9. Standar Transactional Outbox & Event Envelope

Dimiliki oleh Modul Platform (`integration_outbox`).

### Struktur Baku Event Envelope:
```json
{
  "event_id": "018e3a2b-89ab-7000-8000-000000000001",
  "event_type": "sale.posted",
  "aggregate_type": "sale",
  "aggregate_id": 1001,
  "tenant_id": 10,
  "branch_id": 5,
  "occurred_at": "2026-11-23T10:00:00Z",
  "published_at": null,
  "schema_version": 1,
  "correlation_id": "018e3a2b-89ab-7000-8000-000000000002",
  "causation_id": null,
  "data": {
    "sale_id": 1001,
    "invoice_number": "INV-202611-0001",
    "grand_total": 150000.0000,
    "paid_amount": 150000.0000
  }
}
```

### Idempotensi Consumer
Setiap listener/worker yang memproses event memeriksa apakah `event_id` sudah pernah diproses untuk menjamin *exactly-once processing semantics* pada sistem akuntansi, audit, dan analitik.

---

# 10. Standar Queue Job, Cache & Storage Isolation

1. **Queue Job:** Setiap job membawa payload `tenant_id`, `branch_id`, `actor_user_id`, dan `correlation_id`. Job middleware `SetTenantContextInQueue` menginisialisasi `TenantContext` sebelum metode `handle()` dieksekusi.
2. **Cache Isolation:** Seluruh cache tenant menggunakan namespace:  
   `tenant:{tenant_id}:{key}`
3. **Storage Isolation:** File privat tenant disimpan terisolasi di:  
   `storage/app/private/tenants/{tenant_id}/{subfolder}/`
