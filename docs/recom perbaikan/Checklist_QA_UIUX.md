# CHECKLIST QA UI/UX SALAMPOS

| Item | Keterangan |
|---|---|
| Nomor dokumen | `QA-SALAMPOS-UIUX-001` |
| Versi | 1.0 |
| Tanggal | 25 November 2026 |
| Dokumen acuan | `Laporan_Audit_UIUX_SalamPOS_2026.md`, `Panduan_Perbaikan_UIUX_Bertahap.md` |
| Digunakan oleh | Frontend, QA, desainer, tech lead |
| Status | Final — baseline gate |

---

## 1. Cara Menggunakan Checklist Ini

Checklist ini dipakai pada tiga tingkat:

| Tingkat | Kapan | Tujuan |
|---|---|---|
| **PR Gate** | Setiap pull request yang menyentuh UI | Mencegah regresi kecil masuk |
| **Phase Gate** | Akhir setiap fase 0–5 | Memastikan exit criteria fase terpenuhi |
| **Release Gate** | Sebelum UAT/rilis | Memastikan alur kritis aman dan dapat dipertanggungjawabkan |

**Aturan:**
- Item bertanda **BLOCKER** wajib lulus; jika gagal, PR tidak boleh merge.
- Item bertanda **WAJIB** harus lulus atau memiliki alasan tertulis yang disetujui tech lead.
- Item bertanda **SARAN** boleh ditunda ke fase berikutnya.
- Jangan mencentang item tanpa bukti (screenshot, rekaman, log, atau test).
- Checklist ini tidak menggantikan usability test; ia mencegah regresi yang sudah diketahui.

---

## 2. PR Gate — Wajib Sebelum Merge

### 2.1 Lingkup dan kebersihan kode

- [ ] **BLOCKER** PR hanya menyelesaikan satu tema/perubahan utama.
- [ ] **BLOCKER** Tidak ada file di luar scope yang ikut berubah tanpa penjelasan.
- [ ] **BLOCKER** Tidak ada `console.log`, `debugger`, atau kode mati baru.
- [ ] **BLOCKER** Tidak ada `alert()` atau `confirm()` baru.
- [ ] **BLOCKER** Tidak ada hardcoded ID, nama kasir, nama toko, atau nominal finansial.
- [ ] **BLOCKER** Tidak ada data demo/fallback yang tampil sebagai data nyata.
- [ ] **WAJIB** Tidak ada secret, token, atau kredensial di kode.
- [ ] **WAJIB** Import tidak unused; tidak ada dependency baru tanpa persetujuan.
- [ ] **WAJIB** Error handling tersedia untuk setiap request yang bisa gagal.
- [ ] **SARAN** Perubahan <400 baris; jika lebih, pertimbangkan memecah PR.

### 2.2 Build dan tipe

- [ ] **BLOCKER** `cd frontend; npm run build` lulus.
- [ ] **BLOCKER** Tidak ada error TypeScript baru.
- [ ] **WAJIB** Tidak ada warning React yang berulang di console browser (key, controlled input, hydration).
- [ ] **WAJIB** Jika lint/test sudah tersedia: `npm run lint` dan `npm run test` lulus.
- [ ] **SARAN** Bundle size tidak naik >10% tanpa alasan.

### 2.3 State dan data

- [ ] **BLOCKER** Loading state terlihat dan tidak berkedip berlebihan.
- [ ] **BLOCKER** Error state menampilkan pesan yang bisa ditindaklanjuti + retry.
- [ ] **BLOCKER** Empty state jujur; tidak menampilkan data palsu.
- [ ] **BLOCKER** Success state hanya muncul setelah respons server valid (kecuali offline queue yang diberi label jelas).
- [ ] **WAJIB** Tombol submit disabled saat loading untuk mencegah double submit.
- [ ] **WAJIB** Form di-reset atau mempertahankan nilai sesuai kebutuhan setelah sukses.
- [ ] **WAJIB** Data yang sudah tidak relevan tidak tertinggal saat modal ditutup/dibuka.

### 2.4 Visual consistency

