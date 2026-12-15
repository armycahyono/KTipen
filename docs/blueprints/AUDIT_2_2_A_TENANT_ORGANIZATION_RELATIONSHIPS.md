# SALAMPOS 2.0 — AUDIT RELASI 2.2-A: TENANT, USER, CABANG, GUDANG & TERMINAL
# PETA INTEGRITAS REFERENSIAL FONDASI ORGANISASI MULTI-TENANT

**Proyek:** SalamPOS 2.0  
**Status:** DOKUMEN AUDIT ARSITEKTUR TAHAP 2.2-A  
**Lingkup:** Modul 1 (Tabel 1–19) & Dampak Relasi Fondasi ke Seluruh Sistem  
**Prinsip Dasar:** *Tenant Isolation, Branch Scoping, Composite Referential Integrity.*

---

## 1. STRUKTUR HIERARKI ORGANISASI FONDASI

```text
                           [tenants] (Master Badan Usaha)
                               │
            ┌──────────────────┼──────────────────┬──────────────────┐
            ▼                  ▼                  ▼                  ▼
    [tenant_settings]  [tenant_domains]   [tenant_users]     [branches]
                                                 │                   │
                                                 ▼                   ├──────────────────┐
                                              [users]                ▼                  ▼
                                                                [warehouses]      [pos_terminals]
                                                                (Gudang Toko)      (Komputer Kasir)
                                                                     │
                                                       (branch_id NULL = Gudang Pusat)
```

---

## 2. DAFTAR LENGKAP FOREIGN KEY & KARDINALITAS (BAGIAN 2.2-A)

Tabel berikut menetapkan seluruh relasi resmi untuk fondasi organisasi:

