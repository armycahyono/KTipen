# Prosedur Instalasi & Migration Database KTipen

KTipen menggunakan arsitektur **Split-Database** dengan dua database logis terpisah (`ktipen_platform` dan `ktipen_operational`).

> **PERINGATAN PENTING:**  
> **DILARANG** menjalankan `php artisan migrate` secara polos tanpa `--database` dan `--path`. Prosedur instalasi resmi **wajib** menggunakan perintah eksplisit atau Composer scripts di bawah ini.

---

## 1. Pembuatan Kedua Database

Buat dua database MySQL/MariaDB kosong (misalnya di Laragon / MySQL CLI):

```sql
CREATE DATABASE IF NOT EXISTS ktipen_platform CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS ktipen_operational CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Untuk database pengujian otomatis (unit/feature test), buat juga:

```sql
CREATE DATABASE IF NOT EXISTS ktipen_platform_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS ktipen_operational_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

---

## 2. Konfigurasi Koneksi (`.env`)

Salin `.env.example` menjadi `.env`, lalu sesuaikan kredensial koneksi berikut:

```env
DB_CONNECTION=operational

DB_PLATFORM_HOST=127.0.0.1
DB_PLATFORM_PORT=3306
DB_PLATFORM_DATABASE=ktipen_platform
DB_PLATFORM_USERNAME=root
DB_PLATFORM_PASSWORD=

DB_OPERATIONAL_HOST=127.0.0.1
DB_OPERATIONAL_PORT=3306
DB_OPERATIONAL_DATABASE=ktipen_operational
DB_OPERATIONAL_USERNAME=root
DB_OPERATIONAL_PASSWORD=
```

---

## 3. Urutan Menjalankan Migration Resmi

### Cara Cepat (Direkomendasikan)

```bash
composer migrate:all
```

Perintah di atas otomatis menjalankan `migrate:platform` terlebih dahulu, kemudian `migrate:operational`.

### Cara Manual per Database

1. **Jalankan migration Platform terlebih dahulu:**
   ```bash
   composer migrate:platform
   # atau:
   php artisan migrate --database=platform --path=database/migrations/platform
   ```
2. **Jalankan migration Operational:**
   ```bash
   composer migrate:operational
   # atau:
   php artisan migrate --database=operational --path=database/migrations/operational
   ```

---

## 4. Memeriksa Status Migration

Periksa status masing-masing database secara terpisah:

```bash
php artisan migrate:status --database=platform --path=database/migrations/platform
php artisan migrate:status --database=operational --path=database/migrations/operational
```

---

## 5. Cara Membuat & Menjalankan Migration Baru

- Migration untuk tabel SaaS/Platform **wajib** ditempatkan di `database/migrations/platform/` menggunakan `Schema::connection('platform')->...`
- Migration untuk tabel operasional tenant **wajib** ditempatkan di `database/migrations/operational/` menggunakan `Schema::connection('operational')->...`
- Setelah membuat migration baru, jalankan `composer migrate:platform` atau `composer migrate:operational` sesuai targetnya.

---

## 6. Larangan Prosedur Lama

- **Jangan** menjalankan `php artisan migrate` tanpa `--database` dan `--path`.
- **Jangan** menaruh migration baru di root `database/migrations/`.
- **Jangan** memuat migration warisan di `database/legacy_migrations_archive/root/` maupun `app/Modules/*/Database/Migrations/`.