- [ ] **BLOCKER** Warna memakai token semantik; tidak ada hex baru di komponen.
- [ ] **BLOCKER** Tidak ada `shadow-xs`, `shadow-2xs`, `backdrop-blur-xs`, `bottom-18`, `py-0.2`, `bg-slate-850`.
- [ ] **BLOCKER** Tidak ada `rounded-3xl` pada kartu/modal baru.
- [ ] **WAJIB** Tombol/input/modal memakai primitives, bukan implementasi manual baru.
- [ ] **WAJIB** Spacing mengikuti skala 4/8/12/16/24/32/48/64.
- [ ] **WAJIB** Radius maksimum 16px untuk kartu/modal; pill hanya untuk badge/tag.
- [ ] **WAJIB** Bayangan tidak digabung dengan border dekoratif tebal.
- [ ] **SARAN** Tampilan konsisten dengan layar sekitarnya pada 1440px.

### 2.5 Responsif

- [ ] **BLOCKER** Tidak ada overflow horizontal pada 375px.
- [ ] **BLOCKER** Header/nav muat pada 375px.
- [ ] **BLOCKER** Aksi utama tetap dapat dijangkau pada 320px.
- [ ] **WAJIB** Diuji pada 375px, 768px, dan 1440px.
- [ ] **WAJIB** Tidak ada teks terpotong/tertimpa.
- [ ] **WAJIB** Modal dapat di-scroll dan tombol footer terlihat.
- [ ] **WAJIB** Tabel beralih ke mode kartu atau scroll yang jelas di mobile.
- [ ] **SARAN** Orientasi landscape tablet diuji.

### 2.6 Kebersihan UI

- [ ] **BLOCKER** Tidak ada teks “Dokumen Induk”, “203 tabel”, “Navigation Engine”, atau detail internal lain.
- [ ] **BLOCKER** Tidak ada placeholder yang membocorkan kredensial/PIN.
- [ ] **WAJIB** Tidak ada emoji yang bercampur dengan ikon Lucide tanpa alasan.
- [ ] **WAJIB** Copy mengikuti glossary (lihat bagian 9).
- [ ] **WAJIB** Angka nominal memakai format Rupiah dan `tabular-nums`.

---

## 3. Foundation — Warna, Tipografi, Spacing

### 3.1 Kontras

- [ ] **BLOCKER** Teks normal ≥4,5:1 terhadap latar.
- [ ] **BLOCKER** Teks besar (≥18px atau ≥14px bold) ≥3:1.
- [ ] **BLOCKER** Teks placeholder ≥4,5:1; jangan memakai `slate-400`.
- [ ] **BLOCKER** Teks pada tombol primary memakai `#0F766E` atau lebih gelap.
- [ ] **WAJIB** Border/focus/ikon yang bermakna ≥3:1 (WCAG 1.4.11).
- [ ] **WAJIB** Status tidak disampaikan hanya dengan warna; ada teks/ikon.
- [ ] **WAJIB** Teks di atas `primary-soft` memakai `primary-soft-ink`, bukan primary mentah.

**Pasangan yang harus dicek setiap PR:**

| Teks | Latar | Minimum |
|---|---|---:|
| `#0F172A` | `#FFFFFF` | 4,5:1 |
| `#475569` | `#FFFFFF` | 4,5:1 |
| `#64748B` | `#FFFFFF` | 4,5:1 |
| `#FFFFFF` | `#0F766E` | 4,5:1 |
| `#FFFFFF` | `#115E59` | 4,5:1 |
| `#B91C1C` | `#FEF2F2` | 4,5:1 |
| `#B45309` | `#FFFBEB` | 4,5:1 |
| `#047857` | `#ECFDF5` | 4,5:1 |

### 3.2 Tipografi

