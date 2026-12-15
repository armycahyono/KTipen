# LAPORAN AUDIT UI/UX SALAMPOS

**Audit antarmuka, konsistensi visual, aksesibilitas, dan pengalaman pengguna frontend**

| Item | Keterangan |
|---|---|
| Nomor dokumen | `AUD-SALAMPOS-UIUX-001` |
| Versi | 1.0 |
| Tanggal | 25 November 2026 |
| Status | Final — baseline audit |
| Objek audit | `frontend/` SalamPOS 2.0 (React 18, TypeScript, Vite, Tailwind CSS 3.4.4) |
| Metode | Audit kode statis, analisis token, perhitungan kontras, verifikasi build/typecheck, pembacaan kontrak API |
| Penyusun | Tim Audit UI/UX (AI-assisted review) |
| Tingkat keparahan | S1 Critical, S2 High, S3 Medium |

---

## 1. Ringkasan Eksekutif

### 1.1 Verdict

**Sebagai prototipe/demo: 6,5/10.** Cakupan fitur luas, alur POS dasar benar, arah visual jelas, dan ada niat produk yang serius.

**Sebagai produk produksi: 3/10.** Fondasi visual belum konsisten, aksesibilitas belum memenuhi standar dasar, dan banyak kontrol atau data simulasi yang tampil seolah-olah nyata.

> Untuk aplikasi POS, kejujuran antarmuka adalah bagian dari keselamatan transaksi. Jika UI menampilkan “berhasil” padahal gagal, atau menampilkan angka demo padahal data nyata tidak tersedia, kerugiannya bukan lagi estetika — melainkan uang, stok, dan kepercayaan.

### 1.2 Skor per area

| Area | Skor | Ringkasan |
|---|---:|---|
| Identitas & brand | 6/10 | Arah teal dan Plus Jakarta Sans kuat; aset brand, favicon, dan PWA berantakan |
| Tipografi | 3/10 | 12px dominan; 280 teks ≤11px; 947 pemakaian weight tebal |
| Warna & kontras | 3/10 | Warna primer 3,74:1; `slate-400` 2,56:1; 9 keluarga warna tanpa semantik |
| Konsistensi komponen | 3/10 | Tidak ada primitives; radius, tinggi, padding, dan focus state bervariasi |
| Layout & spacing | 5/10 | Shell benar; lebar halaman dan padding tidak konsisten |
| Navigasi & information architecture | 4/10 | Tanpa URL routing; menu platform salah mapping; tidak ada role-based nav |
| Alur POS | 6/10 | Mental model dua panel benar; touch target dan trust buruk |
| Dashboard & visualisasi data | 3/10 | Chart dan filter simulasi; fallback data palsu |
| Form & feedback | 3/10 | 45 `alert()`, 6 `confirm()`; tidak ada sistem validasi/feedback |
| Aksesibilitas | 1/10 | 0 `aria-*`, `role`, `tabIndex`, `focus-visible`; 115 `outline-none` |
| Responsif & mobile | 3/10 | Header overflow; target sentuh kecil; tanpa safe-area |
| Copywriting | 3/10 | Campur bahasa, jargon, dan spesifikasi internal bocor |
| Motion | 2/10 | ±56 animasi tidak pernah berjalan; tanpa reduced-motion |
| PWA & aset | 2/10 | Favicon 404; manifest tidak terhubung; service worker gagal install |

**Skor rata-rata sederhana: 3,4/10** untuk kesiapan produksi. Untuk demo, beberapa area (brand, POS flow, cakupan layar) menaikkan nilai menjadi sekitar **6,5/10**.

### 1.3 Sepuluh risiko utama

| Peringkat | Risiko | Dampak |
|---:|---|---|
| 1 | Transaksi gagal ditampilkan sebagai “sukses offline” | Uang dan stok tidak sinkron; pelanggan menerima struk palsu |
| 2 | Produk fallback demo bisa dijual sebagai produk nyata | Harga/stok salah; kerugian finansial |
| 3 | Struk mencetak identitas toko hardcoded | Pelanggan menerima nama/alamat toko yang salah |
| 4 | Shift dapat ditutup tanpa konfirmasi dan tanpa hitung fisik | Selisih kas tidak terkontrol |
| 5 | Diskon menyimpan PIN demo di placeholder | Approval diskon menjadi formalitas; risiko penyalahgunaan |
| 6 | Kontras teks utama gagal WCAG AA | Sebagian pengguna tidak bisa membaca layar |
| 7 | Tidak ada ARIA/role/focus management | Aplikasi tidak dapat dipakai dengan keyboard/screen reader |
| 8 | Data dashboard dan filter periode simulasi | Keputusan bisnis berdasarkan angka palsu |
| 9 | 10 menu platform hanya menampilkan 6 layar | Admin salah mengira sedang melihat data yang berbeda |
| 10 | PWA tidak dapat di-install dan service worker gagal | Janji offline-first tidak terpenuhi |

### 1.4 Rekomendasi eksekutif

1. **Hentikan UI yang “berpura-pura”.** Hapus atau tandai jelas semua data/kontrol demo sebelum menyentuh estetika.
2. **Bangun fondasi sebelum memperbanyak layar.** Token, primitives, dan accessibility gate harus ada lebih dulu.
3. **Perbaiki kontras dan tipografi sekarang.** Dampaknya langsung terasa dan biayanya rendah.
4. **Jadikan transaksi finansial defensif.** Konfirmasi, reset state, validasi input, dan larangan “sukses palsu”.
5. **Uji dengan kasir nyata di tablet.** Banyak masalah touch target dan alur tidak akan terlihat di desktop.

---

## 2. Tujuan, Ruang Lingkup, dan Metodologi

### 2.1 Tujuan

1. Menilai kualitas UI/UX frontend SalamPOS terhadap kebutuhan operasional POS dan standar aksesibilitas.
2. Mengidentifikasi inkonsistensi visual, kegagalan keterbacaan, dan kontrol yang menyesatkan.
3. Memberikan baseline temuan yang dapat dilacak (ID, severity, bukti).
4. Menyediakan dasar untuk panduan perbaikan bertahap dan gate QA.

### 2.2 Ruang lingkup

**Termasuk:**

- 46 file TSX di `frontend/src`.
- `frontend/src/index.css`, `frontend/tailwind.config.js`, `frontend/index.html`.
- Shell aplikasi: sidebar, header, bottom navigation, command palette.
- 11 layar bisnis: POS, riwayat, omnichannel, dashboard, katalog, inventori, pengadaan, keuangan, CRM, perangkat, preferensi.
- Platform console: layout dan layar platform.
- Modal transaksi: pembayaran, struk, shift, diskon, pelanggan, held order.
- PWA: `frontend/public/manifest.json` dan `frontend/public/sw.js`.
- Aksesibilitas, responsivitas, copywriting, dan motion.

**Tidak termasuk:**

- Audit ulang backend, database, atau keamanan API (kecuali dampak langsung ke UI).
- Pengujian beban/performance runtime mendalam.
- Usability test dengan pengguna nyata.
- Audit pixel-perfect melalui screenshot browser.

### 2.3 Metode

1. **Pembacaan kode** seluruh layar dan komponen kritis.
2. **Penghitungan token/kelas** dengan pencarian teks pada 46 file TSX.
3. **Perhitungan kontras** memakai formula WCAG 2.x pada pasangan warna yang paling sering dipakai.
4. **Pemeriksaan build** `npx tsc -b` dan pembacaan konfigurasi Tailwind/Vite.
5. **Cross-check runtime** dari audit sistem sebelumnya: 213 tabel, 215 route, 40 test lulus, `composer audit` bersih.
6. **Verifikasi bukti UI** pada file dan baris yang relevan.

### 2.4 Batasan

- Angka pemakaian kelas adalah frekuensi string, bukan jumlah elemen DOM unik.
- Penilaian visual didasarkan pada kode dan token, bukan screenshot.
- Beberapa temuan bergantung pada data backend; perbaikan UI tidak cukup tanpa perbaikan kontrak API.
- Tidak ada pengukuran waktu tugas kasir (task completion time) karena belum ada sesi usability test.

