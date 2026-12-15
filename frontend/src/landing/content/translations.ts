export type Locale = 'id' | 'en';

export interface SimProduct {
  id: string;
  sku: string;
  name: Record<Locale, string>;
  category: Record<Locale, string>;
  price: number;
  cost: number;
  initialStock: number;
  unit: string;
}

export const SIM_PRODUCTS: SimProduct[] = [
  {
    id: 'kopi-aren',
    sku: 'KSA-001',
    name: { id: 'Kopi Susu Gula Aren', en: 'Palm Sugar Iced Latte' },
    category: { id: 'Minuman', en: 'Beverages' },
    price: 18000,
    cost: 7200,
    initialStock: 48,
    unit: 'CUP',
  },
  {
    id: 'roti-cokelat',
    sku: 'RBC-004',
    name: { id: 'Roti Bakar Cokelat Keju', en: 'Chocolate Cheese Toast' },
    category: { id: 'Makanan', en: 'Food' },
    price: 15000,
    cost: 6500,
    initialStock: 26,
    unit: 'PCS',
  },
  {
    id: 'teh-tarik',
    sku: 'TTD-002',
    name: { id: 'Teh Tarik Dingin', en: 'Iced Milk Tea' },
    category: { id: 'Minuman', en: 'Beverages' },
    price: 12000,
    cost: 4200,
    initialStock: 35,
    unit: 'CUP',
  },
  {
    id: 'beras-5kg',
    sku: 'BRS-005',
    name: { id: 'Beras Pandan Wangi 5kg', en: 'Fragrant Rice 5kg' },
    category: { id: 'Sembako', en: 'Groceries' },
    price: 72500,
    cost: 61000,
    initialStock: 18,
    unit: 'SAK',
  },
  {
    id: 'minyak-2l',
    sku: 'MYK-002',
    name: { id: 'Minyak Goreng Pouch 2L', en: 'Cooking Oil Pouch 2L' },
    category: { id: 'Sembako', en: 'Groceries' },
    price: 36000,
    cost: 30500,
    initialStock: 32,
    unit: 'PCH',
  },
  {
    id: 'air-600',
    sku: 'AIR-600',
    name: { id: 'Air Mineral Botol 600ml', en: 'Mineral Water 600ml' },
    category: { id: 'Minuman', en: 'Beverages' },
    price: 5000,
    cost: 2400,
    initialStock: 96,
    unit: 'BTL',
  },
];

export const formatIdr = (value: number): string => {
  return `Rp ${Math.round(value).toLocaleString('id-ID')}`;
};

export const formatNumber = (value: number): string => {
  return Math.round(value).toLocaleString('id-ID');
};

export interface PlanSchema {
  code: 'trial' | 'starter' | 'pro';
  name: Record<Locale, string>;
  tagline: Record<Locale, string>;
  monthlyPrice: number;
  highlight?: boolean;
  limits: {
    branches: Record<Locale, string>;
    cashiers: Record<Locale, string>;
    products: Record<Locale, string>;
  };
  modules: Record<Locale, string[]>;
  ctaLabel: Record<Locale, string>;
}