- [ ] **BLOCKER** Tidak ada teks <12px untuk informasi penting.
- [ ] **BLOCKER** Input minimal 16px untuk mencegah auto-zoom iOS.
- [ ] **WAJIB** Body 14px; caption 12px; judul 20–28px; total 28–32px.
- [ ] **WAJIB** Weight hierarchy: body 400, label 500, judul 600, angka utama 700.
- [ ] **WAJIB** Tidak ada `font-black` kecuali face 900 benar-benar dimuat.
- [ ] **WAJIB** Panjang baris body 65–75 karakter.
- [ ] **WAJIB** `text-wrap: balance` untuk h1–h3; `pretty` untuk paragraf panjang.
- [ ] **SARAN** Letter-spacing display tidak lebih rapat dari `-0.04em`.

### 3.3 Spacing, radius, elevasi

- [ ] **WAJIB** Spacing hanya dari skala yang disepakati.
- [ ] **WAJIB** Kartu/modal maksimum radius 16px.
- [ ] **WAJIB** Tidak ada border kiri 4px sebagai aksen aktif; gunakan background/ikon.
- [ ] **WAJIB** Z-index memakai skala semantik (dropdown/sticky/modal/toast).
- [ ] **SARAN** Tidak ada nested card.

---

## 4. Accessibility Gate (WCAG 2.2 AA)

### 4.1 Struktur dan semantik

- [ ] **BLOCKER** Setiap halaman memiliki satu `h1`.
- [ ] **BLOCKER** Heading berurutan (h1 → h2 → h3), tidak melompat.
- [ ] **BLOCKER** Navigasi utama memakai `<nav>` dan label.
- [ ] **BLOCKER** Tombol memakai `<button>`; link memakai `<a>`.
- [ ] **WAJIB** Ada skip link ke konten utama.
- [ ] **WAJIB** `lang="id"` pada `<html>`.
- [ ] **WAJIB** Tabel memakai `<th scope="col">` dan caption/label.
- [ ] **WAJIB** Ikon dekoratif `aria-hidden="true"`.
- [ ] **WAJIB** Ikon bermakna memiliki `aria-label` atau teks pendamping.

### 4.2 Keyboard

- [ ] **BLOCKER** Semua fungsi dapat dioperasikan tanpa mouse.
- [ ] **BLOCKER** Tab order logis; tidak ada focus trap yang tidak disengaja.
- [ ] **BLOCKER** Enter/Space mengaktifkan tombol/kartu.
- [ ] **BLOCKER** Escape menutup modal/dropdown.
- [ ] **WAJIB** Panah bekerja pada tablist/menu/command palette.
- [ ] **WAJIB** Fokus kembali ke pemicu setelah modal ditutup.
- [ ] **WAJIB** Tidak ada `tabIndex` positif.
- [ ] **SARAN** Shortcut F2–F9 diuji dan tidak bentrok dengan browser.

### 4.3 Focus

- [ ] **BLOCKER** Focus state terlihat pada semua elemen interaktif.
- [ ] **BLOCKER** `focus:outline-none` selalu memiliki `focus-visible:ring` pengganti.
- [ ] **BLOCKER** Focus ring memiliki kontras ≥3:1.
- [ ] **WAJIB** Focus tidak tersembunyi di balik sticky header/modal.
- [ ] **WAJIB** `:focus-visible` dipakai, bukan hanya `:focus`.

### 4.4 Form

- [ ] **BLOCKER** Setiap input memiliki `<label htmlFor>` atau `aria-label`.
- [ ] **BLOCKER** Setiap input memiliki `name`.
- [ ] **BLOCKER** `autoComplete` sesuai: `email`, `current-password`, `new-password`, `name`, `tel`, `postal-code`.
- [ ] **BLOCKER** Error field memakai `aria-invalid` dan `aria-describedby`.
- [ ] **WAJIB** Pesan error menjelaskan cara memperbaiki.
- [ ] **WAJIB** Required ditandai secara visual dan semantik.
- [ ] **WAJIB** Placeholder bukan satu-satunya label.
- [ ] **WAJIB** Form tidak reset saat error validasi.

### 4.5 Modal dan dialog

