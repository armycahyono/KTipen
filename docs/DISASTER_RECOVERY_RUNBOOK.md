# SalamPOS 2.0 — Disaster Recovery & Backup Runbook

Dokumen ini menjelaskan arsitektur backup, kebijakan retensi, target RPO/RTO, dan prosedur pemulihan bencana (*Disaster Recovery*) untuk **SalamPOS 2.0**.

---

## 1. Infrastruktur Aktual & Cakupan Backup

- **Database Engine:** MySQL 8.4 (`DB_CONNECTION=mysql`, `--single-transaction --routines --triggers --quick` agar tidak mengunci transaksi POS InnoDB).
- **File Storage Operasional:** `storage/app/public` (logo tenant, gambar produk, QRIS) dan `storage/app/private` / `storage/app/saas_proofs` (dokumen KYC, bukti pembayaran langganan), mengecualikan cache, temp files, dan direktori backup itu sendiri.
- **Lokasi Penyimpanan:**
  - Primer (privat, tidak dapat diakses publik): `storage/app/private/backups/` (dilindungi `.htaccess` + otorisasi Super Admin).
  - Salinan Terpisah (*Off-site*): Disk `backup_offsite` (`BACKUP_OFFSITE_DISK` / `BACKUP_OFFSITE_PATH` di `.env`, dapat diarahkan ke volume eksternal, SFTP, atau S3-compatible object storage).
- **Keamanan & Enkripsi:**
  - Enkripsi aktif secara default (**AES-256-CBC + HMAC-SHA256**), menggunakan `BACKUP_ENCRYPTION_KEY` terpisah (atau fallback `APP_KEY`).
  - Verifikasi integritas menggunakan checksum **SHA-256** (`POST /api/v2/platform/backups/{id}/verify`).
  - Unduhan dibatasi hanya untuk **Super Admin** dengan konfirmasi ulang kata sandi (`POST /api/v2/platform/backups/{id}/download`).

---

## 2. Jadwal & Kebijakan Retensi (GFS)

- **Jadwal Otomatis:** Harian pukul `02:00` WIB via Laravel Scheduler (`php artisan salampos:backup --type=scheduled`).
- **Retensi GFS (*Grandfather-Father-Son*):**
  - **Harian (*Daily*):** 14 hari (`retention_days = 14`).
  - **Mingguan (*Weekly*):** 4 minggu (`weekly_retention_weeks = 4`).
  - **Bulanan (*Monthly*):** 6 bulan (`monthly_retention_months = 6`).
  - **Pengaman Minimum:** Minimal **3 backup valid terakhir** selalu dipertahankan; proses pruning tidak dijalankan apabila backup baru gagal.
- **Notifikasi Kegagalan:** Kegagalan backup mencatat status `failed` pada `platform_backups` dan mengirim peringatan `system_notifications` (`source_type = backup_failure`) kepada Super Admin aktif.

---

## 3. Target RPO & RTO

| Metrik | Target Awal | Catatan Infrastruktur |
| :--- | :--- | :--- |
| **RPO (Recovery Point Objective)** | **≤ 24 jam** (dengan backup harian terjadwal) | Dapat ditingkatkan ke **≤ 15 menit** apabila *MySQL Binary Log (PITR)* diaktifkan pada server database production. |
| **RTO (Recovery Time Objective)** | **≤ 30 menit** untuk pemulihan DB + storage | Berdasarkan uji restore terisolasi (`BackupAndRestoreDrillTest`) pada ukuran DB ~14 MB & storage ~2,3 MB, durasi restore aktual < 10 detik (tidak termasuk waktu provisi server baru). |

---

## 4. Prosedur Pemulihan Bencana (Disaster Recovery)

### Skenario A: Database Rusak (*Corrupt / Crash*)
1. Aktifkan mode pemeliharaan (`php artisan down`) agar tidak ada transaksi POS baru yang menulis ke DB rusak.
2. Tentukan backup valid terakhir dari `platform_backups` atau salinan off-site, lalu verifikasi checksum SHA-256.
3. Pulihkan ke database bersih menggunakan `PlatformBackupService::restoreToIsolatedTarget()` atau impor manual hasil dekripsi `.sql.gz.enc`.
4. Verifikasi jumlah tabel, indeks/constraint, login user, saldo stok (`inventory_balances`), HPP (`inventory_cost_balances`), dan laporan sebelum menjalankan `php artisan up`.

### Skenario B: Server Aplikasi Rusak
1. Siapkan server pengganti (PHP 8.2+, Composer, Node/Nginx/MySQL client).
2. Deploy kode aplikasi dari repository resmi dan pulihkan file `.env` dari *secret manager* aman (jangan pernah menyalin `.env` secara tidak terenkripsi bersama backup).
3. Hubungkan ke server database / pulihkan DB & salin kembali direktori `storage/app` dari arsip `_storage.zip.enc`.
4. Jalankan `php artisan storage:link`, `php artisan config:cache`, dan verifikasi login + transaksi POS.

### Skenario C: Kesalahan Deployment atau Migrasi
1. Identifikasi migrasi atau rilis yang bermasalah.
2. **Jangan menganggap `git checkout` / rollback kode otomatis mengembalikan skema database.**
3. Jika migrasi merusak data, pulihkan dari backup `pre_restore` / backup valid terakhir ke database staging terlebih dahulu, verifikasi, lalu alihkan.

### Skenario D: Penghapusan Data Tidak Sengaja (Parsial / Satu Tenant)
1. Identifikasi `tenant_id`, tabel, dan rentang waktu data yang terhapus.
2. **Hindari menimpa seluruh database production.**
3. Pulihkan backup valid terakhir ke database sementara terpisah (`salampos_restore_drill`) melalui `restoreToIsolatedTarget()`, ekstrak hanya baris milik tenant/entitas terdampak, lalu sinkronkan kembali secara terkontrol.