---

## 3. Baseline Metrik UI/UX

### 3.1 Volume antarmuka

| Metrik | Nilai |
|---|---:|
| File TSX | 46 |
| Elemen `<button>` | 308 |
| Elemen `<input>` | 101 |
| Elemen `<select>` | 27 |
| Layar bisnis | 11 |
| Layar platform | 10 menu (6 layar unik) |
| Komponen primitif bersama | 0 (`Button`, `Input`, `Modal`, `Table`, `Badge` tidak ada) |

### 3.2 Tipografi

| Metrik | Nilai |
|---|---:|
| `text-xs` (12px) | 664 |
| `text-[10px]` | 144 |
| `text-[11px]` | 126 |
| `text-[9px]` | 10 |
| Total teks ≤11px | 280 |
| `font-bold` | 689 |
| `font-black` | 205 |
| `font-extrabold` | 53 |
| Total weight tebal (≥700) | 947 |
| `font-medium` | 70 |
| `font-semibold` | 50 |
| Weight font yang dimuat | 400, 500, 600, 700, 800 |
| Pemakaian `font-black` (900) tanpa face 900 | 205 |

### 3.3 Konsistensi visual

| Metrik | Nilai |
|---|---:|
| `shadow-xs` (tidak valid di Tailwind 3) | 162 |
| `shadow-2xs` (tidak valid) | 9 |
| `backdrop-blur-xs` (tidak valid) | 22 |
| `animate-fade-in` (tanpa keyframes) | 41 |
| `animate-scale-in` (tanpa keyframes) | 10 |
| `animate-slide-up` / `slide-down` / `shake` | 4 |
| `py-0.2` (tidak valid) | 8 |
| `rounded-xl` (12px) | 378 |
| `rounded-2xl` (16px) | 119 |
| `rounded-3xl` (24px) | 71 |
| `rounded-3xl` pada kartu/modal | 71 |
| Pemakaian `brand-*` | 0 |
| Nilai hex unik | 5 |
| Keluarga warna Tailwind dipakai | 9 |

### 3.4 Warna dan keterbacaan

| Metrik | Nilai |
|---|---:|
| `text-slate-400` | 204 |
| `text-slate-500` | 168 |
| `text-[#0D9488]` | 88 |
| `bg-[#0D9488]` | 56 |
| `bg-teal-600` | 23 |
| `text-teal-600` | 47 |
| Kelas `dark:` | 0 |
| `select-none` di root | 1 |

### 3.5 Aksesibilitas

| Metrik | Nilai |
|---|---:|
| `aria-*` | 0 |
| `role=` | 0 |
| `tabIndex` | 0 |
| `focus-visible:` | 0 |
| `motion-reduce` | 0 |
| `htmlFor` | 0 |
| `autoComplete` | 0 |
| `focus:outline-none` | 115 |
| `sr-only` | 1 |
| `alert()` | 45 |
| `confirm()` | 6 |

### 3.6 Aset dan PWA

| Metrik | Nilai |
|---|---:|
| File gambar/ikon di `frontend` (di luar `node_modules`) | 0 |
| Favicon yang direferensikan (`/vite.svg`) | Tidak ada |
| Ikon manifest (`favicon.ico`) | Tidak ada |
| `<link rel="manifest">` di `index.html` | Tidak ada |
| Ukuran ikon PWA | Hanya 64px (tidak memenuhi 192/512) |
| Service worker | Gagal install karena precache favicon 404 |
| Pemuatan font Google | 2 kali (HTML + CSS `@import`) |
| Code splitting | Tidak ada; semua layar eager import |

---

## 4. Matriks Severity dan Prioritas

| Severity | Definisi | Tindakan |
|---|---|---|
| **S1 — Critical** | Menghalangi produksi, berpotensi menyebabkan kerugian finansial/data, menyesatkan pengguna, atau membuat aplikasi tidak dapat diakses | Perbaiki sebelum rilis; masuk Fase 0/3 |
| **S2 — High** | Kegagalan usability/consistency yang signifikan, memenuhi banyak kriteria WCAG gagal, atau muncul berulang di banyak layar | Perbaiki dalam sprint berikutnya; Fase 1–4 |
| **S3 — Medium** | Friksi yang terlihat, tetapi terlokalisasi atau tidak menghalangi tugas utama | Fase 5/polish |

**Jumlah temuan: 65.**

| Severity | Jumlah |
|---|---:|
| S1 Critical | 30 |
| S2 High | 26 |
| S3 Medium | 9 |

---

## 5. Temuan per Area

### 5.1 Fondasi Visual

#### UX-FND-01 — Kontras warna primer gagal WCAG AA

- **Severity:** S1 — Critical
- **Bukti:** `#0D9488` terhadap putih = **3,74:1**; putih terhadap `#0D9488` = **3,74:1**. Dipakai 88 kali sebagai teks dan 56 kali sebagai background, plus 23 `bg-teal-600` dan 47 `text-teal-600`. Contoh: harga produk `ProductCatalogGrid.tsx`, pill kategori, tombol bayar, badge.
- **Dampak:** Teks 12–14px pada tombol dan harga tidak memenuhi ambang 4,5:1. Pengguna dengan low vision, layar silau, atau tablet murah akan kesulitan membaca. Ini juga membuat brand terlihat “pucat” saat dicetak/di-screenshot.
- **Rekomendasi:** Gunakan `#0F766E` (`teal-700`, 5,47:1) untuk fill tombol berteks putih dan untuk teks aksen kecil. Pertahankan `#0D9488` untuk border, ikon besar, atau aksen non-teks. Tambahkan token semantik `--color-primary` dan `--color-primary-strong`.

#### UX-FND-02 — Tipografi 12px mendominasi; 280 teks ≤11px

- **Severity:** S1 — Critical
- **Bukti:** 664 `text-xs` (12px), 144 `text-[10px]`, 126 `text-[11px]`, 10 `text-[9px]`. Body, tabel, tombol, input, dan label semuanya berada di 10–12px.
- **Dampak:** 12px adalah ukuran caption, bukan body. Pada tablet 10 inci dan layar POS yang dilihat sambil berdiri, teks ini terlalu kecil. 280 label ≤11px sangat sulit dibaca, terutama `slate-400`.
- **Rekomendasi:** Terapkan skala minimum: caption 12px, body 14px, input 16px, judul 20–24px, angka besar 28–32px. Hapus pemakaian 9/10px; 11px hanya untuk metadata non-kritis dengan kontras ≥7:1.

#### UX-FND-03 — Hierarki weight runtuh; `font-black` tidak dimuat

- **Severity:** S2 — High
- **Bukti:** 947 pemakaian weight ≥700 vs 70 `font-medium`. `font-black` (900) dipakai 205 kali, tetapi `index.css` hanya memuat 400–800. `font-black` dan `font-extrabold` dirender sebagai wajah 800 yang sama.
- **Dampak:** Semua teks terlihat sama penting. Judul, label, harga, dan status tidak memiliki hierarki. 258 pemakaian weight “berbeda” sebenarnya identik.
- **Rekomendasi:** Gunakan 400 untuk body, 500 untuk label, 600 untuk judul kartu, 700 untuk judul halaman/angka utama. Muat weight 900 hanya jika benar-benar dipakai; jika tidak, hapus semua `font-black`.

#### UX-FND-04 — `slate-400` gagal kontras di 204 pemakaian

- **Severity:** S1 — Critical
- **Bukti:** `#94A3B8` terhadap putih = **2,56:1**; terhadap `slate-50` = **2,45:1**. Dipakai 204 kali, termasuk label 10–11px, SKU, helper text, empty state, dan footer.
- **Dampak:** Teks sekunder hampir tidak terbaca. Ini termasuk informasi penting seperti SKU, stok, dan pesan kosong.
- **Rekomendasi:** Ganti `text-slate-400` menjadi `text-slate-600` (`#475569`, ±7:1) untuk teks; `slate-500` hanya untuk teks ≥14px. `slate-400` boleh untuk ikon dekoratif, bukan teks.