- [ ] **BLOCKER** Memakai `<dialog>` atau `role="dialog"` + `aria-modal="true"`.
- [ ] **BLOCKER** Memiliki `aria-labelledby` yang menunjuk judul.
- [ ] **BLOCKER** Focus trap aktif; fokus awal berada di dialog.
- [ ] **BLOCKER** Escape menutup; fokus kembali ke pemicu.
- [ ] **BLOCKER** Klik backdrop menutup hanya jika tidak ada perubahan belum tersimpan.
- [ ] **WAJIB** Scroll background terkunci.
- [ ] **WAJIB** Tombol tutup ≥44px dan memiliki `aria-label`.
- [ ] **WAJIB** Dialog konfirmasi menjelaskan konsekuensi.

### 4.6 Target sentuh dan pointer

- [ ] **BLOCKER** Target minimal 24×24px (WCAG 2.5.8).
- [ ] **BLOCKER** Aksi kasir minimal 44×44px; ideal 48×48px.
- [ ] **WAJIB** Jarak antar target minimal 8px.
- [ ] **WAJIB** Tidak ada aksi hover-only tanpa alternatif keyboard/tap.
- [ ] **WAJIB** Tombol trash/close tidak lebih kecil dari 44px di POS.

### 4.7 Gerakan, zoom, dan kontras non-teks

- [ ] **BLOCKER** `prefers-reduced-motion` mematikan transform/animasi.
- [ ] **BLOCKER** 200% zoom tidak memotong konten atau menghilangkan aksi.
- [ ] **BLOCKER** 320px reflow tanpa scroll horizontal.
- [ ] **WAJIB** Teks dapat diperbesar tanpa kehilangan fungsi.
- [ ] **WAJIB** Tidak ada autoplay video/animasi yang mengganggu.

### 4.8 Uji screen reader (minimal)

- [ ] **WAJIB** Login: field email/password terbaca dengan nama yang benar.
- [ ] **WAJIB** POS: produk, keranjang, total, dan tombol bayar terbaca.
- [ ] **WAJIB** Modal pembayaran: judul, field, dan error terbaca.
- [ ] **WAJIB** Struk: informasi utama dapat dibaca.
- [ ] **WAJIB** Toast/error penting diumumkan (`role="status"`/`alert`).

**Alat:** NVDA (Windows), VoiceOver (macOS/iOS), TalkBack (Android), atau browser accessibility tree.

---

## 5. POS-Specific Gate

### 5.1 Katalog dan keranjang

- [ ] **BLOCKER** Tidak ada produk fallback demo di alur produksi.
- [ ] **BLOCKER** Harga, stok, satuan, dan kategori berasal dari data produk.
- [ ] **BLOCKER** Kartu produk bisa dipilih dengan keyboard.
- [ ] **BLOCKER** Penambahan produk memberikan feedback yang jelas.
- [ ] **BLOCKER** Quantity stepper minimal 44px.
- [ ] **BLOCKER** Hapus item/clear cart meminta konfirmasi.
- [ ] **WAJIB** Total keranjang memakai `tabular-nums`.
- [ ] **WAJIB** Empty state kontras dan memberi arahan.
- [ ] **WAJIB** Jumlah item dan total selalu sinkron.

### 5.2 Pajak dan total

- [ ] **BLOCKER** Kebijakan pajak eksplisit: inklusif atau eksklusif.
- [ ] **BLOCKER** Subtotal + diskon + pajak = total.
- [ ] **BLOCKER** Pajak dihitung dari `tax_base` yang benar.
- [ ] **WAJIB** Nominal memakai integer (minor unit), bukan float.
- [ ] **WAJIB** Label “Termasuk/Ditambahkan” tidak ambigu.
- [ ] **WAJIB** Diskon mengurangi dasar pajak sesuai kebijakan.

### 5.3 Diskon

- [ ] **BLOCKER** Tidak ada PIN/credentials di placeholder atau copy.
- [ ] **BLOCKER** Approval supervisor tercatat (user/time/reason).
- [ ] **BLOCKER** Nominal diskon dapat diedit sebelum konfirmasi.
- [ ] **WAJIB** Total setelah diskon terlihat sebelum bayar.
- [ ] **WAJIB** Diskon tidak bisa melebihi subtotal.
- [ ] **WAJIB** Alasan diskon wajib untuk nominal besar (sesuai kebijakan).

