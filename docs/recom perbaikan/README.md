# Paket Dokumen Audit & Perbaikan UI/UX SalamPOS

| Item | Keterangan |
|---|---|
| Nama paket | Audit UI/UX & Panduan Perbaikan Bertahap |
| Nomor dokumen | `AUD-SALAMPOS-UIUX-001` |
| Versi | 1.0 |
| Tanggal | 25 November 2026 |
| Status | Final — baseline audit |
| Cakupan | Frontend React/TypeScript, design token, komponen, alur POS, aksesibilitas, responsivitas, PWA |
| Disusun oleh | Tim Audit UI/UX (AI-assisted review) |
| Basis penilaian | Audit kode sumber, token Tailwind, perhitungan kontras, dan verifikasi runtime terbatas |

---

## 1. Ringkasan

SalamPOS memiliki cakupan fitur dan ambisi produk yang kuat: 11 modul bisnis, alur POS dua panel, dukungan keyboard, cetak struk, dan rancangan offline-first. Arah visualnya juga jelas: teal sebagai identitas utama dan Plus Jakarta Sans sebagai tipografi.

Namun, sebagai **produk yang dipakai kasir 8–10 jam sehari**, UI/UX saat ini belum layak produksi.

**Skor keseluruhan:**

- **6,5/10 sebagai prototipe/demo** — luas, ambisius, alur dasar benar.
- **3/10 sebagai produk produksi** — fondasi visual rapuh, aksesibilitas hampir nol, dan banyak kontrol/data simulasi.

Lima masalah paling berisiko:

1. **Kontrol dan data simulasi tampil sebagai data nyata.** Cabang, notifikasi, chart, filter periode, export CSV, ganti password, dan uptime platform tidak benar-benar bekerja.
2. **Tidak ada design system.** 308 tombol dan 101 input dibuat manual; tidak ada komponen primitif bersama.
3. **Keterbacaan gagal secara terukur.** 664 pemakaian teks 12px, 280 teks ≤11px, dan warna primer hanya 3,74:1 terhadap putih.
4. **Navigasi tidak punya arsitektur.** Tidak ada URL routing; 10 menu platform hanya menampilkan 6 layar; hak akses ditentukan substring email.
5. **State design tidak ada.** API gagal menampilkan data palsu, feedback memakai `alert()`, dan aksi finansial berbahaya tidak dikonfirmasi.

---

## 2. Dokumen dalam paket ini

| Dokumen | Isi | Pembaca utama |
|---|---|---|
| [Laporan Audit UI/UX](./Laporan_Audit_UIUX_SalamPOS_2026.md) | Laporan lengkap: metodologi, metrik, skor, temuan per area, bukti, dampak, rekomendasi, risk register | Product owner, desainer, tech lead |
| [Panduan Perbaikan Bertahap](./Panduan_Perbaikan_UIUX_Bertahap.md) | Roadmap fase 0–5, backlog tugas, spesifikasi token/komponen, contoh migrasi kode, rencana verifikasi | Tech lead, frontend, desainer, QA |
| [Checklist QA UI/UX](./Checklist_QA_UIUX.md) | Checklist pre-merge, aksesibilitas, POS, responsif, PWA, dan sign-off | Frontend, QA, desainer |

Dokumen lama tetap dipertahankan sebagai arsip: `Laporan_Audit_Sistem_SalamPOS.md` (audit sistem) dan laporan UI/UX 2023 yang sudah ada di folder ini. Keduanya tidak lagi menjadi baseline karena tidak memuat bukti kode terbaru. Paket ini adalah **baseline UI/UX terbaru** dan menggantikan klaim “desain UI/UX responsif dan ergonomis” pada dokumen lama yang tidak sesuai dengan kondisi kode saat ini.

---

## 3. Cara membaca

- **Product owner / manajemen:** baca Ringkasan Eksekutif di laporan, lalu tabel roadmap di panduan.
- **Desainer:** baca bagian Fondasi Visual dan spesifikasi token/komponen di panduan.
- **Frontend:** baca temuan per area, lalu eksekusi backlog fase 0–5. Setiap tugas memiliki acceptance criteria.
- **QA:** gunakan checklist QA sebagai gate sebelum merge dan sebelum UAT.
- **Kasir / operasional:** bagian POS dan copywriting adalah prioritas paling relevan.

---

## 4. Urutan eksekusi yang disarankan

| Fase | Fokus | Estimasi | Hasil yang bisa diterima |
|---|---|---|---|
| **Fase 0** | Quick wins: kontras, tipografi minimum, kelas Tailwind mati, dialog, data palsu, PWA, touch target | 3–4 hari | Aplikasi tidak lagi “berbohong” dan tidak lagi melanggar kontras dasar |
| **Fase 1** | Fondasi design system: token, tipografi, warna, spacing, radius, elevasi, primitives | 1 minggu | Satu bahasa komponen; layar baru tidak lagi membuat tombol/input sendiri |
| **Fase 2** | Shell & navigasi: routing, role-based nav, header, sidebar, bottom nav, page header | 1 minggu | Navigasi bisa di-refresh, di-bookmark, dan sesuai peran |
| **Fase 3** | POS trust: katalog, keranjang, pembayaran, struk, diskon, shift, offline | 1–2 minggu | Transaksi tidak bisa “sukses palsu”; kasir aman dari salah input |
| **Fase 4** | Dashboard & modul data: chart nyata, filter nyata, tabel, katalog CRUD, platform console | 1–2 minggu | Data yang tampil bisa dipercaya dan tabel bisa dipakai untuk data banyak |
| **Fase 5** | Aksesibilitas, mobile, PWA, performa, copy, motion, UAT | 1–2 minggu | Lolos gate WCAG 2.2 AA dasar dan UAT kasir |

Total estimasi: **6–8 minggu** untuk 1 desainer + 2 frontend + 1 QA, dengan asumsi backend untuk data nyata tersedia. Jika backend belum siap, Fase 0–2 tetap bisa dikerjakan lebih dulu.

---

## 5. Batasan audit

- Audit dilakukan dengan membaca kode dan menghitung nilai token/kontras, bukan sesi screenshot browser atau usability test dengan kasir.
- Pengujian runtime terbatas pada pemeriksaan build/typecheck dan pembacaan kontrak API; tidak ada pengujian end-to-end UI di perangkat fisik.
- Temuan backend yang sudah tercatat di audit sistem sebelumnya tidak diulang di sini, kecuali yang berdampak langsung pada UI/UX (mis. transaksi offline palsu, hardcoded ID, struk).
- Angka pemakaian kelas dihitung dari pencarian teks pada 46 file TSX; angka menunjukkan **frekuensi pemakaian**, bukan jumlah elemen DOM unik.
- Rekomendasi visual mengikuti prinsip WCAG 2.2 AA dan praktik POS touchscreen, bukan preferensi estetika subjektif.

---

## 6. Perubahan dokumen

| Versi | Tanggal | Perubahan |
|---|---|---|
| 1.0 | 25 Nov 2026 | Baseline audit UI/UX, roadmap perbaikan, dan checklist QA |