#### UX-FND-05 — Sistem warna semantik tidak ada

- **Severity:** S2 — High
- **Bukti:** 9 keluarga warna: teal 661, slate 2065, rose 192, emerald 180, amber 138, indigo 43, blue 13, purple 1, orange 4. Teal berarti primary + success + info; emerald berarti success + export + WhatsApp; indigo berarti admin + notifikasi; biru untuk transfer; ungu untuk QRIS.
- **Dampak:** Warna tidak dapat diprediksi. Pengguna tidak bisa membedakan status, aksi, dan merek. Aksesibilitas buta warna juga terganggu karena warna bukan satu-satunya sinyal.
- **Rekomendasi:** Tetapkan token semantik: `success`, `warning`, `danger`, `info`, `neutral`, `accent`. Satu warna = satu makna. Gunakan ikon/teks pendamping, bukan warna saja.

#### UX-FND-06 — Dark mode tidak berfungsi

- **Severity:** S2 — High
- **Bukti:** 0 kelas `dark:` di seluruh TSX. `index.css` hanya mengatur `body`; kartu, sidebar, header, tabel, dan modal tetap putih. Toggle ada di header dan `MyPreferencesScreen`, tersimpan di localStorage.
- **Dampak:** Pengguna bisa mengaktifkan mode gelap, tetapi hasilnya patchy: background gelap dengan panel putih. Ini lebih buruk daripada tidak ada toggle.
- **Rekomendasi:** Pilih satu: implementasikan dark mode penuh dengan token dan uji kontras, atau hapus toggle dan copy “Mode Gelap”. Jangan biarkan kontrol yang tidak bekerja.

#### UX-FND-07 — Banyak kelas Tailwind tidak pernah menghasilkan CSS

- **Severity:** S2 — High
- **Bukti:** Tailwind 3.4.4, tetapi kode memakai `shadow-xs` (162), `shadow-2xs` (9), `backdrop-blur-xs` (22), `py-0.2` (8), `bg-slate-850` (1), `bottom-18` (1), `active:scale-98` (1). `animate-fade-in` (41), `animate-scale-in` (10), `animate-slide-up` (1), `animate-shake`/`slide-down` (4) tidak memiliki keyframes.
- **Dampak:** 171 shadow, 22 blur, dan 56 animasi tidak pernah terwujud. UI terasa flat dan “belum jadi”; modal muncul mendadak; cart bar mobile salah posisi.
- **Rekomendasi:** Ganti dengan kelas v3 yang valid: `shadow-sm`, `backdrop-blur-sm`, `bottom-16`/`bottom-20`, `active:scale-95`. Definisikan keyframes di `tailwind.config.js` atau `index.css`, atau hapus kelas animasi. Tambahkan lint rule untuk mencegah regresi.

#### UX-FND-08 — Tidak ada komponen primitif bersama

- **Severity:** S2 — High
- **Bukti:** 308 `<button>`, 101 `<input>`, 27 `<select>`, tetapi tidak ada `Button`, `Input`, `Select`, `Modal`, `Badge`, `Table`, `Toast`, atau `PageHeader` di `frontend/src/components`.
- **Dampak:** Setiap layar menciptakan gayanya sendiri: tinggi 28–48px, radius 8–24px, border dan focus state berbeda. Perbaikan satu pola harus dilakukan puluhan kali.
- **Rekomendasi:** Bangun primitives di `src/components/ui/` dengan variant + size + state. Ganti pemakaian manual secara bertahap, dimulai dari POS dan form.

#### UX-FND-09 — Skala radius, elevasi, dan spacing tidak semantik

- **Severity:** S2 — High
- **Bukti:** 378 `rounded-xl`, 119 `rounded-2xl`, 71 `rounded-3xl`; 171 shadow mati; padding kartu `p-3/3.5/4/5/6/8`; page padding `p-4`, `p-4 sm:p-5`, `p-4 sm:p-6 lg:p-8`.
- **Dampak:** Tidak ada ritme visual. Kartu 16px dan 24px bercampur; modal 16px dan 24px; tombol punya enam tinggi berbeda.
- **Rekomendasi:** Tetapkan token: radius 8/12/16/full; elevation 3 level; spacing 4/8/12/16/24/32/48/64. Kartu maksimum 16px; modal 16px; tombol 32/40/48.

#### UX-FND-10 — Token brand tidak dipakai; ada tiga sumber kebenaran warna

- **Severity:** S3 — Medium
- **Bukti:** `tailwind.config.js` mendefinisikan `brand-50..950`, tetapi `brand-` tidak dipakai sama sekali. Kode memakai `teal-*`, hex `#0D9488/#0F766E/#115E59`, dan dua hex asing (`#0070F3`, `#F4F4F4`).
- **Dampak:** Perubahan brand harus diburu di banyak tempat. Warna asing muncul tanpa alasan dan merusak konsistensi.
- **Rekomendasi:** Jadikan token `brand` satu-satunya sumber, atau hapus dan ganti dengan token semantik. Larang hex langsung di komponen.

#### UX-FND-11 — Lebar halaman dan padding tidak konsisten

- **Severity:** S3 — Medium
- **Bukti:** Header memakai `max-w-7xl` di dalam kolom full-width; POS full-width; Preferensi `max-w-4xl`; Katalog `max-w-7xl`; padding halaman bervariasi.
- **Dampak:** Saat berpindah tab, konten “melompat” dan tepi kiri tidak sejajar. Di layar lebar, header memiliki gutter besar sementara POS menempel ke tepi.
- **Rekomendasi:** Tentukan dua pola: `wide` (POS, katalog, inventori) dan `readable` (preferensi, pengaturan), dengan padding dan max-width yang sama di semua layar.

#### UX-FND-12 — Motion tidak pernah jalan dan tanpa reduced-motion

- **Severity:** S3 — Medium
- **Bukti:** 56 kelas animasi tanpa keyframes; 0 `motion-reduce`; 277 `transition-*` mayoritas hanya warna.
- **Dampak:** Modal muncul mendadak; tidak ada transisi yang membantu orientasi. Pengguna yang sensitif gerakan tidak punya alternatif.
- **Rekomendasi:** Definisikan 3–4 motion bermakna: modal enter/exit 150–200ms, toast 150ms, page transition 200ms. Tambahkan `@media (prefers-reduced-motion: reduce)` yang mematikan transform/animasi.

---

### 5.2 Shell dan Navigasi

#### UX-NAV-01 — Tidak ada URL routing

- **Severity:** S2 — High
- **Bukti:** `App.tsx` memakai `useState<BusinessTab>('pos')`; tab platform memakai Zustand. Tidak ada React Router/hash router.
- **Dampak:** Refresh selalu kembali ke POS; tombol Back keluar dari aplikasi; tidak bisa bookmark/share link; tidak ada deep link ke transaksi/produk.
- **Rekomendasi:** Tambahkan router dengan URL untuk setiap modul dan sub-resource. Pertahankan state filter di query string. Tambahkan route guard untuk peran.

#### UX-NAV-02 — Header kelebihan kontrol dan overflow di mobile

- **Severity:** S1 — Critical
- **Bukti:** Header memiliki branch switcher, shift, WiFi, notifikasi, tema, Platform Console, avatar, dan logout. Branch chip ±180px; 7 kontrol kanan ±230px; gap ±40px; total >410px pada viewport 375px.
- **Dampak:** Kontrol terpotong/terjepit; pengguna tidak bisa mengakses fungsi penting di ponsel.
- **Rekomendasi:** Pindahkan kontrol sekunder ke menu profil/overflow. Di mobile, sisakan branch, notifikasi, dan avatar. Platform Console hanya untuk super admin.

#### UX-NAV-03 — Branch switcher dan notifikasi adalah simulasi

