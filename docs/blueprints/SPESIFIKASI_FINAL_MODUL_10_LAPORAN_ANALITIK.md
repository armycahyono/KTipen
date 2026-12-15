# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 10
## LAPORAN, ANALITIK, DAN DASHBOARD BISNIS (BUSINESS INTELLIGENCE ENGINE)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.0  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (CQRS Read Projections), Multi-Tenant  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** Dashboard Widget-Based, Role-Scoped BI, Kamus Metrik Finansial, 8 Kategori Laporan Terpadu, Ekspor Asinkron (Anti-Memory Limit), Laporan Terjadwal (Email & WhatsApp), Agregasi Inkremental, Rekonsiliasi Tengah Malam, Reporting RESTful API

---

# 1. TUJUAN & PRINSIP ARSITEKTUR

Modul 10 bertindak sebagai pusat intelijen bisnis (*Business Intelligence & Reporting Hub*) bagi seluruh tenant SalamPOS 2.0, mulai dari UMKM ritel toko tunggal hingga korporasi multi-cabang.

Modul ini **tidak memiliki atau menduplikasi data transaksi operasional**, melainkan membaca data transaksi sumber asli (Modul 1 s.d. 9) dan membangun proyeksi agregat analitik (*Read Models*) untuk kebutuhan visualisasi dashboard, pelaporan, dan ekspor.

### 1.1. Prinsip Integritas Analitik
1. **Single Source of Truth:** Laporan tidak pernah menjadi sumber transaksi tandingan. Jika suatu penjualan dibatalkan di Modul 3, laporan otomatis merefleksikan pembatalan tersebut.
2. **Kepatuhan Isolasi Multi-Tenant & Branch Scoped:** Setiap data laporan wajib difilter berdasarkan `tenant_id` dan ruang lingkup cabang (`branch_id`) pengguna.
3. **Rekonstruksi Historis 100% Deterministik:** Laporan masa lalu dihitung dari data snapshot transaksi (nama produk, harga, diskon, PPN, HPP saat transaksi terjadi). Perubahan master barang hari ini tidak akan mengubah angka laporan tahun lalu.
4. **Pemisahan Beban Kerja (CQRS Read Projections):** Dashboard tidak melakukan query `COUNT / SUM` jutaan baris transaksi saat kasir sibuk. Dashboard membaca tabel proyeksi agregat harian yang diisi secara asinkron (*Event-Driven Queue*).
5. **Ekspor Asinkron Skala Besar:** Laporan bervolume ratusan ribu baris diproses di latar belakang (*Queue Streaming*) untuk mencegah PHP *Memory Limit* atau *Gateway Timeout*.
6. **Analitik Prediktif v2.0 Berbasis Aturan & Heuristik:** Menggunakan logika bisnis cerdas (*Reorder Point, Dead Stock, Expiry Warning*). Prediksi Machine Learning dijadwalkan untuk rilis lanjutan.

---

# 2. DUA BELAS KEBIJAKAN RESMI TERKUNCI

| No. | Kebijakan Operasional | Keputusan Resmi Baseline SalamPOS 2.0 |
|---|---|---|
| 1 | **Kustomisasi Dashboard Tenant** | **YA, WIDGET-BASED.** Dashboard tersusun dari widget modular yang dapat diatur posisinya via `user_dashboard_preferences`. |
| 2 | **Dashboard Berbeda per Role** | **YA, ROLE-SCOPED.** Tampilan dashboard otomatis menyesuaikan kewenangan jabatan (Owner, Manager, Kasir, Gudang, Akuntan). |
| 3 | **Laporan Terjadwal Otomatis** | **YA, SCHEDULER ENGINE.** Mendukung jadwal otomatis harian (tutup toko), mingguan (Senin pagi), dan bulanan (tanggal 1). |
| 4 | **Pengiriman via Email** | **YA, ATTACHMENT OTOMATIS.** Laporan dikirimkan dalam format file Excel atau PDF terlampir via Laravel Mail Queue. |
| 5 | **Pengiriman via WhatsApp** | **YA, RINGKASAN EKSEKUTIF.** Mengirimkan pesan ringkasan omzet, laba kotor, dan kas riil harian ke nomor WhatsApp Owner saat tutup shift. |
| 6 | **Ekspor Dokumen** | **DIDUKUNG LENGKAP.** Format Excel (XLSX), CSV, dan PDF siap cetak. |
| 7 | **Perbandingan Antar-Cabang** | **YA, BENCHMARKING.** Owner dapat membandingkan performa omzet dan efisiensi Cabang A vs Cabang B dalam satu grafik berdampingan. |
| 8 | **Rekonstruksi Historis** | **YA, BERBASIS SNAPSHOT.** Seluruh laporan keuangan dan operasional masa lalu dapat direkonstruksi persis sesuai kondisi saat transaksi. |
| 9 | **Analitik Prediktif v2.0** | **HEURISTIK & ATURAN DASAR.** Formula batas stok kritis, deteksi barang mati (*dead stock*), dan peringatan kedaluwarsa. |
| 10 | **Reporting API** | **YA, RESTFUL ENDPOINTS.** Endpoint analitik aman berbasis token (Sanctum) untuk *Owner Companion App* atau dashboard eksternal. |
| 11 | **Konsolidasi Seluruh Cabang** | **YA, DENGAN DRILL-DOWN.** Owner dapat melihat angka total grup perusahaan, lalu melakukan klik rincian (*drill-down*) hingga ke level kasir cabang. |
| 12 | **Pembatasan Privasi Kasir** | **STRICT ISOLATION.** Kasir dilarang melihat HPP, laba kotor toko, atau omzet cabang lain; kasir hanya melihat data kas shift miliknya. |

