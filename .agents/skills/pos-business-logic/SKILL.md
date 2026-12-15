---
name: pos-business-logic
description: >-
  Use this skill when developing, refactoring, or auditing retail POS and SaaS business logic in SalamPOS, including cashier shift lifecycle, multi-payment calculations, tax handling, FIFO inventory deductions, and SAK EMKM financial postings.
---

# SalamPOS Retail Business Logic & Accounting Runbook

Panduan ini mengatur standar perhitungan dan alur operasional kasir retail serta pembukuan SAK EMKM di **SalamPOS**.

## 1. Siklus Shift Kasir (Cashier Shift Lifecycle)
Setiap transaksi penjualan harus berada dalam konteks shift aktif (`status: 'open'`):
1. **Buka Shift (`POST /api/v2/pos/shifts/open`):**
   - Kasir menentukan modal kas awal laci (`opening_cash`).
   - Sistem menginisiasi `expected_cash = opening_cash`.
2. **Mutasi Kas Laci (`POST /api/v2/pos/shifts/cash-movement`):**
   - `cash_in`: Menambah `expected_cash` (misal: tambah uang kembalian dari brankas).
   - `cash_out`: Mengurangi `expected_cash` (misal: pengeluaran operasional toko / beli ATK).
3. **Tutup Shift & Rekonsiliasi (`POST /api/v2/pos/shifts/close`):**
   - Kasir menghitung fisik uang tunai di laci (`actual_cash`).
   - Sistem menghitung selisih kas: `cash_difference = actual_cash - expected_cash`.
   - Shift ditutup permanen dengan timestamp `closed_at`.

## 2. Perhitungan Transaksi POS & Checkout
- **Subtotal Item:** $\sum (\text{unit\_price} \times \text{quantity} - \text{discount\_amount})$
- **Diskon Transaksi:** Dapat berupa persentase (%) atau nominal rupiah (Rp).
- **Pajak PPN 11%:** Dihitung berdasarkan nilai setelah diskon.
- **Pembulatan Kasir (*Cash Rounding*):** Pembulatan nominal transaksi tunai ke kelipatan Rp 100 atau Rp 500 terdekat.
- **Multi-Payment:** Pembayaran dapat dipecah (*split payment*) antara Tunai, Transfer Bank, QRIS, atau Tempo B2B.

## 3. Penilaian Persediaan & Mutasi Stok (FIFO)
- Penjualan otomatis memotong persediaan dari gudang cabang terkait:
  - Mengurangi `available_qty` dan `on_hand_qty` di tabel `inventory_balances`.
  - Mencatat mutasi keluar tipe `sale` di tabel `inventory_transactions`.
- Jika `available_qty < quantity_diminta`, sistem melempar validasi stok tidak mencukupi (HTTP 422).
- Koreksi fisik dilakukan via endpoint `POST /api/v2/inventory/adjust` (arah `in` atau `out`).

## 4. Otomasi Jurnal SAK EMKM (Double-Entry Bookkeeping)
Setiap transaksi penjualan tunai sukses otomatis memicu entri jurnal:
- **Debit:** Kas Operasional Toko (1-1001) atau Bank Giro (1-1002).
- **Kredit:** Pendapatan Penjualan Barang (4-1001).
- **Kredit:** Hutang Pajak PPN Keluaran (2-2001) bila ada komponen pajak.
- **Jurnal HPP:** Debit Beban Pokok Penjualan (5-1001) dan Kredit Persediaan Barang Dagang (1-1301) berdasarkan nilai HPP FIFO.