- **Severity:** S1 — Critical
- **Bukti:** `BusinessHeader.tsx` menginisialisasi `selectedBranch = 'Cabang Utama Jakarta'`; opsi branch hardcoded; notifikasi hardcoded (badge “2”, pesan “12 transaksi offline berhasil”).
- **Dampak:** Pengguna mengira sedang melihat data cabang tertentu atau notifikasi nyata. Keputusan operasional bisa salah.
- **Rekomendasi:** Hubungkan ke data branch/notifikasi nyata, atau hapus kontrol dan tampilkan empty state yang jujur. Jangan tampilkan badge notifikasi palsu.

#### UX-NAV-04 — Tidak ada role-based navigation

- **Severity:** S1 — Critical
- **Bukti:** `BusinessSidebar` dan `MobileBottomNavigation` menampilkan semua modul ke semua peran. Kasir dapat melihat Keuangan, Pengadaan, dan Platform Console.
- **Dampak:** Beban kognitif dan risiko keamanan UX. Kasir melihat menu yang tidak relevan dan berpotensi membuka data sensitif.
- **Rekomendasi:** Definisikan matriks izin per peran (kasir, supervisor, admin toko, owner, super admin). Render menu berdasarkan izin; redirect jika membuka URL terlarang.

#### UX-NAV-05 — Bottom navigation: label menyesatkan, active state hilang, tanpa safe-area

- **Severity:** S2 — High
- **Bukti:** Item “Laporan” memanggil tab `finance`; label 9–10px; halaman di drawer “Lainnya” tidak membuat item bottom nav aktif; tidak ada `env(safe-area-inset-bottom)`.
- **Dampak:** Pengguna bingung modul mana yang terbuka; konten tertutup home indicator iPhone; label sulit dibaca.
- **Rekomendasi:** Ganti “Laporan” menjadi “Keuangan” atau arahkan ke reporting. Tambahkan active state untuk drawer. Tambahkan padding safe-area dan label minimal 11–12px.

#### UX-NAV-06 — Command palette tidak bisa dioperasikan dengan keyboard dan aksi cepat menyesatkan

- **Severity:** S3 — Medium
- **Bukti:** Tidak ada navigasi panah/Enter; fokus tetap di input; “Buka Shift” hanya berpindah tab, “Tambah Produk” tidak membuka form; footer “SalamPOS Navigation Engine”.
- **Dampak:** Fitur terlihat canggih tetapi tidak mempercepat kerja; pengguna keyboard tidak bisa memilih hasil.
- **Rekomendasi:** Implementasikan roving focus, panah, Enter, Escape, dan aksi yang benar-benar membuka modal. Ganti footer dengan copy yang berguna.

#### UX-NAV-07 — Judul halaman ganda dan 13 referensi spesifikasi internal

- **Severity:** S2 — High
- **Bukti:** Header “Executive BI” vs layar “Executive Business Intelligence”; header “Master Produk” vs “Master Data Produk (Katalog)”; 13 teks “Dokumen Induk Bagian …” di UI.
- **Dampak:** Dua judul bersaing; pengguna melihat bahasa internal yang tidak membantu. Kesan produk belum selesai.
- **Rekomendasi:** Satu judul per layar; header hanya menunjukkan konteks (toko/cabang) atau breadcrumb. Hapus semua referensi dokumen internal dari UI.

#### UX-NAV-08 — Sidebar: garis aksen aktif, ukuran klaim, dan label kecil

- **Severity:** S3 — Medium
- **Bukti:** Item aktif memakai `border-l-4` sehingga konten bergeser 4px; komentar menyebut 250px tetapi implementasi `w-64` (256px); label 12px dan group header 10px.
- **Dampak:** Terlihat seperti template admin lama; pergeseran halus mengganggu; label sulit dibaca.
- **Rekomendasi:** Ganti border kiri dengan background + ikon terisi. Samakan lebar 250/256px. Naikkan label ke 13–14px.

#### UX-NAV-09 — Platform console: 10 menu, 6 layar

- **Severity:** S1 — Critical
- **Bukti:** `App.tsx`: `users` dan `subscriptions` → `TenantDirectoryScreen`; `modules` → `SubscriptionPlansScreen`; `settings` → `PlatformAnnouncementsScreen`.
- **Dampak:** Admin membuka “Pengguna Platform” tetapi melihat daftar tenant; membuka “Pengaturan” tetapi melihat pengumuman. Keputusan diambil dari layar yang salah.
- **Rekomendasi:** Buat layar yang benar atau hapus menu alias. Setiap menu harus memiliki satu tujuan unik dan dapat di-deep-link.

---

### 5.3 POS

#### UX-POS-01 — Produk fallback demo dapat dijual sebagai produk nyata

- **Severity:** S1 — Critical
- **Bukti:** `ProductCatalogGrid.tsx:73` menginisialisasi `products` dengan 6 `FALLBACK_PRODUCTS` hardcoded; API hanya menggantikan jika `items.length > 0`; error hanya `console.warn`.
- **Dampak:** Toko baru atau saat API gagal, kasir melihat produk/harga/stok demo. Transaksi bisa tercatat untuk produk yang tidak ada.
- **Rekomendasi:** Tampilkan loading/empty/error state. Fallback hanya boleh di mode demo dengan banner “MODE DEMO”, atau hapus sama sekali.

#### UX-POS-02 — Kartu produk tidak dapat diakses keyboard dan tidak memiliki gambar

- **Severity:** S2 — High
- **Bukti:** Kartu adalah `<div onClick>` tanpa `role`, `tabIndex`, atau `onKeyDown`; 0 file gambar di frontend; kartu memakai ikon/gradien.
- **Dampak:** Pengguna keyboard/screen reader tidak bisa memilih produk langsung. Tanpa foto, kasir harus membaca nama setiap kali, memperlambat pencarian.
- **Rekomendasi:** Gunakan `<button>` atau `role="button" tabIndex={0}` dengan Enter/Space. Tambahkan foto produk/placeholder yang konsisten; jika belum ada, tampilkan inisial kategori dengan jelas.

#### UX-POS-03 — Ambang stok, satuan, dan kategori tidak konsisten

- **Severity:** S2 — High
- **Bukti:** POS menandai merah `<=20`; Katalog menandai `<=10`; satuan hardcoded “/ Pcs”; kategori awal hardcoded `Minuman/Makanan/Sembako/Snack`.
- **Dampak:** Produk yang sama bisa “kritis” di POS dan “aman” di Katalog. Satuan salah menyesatkan saat membeli per Sak/Botol. Kategori baru tidak muncul.
- **Rekomendasi:** Gunakan satu `reorder_point`/`min_stock` dari data produk. Tampilkan satuan dari `unit`. Bangun kategori dari data, bukan konstanta.

#### UX-POS-04 — Quick Mode hanya kosmetik

- **Severity:** S3 — Medium
- **Bukti:** `PosCashierScreen` merender `ProductCatalogGrid` yang sama; perbedaan mode hanya pada padding/layout.
- **Dampak:** Label menjanjikan alur kerja cepat yang tidak ada. Pengguna membuang waktu mencari perbedaan.
- **Rekomendasi:** Implementasikan mode yang benar-benar berbeda (mis. grid lebih padat, pencarian selalu fokus, shortcut lebih agresif), atau hapus toggle.

#### UX-POS-05 — Touch target aksi keranjang terlalu kecil

- **Severity:** S1 — Critical
- **Bukti:** Tombol quantity `w-6 h-6` (24px); trash 14px; beberapa tombol close 24–32px; standar internal 48px untuk aksi kasir.
- **Dampak:** Salah tekan saat transaksi cepat; kasir mengubah quantity produk yang salah. Ini masalah ergonomi paling sering terulang.
- **Rekomendasi:** Naikkan stepper ke 44–48px dengan area klik lebih besar; trash 44px; close 40–44px. Beri jarak minimal 8px antar target.

#### UX-POS-06 — Label pajak ambigu

- **Severity:** S1 — Critical
- **Bukti:** Keranjang menampilkan “PPN 11% (Termasuk/Ditambahkan)”.
- **Dampak:** Kasir tidak tahu apakah total sudah termasuk pajak atau pajak akan ditambahkan. Bisa terjadi selisih pembayaran.
- **Rekomendasi:** Tentukan satu kebijakan pajak dan tampilkan secara eksplisit: “PPN 11% sudah termasuk” atau “PPN 11% ditambahkan”. Tampilkan dasar pengenaan pajak.