---

# 3. KAMUS BAKU DEFINISI METRIK FINANSIAL

Untuk mencegah kesalahpahaman angka di jajaran manajemen, Modul 10 mengunci definisi matematis resmi:

### 3.1. Penjualan Kotor (*Gross Sales*)
$$\text{Gross Sales} = \sum (\text{Kuantitas} \times \text{Harga Satuan})$$
*Dihitung sebelum potongan diskon dan tidak memasukkan pajak titipan pemerintah (PPN/PBJT).*

### 3.2. Total Diskon (*Total Discounts*)
$$\text{Total Discounts} = \text{Diskon Item} + \text{Diskon Transaksi Global} + \text{Diskon Promosi/Voucher}$$

### 3.3. Penjualan Bersih (*Net Sales / Omzet Riil*)
$$\text{Net Sales} = \text{Gross Sales} - \text{Total Discounts} - \text{Retur Penjualan}$$
*Inilah nilai peredaran bruto riil yang diakui sebagai pendapatan usaha tenant.*

### 3.4. Harga Pokok Penjualan (*COGS / HPP*)
$$\text{COGS} = \sum (\text{Kuantitas Barang Terjual} \times \text{HPP Moving Average Snapshot})$$
*Nilai retur barang yang masuk kembali ke stok layak jual membalikkan nilai HPP secara proporsional.*

### 3.5. Laba Kotor (*Gross Profit*)
$$\text{Gross Profit} = \text{Net Sales} - \text{Net COGS}$$

### 3.6. Beban Operasional (*Operating Expenses*)
Total beban operasional dari Modul 6 (Gaji Karyawan, Listrik, Air, Internet, Sewa Ruko, Transportasi, Perlengkapan Kasir).

### 3.7. Laba Bersih Operasional (*Net Operating Profit*)
$$\text{Net Operating Profit} = \text{Gross Profit} - \text{Beban Operasional} + \text{Pendapatan Operasional Lain} - \text{Beban Operasional Lain}$$

> **Aturan Tampilan Dashboard:** Dashboard dilarang keras menukar istilah omzet kotor, penjualan bersih, laba kotor, dan laba bersih. Keempatnya memiliki kartu indikator (*KPI Card*) terpisah.

---

# 4. KELOMPOK DASHBOARD & LAPORAN TERPADU

Sistem menyediakan 8 kelompok laporan bisnis komprehensif:

