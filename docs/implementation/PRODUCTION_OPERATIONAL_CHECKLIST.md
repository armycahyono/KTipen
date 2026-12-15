# Persyaratan Operasional Produksi — SalamPOS Storefront & Omnichannel

Dokumen ini merangkum konfigurasi minimum server produksi agar siklus transaksi Public Storefront, reservasi stok, dan event integrasi berjalan andal (`OP-MED-04`).

---

## 1. Cron Laravel Scheduler (Wajib)

Tambahkan entri cron berikut pada user aplikasi di server produksi (`crontab -e`):

```cron
* * * * * cd /path/to/salampos && php artisan schedule:run >> /dev/null 2>&1
```

Scheduler di `routes/console.php` menjalankan tugas penting storefront setiap menit:
- `inventory:release-expired-reservations --limit=200` — Melepaskan reservasi stok (`inventory_reservations`) yang melewati TTL dan membatalkan pesanan `unpaid`/`failed` yang kedaluwarsa (sambil melindungi pesanan `pending_verification` dan `paid`).
- `outbox:dispatch --batch-size=50` — Mengirim domain event transaksional (`omnichannel.order.created`, `omnichannel.order.confirmed`) dari `integration_outbox`.
- Tugas berkala lain: `reporting:refresh` (per jam), `saas:process-expirations` (per jam), `salampos:backup` (`02:00`), `saas:reconcile-capacities` (`03:15`), `reports:send-daily-summary` (`23:55`).

---

## 2. Queue Worker & Supervisor (Jika `QUEUE_CONNECTION` Non-Sync)

Jika environment produksi menggunakan driver antrean selain `sync` (mis. `database` atau `redis`), jalankan worker melalui **Supervisor** atau process manager agar worker selalu aktif dan otomatis restart bila berhenti:

```ini
[program:salampos-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/salampos/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/path/to/salampos/storage/logs/worker.log
```

---

## 3. Monitoring Operasional

1. **Log Scheduler & Queue:** Pantau `storage/logs/laravel.log` dan log worker (`worker.log`) terhadap error berulang atau `failed_jobs` (`php artisan queue:failed`).
2. **Antrean `integration_outbox` Tertunda:**
   Periksa secara berkala baris pada tabel `integration_outbox` dengan `status = 'pending'` yang usianya melebihi beberapa menit atau `status = 'failed'`.
3. **Reservasi Stok Kedaluwarsa yang Belum Dilepaskan:**
   Periksa tabel `inventory_reservations` untuk baris dengan `status = 'active'` dan `expires_at <= NOW()`. Jika jumlahnya menumpuk untuk pesanan `unpaid`, pastikan cron `php artisan schedule:run` aktif berjalan setiap menit.