#### UX-POS-07 — Total tidak memakai tabular-nums; empty state kontras rendah

- **Severity:** S3 — Medium
- **Bukti:** Total keranjang memakai `font-extrabold` tanpa `tabular-nums`; empty state memakai `slate-300/400` (1,9–2,56:1).
- **Dampak:** Digit bergeser saat nilai berubah; teks kosong nyaris tidak terbaca.
- **Rekomendasi:** Terapkan `tabular-nums` pada semua nominal; ganti empty state ke `slate-600` dengan ikon yang lebih kontras.

#### UX-POS-08 — Konfirmasi aksi destruktif tidak konsisten

- **Severity:** S2 — High
- **Bukti:** Logout langsung menghapus token; beberapa aksi memakai `confirm()` native; aksi lain langsung jalan. Tidak ada pola tunggal.
- **Dampak:** Kasir bisa menghapus keranjang/logout tanpa sengaja; dialog native memblokir antrean dan tidak bisa di-style.
- **Rekomendasi:** Gunakan satu `ConfirmDialog` dengan judul, konsekuensi, dan tombol destruktif yang jelas. Terapkan pada clear cart, logout, tutup shift, hapus produk.

#### UX-POS-09 — Floating cart bar mobile memakai kelas tidak valid dan magic height

- **Severity:** S2 — High
- **Bukti:** `bottom-18` tidak ada di Tailwind 3; `h-[calc(100%-41px)]` tidak cocok dengan tinggi toolbar ±44–46px.
- **Dampak:** Cart bar bisa muncul di posisi salah; konten terpotong/overlap.
- **Rekomendasi:** Gunakan `bottom-16`/`bottom-20` atau token spacing; hitung tinggi dengan CSS variable/flex, bukan magic number.

#### UX-POS-10 — Tender pembayaran tidak di-reset; quick cash terlalu kecil

- **Severity:** S1 — Critical
- **Bukti:** `PaymentModal` menyimpan `tenderAmount` selama komponen hidup; tidak ada reset saat modal ditutup. Tombol quick cash ±30px.
- **Dampak:** Nominal besar dari transaksi sebelumnya bisa terbawa; kasir bisa menekan nominal salah.
- **Rekomendasi:** Reset seluruh state pembayaran saat modal dibuka/ditutup. Quick cash 44px+. Tampilkan konfirmasi untuk pembayaran non-tunai.

#### UX-POS-11 — Split payment asimetris, tanpa nomor referensi, warna metode acak

- **Severity:** S2 — High
- **Bukti:** Opsi `tempo` hanya di metode kedua; edit nominal pertama memengaruhi kedua, sebaliknya tidak; tidak ada field reference; transfer biru, QRIS ungu, cash teal.
- **Dampak:** Kasir bingung; rekonsiliasi transfer/QRIS tidak punya bukti; warna tidak membantu.
- **Rekomendasi:** Samakan opsi metode; buat perhitungan dua arah; tambahkan nomor referensi/ID transaksi; gunakan satu warna aksi + label.

#### UX-POS-12 — ID cabang/gudang/metode dan nama kasir hardcoded

- **Severity:** S1 — Critical
- **Bukti:** `PaymentModal.tsx:125-126` `branch_id: 1`, `warehouse_id: 1`; `cashier_name: 'Budi Santoso'`; `DiscountModal`/`ShiftModal` juga memakai asumsi serupa.
- **Dampak:** Transaksi tercatat pada cabang/gudang/kasir yang salah. Laporan dan audit trail tidak dapat dipercaya.
- **Rekomendasi:** Ambil dari sesi, shift aktif, dan konteks tenant. Jangan pernah mengirim ID hardcoded dari client; validasi di server.

#### UX-POS-13 — Struk memakai identitas toko hardcoded dan aritmetika tidak konsisten

- **Severity:** S1 — Critical
- **Bukti:** `ReceiptModal.tsx:64-65` “SalamPOS Supermarket”, “Cabang Utama Jakarta”; PPN dihitung 11% dari grand total yang sudah termasuk pajak, ditampilkan sebagai baris terpisah.
- **Dampak:** Pelanggan menerima struk dengan nama/alamat toko yang salah; subtotal + PPN ≠ total. Struk tidak sah untuk audit/klaim.
- **Rekomendasi:** Ambil identitas dari tenant/branch. Hitung pajak dari `tax_base` dan tampilkan `subtotal`, `tax`, `total` yang konsisten. Uji dengan struk 58/80mm.

#### UX-POS-14 — Placeholder PIN diskon membocorkan PIN demo; alur tidak bisa dikoreksi

- **Severity:** S1 — Critical
- **Bukti:** `DiscountModal.tsx:181` `placeholder="PIN: 123456"`. Setelah PIN muncul, nominal tidak bisa diedit tanpa membatalkan. Sukses memakai `alert()`.
- **Dampak:** PIN approval dianggap formalitas; kasir dapat menyalahgunakan diskon. Salah ketik nominal memaksa mengulang.
- **Rekomendasi:** Hapus placeholder PIN. Gunakan input PIN aman atau approval supervisor via kartu/akun. Izinkan edit nominal dan tampilkan total akhir sebelum konfirmasi.

#### UX-POS-15 — Shift memiliki default finansial berbahaya dan penutupan tanpa konfirmasi

- **Severity:** S1 — Critical
- **Bukti:** `openingCash` default `200000`; `movementAmount` default `15000` + alasan terisi; `actualCash` default `0`; tombol tutup hanya `disabled={isLoading}`; register hardcoded.
- **Dampak:** Kasir bisa membuka shift/mutasi tanpa mengetik nominal yang benar. Menutup shift dengan kas aktual 0 mencatat selisih besar; tidak ada dialog konfirmasi.
- **Rekomendasi:** Kosongkan semua nominal; wajibkan input; tampilkan ringkasan kas; konfirmasi tutup shift dengan peringatan selisih. Ambil register dari konteks.

#### UX-POS-16 — Error checkout ditampilkan sebagai “sukses offline”

- **Severity:** S1 — Critical
- **Bukti:** `PaymentModal` menangkap error checkout, menyimpan transaksi ke antrean `OFF-...`, lalu membuka struk sukses. Server membutuhkan `batch_id` dan `transactions[].offline_sale_uuid`, sedangkan payload utama mengirim bentuk lain.
- **Dampak:** Transaksi hantu: pelanggan menerima struk, stok tidak berkurang, pajak/jurnal tidak tercatat, dan sinkronisasi gagal. Ini risiko finansial langsung.
- **Rekomendasi:** Bedakan “online sukses”, “offline tersimpan”, dan “gagal”. Jangan tampilkan struk sukses untuk kegagalan server. Perbaiki kontrak sync dan tampilkan status antrean yang dapat diaudit.

---

### 5.4 Dashboard dan Modul Data

#### UX-DATA-01 — Chart dan filter periode adalah simulasi

- **Severity:** S1 — Critical
- **Bukti:** `ExecutiveDashboardScreen` memakai data 18–24 November hardcoded dan badge “Puncak: Sabtu (Rp 1.42M)”; pill “Hari Ini/Kemarin/7 Hari/Bulan Ini” hanya mengubah state, query tetap satu `selectedDate`.
- **Dampak:** Eksekutif mengambil keputusan dari tren palsu. Filter memberi ilusi kontrol.
- **Rekomendasi:** Hubungkan chart ke data nyata; filter harus mengubah rentang query. Jika data belum tersedia, tampilkan empty state, bukan angka demo.

#### UX-DATA-02 — Fallback KPI menampilkan angka palsu saat API gagal

- **Severity:** S1 — Critical
- **Bukti:** Saat API error, dashboard mengisi KPI dengan data fallback (penjualan 1,25M, dll.) tanpa label demo/error.
- **Dampak:** Pengguna tidak tahu bahwa angka tidak nyata. Ini pelanggaran kepercayaan paling serius di layer reporting.
- **Rekomendasi:** Tampilkan error state dengan retry. Fallback hanya di mode demo dengan watermark jelas. Tambahkan timestamp “terakhir diperbarui”.