```text
┌────────────────────────────────────────────────────────────────────────┐
│                      DASHBOARD UTAMA WIDGET-BASED                      │
│   (Omzet Hari Ini, Penjualan Bersih, Laba Kotor, Saldo Kas, Piutang)   │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
    ┌───────────────┬───────────────┼───────────────┬───────────────┐
    ▼               ▼               ▼               ▼               ▼
1. PENJUALAN    2. INVENTORI    3. PEMBELIAN    4. KEUANGAN     5. CRM
 (Harian/Bulan,  (Kartu Stok,    (Kinerja PO,    (Arus Kas,      (RFM,
  Per Produk,     Turnover,       Harga Beli,     Buku Besar,     Pelanggan
  Per Cabang,     Fast/Slow,      Utang Jatuh     P&L Cabang,     Top, Poin
  Per Kasir)      Dead Stock)     Tempo)          Neraca SAK)     Loyalitas)
    │               │               │               │               │
    └───────────────┴───────────────┼───────────────┴───────────────┘
                                    │
                    ┌───────────────┴───────────────┐
                    ▼                               ▼
             6. OMNICHANNEL                  7. KASIR SHIFT
             (Web Store vs                   (Uang Laci Fisik,
              Marketplace,                    Selisih Kasir,
              Shipping Margin)                Void & Approval)
```

### Rincian Pelaporan:
1. **Laporan Penjualan (Modul 3):** Tren omzet harian/bulanan, penjualan per produk/kategori/varian, ranking kasir, penjualan per metode bayar, laporan retur, dan rekap PPN Keluaran.
2. **Laporan Persediaan (Modul 4):** Posisi stok per gudang, stok kritis di bawah minimum, valuasi nilai persediaan rupiah, kartu stok mutasi, barang lambat laku (*slow moving*), dan barang mendekati kedaluwarsa (FEFO).
3. **Laporan Pengadaan (Modul 5):** Rekapitulasi PO, ketepatan pengiriman supplier, histori fluktuasi harga beli produk, dan jadwal jatuh tempo utang dagang (*Accounts Payable Aging*).
4. **Laporan Keuangan (Modul 6):** 
   * *Operational Finance:* Rekap arus kas masuk/keluar, saldo per rekening bank, dan daftar umur piutang (*AR Aging*).
   * *Full Accounting (Add-on):* Neraca, Laporan Laba Rugi SAK (Konsolidasi & per Cabang), Laporan Perubahan Ekuitas, Neraca Saldo, Buku Besar.
5. **Laporan Pelanggan & CRM (Modul 7):** Analisis segmen RFM (*Champions, Loyal, At-Risk*), pelanggan dengan belanja tertinggi (*Top Spender*), saldo poin loyalitas, dan tingkat retensi pelanggan.
6. **Laporan Omnichannel (Modul 8):** Komparasi omzet Toko Fisik vs Web Store vs Shopee/Tokopedia, pesanan tertunda, dan margin selisih ongkir ekspedisi (*Shipping Variance*).
7. **Laporan Operasional Kasir (Modul 3):** Rekonsiliasi modal kas awal, kas masuk, penerimaan kas bersih, kas fisik aktual, selisih kas, log void item, dan transaksi otorisasi diskon supervisor.
8. **Analitik Prediktif & Peringatan Dini:** Peringatan stok habis sebelum waktunya (*Stock-Out Alert*), rekomendasi jumlah pembelian (*Reorder Point*), dan rekomendasi transfer stok antarcabang.

---

# 5. ARSITEKTUR TIGA LAPISAN (THREE-TIER REPORTING ENGINE)

Untuk memastikan kinerja tinggi tanpa mengganggu operasional kasir:

```text
┌────────────────────────────────────────────────────────────────────────┐
│                  LAPISAN 3: REPORTING PRESENTATION                     │
│    (Dashboard Web, Filter Dinamis, Export Engine, RESTful API)        │
└───────────────────────────────────▲────────────────────────────────────┘
                                    │
                               Query Cepat
                                    │
┌───────────────────────────────────┴────────────────────────────────────┐
│                  LAPISAN 2: ANALYTICS READ PROJECTION                  │
│       (Tabel Agregat Harian: analytics_daily_sales, branches, etc)     │
│   • Diupdate Asinkron via Queue Listener saat transaksi terjadi       │
│   • Direkonsiliasi Tengah Malam (00.05) oleh Midnight Scheduler        │
└───────────────────────────────────▲────────────────────────────────────┘
                                    │
                                 Agregasi
                                    │
┌───────────────────────────────────┴────────────────────────────────────┐
│                    LAPISAN 1: OPERATIONAL DATA                         │
│        (Tabel Sumber Asli: sales, stock_movements, payments, etc)      │
│   • Sumber transaksi murni (Audit Trail & Drill-down transaksi detail) │
└────────────────────────────────────────────────────────────────────────┘
```

---

# 6. MEKANISME EKSPOR ASINKRON & PENGIRIMAN TERJADWAL

