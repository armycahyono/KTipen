# SALAMPOS 2.0 — FINAL ARCHITECTURE BLUEPRINT & MASTER DATABASE CANONICAL
# TAHAP 2.6: DOKUMEN ACUAN TERTINGGI (FINAL ARCHITECTURAL BASELINE)

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — MASTER BASELINE RESMI (CANONICAL CONSOLIDATED)  
**Total Tabel Database:** Tepat 203 Tabel Kanonikal  
**Arsitektur Sistem:** Modular Monolith (Laravel 13 / PHP 8.3+), Shared Database Multi-Tenancy (MySQL 8.4+), React + TypeScript + Vite + Tailwind CSS + shadcn/ui (Zustand + TanStack Query + Dexie.js + Workbox PWA), Transactional Outbox Event-Driven (Redis 7+).

---

## 1. EMPAT DOKUMEN PILAR AUDIT TAHAP 2 (TERPADU & LENGKAP)

Seluruh hasil audit konsistensi dan penyelarasan menyeluruh telah dituangkan secara permanen ke dalam dokumen teknis berikut:

1. **Master Table Registry (203 Tabel Kanonikal):**  
   [AUDIT_2_1_MASTER_TABLE_REGISTRY.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/AUDIT_2_1_MASTER_TABLE_REGISTRY.md)  
   *Memuat inventaris lengkap 203 tabel, tipe tabel, tanggung jawab utama, batas kepemilikan data, dan aturan penulisan universal outbox M11.*
2. **Cross-Module Relationship & Internal Foreign Key Map (Lengkap 203 Tabel):**  
   [AUDIT_2_2_CROSS_MODULE_RELATIONSHIPS.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/AUDIT_2_2_CROSS_MODULE_RELATIONSHIPS.md)  
   *Memuat relasi parent-child internal seluruh modul, kardinalitas, aturan composite Foreign Key `(tenant_id, id)`, penghapusan draft via service, pembuatan sales online saat pesanan confirmed, dan pembatasan relasi tenant murni.*
3. **Database Column, Tenancy & Foreign Key Integrity Standards:**  
   [AUDIT_2_3_DATABASE_COLUMN_CONVENTIONS.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/AUDIT_2_3_DATABASE_COLUMN_CONVENTIONS.md)  
   *Memuat 3 tingkatan konteks tenancy (Global 6 tabel, Tenant-Level 115 tabel, Branch-Scoped 82 tabel), presisi angka numerik 6 desimal fisik dan 4 desimal finansial, string polimorfik stabil, dan penanganan zona waktu UTC vs lokal cabang.*
4. **Transaction Lifecycle & State Machine Standards:**  
   [AUDIT_2_4_TRANSACTION_LIFECYCLE_STANDARDS.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/AUDIT_2_4_TRANSACTION_LIFECYCLE_STANDARDS.md)  
   *Memuat definisi seragam status transaksi, aturan transisi, prinsip immutability posted records, dan tata kelola reversal/retur.*
5. **Atomicity & Asynchronous Processing Standards:**  
   [AUDIT_2_5_ATOMICITY_AND_ASYNC_STANDARDS.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/AUDIT_2_5_ATOMICITY_AND_ASYNC_STANDARDS.md)  
   *Memuat batasan yang tidak dapat ditawar antara transaksi atomik ACID lokal vs pemrosesan asinkron berbasis Transactional Outbox.*

---

## 2. REKAPITULASI RESMI KANONIKAL PER DOMAIN MODUL (203 TABEL)

```text
══════════════════════════════════════════════════════════════════════════════
                         KONSOLIDASI MENYELURUH SALAMPOS 2.0
══════════════════════════════════════════════════════════════════════════════
  Modul 1: SaaS Platform, Tenancy, Organisasi & RBAC       :  19 Tabel
  Modul 2: Master Produk, Varian, Satuan & Multi-Pricing   :  19 Tabel
  Modul 3: POS Kasir, Shift, Pembayaran & Retur            :  24 Tabel
  Modul 4: Persediaan, Mutasi Stok, HPP & Batch/Lot        :  18 Tabel
  Modul 5: Pengadaan, Supplier, PO & Penerimaan Barang     :  23 Tabel
  Modul 6: Two-Tier Finance & Akuntansi SAK                :  24 Tabel
  Modul 7: Pelanggan, Profil Kredit & CRM Loyalitas        :  14 Tabel
  Modul 8: Omnichannel, Toko Online & Integrasi Marketplace:  19 Tabel
  Modul 9: Pajak, Diskon & Perhitungan Transaksi           :  11 Tabel
  Modul 10: Laporan, Analitik, BI Dashboard & Proyeksi CQRS:  16 Tabel
  Modul 11: Notifikasi, Audit Trail, Workflow & Outbox     :  16 Tabel
──────────────────────────────────────────────────────────────────────────────
  TOTAL KANONIKAL RESMI SALAMPOS 2.0                       : 203 TABEL
══════════════════════════════════════════════════════════════════════════════
```

---

## 3. PANDUAN PELAKSANAAN BAGI AI CODING AGENT

1. **Jadikan Registry sebagai Acuan Mutlak:** Dilarang menambah tabel baru atau mengubah nama tabel di luar daftar resmi 203 tabel.
2. **Hormati Batas Kepemilikan (Strict Bounded Context):**  
   Akses mutasi data lintas domain wajib melalui Service Interface resmi (misal: `InventoryServiceInterface`).
3. **Patuhi Batas Atomisitas (ACID):**  
   Penjualan kasir, mutasi persediaan, pencatatan pembayaran, dan event outbox wajib berada dalam **satu transaksi database (`DB::transaction`)**.
4. **Patuhi Penghapusan Draft:**  
   Gunakan foreign key `RESTRICT` dan service layer transaction untuk menghapus dokumen draft; dilarang menggunakan conditional cascade database.
5. **Gunakan String Polimorfik Bisnis Stabil:**  
   Gunakan string `'sale'`, `'purchase_order'`, `'expense'` pada kolom polimorfik, bukan class namespace PHP.