#### UX-DATA-03 — Nilai chart hanya tersedia saat hover

- **Severity:** S2 — High
- **Bukti:** Batang chart menampilkan nilai dengan opacity 0 sampai hover; tidak ada axis Y, label nilai, atau tabel alternatif.
- **Dampak:** Di tablet POS (tanpa hover), chart tidak bisa dibaca. Pengguna keyboard/screen reader juga tidak mendapat nilai.
- **Rekomendasi:** Selalu tampilkan nilai/label; tambahkan axis dan tabel ringkas. Gunakan tooltip yang juga bisa difokuskan keyboard.

#### UX-DATA-04 — Template KPI berulang dan warna aksen tanpa makna

- **Severity:** S3 — Medium
- **Bukti:** Empat kartu identik: ikon kotak pastel, label 11px uppercase, angka besar, delta. Aksen teal/indigo/amber berganti tanpa alasan.
- **Dampak:** Dashboard terasa seperti template SaaS; hierarki informasi rendah; warna tidak membantu membaca status.
- **Rekomendasi:** Bedakan kartu berdasarkan kepentingan (primary metric vs support), gunakan satu aksen + status semantik. Pertimbangkan tabel/insight di samping kartu.

#### UX-DATA-05 — Katalog berjudul “management” tetapi read-only dan tanpa pagination

- **Severity:** S2 — High
- **Bukti:** Tidak ada aksi baris (edit/hapus/detail), sorting, pagination, atau bulk action. Tabel hanya menampilkan data.
- **Dampak:** Admin tidak bisa mengelola produk dari layar yang menjanjikan pengelolaan. Untuk ratusan produk, tabel tidak terpakai.
- **Rekomendasi:** Tambahkan aksi baris, pencarian server-side, sorting, pagination, dan bulk action. Atau ubah nama menjadi “Daftar Produk” jika memang read-only.

#### UX-DATA-06 — Form tambah produk memakai unit/kategori hardcoded

- **Severity:** S2 — High
- **Bukti:** `CatalogManagementScreen.tsx:61` `base_unit_id: 1`; kategori numerik hardcoded; error via `alert()`.
- **Dampak:** Produk baru selalu memakai unit yang salah; kategori tidak sesuai; input pengguna tidak tervalidasi dengan baik.
- **Rekomendasi:** Ambil unit/kategori dari API; gunakan select async; tampilkan error inline; reset form setelah sukses.

#### UX-DATA-07 — Tabel dan form antar modul tidak konsisten

- **Severity:** S2 — High
- **Bukti:** Header tabel 10–12px, body 12px; padding baris bervariasi; filter pill; aksi header 3–4 tombol setara; tidak ada primitives.
- **Dampak:** Pengguna harus mempelajari ulang pola di setiap modul. Data padat sulit dipindai.
- **Rekomendasi:** Buat `DataTable` dengan header, sorting, pagination, empty/loading/error, dan density. Buat `PageHeader` dengan satu aksi utama.

#### UX-DATA-08 — Platform console menampilkan status palsu dan detail internal

- **Severity:** S1 — Critical
- **Bukti:** “Cluster Jakarta: 99.98% Uptime” hardcoded; footer “203 Tabel Kanonikal Aktif”; impersonation tanpa tenant menampilkan “Toko Sumber Rejeki”.
- **Dampak:** Admin platform melihat status sistem palsu dan detail implementasi yang tidak dapat ditindaklanjuti. Mode support menampilkan toko fiktif.
- **Rekomendasi:** Hubungkan uptime ke monitoring nyata atau hapus. Ganti footer dengan informasi operasional. Wajibkan pemilihan tenant sebelum masuk support mode.

---

### 5.5 Autentikasi, Pengaturan, dan PWA

#### UX-AUTH-01 — Login mengisi kredensial dan menyediakan satu klik Super Admin

- **Severity:** S1 — Critical
- **Bukti:** `LoginModal.tsx:22-23` nilai awal `kasir@salampos.id` / `password123`; tombol demo “Kasir POS Toko” dan “Super Admin SaaS”.
- **Dampak:** Di perangkat POS bersama, kredensial terlihat siapa pun. Tombol Super Admin memberi akses istimewa tanpa proses nyata.
- **Rekomendasi:** Gunakan placeholder, bukan value. Demo hanya aktif di `import.meta.env.DEV` atau flag eksplisit. Hapus tombol super admin dari build produksi.

#### UX-AUTH-02 — Modal login tidak memiliki semantik dialog, label, autocomplete, dan tombol tutup

- **Severity:** S1 — Critical
- **Bukti:** 0 `role`, 0 `aria-modal`, 0 `htmlFor`, 0 `autoComplete`; input 12px; `onClose` diterima tetapi tidak dirender.
- **Dampak:** Screen reader tidak mengenali dialog; password manager tidak bekerja; iOS auto-zoom; saat dibuka dari header untuk ganti akun, tidak bisa dibatalkan.
- **Rekomendasi:** Gunakan `<dialog>`/modal primitive; tambahkan label, `name`, `autoComplete="email/current-password"`, input 16px, focus trap, ESC, dan tombol tutup.

#### UX-AUTH-03 — Ganti password dan export CSV adalah simulasi

- **Severity:** S1 — Critical
- **Bukti:** `MyPreferencesScreen.tsx:56-76` hanya validasi client lalu menampilkan “berhasil diperbarui”; `:89-106` CSV berisi data hardcoded.
- **Dampak:** Pengguna percaya password berubah padahal tidak; file “data toko” berisi data palsu. Ini kerusakan kepercayaan dan risiko keamanan.
- **Rekomendasi:** Hubungkan ke API; tampilkan loading/error; jangan pernah menampilkan sukses tanpa respons server. Export harus memakai data nyata atau diberi label demo.

#### UX-AUTH-04 — Font scale merusak layout; dark mode tetap mati

- **Severity:** S2 — High
- **Bukti:** `applyFontScale` mengubah `html.fontSize` 14/16/18px, sehingga spacing `rem` ikut membesar; 280 teks px tidak ikut. 0 kelas `dark:`.
- **Dampak:** Opsi “Besar” tidak hanya memperbesar teks; sidebar, padding, dan layout ikut membesar. Teks kecil tetap kecil. Mode gelap tidak berfungsi.
- **Rekomendasi:** Gunakan token tipografi berbasis rem untuk teks saja; uji 200% zoom. Implementasikan dark mode penuh atau hapus toggle.

#### UX-AUTH-05 — PWA tidak dapat di-install dan service worker gagal

- **Severity:** S1 — Critical
- **Bukti:** `index.html` tidak punya `<link rel="manifest">`; `/vite.svg` dan `favicon.ico` tidak ada; 0 file ikon; `sw.js` `cache.addAll` menyertakan favicon 404; manifest hanya ikon 64px.
- **Dampak:** Browser menampilkan favicon rusak; install prompt tidak muncul; service worker tidak aktif; janji offline-first tidak terpenuhi.
- **Rekomendasi:** Tambahkan manifest link, ikon 192/512 + maskable, apple-touch-icon, dan perbaiki daftar precache. Verifikasi install di Chrome Android dan Lighthouse.

#### UX-AUTH-06 — Font eksternal dimuat dua kali dan semua layar eager import

- **Severity:** S2 — High
- **Bukti:** Google Fonts di `index.html` dan `@import` di `index.css`; `App.tsx` mengimpor 25+ layar langsung; tidak ada splash/loading.
- **Dampak:** Render-blocking dan permintaan ganda; bundle awal besar; layar kosong sampai JS selesai. Offline pertama kali tidak dijamin memiliki font.
- **Rekomendasi:** Hapus salah satu pemuatan font; self-host font; gunakan `React.lazy`/route-level splitting; tambahkan splash skeleton.

#### UX-AUTH-07 — Identitas brand terfragmentasi