export const PLAN_SCHEMAS: PlanSchema[] = [
  {
    code: 'trial',
    name: { id: 'Uji Coba Gratis', en: 'Free Trial' },
    tagline: {
      id: 'Eksplorasi seluruh alur kasir, stok, dan laporan selama 30 hari tanpa kartu kredit.',
      en: 'Explore full cashier, inventory, and reporting flows for 30 days with zero commitment.',
    },
    monthlyPrice: 0,
    limits: {
      branches: { id: '1 Cabang', en: '1 Branch' },
      cashiers: { id: '2 Kasir', en: '2 Cashiers' },
      products: { id: '500 Produk', en: '500 Products' },
    },
    modules: {
      id: [
        'Kasir POS & Cetak Struk 58mm/80mm',
        'Mode Offline PWA (IndexedDB)',
        'Katalog Produk & Barcode',
        'Kartu Stok & Shift Kasir',
      ],
      en: [
        'POS Checkout & 58mm/80mm Thermal Print',
        'Offline PWA Mode (IndexedDB)',
        'Product Catalog & Barcode',
        'Stock Ledger & Cashier Shifts',
      ],
    },
    ctaLabel: { id: 'Mulai Uji Coba', en: 'Start Free Trial' },
  },
  {
    code: 'starter',
    name: { id: 'Paket Starter', en: 'Starter Plan' },
    tagline: {
      id: 'Dirancang untuk toko ritel, warung modern, dan kedai F&B yang butuh operasional harian rapi.',
      en: 'Built for retail stores, modern shops, and F&B counters needing crisp daily operations.',
    },
    monthlyPrice: 40000,
    limits: {
      branches: { id: '1 Cabang + 1 Gudang', en: '1 Branch + 1 Warehouse' },
      cashiers: { id: '2 Kasir Aktif', en: '2 Active Cashiers' },
      products: { id: '2.500 SKU Produk', en: '2,500 Product SKUs' },
    },
    modules: {
      id: [
        'Semua fitur Uji Coba Gratis',
        'Laporan Penjualan & Margin Harian',
        'Manajemen Shift & Rekonsiliasi Kas',
        'Katalog Harga & Diskon Transaksi',
        'CRM Pelanggan & Riwayat Belanja',
      ],
      en: [
        'Everything in Free Trial',
        'Daily Sales & Margin Reports',
        'Shift Control & Cash Reconciliation',
        'Price Lists & Transaction Discounts',
        'Customer CRM & Purchase History',
      ],
    },
    ctaLabel: { id: 'Pilih Starter', en: 'Choose Starter' },
  },
  {
    code: 'pro',
    name: { id: 'Paket Pro Bisnis', en: 'Pro Business Plan' },
    tagline: {
      id: 'Otomasi penuh kasir, akuntansi SAK EMKM, multi-cabang, pengadaan supplier, hingga toko online.',
      en: 'Full automation across POS, SAK EMKM accounting, multi-branch stock, procurement, and webstore.',
    },
    monthlyPrice: 250000,
    highlight: true,
    limits: {
      branches: { id: '3 Cabang + Multi-Gudang', en: '3 Branches + Multi-Warehouse' },
      cashiers: { id: '6 Kasir Aktif', en: '6 Active Cashiers' },
      products: { id: 'Produk Tanpa Batas', en: 'Unlimited Products' },
    },
    modules: {
      id: [
        'Semua fitur Paket Starter',
        'Akuntansi SAK EMKM (Jurnal, Laba Rugi, Neraca)',
        'Pengadaan Barang (PO) & Hutang Supplier',
        'Toko Online Mandiri ({slug}.salampos.my.id)',
        'Pajak PPN, Pembulatan Struk & Ekspor BI',
      ],
      en: [
        'Everything in Starter Plan',
        'SAK EMKM Accounting (Journals, P&L, Balance Sheet)',
        'Supplier Procurement (PO) & Payables',
        'Dedicated Webstore ({slug}.salampos.my.id)',
        'Tax Rules, Receipt Rounding & BI Export',
      ],
    },
    ctaLabel: { id: 'Pilih Pro Bisnis', en: 'Choose Pro Business' },
  },
];

export const BILLING_TIERS = [
  { months: 1, discountPct: 0, label: { id: 'Bulanan', en: 'Monthly' } },
  { months: 12, discountPct: 0, label: { id: 'Tahunan', en: 'Yearly' } },
];

export const ADDON_RATES = {
  branchMonthly: 50000,
  cashierMonthly: 25000,
  product500Monthly: 20000,
};

export interface ExperienceModeItem {
  code: 'simple' | 'business' | 'professional';
  title: Record<Locale, string>;
  audience: Record<Locale, string>;
  summary: Record<Locale, string>;
  activeModules: Record<Locale, string[]>;
  sampleDailyFlow: Record<Locale, string[]>;
}