### 5.4 Shift

- [ ] **BLOCKER** Tidak ada default kas awal/mutasi/kas aktual.
- [ ] **BLOCKER** Tutup shift membutuhkan konfirmasi dan ringkasan.
- [ ] **BLOCKER** Shift aktif wajib ada sebelum checkout.
- [ ] **WAJIB** Kas awal, kas masuk/keluar, penjualan, dan kas aktual terlihat.
- [ ] **WAJIB** Selisih dihitung dan diberi status.
- [ ] **WAJIB** Register diambil dari konteks, bukan hardcoded.
- [ ] **WAJIB** Shift yang sudah tutup tidak bisa dipakai transaksi.

### 5.5 Pembayaran

- [ ] **BLOCKER** Tender di-reset saat modal dibuka/ditutup.
- [ ] **BLOCKER** Quick cash minimal 44px.
- [ ] **BLOCKER** Split payment menghitung sisa dengan benar.
- [ ] **BLOCKER** Tidak ada “sukses” jika checkout gagal.
- [ ] **WAJIB** Metode pembayaran memiliki label dan ikon yang konsisten.
- [ ] **WAJIB** Referensi transfer/QRIS dapat diisi dan tersimpan.
- [ ] **WAJIB** Kembalian dihitung dari total, bukan tender.
- [ ] **WAJIB** Double submit dicegah.

### 5.6 Struk

- [ ] **BLOCKER** Nama/alamat tenant/branch berasal dari data, bukan hardcoded.
- [ ] **BLOCKER** Subtotal/pajak/total konsisten.
- [ ] **BLOCKER** Nomor struk unik dan dapat dilacak.
- [ ] **WAJIB** Cetak 58mm dan 80mm tidak terpotong.
- [ ] **WAJIB** Nama kasir, waktu, metode bayar, dan status tercetak.
- [ ] **WAJIB** Print preview diuji di Chrome/Edge.
- [ ] **SARAN** QR/verifikasi struk jika tersedia.

### 5.7 Offline

- [ ] **BLOCKER** Offline queue diberi label “belum terkirim”.
- [ ] **BLOCKER** Tidak ada struk sukses untuk transaksi yang gagal.
- [ ] **BLOCKER** Sinkronisasi memakai idempotency key.
- [ ] **WAJIB** Status antrean dapat dilihat pengguna.
- [ ] **WAJIB** Retry manual tersedia.
- [ ] **WAJIB** Konflik/duplikat ditangani dan dilaporkan.
- [ ] **WAJIB** Stok/pajak/jurnal tercatat setelah sync sukses.

---

## 6. Navigation, Dashboard, dan Data Gate

### 6.1 Navigasi

- [ ] **BLOCKER** Setiap layar memiliki URL unik.
- [ ] **BLOCKER** Refresh mempertahankan layar/filter utama.
- [ ] **BLOCKER** Back/Forward bekerja.
- [ ] **BLOCKER** Menu sesuai peran; URL terlarang diblokir.
- [ ] **WAJIB** Active state terlihat di sidebar dan bottom nav.
- [ ] **WAJIB** Bottom nav aman terhadap safe-area.
- [ ] **WAJIB** Header mobile tidak overflow.
- [ ] **WAJIB** Command palette bisa dipakai keyboard.

### 6.2 Dashboard

- [ ] **BLOCKER** Chart/KPI berasal dari API, bukan hardcoded.
- [ ] **BLOCKER** Filter periode mengubah query/data.
- [ ] **BLOCKER** Error tidak menampilkan angka demo.
- [ ] **WAJIB** Timestamp “terakhir diperbarui” terlihat.
- [ ] **WAJIB** Nilai chart terbaca tanpa hover.
- [ ] **WAJIB** Axis/label/legend jelas.
- [ ] **WAJIB** Empty state jika belum ada data.

### 6.3 Tabel