- **Severity:** S2 — High
- **Bukti:** Sidebar memakai huruf “S” gradient; login memakai ikon `Store`; struk memakai teks “SalamPOS Supermarket”; favicon tidak ada; gradient teal berbeda-beda; ada `#0070F3`.
- **Dampak:** Tidak ada satu tanda brand yang konsisten. Aplikasi terlihat seperti kumpulan template.
- **Rekomendasi:** Buat logo lockup resmi (ikon + wordmark), favicon, dan aturan penggunaan. Ganti ikon `Store`/huruf “S” dengan aset resmi.

---

### 5.6 Aksesibilitas (Cross-Cutting)

#### UX-A11Y-01 — Tidak ada ARIA, role, atau tabIndex

- **Severity:** S1 — Critical
- **Bukti:** 0 `aria-*`, 0 `role=`, 0 `tabIndex` di 46 file TSX.
- **Dampak:** Modal, dropdown, tab, toast, dan kartu interaktif tidak dikenali screen reader. Navigasi keyboard tidak mungkin pada elemen non-native.
- **Rekomendasi:** Gunakan elemen native terlebih dahulu; tambahkan ARIA hanya jika perlu. Prioritaskan modal, tab, dropdown, dan kartu produk.

#### UX-A11Y-02 — Focus tidak terlihat; 115 `outline-none`

- **Severity:** S1 — Critical
- **Bukti:** 0 `focus-visible:`; 115 `focus:outline-none`; hanya sebagian input menambahkan ring.
- **Dampak:** Pengguna keyboard kehilangan posisi fokus. Ini kegagalan WCAG 2.4.7 yang langsung terasa.
- **Rekomendasi:** Global `:focus-visible { outline: 2px solid; outline-offset: 2px; }`; jangan hapus outline tanpa pengganti. Tambahkan ring pada semua tombol/link/kartu.

#### UX-A11Y-03 — Modal bukan dialog dan tanpa focus trap/ESC

- **Severity:** S1 — Critical
- **Bukti:** Semua modal adalah `<div className="fixed inset-0 z-50">`; tidak ada `role="dialog"`, `aria-modal`, `aria-labelledby`, focus trap, atau ESC (kecuali POS/CommandPalette).
- **Dampak:** Fokus bisa masuk ke background; screen reader membaca konten di belakang modal; pengguna keyboard “terjebak” atau tersesat.
- **Rekomendasi:** Buat satu `Modal` primitive dengan portal, focus trap, restore focus, ESC, backdrop, dan scroll lock. Ganti semua modal.

#### UX-A11Y-04 — Label form tidak terhubung ke input

- **Severity:** S1 — Critical
- **Bukti:** 124 `<label>`, 0 `htmlFor`; 101 `<input>`, 0 `autoComplete`.
- **Dampak:** Screen reader tidak membacakan nama field; password manager dan autofill tidak bekerja; error tidak terhubung ke field.
- **Rekomendasi:** Beri `id` pada input dan `htmlFor` pada label; tambahkan `name`, `autoComplete`, `aria-invalid`, `aria-describedby`.

#### UX-A11Y-05 — Target sentuh kecil dan interaksi hanya mouse

- **Severity:** S1 — Critical
- **Bukti:** Quantity 24px, trash 14px, quick cash ±30px, close 24–32px; kartu produk `<div onClick>`; chart hover-only.
- **Dampak:** Salah tekan pada POS touchscreen; pengguna keyboard tidak bisa menyelesaikan tugas inti.
- **Rekomendasi:** Target 44×44px (48px untuk aksi kasir); gunakan `<button>`; sediakan alternatif keyboard untuk semua interaksi hover.

#### UX-A11Y-06 — Kontras teks gagal di banyak elemen

- **Severity:** S1 — Critical
- **Bukti:** Lihat UX-FND-01 dan UX-FND-04. Primary 3,74:1; `slate-400` 2,56:1; `teal-50` 3,59:1; amber 3,19:1; emerald 3,77:1.
- **Dampak:** Pengguna low vision dan layar silau tidak bisa membaca status, harga, dan label.
- **Rekomendasi:** Jadikan audit kontras otomatis sebagai gate. Gunakan token yang sudah lolos 4,5:1 untuk teks normal.

#### UX-A11Y-07 — Tidak ada skip link, reduced-motion, dan ketahanan zoom

- **Severity:** S2 — High
- **Bukti:** 0 `sr-only` navigasi skip; 0 `motion-reduce`; 280 teks px; root font scale 18px merusak spacing.
- **Dampak:** Pengguna keyboard harus melewati seluruh navigasi; pengguna sensitif gerakan tidak punya alternatif; teks tidak membesar konsisten.
- **Rekomendasi:** Tambahkan skip link, `prefers-reduced-motion`, dan gunakan `rem` untuk teks. Uji pada 200% zoom dan 320px width.

#### UX-A11Y-08 — Mobile shell tidak siap untuk viewport dinamis

- **Severity:** S2 — High
- **Bukti:** `h-screen`/`100vh`; tanpa `env(safe-area-inset-bottom)`; input 12px; tabel horizontal; modal `max-h-[90vh]`.
- **Dampak:** Bottom nav tertutup home indicator; keyboard menutupi input; iOS auto-zoom; tabel sulit dibaca.
- **Rekomendasi:** Gunakan `100dvh`, safe-area padding, input 16px, mode kartu untuk tabel di mobile, dan modal yang menyesuaikan keyboard.

---

### 5.7 Copywriting dan Feedback

#### UX-COPY-01 — Campur bahasa, jargon, dan referensi internal

- **Severity:** S2 — High
- **Bukti:** “Executive Business Intelligence”, “Net Sales”, “Top Movers”, “Accounts Payable”, “Split Payment”, “Quick Mode”; 13 “Dokumen Induk”; “203 Tabel”; “Navigation Engine”.
- **Dampak:** Pengguna UMKM harus menerjemahkan istilah teknis. Referensi internal mengurangi kredibilitas.
- **Rekomendasi:** Gunakan bahasa Indonesia utama; sediakan glossary; hapus referensi dokumen internal dan detail tabel dari UI.

#### UX-COPY-02 — Istilah dan mikrocopy tidak konsisten/ambigu

- **Severity:** S2 — High
- **Bukti:** nota/struk/faktur/invoice; pelanggan/customer; toko/outlet/cabang; tahan/ditahan; “PPN 11% (Termasuk/Ditambahkan)”; “Uang Pas”; “Genapkan Sisa”.
- **Dampak:** Kasir ragu; kesalahan input pajak/pembayaran; pengalaman terasa tidak profesional.
- **Rekomendasi:** Tetapkan glossary dan terapkan di seluruh UI. Ganti label ambigu dengan kalimat eksplisit.

#### UX-COPY-03 — Feedback bergantung pada `alert()`/`confirm()` dan pesan generik

- **Severity:** S2 — High
- **Bukti:** 45 `alert()`, 6 `confirm()`; error sering “Gagal...” tanpa langkah pemulihan.
- **Dampak:** Dialog native memblokir alur, tidak bisa di-style, dan tidak memiliki konteks/undo. Pesan error tidak membantu pengguna keluar dari masalah.
- **Rekomendasi:** Bangun `Toast`, `InlineError`, dan `ConfirmDialog`. Format pesan: apa yang terjadi + mengapa + apa yang harus dilakukan.

#### UX-COPY-04 — Pesan sukses overpromise dan menyesatkan

- **Severity:** S1 — Critical
- **Bukti:** “Kata sandi berhasil diperbarui” tanpa API; “12 transaksi offline berhasil” hardcoded; struk sukses untuk checkout gagal.
- **Dampak:** Pengguna mengambil tindakan berdasarkan status palsu. Ini risiko kepercayaan dan keamanan.
- **Rekomendasi:** Hanya tampilkan sukses setelah respons server yang valid. Bedakan “tersimpan lokal”, “menunggu sinkronisasi”, dan “terkirim”.

#### UX-COPY-05 — Emoji bercampur ikon dan format tidak konsisten