### 6.1. Ekspor Data Besar (*Asynchronous Streaming Export*)
1. Pengguna memilih filter tanggal dan format (Excel / CSV / PDF).
2. Sistem mencatat antrean di `report_exports` dengan status `queued`.
3. Background Worker membaca data menggunakan *cursor chunking* (500 baris per iterasi) untuk menjaga pemakaian memori PHP di bawah 64 MB.
4. File disimpan di direktori privat yang aman.
5. Sistem menerbitkan URL unduhan bertanda tangan (*Signed Temporary URL*) dengan masa kedaluwarsa 24 jam dan mengirimkan notifikasi siap unduh ke pengguna.

### 6.2. Pengiriman Otomatis (Email & WhatsApp)
* **Email:** Scheduler mengeksekusi pembuatan laporan harian/mingguan/bulanan dan mengirimkannya ke email Owner/Manager dengan lampiran PDF/Excel terenkripsi.
* **WhatsApp:** Mengirimkan ringkasan eksekutif berbasis teks ringkas saat toko tutup:
  > *"Halo Bapak/Ibu Owner, Rekap Toko Cabang Solo hari ini: Omzet Bersih Rp18.450.000 (142 Transaksi), Laba Kotor Rp5.200.000, Kas Fisik Laci Klop (Rp2.500.000). Detail lengkap: https://salampos.id/r/..."*

---

# 7. STRUKTUR DATABASE (16 TABEL RESMI MODUL 10)

## A. Master Definisi & Konfigurasi Laporan
1. `report_categories`: Klasifikasi kategori laporan (`sales`, `inventory`, `finance`, `procurement`, `crm`, `omnichannel`).
2. `report_definitions`: Kamus jenis laporan bawaan (`code`, `name`, `data_source`, `allowed_formats`, `permission_required`).
3. `report_permissions`: Pemetaan izin akses laporan spesifik ke role pengguna.
4. `report_schedules`: Master jadwal otomatisasi laporan (`schedule_type: daily/weekly/monthly`, `execution_time`, `target_channel: email/whatsapp`).
5. `report_subscriptions`: Daftar user penerima laporan terjadwal beserta filter parameternya.

## B. Dashboard & Widget Kustom
6. `dashboard_definitions`: Master template dashboard (Dashboard Owner, Dashboard Kasir, Dashboard Gudang).
7. `dashboard_widgets`: Katalog komponen widget (Grafik Omzet, Top 5 Produk, Kartu Stok Kritis, Kas Laci).
8. `user_dashboard_preferences`: Pengaturan personal pengguna (posisi X/Y widget, status aktif/sembunyi).

## C. Ekspor & Pembekuan Snapshot
9. `report_exports`: Pelacakan proses pembuatan file ekspor asinkron (`file_path`, `status: queued/processing/completed/failed`, `expires_at`).
10. `report_snapshots`: Penyimpanan laporan statis resmi yang telah dibekukan (misal Laporan Keuangan Akhir Tahun yang diaudit).

## D. Proyeksi Analitik Harian (Analytics Read Projections)
11. `analytics_daily_sales`: Agregasi penjualan harian (`tenant_id`, `branch_id`, `date`, `gross_sales`, `discounts`, `net_sales`, `cogs`, `gross_profit`, `transaction_count`).
12. `analytics_daily_products`: Agregasi performa produk harian (`product_variant_id`, `qty_sold`, `revenue`, `cost`, `profit`).
13. `analytics_daily_branches`: Komparasi performa harian antarcabang.
14. `analytics_daily_customers`: Metrik belanja harian per kelompok pelanggan.
15. `analytics_inventory_snapshots`: Snapshot posisi dan valuasi nilai persediaan di akhir hari.
16. `analytics_refresh_logs`: Log audit pembaruan inkremental dan hasil rekonsiliasi tengah malam.

---

# 8. KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 10 RESMI DIKUNCI.**

Modul 10 menyempurnakan SalamPOS 2.0 dengan intelijen bisnis yang tangguh:
- Menghilangkan beban query berat di kasir melalui proyeksi agregat harian.
- Mengunci kamus metrik laba rugi yang baku dan dapat dipertanggungjawabkan secara akuntansi.
- Menyediakan otomatisasi laporan eksekutif via Email dan WhatsApp.
- Menjamin privasi data kasir dan memberikan pandangan konsolidasi menyeluruh bagi pemilik usaha.