- [ ] **BLOCKER** Data besar memiliki pagination.
- [ ] **BLOCKER** Sorting/pencarian berfungsi.
- [ ] **WAJIB** Header tabel 12px/600, bukan 10px.
- [ ] **WAJIB** Angka rata kanan + `tabular-nums`.
- [ ] **WAJIB** Empty/loading/error state.
- [ ] **WAJIB** Aksi baris tidak tersembunyi tanpa alternatif.
- [ ] **WAJIB** Mobile memakai card mode atau scroll yang jelas.
- [ ] **SARAN** Sticky header untuk tabel panjang.

### 6.4 Platform console

- [ ] **BLOCKER** Setiap menu membuka layar yang benar.
- [ ] **BLOCKER** Tidak ada uptime/status palsu.
- [ ] **BLOCKER** Tenant wajib dipilih sebelum impersonation.
- [ ] **WAJIB** Tidak ada “203 tabel”/detail internal di UI.
- [ ] **WAJIB** Aksi impersonation tercatat.

---

## 7. Auth, Settings, dan PWA Gate

### 7.1 Login

- [ ] **BLOCKER** Tidak ada email/password prefill.
- [ ] **BLOCKER** Tombol demo/super admin tidak ada di build produksi.
- [ ] **BLOCKER** Label, `name`, `autoComplete`, dan input 16px.
- [ ] **BLOCKER** Error login tidak membocorkan detail sensitif.
- [ ] **WAJIB** Modal bisa ditutup jika dibuka dari header.
- [ ] **WAJIB** Rate limit/lockout ditangani di server; UI menampilkan pesan jelas.
- [ ] **WAJIB** Fokus awal di field email.

### 7.2 Preferensi

- [ ] **BLOCKER** Ganti password memanggil API dan hanya sukses jika respons valid.
- [ ] **BLOCKER** Export CSV memakai data nyata atau diberi label demo.
- [ ] **WAJIB** Font scale hanya memengaruhi teks, bukan layout.
- [ ] **WAJIB** Dark mode berfungsi penuh atau toggle dihapus.
- [ ] **WAJIB** Pengaturan tersimpan dan bertahan setelah refresh.

### 7.3 PWA

- [ ] **BLOCKER** `<link rel="manifest">` ada.
- [ ] **BLOCKER** Favicon dan ikon 192/512/maskable ada.
- [ ] **BLOCKER** Service worker terdaftar dan tidak gagal install.
- [ ] **BLOCKER** Precache tidak menyertakan file 404.
- [ ] **WAJIB** Offline fallback page tersedia.
- [ ] **WAJIB** Install prompt muncul di Chrome Android.
- [ ] **WAJIB** Lighthouse PWA installable.
- [ ] **WAJIB** Cache version dinaikkan saat deploy.

---

## 8. Responsive Matrix

| Viewport | Fokus | Kriteria |
|---|---|---|
| 320px | Small phone | Tidak overflow; aksi utama terjangkau |
| 375px | iPhone SE/mini | Header muat; bottom nav aman |
| 390–430px | Android/iPhone modern | Target sentuh nyaman |
| 768px | Tablet portrait | POS dua panel atau layout adaptif |
| 1024px | Tablet landscape | Sidebar + konten stabil |
| 1440px | Desktop | Konten tidak terlalu lebar |

**Checklist per viewport:**

- [ ] **BLOCKER** Tidak ada horizontal scroll yang tidak disengaja.
- [ ] **BLOCKER** Header, nav, dan modal tidak terpotong.
- [ ] **BLOCKER** Tombol utama terlihat tanpa scroll berlebihan.
- [ ] **WAJIB** Teks tidak tertimpa.
- [ ] **WAJIB** Tabel dapat dibaca.
- [ ] **WAJIB** Safe-area diterapkan pada perangkat notch/home indicator.
- [ ] **WAJIB** Keyboard tidak menutupi input penting.

---

## 9. Content dan Trust Gate

### 9.1 Copy

