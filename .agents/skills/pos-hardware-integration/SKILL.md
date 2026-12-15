---
name: pos-hardware-integration
description: >-
  Use this skill when configuring, developing, or testing retail hardware integrations in SalamPOS, including ESC/POS thermal receipt printers (58mm/80mm), cash drawer RJ11 pulse triggering, barcode scanner HID emulation, and camera scanners.
---

# SalamPOS Retail Hardware Integration Runbook

Panduan integrasi hardware kasir retail lokal (printer thermal, laci kas, barcode scanner).

## 1. Thermal Receipt Printer (ESC/POS)
SalamPOS mendukung pencetakan nota kasir tanpa driver khusus via perintah ESC/POS dan CSS `@media print`:
- **Format Lebar Kertas:**
  - `58mm`: Lebar cetak ~384 dots (sekitar 32 karakter per baris font standard). Cocok untuk printer portable Bluetooth kasir mobile.
  - `80mm`: Lebar cetak ~576 dots (sekitar 48 karakter per baris font standard). Standar kasir supermarket desktop.
- **Elemen Struk Standar:**
  1. Header Toko (Nama Toko, Cabang, Alamat, No Telp).
  2. Metadata Transaksi (No Faktur, Tanggal/Waktu, Kasir, Metode Pembayaran).
  3. Rincian Item (Nama Produk, Qty x Harga Satuan, Diskon Item, Subtotal Item).
  4. Ringkasan Keuangan (Subtotal, Diskon Transaksi, PPN 11%, Grand Total, Tunai Diterima, Kembalian).
  5. Footer & Ucapan Terima Kasih ("Powered by SalamPOS 2.0").

## 2. Cash Drawer (Laci Uang Kasir RJ11)
- Laci kas dihubungkan ke printer thermal melalui port RJ11 / RJ12.
- Pulsa pembukaan laci dipicu menggunakan byte kontrol standar ESC/POS:
  - `ESC p m t1 t2` $\rightarrow$ `\x1B\x70\x00\x19\xFA` (Pin 2, on time 50ms, off time 500ms).
- Pada antarmuka kasir web, pemicuan dilakukan otomatis setelah pembayaran tunai diselesaikan atau secara manual via tombol *Buka Laci Kas* di `DeviceSettingsScreen`.

## 3. Barcode Scanner (USB / Bluetooth HID)
- Scanner barcode bekerja dalam mode **Keyboard Emulation (HID)**.
- Saat barcode dipindai, karakter kode dikirimkan secara berurutan dengan akhiran karakter `Enter` (`\n`).
- Input kasir di `ProductCatalogGrid` mendengarkan event submit form dan langsung memicu query instan ke IndexedDB lokal / endpoint `/api/v2/catalog/barcode/{code}` dengan latensi $< 30\text{ ms}$.
- Scanner kamera smartphone diakomodasi melalui API HTML5 Camera (`getUserMedia`).