| No. | Tabel Sumber (Child) | Kolom FK | Tabel Tujuan (Parent) | Kolom PK Induk | Kardinalitas | Nullable? | Aturan ON DELETE | Mekanisme Relasi & Validasi Integritas |
|---|---|---|---|---|---|---|---|---|
| 1 | `tenant_settings` | `tenant_id` | `tenants` | `id` | 1:1 | **NOT NULL** | **CASCADE** | Relasi langsung. 1 tenant tepat memiliki 1 record setting. Unique: `(tenant_id)`. |
| 2 | `tenant_domains` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Relasi langsung. 1 tenant dapat memiliki beberapa domain/subdomain. |
| 3 | `tenant_subscriptions`| `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Riwayat langganan tenant. Unique aktif: `(tenant_id, status='active')`. |
| 4 | `tenant_subscriptions`| `subscription_plan_id` | `subscription_plans` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Paket langganan master tidak boleh dihapus jika masih ada tenant aktif. |
| 5 | `plan_entitlements` | `subscription_plan_id` | `subscription_plans` | `id` | 1:1 | **NOT NULL** | **CASCADE** | Definisi batasan kuota per paket. |
| 6 | `plan_modules` | `subscription_plan_id` | `subscription_plans` | `id` | N:1 | **NOT NULL** | **CASCADE** | Relasi paket dengan modul bawaan. |
| 7 | `plan_modules` | `module_id` | `modules` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Modul master tidak boleh dihapus jika terikat paket. |
| 8 | `tenant_modules` | `tenant_id` | `tenants` | `id` | N:1 | **NOT NULL** | **CASCADE** | Modul aktif tenant. |
| 9 | `tenant_modules` | `module_id` | `modules` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Modul aktif tidak boleh dihapus dari master sistem. |
| 10 | `tenant_users` | `tenant_id` | `tenants` | `id` | N:1 | **NOT NULL** | **CASCADE** | Pivot keanggotaan tenant. Unique: `(tenant_id, user_id)`. |
| 11 | `tenant_users` | `user_id` | `users` | `id` | N:1 | **NOT NULL** | **CASCADE** | User global platform. Hapus user menghapus keanggotaan di tenant. |
| 12 | `branches` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **RESTRICT** | Cabang tidak boleh dihapus biasa; wajib `status = 'inactive'`. |
| 13 | `warehouses` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **RESTRICT** | Gudang tidak boleh dihapus biasa; wajib `status = 'inactive'`. |
| 14 | `warehouses` | `branch_id` | `branches` | `id` | N:1 | **NULLABLE** | **RESTRICT** | **KUNCI:** `branch_id NULL` = Gudang Pusat / Konsolidasi Konsorsium. Jika terisi, wajib divalidasi `tenant_id` sama. |
| 15 | `roles` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Role pengguna milik tenant. |
| 16 | `role_permissions` | `role_id` | `roles` | `id` | N:1 | **NOT NULL** | **CASCADE** | Pemetaan izin role. |
| 17 | `role_permissions` | `permission_id`| `permissions` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Permission master sistem tidak boleh dihapus jika dipakai role. |
| 18 | `user_role_assignments` | `tenant_id` | `tenants` | `id` | N:1 | **NOT NULL** | **CASCADE** | Penugasan role user. |
| 19 | `user_role_assignments` | `user_id` | `users` | `id` | N:1 | **NOT NULL** | **CASCADE** | Pengguna yang diberi role. |
| 20 | `user_role_assignments` | `role_id` | `roles` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Role tidak boleh dihapus jika masih ada user aktif memegangnya. |
| 21 | `user_role_assignments` | `branch_id` | `branches` | `id` | N:1 | **NULLABLE** | **RESTRICT** | **KUNCI:** `branch_id NULL` = Role berlaku di seluruh tenant (Owner/Direktur). Terisi = Staf cabang lokal. |
| 22 | `user_branch_access` | `tenant_id` | `tenants` | `id` | N:1 | **NOT NULL** | **CASCADE** | Hak akses pembukaan cabang bagi staf. |
| 23 | `user_branch_access` | `user_id` | `users` | `id` | N:1 | **NOT NULL** | **CASCADE** | Pengguna penerima akses cabang. |
| 24 | `user_branch_access` | `branch_id` | `branches` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Cabang yang boleh diakses. Unique: `(tenant_id, user_id, branch_id)`. |
| 25 | `pos_terminals` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Perangkat kasir terdaftar milik tenant. |
| 26 | `pos_terminals` | `branch_id` | `branches` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Terminal kasir wajib terikat spesifik ke cabang toko fisik. |

---

## 3. ATURAN VALIDASI INTEGRITAS KHUSUS 2.2-A

### 1. Validasi Komposit Gudang Cabang vs Gudang Pusat
Pada tabel `warehouses`:
- Jika `branch_id IS NULL`: Menjadi **Gudang Konsolidasi / Pusat**. Gudang ini dapat menerima pasokan dari pemasok (Modul 5) dan mendistribusikan barang via transfer stok (Modul 4) ke seluruh cabang milik `tenant_id` yang sama.
- Jika `branch_id IS NOT NULL`: Wajib mematuhi composite key constraint:
  `CONSTRAINT fk_wh_branch FOREIGN KEY (tenant_id, branch_id) REFERENCES branches(tenant_id, id) ON DELETE RESTRICT`.
  *Artinya: Mustahil gudang Cabang A milik Tenant 1 ditautkan ke Cabang B milik Tenant 2.*

### 2. Dual-Scope Hak Akses Pengguna (Global Tenant vs Cabang Spesifik)
Evaluasi hak akses di backend Laravel mematuhi rumus:
$$\text{HasPermission}(U, P, B) = \exists R \in \text{Roles}(U) : P \in R \land (R.\text{branch\_id IS NULL} \lor R.\text{branch\_id} = B) \land B \in \text{AllowedBranches}(U)$$
- `user_role_assignments` dengan `branch_id NULL` memberikan hak akses lintas cabang (Superadmin / Owner).
- Kasir atau kepala toko lokal terikat pada `branch_id` toko fisiknya saja.

### 3. Restriksi Penghapusan Entitas Master Bersejarah
- Tenant yang berhenti berlangganan tidak dihapus fisik (`DELETE FROM tenants`), melainkan diubah statusnya menjadi `tenants.status = 'suspended'`.
- Cabang yang ditutup diubah statusnya menjadi `branches.status = 'inactive'`. Seluruh faktur penjualan masa lalu (`sales.branch_id`), buku kas harian, dan mutasi persediaan tetap 100% utuh dan dapat diaudit oleh otoritas pajak kapan pun.