- [ ] **BLOCKER** Tidak ada klaim sukses palsu.
- [ ] **BLOCKER** Tidak ada data/status hardcoded yang terlihat nyata.
- [ ] **BLOCKER** Tidak ada kredensial/PIN di copy.
- [ ] **WAJIB** Bahasa utama Indonesia; istilah teknis dijelaskan.
- [ ] **WAJIB** Glossary konsisten (lihat 9.2).
- [ ] **WAJIB** Error menjelaskan apa yang terjadi dan cara memperbaiki.
- [ ] **WAJIB** Tidak ada “Dokumen Induk”/detail internal.

### 9.2 Glossary minimum

| Gunakan | Hindari |
|---|---|
| Nota / Struk | Invoice, bill, receipt (campur) |
| Pelanggan | Customer |
| Cabang | Outlet, store (untuk cabang) |
| Stok | Inventory (untuk jumlah) |
| Pajak / PPN | Tax (campur) |
| Tahan Nota | Hold order |
| Uang Diterima | Tender |
| Kembalian | Change |
| Diskon | Discount |
| Shift | Shift (konsisten) |
| Pengguna | User (untuk UI) |

### 9.3 Feedback

- [ ] **BLOCKER** Tidak ada `alert()`/`confirm()` di alur baru.
- [ ] **BLOCKER** Toast/error tidak menutupi aksi utama.
- [ ] **WAJIB** Loading tidak hanya spinner tanpa konteks.
- [ ] **WAJIB** Error form muncul di dekat field.
- [ ] **WAJIB** Aksi destruktif memakai dialog konfirmasi.
- [ ] **WAJIB** Undo tersedia untuk aksi yang bisa dibatalkan (jika relevan).

---

## 10. Performance Gate

- [ ] **WAJIB** Route di-lazy-load.
- [ ] **WAJIB** Font hanya dimuat sekali dan `display=swap`.
- [ ] **WAJIB** Gambar memiliki dimensi, format modern, dan lazy loading.
- [ ] **WAJIB** Tidak ada import seluruh library ikon.
- [ ] **WAJIB** Tidak ada request ganda yang jelas (font, API, manifest).
- [ ] **WAJIB** LCP <2,5s pada 4G mid-tier (atau baseline disetujui).
- [ ] **WAJIB** CLS <0,1.
- [ ] **WAJIB** INP <200ms.
- [ ] **SARAN** Bundle analyzer di CI.

---

## 11. Bukti dan Sign-Off

### 11.1 Bukti yang harus dilampirkan

| Perubahan | Bukti |
|---|---|
| Visual | Screenshot before/after 375px, 768px, 1440px |
| Modal | Rekaman keyboard: buka, Tab, Escape, fokus kembali |
| Form | Screenshot error state + screen reader transcript |
| POS | Rekaman transaksi + struk |
| Offline | Screenshot status antrean + sync |
| Dashboard | Screenshot filter berbeda + data pembanding |
| PWA | Screenshot install prompt + Lighthouse |
| A11y | axe report; 0 critical/serious |

### 11.2 Sign-off

| Peran | Nama | Tanggal | Status |
|---|---|---|---|
| Frontend | | | ☐ Setuju |
| Desainer | | | ☐ Setuju |
| QA | | | ☐ Setuju |
| Tech Lead | | | ☐ Setuju |
| Product Owner | | | ☐ Setuju |

**Catatan:** Sign-off tidak menggantikan UAT dengan kasir. Untuk perubahan alur transaksi, UAT minimal 3 kasir dengan skenario nyata.

---

## 12. Ringkasan Gate Rilis

| Gate | Status | Catatan |
|---|---|---|
| Build & types | ☐ | |
| Kontras & tipografi | ☐ | |
| Keyboard & focus | ☐ | |
| Modal & form | ☐ | |
| POS & transaksi | ☐ | |
| Dashboard & data | ☐ | |
| Mobile 375px | ☐ | |
| PWA & offline | ☐ | |
| Copy & trust | ☐ | |
| Performance | ☐ | |
| UAT kasir | ☐ | |

**Rilis hanya boleh dilakukan jika semua item BLOCKER lulus dan tidak ada data/status palsu yang tersisa di alur produksi.**

---

**Akhir checklist.**