export const EXPERIENCE_MODES: ExperienceModeItem[] = [
  {
    code: 'simple',
    title: { id: 'Mode Simple', en: 'Simple Mode' },
    audience: {
      id: 'Warung modern, kedai kopi, gerai makanan & usaha rumahan',
      en: 'Coffee stalls, neighborhood shops, food kiosks & home businesses',
    },
    summary: {
      id: 'Antarmuka kasir bersih tanpa menu rumit. Kasir baru langsung mahir dalam hitungan menit.',
      en: 'Focused checkout interface without dense menus. New cashiers become productive within minutes.',
    },
    activeModules: {
      id: ['Kasir Layar Sentuh (48px)', 'Daftar Produk & Stok Harian', 'Ringkasan Omzet Shift', 'Struk Thermal & Kirim WhatsApp'],
      en: ['Touch-Optimized POS (48px)', 'Product List & Daily Stock', 'Shift Revenue Summary', 'Thermal Receipt & WhatsApp Share'],
    },
    sampleDailyFlow: {
      id: [
        'Buka shift pagi dengan modal kas awal',
        'Layani pembeli via scan barcode atau sentuh menu',
        'Tutup shift dan cocokkan uang laci otomatis',
      ],
      en: [
        'Open morning shift with starting cash drawer',
        'Serve customers via barcode scan or touch menu',
        'Close shift and reconcile cash drawer automatically',
      ],
    },
  },
  {
    code: 'business',
    title: { id: 'Mode Business', en: 'Business Mode' },
    audience: {
      id: 'Toko retail, apotek, minimarket & UMKM yang sedang ekspansi',
      en: 'Retail stores, pharmacies, minimarkets & growing SMEs',
    },
    summary: {
      id: 'Menghubungkan kasir dengan kartu stok presisi, pembelian supplier, pelanggan member, dan jurnal SAK EMKM.',
      en: 'Connects checkout directly to stock ledgers, supplier purchasing, member CRM, and SAK EMKM journals.',
    },
    activeModules: {
      id: ['Semua fitur Mode Simple', 'Akuntansi Double-Entry SAK EMKM', 'Kartu Stok & Stok Opname', 'Purchase Order (PO) Supplier', 'CRM Member & Poin Loyalitas'],
      en: ['All Simple Mode features', 'Double-Entry SAK EMKM Accounting', 'Stock Ledger & Opname', 'Supplier Purchase Orders', 'Member CRM & Loyalty Points'],
    },
    sampleDailyFlow: {
      id: [
        'Terima barang dari supplier & perbarui harga pokok',
        'Penjualan kasir memotong stok dan mencatat jurnal otomatis',
        'Cek Laba Rugi harian langsung dari ponsel pemilik usaha',
      ],
      en: [
        'Receive supplier stock & update inventory cost basis',
        'POS sales deduct stock and post balanced journals automatically',
        'Review daily Profit & Loss directly from the owner view',
      ],
    },
  },
  {
    code: 'professional',
    title: { id: 'Mode Professional', en: 'Professional Mode' },
    audience: {
      id: 'Distributor, jaringan toko multi-cabang & reseller B2B',
      en: 'Distributors, multi-branch retail chains & B2B resellers',
    },
    summary: {
      id: 'Kendali penuh antar-gudang, harga khusus per cabang, toko online mandiri, hingga analitik margin eksekutif.',
      en: 'Full cross-warehouse stock control, branch-specific pricing, tenant webstore, and executive margin analytics.',
    },
    activeModules: {
      id: ['Semua fitur Mode Business', 'Multi-Cabang & Transfer Antar-Gudang', 'Toko Online & Portal Reseller', 'Manajemen Pajak PPN & Audit Trail', 'Analitik Margin & Ekspor CSV'],
      en: ['All Business Mode features', 'Multi-Branch & Inter-Warehouse Transfer', 'Online Storefront & Reseller Portal', 'Tax Management & Audit Trail', 'Margin Analytics & CSV Export'],
    },
    sampleDailyFlow: {
      id: [
        'Pantau stok gudang pusat vs seluruh cabang secara real-time',
        'Terima pesanan online dari etalase {slug}.salampos.my.id',
        'Audit riwayat transaksi & ekspor laporan keuangan bulanan',
      ],
      en: [
        'Monitor central warehouse vs branch stock in real time',
        'Fulfill online orders from {slug}.salampos.my.id storefront',
        'Review audit trails & export monthly financial statements',
      ],
    },
  },
];