- **Severity:** S3 — Medium
- **Bukti:** Emoji seperti ⚠️ bercampur ikon Lucide; kapitalisasi dan tanda baca tidak konsisten; “Dokumen Induk” disisipkan di label.
- **Dampak:** Tampilan tidak profesional dan sulit diprediksi.
- **Rekomendasi:** Gunakan satu set ikon (Lucide) dan satu gaya copy. Emoji hanya untuk momen non-kritis yang disengaja.

---

## 6. Yang Sudah Baik

Audit ini tidak hanya mencari kesalahan. Beberapa fondasi sudah benar:

1. **Arah brand jelas.** Teal + Plus Jakarta Sans cocok untuk POS dan tidak generik.
2. **Mental model POS dua panel benar.** Katalog di kiri, keranjang di kanan; total dan CTA bayar menonjol.
3. **Shortcut keyboard F2–F9** menunjukkan pemahaman ergonomi kasir.
4. **Print CSS struk** sudah dipikirkan; `#printable-receipt` memisahkan area cetak.
5. **Tabel memakai `tabular-nums` global**, fondasi untuk angka sejajar sudah ada.
6. **Command palette, offline banner, dan receipt modal** menunjukkan niat produk serius.
7. **Beberapa copy human** (“Keranjang kasir masih kosong”, “Tandai Semua Dibaca”).
8. **Cakupan 46 layar/komponen** luar biasa untuk tahap ini; masalahnya eksekusi, bukan visi.
9. **Struktur shell** (sidebar/header/bottom nav) sudah terbentuk dan mudah direfactor.
10. **TypeScript build bersih** dan tidak ada error kompilasi pada `npx tsc -b`.

---

## 7. Risk Register

| ID | Risiko | Probabilitas | Dampak | Mitigasi |
|---|---|---|---|---|
| R-01 | Transaksi offline palsu menciptakan selisih kas/stok | Tinggi | Sangat tinggi | Hentikan “sukses offline”; perbaiki kontrak sync; audit antrean |
| R-02 | Produk demo dijual sebagai produk nyata | Tinggi | Tinggi | Hapus fallback; mode demo dengan watermark |
| R-03 | Struk memakai identitas toko salah | Tinggi | Tinggi | Ambil tenant/branch; uji cetak |
| R-04 | Shift ditutup tanpa hitung fisik | Tinggi | Tinggi | Wajib input; konfirmasi; approval supervisor |
| R-05 | Diskon disalahgunakan | Tinggi | Tinggi | Hapus PIN demo; approval berbasis akun |
| R-06 | Data dashboard palsu dipakai untuk keputusan | Tinggi | Tinggi | Empty/error state; label demo |
| R-07 | Aplikasi tidak dapat diakses keyboard/screen reader | Tinggi | Tinggi | Modal/focus/label/touch target |
| R-08 | PWA gagal install/offline | Tinggi | Sedang–tinggi | Manifest, ikon, SW, uji perangkat |
| R-09 | Header mobile tidak dapat dipakai | Tinggi | Sedang–tinggi | Sederhanakan header; uji 375px |
| R-10 | Biaya perbaikan membengkak karena tidak ada primitives | Tinggi | Sedang–tinggi | Bangun design system lebih dulu |

---

## 8. Rekomendasi Prioritas

### 8.1 P0 — Sebelum menyentuh estetika (3–4 hari)

1. Perbaiki kontras primary dan `slate-400`.
2. Naikkan tipografi minimum (12/14/16).
3. Perbaiki kelas Tailwind mati.
4. Buat modal primitive dengan ARIA/focus trap/ESC.
5. Hapus/tandai data dan kontrol demo.
6. Perbaiki favicon/manifest/service worker.
7. Naikkan touch target aksi POS.
8. Hapus `select-none` dan tambahkan `focus-visible`.
9. Hapus kredensial prefill dan tombol Super Admin dari produksi.
10. Kosongkan default finansial dan tambahkan konfirmasi.

### 8.2 P1 — Fondasi dan navigasi (2–3 minggu)

- Design token + primitives.
- Routing + role-based navigation.
- Sederhanakan header/sidebar/bottom nav.
- State system: loading/error/empty/offline.
- Dashboard dengan data nyata.
- Katalog CRUD + pagination.
- Copy glossary dan hapus referensi internal.

### 8.3 P2 — Aksesibilitas, mobile, dan polish (2–4 minggu)

- Audit WCAG 2.2 AA penuh.
- Mobile shell (`100dvh`, safe-area, mode kartu).
- Motion system + reduced-motion.
- PWA offline yang benar.
- Self-host font + code splitting.
- UAT dengan kasir dan visual regression.

---

## 9. Lampiran

### 9.1 Tabel kontras

| Warna | Latar | Rasio | Status |
|---|---|---:|---|
| `#0D9488` | `#FFFFFF` | 3,74:1 | Gagal teks normal |
| `#FFFFFF` | `#0D9488` | 3,74:1 | Gagal teks normal |
| `#0F766E` | `#FFFFFF` | 5,47:1 | Lolos |
| `#FFFFFF` | `#0F766E` | 5,47:1 | Lolos |
| `#94A3B8` | `#FFFFFF` | 2,56:1 | Gagal |
| `#94A3B8` | `#F8FAFC` | 2,45:1 | Gagal |
| `#64748B` | `#FFFFFF` | 4,76:1 | Lolos tipis |
| `#64748B` | `#F8FAFC` | 4,55:1 | Lolos tipis |
| `#0D9488` | `#F0FDFA` | 3,59:1 | Gagal |
| `#D97706` | `#FFFFFF` | 3,19:1 | Hanya teks besar |
| `#059669` | `#FFFFFF` | 3,77:1 | Gagal teks normal |
| `#FFFFFF` | `#14B8A6` | 2,49:1 | Gagal |

### 9.2 Perintah verifikasi metrik

```powershell
$files = Get-ChildItem frontend\src -Recurse -Include *.tsx | Select-Object -ExpandProperty FullName

# Tipografi
foreach ($c in 'text-xs','text-sm','text-base','text-lg','text-xl','text-2xl') {
  $n = (Select-String -Path $files -Pattern "(?<![\w-])$c" -AllMatches |
        ForEach-Object { $_.Matches.Count } | Measure-Object -Sum).Sum
  "$c = $n"
}

# Kelas bermasalah
foreach ($c in 'shadow-xs','shadow-2xs','backdrop-blur-xs','animate-fade-in',
               'animate-scale-in','bg-slate-850','bottom-18','py-0\.2') {
  $n = (Select-String -Path $files -Pattern $c -AllMatches |
        ForEach-Object { $_.Matches.Count } | Measure-Object -Sum).Sum
  "$c = $n"
}

# Aksesibilitas
foreach ($p in 'aria-','role=','tabIndex','focus-visible:','htmlFor','autoComplete','motion-reduce') {
  $n = (Select-String -Path $files -Pattern ([regex]::Escape($p)) -AllMatches |
        ForEach-Object { $_.Matches.Count } | Measure-Object -Sum).Sum
  "$p = $n"
}
```

### 9.3 Peta file kunci

| Area | File |
|---|---|
| Token & global style | `frontend/tailwind.config.js`, `frontend/src/index.css` |
| Shell | `frontend/src/App.tsx`, `components/navigation/*` |
| POS | `features/sales/PosCashierScreen.tsx`, `ProductCatalogGrid.tsx`, `CartSidebar.tsx`, `PaymentModal.tsx`, `ReceiptModal.tsx`, `DiscountModal.tsx`, `ShiftModal.tsx` |
| Dashboard | `features/reporting/ExecutiveDashboardScreen.tsx` |
| Katalog | `features/catalog/CatalogManagementScreen.tsx` |
| Pengaturan | `features/settings/MyPreferencesScreen.tsx` |
| Auth | `features/auth/LoginModal.tsx`, `ForgotPasswordModal.tsx`, `NewTenantOnboardingModal.tsx` |
| Platform | `features/platform/PlatformAdminLayout.tsx`, `App.tsx` |
| PWA | `frontend/index.html`, `frontend/public/manifest.json`, `frontend/public/sw.js` |

---

**Akhir laporan.**
