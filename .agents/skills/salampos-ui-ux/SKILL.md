---
name: salampos-ui-ux
description: >-
  Use this skill when designing, building, or reviewing UI/UX components in SalamPOS, ensuring ergonomic POS cashier interactions, Tailwind Teal palette (#0D9488), Plus Jakarta Sans typography, tabular figures, and responsive dual-shell layouts.
---

# SalamPOS UI/UX Design System & Ergonomics Runbook

Panduan desain antarmuka, ergonomi kasir, dan konsistensi komponen di **SalamPOS**.

## 1. Ergonomi Antarmuka Kasir (Touch-First & High-Speed)
- **Target Sentuh:** Minimal $48 \times 48\text{ px}$ pada semua tombol interaksi kasir (tombol tambah qty, hapus item, hold order, dan bayar).
- **Sticky Summary:** Kolom ringkasan pembayaran dan tombol bayar `F8` wajib selalu terlihat (*sticky bottom* di mobile, *fixed right sidebar* di desktop) tanpa tergeser oleh daftar produk yang panjang.
- **Feedback Visual & Audio:**
  - Efek tekan (*active scale-95* atau *active:scale-98*).
  - Tampilan loading state (*Loader2 spin*) dan umpan balik toast sukses/gagal.
  - Opsi audio *beep* saat scanner berhasil membaca barcode produk.

## 2. Tipografi & Angka Tabular (Plus Jakarta Sans)
- Seluruh teks antarmuka menggunakan font **Plus Jakarta Sans**.
- Seluruh nilai nominal mata uang (`Rp`), persentase, barcode, jam/tanggal, dan tabel akuntansi wajib menggunakan `font-variant-numeric: tabular-nums` (atau class `.tabular-nums`) agar angka tersusun rapi secara vertikal.

## 3. Palet Warna Resmi SalamPOS (Teal Theme)
- Primary Button / Brand: `#0D9488` (`bg-teal-600`, `hover:bg-teal-700`)
- Deep Header / Sidebar: `#115E59` (`bg-teal-800`, `bg-[#115E59]`)
- Soft Highlight: `#CCFBF1` (`bg-teal-100`, `text-teal-900`)
- Surface / Card: `#FFFFFF` dengan border tipis `border-slate-200`
- App Background: `#F8FAFC` (`bg-slate-50`)
- Mode Gelap: `#090D16` / `#0F172A` dengan aksen Teal menyala

## 4. Pola Navigasi Dual-Shell
- **Business Management Shell (Toko & POS):**
  - Desktop: Collapsible sidebar 250px (expanded) / 72px (collapsed dengan tooltip).
  - Mobile: 5-item bottom bar dengan tombol **Kasir** yang terangkat (*floating raised button*).
- **Platform Management Shell (Super Admin SaaS):**
  - Top header hijau lumut tua `#115E59` dengan status server cluster.
  - Floating Amber Banner (`SupportModeBanner`) saat mode bantuan impersonasi aktif, dengan tombol cepat untuk keluar kembali ke platform console.