export const TRANSLATIONS = {
  id: {
    nav: {
      simulasi: 'Simulasi',
      fitur: 'Fitur',
      mode: 'Mode Usaha',
      paket: 'Paket Harga',
      faq: 'FAQ',
      cta: 'Masuk Toko',
    },
    hero: {
      eyebrow: 'SalamPOS · Kasir PWA · Akuntansi SAK EMKM',
      headline: 'Kasir cepat di depan, pembukuan SAK EMKM rapi di belakang.',
      subheadline:
        'Satu platform kasir untuk UMKM retail, kedai kopi, dan grosir. Transaksi tetap jalan saat internet mati, stok terpotong otomatis, dan laporan laba rugi langsung tersusun.',
      primaryCta: 'Masuk ke Akun Toko',
      secondaryCta: 'Coba Simulasi Kasir',
      trustLine: 'Siap cetak struk thermal 58mm/80mm · Mendukung mode offline IndexedDB · Format akuntansi SAK EMKM',
    },
    sim: {
      sectionTitle: 'Simulasi Langsung Kasir & Jurnal Otomatis',
      sectionSubtitle:
        'Klik produk di panel kiri lalu tekan Bayar (atau F8). Lihat bagaimana satu transaksi kasir otomatis memotong kartu stok dan menyusun jurnal SAK EMKM di sebelah kanan.',
      onlineLabel: 'Koneksi Online',
      offlineLabel: 'Simulasi Internet Mati (Offline PWA)',
      searchPlaceholder: 'Cari SKU atau nama produk (F2)...',
      cartTitle: 'Nota Aktif',
      emptyCart: 'Pilih produk di kiri untuk memulai transaksi uji coba.',
      discountLabel: 'Diskon (F4)',
      holdBtn: 'Tahan (F9)',
      recallBtn: 'Panggil Nota',
      heldLabel: 'Nota Ditahan',
      payBtn: 'Bayar (F8)',
      paymentMethod: 'Metode Pembayaran',
      cash: 'Tunai',
      qris: 'QRIS',
      transfer: 'Transfer',
      totalLabel: 'Total Tagihan',
      resetBtn: 'Reset Simulasi',
      syncBannerOffline: 'Mode Offline Aktif: Transaksi tersimpan lokal dengan prefix OFF- di IndexedDB.',
      syncPending: 'antrean transaksi lokal siap disinkronkan.',
      syncNowBtn: 'Aktifkan Internet & Sinkronkan',
      rightTabJournal: 'Jurnal SAK EMKM',
      rightTabStock: 'Kartu Stok',
      rightTabReceipt: 'Struk 58mm',
      journalBalanced: 'Neraca Seimbang (Debit = Kredit)',
      journalEmpty: 'Selesaikan 1 pembayaran untuk melihat pembentukan jurnal double-entry otomatis.',
      accountCol: 'Akun',
      debitCol: 'Debit',
      creditCol: 'Kredit',
      stockItemCol: 'Produk',
      stockRemainCol: 'Sisa Stok',
      stockDeltaCol: 'Mutasi',
      receiptStoreName: 'Kopi & Ritel Sejahtera',
      receiptThankYou: 'Terima kasih telah berbelanja',
      receiptPrinted: 'Struk siap dicetak ke printer thermal ESC/POS',
      shortcutsHint: 'Pintasan keyboard aktif: F2 Cari · F4 Diskon · F8 Bayar · F9 Tahan Nota',
    },
    pillars: {
      eyebrow: 'Keunggulan Operasional',
      title: 'Dibangun sesuai ritme kerja kasir dan pemilik UMKM Indonesia.',
      subtitle:
        'Setiap alur di SalamPOS mengutamakan kecepatan antrean pelanggan tanpa mengorbankan ketertiban stok maupun pembukuan.',
      items: [
        {
          number: '01.',
          title: 'Kasir Layar Sentuh & Tahan Offline PWA',
          summary:
            'Tombol aksi dirancang minimal 48×48 piksel agar nyaman disentuh di tablet maupun layar POS, lengkap dengan shortcut keyboard F2–F9 untuk kasir cepat.',
          details:
            'Saat Wi-Fi atau sinyal seluler terputus, transaksi tetap tercatat aman di penyimpanan lokal IndexedDB (kode OFF-) dan otomatis terkirim begitu koneksi pulih.',
          metric: '48×48px Touch · Offline IndexedDB Sync',
          imageAlt: 'Kasir UMKM menggunakan tablet POS dan printer struk thermal di meja kayu',
        },
        {
          number: '02.',
          title: 'Kartu Stok Real-Time & Multi-Gudang',
          summary:
            'Setiap penjualan kasir langsung memotong saldo stok gudang cabang dan mencatat riwayat mutasi keluar-masuk tanpa perlu rekap manual malam hari.',
          details:
            'Dilengkapi stok opname, transfer antar-gudang, serta pencatatan Purchase Order (PO) supplier lengkap dengan status hutang jatuh tempo.',
          metric: 'Mutasi Otomatis · Transfer Antar-Gudang',
          imageAlt: 'Karyawan gudang UMKM melakukan pemindaian barcode pada rak stok barang yang rapi',
        },
        {
          number: '03.',
          title: 'Pembukuan SAK EMKM & Toko Online Mandiri',
          summary:
            'Dari kasir, sistem langsung memposting jurnal double-entry (Kas/Piutang, Penjualan, HPP, Persediaan, PPN) sehingga Laba Rugi dan Neraca selalu siap dipantau.',
          details:
            'Setiap tenant juga mendapatkan alamat etalase toko online sendiri ({slug}.salampos.my.id) yang terhubung dengan stok dan pendaftaran reseller.',
          metric: 'Standar SAK EMKM · Etalase {slug}.salampos.my.id',
          imageAlt: 'Pemilik UMKM meninjau laporan keuangan di laptop di samping paket pesanan toko online',
        },
      ],
    },
    modes: {
      eyebrow: 'Bertumbuh Bersama Skala Usaha',
      title: 'Tiga mode tampilan yang menyesuaikan tahap bisnis Anda.',
      subtitle:
        'Mulai dengan tampilan kasir yang ringkas hari ini, lalu aktifkan fitur pengadaan, akuntansi, dan multi-cabang saat bisnis Anda bertambah besar.',
      modulesHeading: 'Modul aktif pada mode ini:',
      flowHeading: 'Alur kerja harian:',
    },
    pricing: {
      eyebrow: 'Skema Paket & Add-On Resmi',
      title: 'Harga transparan, pilih langganan bulanan atau tahunan.',
      subtitle:
        'Mulai dari uji coba gratis 30 hari. Tambah cabang, kasir, atau kapasitas produk kapan saja tanpa harus langsung naik paket.',
      popularTag: 'Paling Populer untuk UMKM',
      perMonth: '/ bulan',
      billedTotal: 'Total tagihan',
      saveLabel: 'Hemat',
      addonTitle: 'Kalkulator Kebutuhan Tambahan (Add-On Fleksibel)',
      addonSubtitle:
        'Sesuaikan kuota cabang, kasir, atau katalog produk di luar batas paket utama.',
      addonBranch: 'Tambah Cabang',
      addonCashier: 'Tambah Kasir',
      addonProduct: 'Tambah +500 Produk',
      estimatedMonthly: 'Estimasi Total Biaya Bulanan',
      basedOnPlan: 'Berdasarkan paket',
      proceedToLogin: 'Masuk untuk Aktifkan Paket',
    },
    faq: {
      eyebrow: 'Pertanyaan Umum',
      title: 'Hal yang paling sering ditanyakan pemilik UMKM.',
      items: [
        {
          q: 'Apakah kasir tetap bisa dipakai jika koneksi internet di toko mati?',
          a: 'Bisa. SalamPOS berbasis Progressive Web App (PWA) dengan penyimpanan lokal IndexedDB. Kasir tetap dapat memproses transaksi, menyimpan nota dengan kode awal OFF-, dan mencetak struk thermal. Data otomatis tersinkron ke server saat internet kembali normal.',
        },
        {
          q: 'Apakah saya harus paham akuntansi untuk membaca laporan SAK EMKM?',
          a: 'Tidak perlu. Jurnal double-entry terbentuk otomatis setiap kali kasir mencatat penjualan atau admin mencatat pembelian. Anda tinggal membuka ringkasan Laba Rugi, Arus Kas Shift, atau Neraca dalam bahasa yang mudah dipahami.',
        },
        {
          q: 'Printer struk dan perangkat apa saja yang didukung?',
          a: 'SalamPOS berjalan di browser desktop (Windows/Mac/Linux) maupun tablet/Android, mendukung printer thermal 58mm dan 80mm (ESC/POS), barcode scanner USB/Bluetooth, serta kirim struk digital ke WhatsApp.',
        },
        {
          q: 'Bagaimana proses pindah dari Uji Coba Gratis ke Starter atau Pro Bisnis?',
          a: 'Semua data produk, stok, pelanggan, dan transaksi selama masa uji coba 30 hari tetap tersimpan. Anda cukup masuk ke akun toko dan memilih durasi langganan (1, 3, 6, atau 12 bulan).',
        },
      ],
      closingTitle: 'Siap merapikan kasir, stok, dan pembukuan toko Anda hari ini?',
      closingSubtitle:
        'Masuk ke akun SalamPOS Anda atau daftarkan toko baru langsung dari portal aplikasi.',
      closingCta: 'Masuk ke Halaman Login',
    },
    login: {
      backToLanding: 'Kembali ke Beranda',
      eyebrow: 'Portal Aplikasi Toko SalamPOS',
      title: 'Masuk ke Akun Toko Anda',
      subtitle:
        'Akses kasir POS, kontrol stok gudang, dan laporan keuangan SAK EMKM dari satu pintu.',
      selectedPlanNotice: 'Paket dipilih dari landing page:',
      emailLabel: 'Email Pemilik / Kasir',
      emailPlaceholder: 'contoh: owner@tokosejahtera.id',
      passwordLabel: 'Kata Sandi',
      passwordPlaceholder: 'Masukkan kata sandi akun',
      rememberMe: 'Ingat email di perangkat ini',
      capsLockWarning: 'Tombol Caps Lock sedang aktif.',
      submitBtn: 'Masuk ke Aplikasi Toko',
      submittingBtn: 'Memverifikasi Akses...',
      directEcosystemTitle: 'Tautan Ekosistem Produksi SalamPOS',
      directAppLink: 'Buka Aplikasi Kasir (app.salampos.my.id)',
      directConsoleLink: 'Buka Platform Console (console.salampos.my.id)',
      networkOnline: 'Status Jaringan: Online (Sinkronisasi Cloud Aktif)',
      networkOffline: 'Status Jaringan: Offline (Mode Lokal Siap)',
      validationError: 'Masukkan alamat email yang valid dan kata sandi minimal 6 karakter.',
      demoSuccessTitle: 'Pratinjau Autentikasi Valid',
      demoSuccessBody:
        'Kredensial tervalidasi pada pratinjau landing page. Di lingkungan produksi SalamPOS, formulir ini mengarahkan Anda langsung ke dasbor kasir & backoffice tenant.',
      openProdAppBtn: 'Lanjut ke app.salampos.my.id',
      resetFormBtn: 'Uji Coba Akun Lain',
    },
    footer: {
      tagline: 'Platform Kasir, Stok, Toko Online & Akuntansi SAK EMKM untuk UMKM Indonesia.',
      ecosystemHeading: 'Ekosistem SalamPOS',
      links: {
        landing: 'Beranda Utama',
        app: 'Aplikasi Kasir & Toko',
        storefront: 'Etalase Toko Online',
        console: 'Platform Console SaaS',
      },
      copyright: 'Hak cipta dilindungi.',
    },
  },
  en: {
    nav: {
      simulasi: 'Simulator',
      fitur: 'Features',
      mode: 'Modes',
      paket: 'Pricing',
      faq: 'FAQ',
      cta: 'Sign In',
    },
    hero: {
      eyebrow: 'SalamPOS · Offline PWA POS · SAK EMKM Accounting',
      headline: 'Fast checkout at the counter, clean SAK EMKM books behind the scenes.',
      subheadline:
        'One unified POS platform for Indonesian SMEs, cafes, and retail shops. Keep selling when the internet drops, track stock in real time, and generate balanced financial statements automatically.',
      primaryCta: 'Sign In to Store',
      secondaryCta: 'Try Live POS Simulator',
      trustLine: '58mm/80mm thermal receipt ready · Offline IndexedDB sync · Automated double-entry ledger',
    },
    sim: {
      sectionTitle: 'Live Cashier & Automated Ledger Simulator',
      sectionSubtitle:
        'Tap products on the left and press Pay (or F8). Watch how a single sale updates inventory cards and posts a balanced SAK EMKM journal entry on the right.',
      onlineLabel: 'Online Connection',
      offlineLabel: 'Simulate Internet Outage (Offline PWA)',
      searchPlaceholder: 'Search SKU or product name (F2)...',
      cartTitle: 'Active Order',
      emptyCart: 'Select items on the left to start a sample transaction.',
      discountLabel: 'Discount (F4)',
      holdBtn: 'Hold (F9)',
      recallBtn: 'Recall Order',
      heldLabel: 'Held Order',
      payBtn: 'Pay (F8)',
      paymentMethod: 'Payment Method',
      cash: 'Cash',
      qris: 'QRIS',
      transfer: 'Transfer',
      totalLabel: 'Total Due',
      resetBtn: 'Reset Simulator',
      syncBannerOffline: 'Offline Mode Active: Receipts are queued locally with OFF- prefix in IndexedDB.',
      syncPending: 'local transactions queued for sync.',
      syncNowBtn: 'Restore Connection & Sync',
      rightTabJournal: 'SAK EMKM Journal',
      rightTabStock: 'Stock Ledger',
      rightTabReceipt: '58mm Receipt',
      journalBalanced: 'Balanced Ledger (Debit = Credit)',
      journalEmpty: 'Complete 1 checkout to inspect automated double-entry journal posting.',
      accountCol: 'Account',
      debitCol: 'Debit',
      creditCol: 'Credit',
      stockItemCol: 'Product',
      stockRemainCol: 'On Hand',
      stockDeltaCol: 'Movement',
      receiptStoreName: 'Kopi & Ritel Sejahtera',
      receiptThankYou: 'Thank you for shopping with us',
      receiptPrinted: 'Ready for ESC/POS thermal printer',
      shortcutsHint: 'Active shortcuts: F2 Search · F4 Discount · F8 Pay · F9 Hold Order',
    },
    pillars: {
      eyebrow: 'Operational Backbone',
      title: 'Built around the real pace of Indonesian shopkeepers and cashiers.',
      subtitle:
        'Every screen in SalamPOS prioritizes fast checkout queues without sacrificing inventory precision or clean bookkeeping.',
      items: [
        {
          number: '01.',
          title: 'Touch-Ergonomic Cashier & Offline PWA',
          summary:
            'Primary action buttons enforce a minimum 48×48px touch target for tablets and POS terminals, paired with F2–F9 keyboard shortcuts.',
          details:
            'When store Wi-Fi drops, checkout keeps working via local IndexedDB storage (OFF- receipt prefix) and syncs automatically once connectivity returns.',
          metric: '48×48px Touch · Offline IndexedDB Sync',
          imageAlt: 'SME shop owner tapping a tablet POS cashier counter beside a thermal printer',
        },
        {
          number: '02.',
          title: 'Real-Time Stock Ledger & Multi-Warehouse',
          summary:
            'Every checkout transaction immediately deducts branch warehouse balances and logs stock movement history without manual night-end counting.',
          details:
            'Includes stock opname workflows, inter-warehouse transfers, and supplier Purchase Orders (PO) with payable due-date tracking.',
          metric: 'Live Stock Cards · Inter-Warehouse Transfers',
          imageAlt: 'Retail store staff scanning product barcodes in an organized SME stockroom',
        },
        {
          number: '03.',
          title: 'Automated SAK EMKM Accounting & Webstore',
          summary:
            'Checkout events automatically post balanced double-entry journals (Cash, Revenue, COGS, Inventory, Tax) so Profit & Loss and Balance Sheets stay current.',
          details:
            'Each tenant also receives a dedicated online storefront ({slug}.salampos.my.id) connected to live stock and reseller registration.',
          metric: 'SAK EMKM Compliant · {slug}.salampos.my.id Storefront',
          imageAlt: 'Small business owner reviewing financial reports on a laptop beside packed customer orders',
        },
      ],
    },
    modes: {
      eyebrow: 'Grow Without Switching Apps',
      title: 'Three workspace modes tailored to your business stage.',
      subtitle:
        'Start with a lean daily counter view today, then enable procurement, accounting, and multi-branch controls as your store expands.',
      modulesHeading: 'Included in this mode:',
      flowHeading: 'Typical daily workflow:',
    },
    pricing: {
      eyebrow: 'Official Plans & Flexible Add-Ons',
      title: 'Predictable pricing with up to 20% off on annual billing.',
      subtitle:
        'Start with a 30-day free trial. Add extra branches, cashiers, or product capacity anytime without upgrading tiers.',
      popularTag: 'Recommended for Growing SMEs',
      perMonth: '/ month',
      billedTotal: 'Billed total',
      saveLabel: 'Save',
      addonTitle: 'Flexible Capacity Calculator (Add-Ons)',
      addonSubtitle:
        'Scale extra branches, cashier seats, or SKU limits on top of your base subscription.',
      addonBranch: 'Extra Branch',
      addonCashier: 'Extra Cashier',
      addonProduct: 'Extra +500 Products',
      estimatedMonthly: 'Estimated Monthly Total',
      basedOnPlan: 'Based on',
      proceedToLogin: 'Sign In to Activate Plan',
    },
    faq: {
      eyebrow: 'Common Questions',
      title: 'Answers for busy SME owners and store managers.',
      items: [
        {
          q: 'Can our cashiers keep selling if the store internet goes down?',
          a: 'Yes. SalamPOS runs as a Progressive Web App (PWA) backed by local IndexedDB storage. Cashiers can keep scanning items, issuing OFF- prefixed receipts, and printing thermal slips. Queued sales sync automatically when online.',
        },
        {
          q: 'Do I need an accounting background to use the SAK EMKM reports?',
          a: 'No. Balanced double-entry journals are posted behind the scenes on every sale and supplier purchase. Owners simply open clean Profit & Loss, Shift Reconciliation, and Balance Sheet summaries.',
        },
        {
          q: 'Which printers and devices work with SalamPOS?',
          a: 'SalamPOS works in desktop browsers (Windows/Mac/Linux) as well as Android tablets, supporting 58mm and 80mm ESC/POS thermal printers, USB/Bluetooth barcode scanners, and WhatsApp receipt sharing.',
        },
        {
          q: 'What happens to my data when moving from Free Trial to Starter or Pro Business?',
          a: 'All products, stock balances, customer records, and sales history created during the 30-day trial remain intact. Simply sign in and choose a 1, 3, 6, or 12-month billing cycle.',
        },
      ],
      closingTitle: 'Ready to unify your counter, inventory, and accounting today?',
      closingSubtitle:
        'Sign in to your SalamPOS workspace or onboard a new store directly from the login portal.',
      closingCta: 'Go to Login Page',
    },
    login: {
      backToLanding: 'Back to Home',
      eyebrow: 'SalamPOS Store Application Portal',
      title: 'Sign In to Your Store',
      subtitle:
        'Access your POS terminal, warehouse stock controls, and SAK EMKM financial statements.',
      selectedPlanNotice: 'Plan selected from landing page:',
      emailLabel: 'Owner / Cashier Email',
      emailPlaceholder: 'e.g. owner@yourstore.id',
      passwordLabel: 'Password',
      passwordPlaceholder: 'Enter your account password',
      rememberMe: 'Remember email on this device',
      capsLockWarning: 'Caps Lock is currently on.',
      submitBtn: 'Sign In to Store App',
      submittingBtn: 'Verifying Access...',
      directEcosystemTitle: 'SalamPOS Production Ecosystem Endpoints',
      directAppLink: 'Open Store POS App (app.salampos.my.id)',
      directConsoleLink: 'Open SaaS Console (console.salampos.my.id)',
      networkOnline: 'Network Status: Online (Cloud Sync Active)',
      networkOffline: 'Network Status: Offline (Local Queue Ready)',
      validationError: 'Please enter a valid email address and a password of at least 6 characters.',
      demoSuccessTitle: 'Authentication Preview Validated',
      demoSuccessBody:
        'Credentials validated in landing preview mode. In the live SalamPOS environment, this portal routes directly into your tenant POS & backoffice workspace.',
      openProdAppBtn: 'Continue to app.salampos.my.id',
      resetFormBtn: 'Test Another Account',
    },
    footer: {
      tagline: 'Modern POS, Inventory, Webstore & SAK EMKM Accounting for Indonesian SMEs.',
      ecosystemHeading: 'SalamPOS Ecosystem',
      links: {
        landing: 'Main Landing',
        app: 'Store POS & Backoffice',
        storefront: 'Tenant Online Store',
        console: 'SaaS Platform Console',
      },
      copyright: 'All rights reserved.',
    },
  },
} as const;
