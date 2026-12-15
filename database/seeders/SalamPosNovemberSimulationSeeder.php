<?php

namespace Database\Seeders;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductBarcode;
use App\Modules\Catalog\Domain\Models\ProductCategory;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\CRM\Domain\Models\CustomerAddress;
use App\Modules\CRM\Domain\Models\CustomerCreditProfile;
use App\Modules\CRM\Domain\Models\CustomerRecipient;
use App\Modules\Finance\Application\Services\AccountsPayableService;
use App\Modules\Finance\Domain\Models\Payable;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Procurement\Application\Services\SupplierInvoiceService;
use App\Modules\Procurement\Domain\Models\Supplier;
use App\Modules\Sales\Application\Services\CashierShiftService;
use App\Modules\Sales\Application\Services\PosSalesService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SalamPosNovemberSimulationSeeder extends Seeder
{
    public function run(): void
    {
        $tenantId = 1;
        $branchId = 1;
        $warehouseId = 1;
        $ownerId = 1;
        $cashierId = 2;
        $cashRegisterId = 1;
        $terminalId = 1;
        $cashPaymentMethodId = 1;
        $tempoPaymentMethodId = 4;
        $cashAccountId = 1;
        $retailPriceListId = 1;

        // =========================================================================
        // 1. BERSIHKAN SEMUA DATA TRANSAKSI & MASTER PRODUK/SUPPLIER/CUSTOMER TENANT 1
        // =========================================================================
        $this->cleanTenantData($tenantId, $cashAccountId);

        // Pastikan recipientMode aktif (optional) agar penerima barang selalu tersimpan
        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => 'crm.recipient_mode'],
            ['setting_value' => 'optional', 'updated_at' => now(), 'created_at' => now()]
        );

        /** @var PurchaseOrderService $poService */
        $poService = app(PurchaseOrderService::class);
        /** @var GoodsReceiptService $grService */
        $grService = app(GoodsReceiptService::class);
        /** @var SupplierInvoiceService $invoiceService */
        $invoiceService = app(SupplierInvoiceService::class);
        /** @var AccountsPayableService $apService */
        $apService = app(AccountsPayableService::class);
        /** @var CashierShiftService $shiftService */
        $shiftService = app(CashierShiftService::class);
        /** @var PosSalesService $posService */
        $posService = app(PosSalesService::class);

        try {
            // =====================================================================
            // 2. MASTER KATEGORI, SUPPLIER, DAN 20 PRODUK REALISTIS
            // =====================================================================
            Carbon::setTestNow(Carbon::parse('2026-11-01 08:00:00'));

            $catSembako = ProductCategory::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'name' => 'Sembako & Bahan Pokok',
                'slug' => 'sembako-bahan-pokok-' . strtolower(Str::random(4)),
                'is_active' => true,
            ]);
            $catDapur = ProductCategory::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'name' => 'Kebutuhan Dapur & Bumbu',
                'slug' => 'kebutuhan-dapur-bumbu-' . strtolower(Str::random(4)),
                'is_active' => true,
            ]);
            $catKamarMandi = ProductCategory::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'name' => 'Kebutuhan Kamar Mandi & Cuci',
                'slug' => 'kebutuhan-kamar-mandi-cuci-' . strtolower(Str::random(4)),
                'is_active' => true,
            ]);

            $supplierA = Supplier::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'code' => 'SUPP-A01',
                'name' => 'Bpk. Ahmad Fauzi',
                'company_name' => 'CV Berkah Pangan Nusantara',
                'phone' => '081211002201',
                'email' => 'order@berkahpangan.co.id',
                'address' => 'Jl. Raya Pasar Induk No. 18, Kediri',
                'payment_terms_days' => 0,
                'credit_limit' => 50000000,
                'is_active' => true,
            ]);

            $supplierB = Supplier::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'code' => 'SUPP-B02',
                'name' => 'Ibu Ratna Sari',
                'company_name' => 'PT Dapur Sejahtera Abadi',
                'phone' => '081322003302',
                'email' => 'sales@dapursejahtera.co.id',
                'address' => 'Kawasan Industri Rungkut Blok C-12, Surabaya',
                'payment_terms_days' => 30,
                'credit_limit' => 75000000,
                'is_active' => true,
            ]);

            $supplierC = Supplier::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'code' => 'SUPP-C03',
                'name' => 'Bpk. Darmawan Putra',
                'company_name' => 'UD Tirta Bersih Makmur',
                'phone' => '081533004403',
                'email' => 'distribusi@tirtabersih.id',
                'address' => 'Jl. Ahmad Yani No. 88, Malang',
                'payment_terms_days' => 14,
                'credit_limit' => 40000000,
                'is_active' => true,
            ]);

            // Buat 5 Produk Sembako (Supplier A)
            $sembakoItems = $this->seedProducts($tenantId, $ownerId, $retailPriceListId, $catSembako->id, [
                ['Beras Pandan Wangi Premium 5kg', 'Sak 5kg', 'SMB-BRS-5KG', '8991001000011', 64000, 74000, 1],
                ['Minyak Goreng Bimoli Pouch 2L', 'Pouch 2L', 'SMB-MYK-2L', '8991001000028', 33500, 38500, 1],
                ['Gula Pasir Gulaku Putih 1kg', 'Pack 1kg', 'SMB-GLA-1KG', '8991001000035', 15500, 18000, 1],
                ['Telur Ayam Negeri Segar 1kg', 'Tray 1kg', 'SMB-TLR-1KG', '8991001000042', 26000, 30000, 1],
                ['Tepung Terigu Segitiga Biru 1kg', 'Pack 1kg', 'SMB-TPG-1KG', '8991001000059', 12000, 14500, 1],
            ]);

            // Buat 10 Produk Kebutuhan Dapur (Supplier B)
            $dapurItems = $this->seedProducts($tenantId, $ownerId, $retailPriceListId, $catDapur->id, [
                ['Kecap Manis Bango Refill 520ml', 'Pouch 520ml', 'DPR-KCP-520', '8992002000011', 19500, 23000, 1],
                ['Saus Sambal ABC Botol 335ml', 'Botol 335ml', 'DPR-SAU-335', '8992002000028', 14000, 17000, 2],
                ['Garam Halus Refina 500gr', 'Pack 500gr', 'DPR-GRM-500', '8992002000035', 5500, 7000, 1],
                ['Kaldu Ayam Royco Pouch 230gr', 'Pouch 230gr', 'DPR-KLD-230', '8992002000042', 9000, 11500, 1],
                ['Teh Celup Sariwangi Kotak 50s', 'Box 50s', 'DPR-TEH-50', '8992002000059', 11500, 14000, 1],
                ['Kopi Kapal Api Special 165gr', 'Pack 165gr', 'DPR-KPI-165', '8992002000066', 14500, 17500, 1],
                ['Indomie Goreng Spesial (Dus 40)', 'Dus 40 pcs', 'DPR-MIE-DUS', '8992002000073', 112000, 126000, 1],
                ['Susu Kental Manis Frisian Flag 545gr', 'Pouch 545gr', 'DPR-SKM-545', '8992002000080', 16000, 19000, 1],
                ['Margarin Blue Band Sachet 200gr', 'Sachet 200gr', 'DPR-MRG-200', '8992002000097', 8500, 10500, 1],
                ['Merica Bubuk Ladaku Renceng 12s', 'Renceng 12s', 'DPR-MRC-12', '8992002000103', 10500, 13000, 1],
            ]);

            // Buat 5 Produk Kebutuhan Kamar Mandi (Supplier C)
            $kamarMandiItems = $this->seedProducts($tenantId, $ownerId, $retailPriceListId, $catKamarMandi->id, [
                ['Sabun Mandi Lifebuoy Cair 450ml', 'Pouch 450ml', 'KMD-SBN-450', '8993003000011', 22000, 26500, 1],
                ['Sampo Sunsilk Black Shine 340ml', 'Botol 340ml', 'KMD-SMP-340', '8993003000028', 31000, 36500, 2],
                ['Pasta Gigi Pepsodent White 190gr', 'Tube 190gr', 'KMD-PST-190', '8993003000035', 13500, 16500, 1],
                ['Deterjen Rinso Anti Noda 770gr', 'Pack 770gr', 'KMD-DTR-770', '8993003000042', 24500, 29000, 1],
                ['Pewangi Molto Pure Softener 780ml', 'Pouch 780ml', 'KMD-PWG-780', '8993003000059', 19000, 23000, 1],
            ]);

            // =====================================================================
            // SIMULASI 1: 1 NOVEMBER — TERIMA BARANG SUPPLIER A (5 SEMBAKO, TUNAI)
            // =====================================================================
            Carbon::setTestNow(Carbon::parse('2026-11-01 09:30:00'));

            $po1Quantities = [40, 60, 80, 50, 60];
            $po1 = $poService->createPurchaseOrder(
                tenantId: $tenantId,
                branchId: $branchId,
                supplierId: $supplierA->id,
                items: array_map(fn ($item, $i) => [
                    'product_variant_id' => $item['variant']->id,
                    'ordered_qty' => $po1Quantities[$i],
                    'unit_price' => $item['cost_price'],
                ], $sembakoItems, array_keys($sembakoItems)),
                expectedDeliveryDate: '2026-11-01',
                notes: 'Pengadaan sembako awal bulan (Pembayaran Tunai)',
                userId: $ownerId
            );

            $gr1 = $grService->receiveFromPurchaseOrder(
                tenantId: $tenantId,
                purchaseOrderId: $po1->id,
                warehouseId: $warehouseId,
                receivedItems: $po1->items->map(fn ($item) => [
                    'purchase_order_item_id' => $item->id,
                    'received_qty' => (float) $item->ordered_qty,
                    'rejected_qty' => 0,
                    'unit_cost' => (float) $item->unit_price,
                ])->all(),
                deliveryOrderNumber: 'SJ-BPN-20261101',
                userId: $ownerId,
                notes: 'Diterima lengkap di Gudang Toko Utama (Pembayaran Tunai)',
                landedCost: 0.0
            );

            $inv1 = $invoiceService->createSupplierInvoice(
                tenantId: $tenantId,
                branchId: $branchId,
                supplierId: $supplierA->id,
                supplierInvoiceNumber: 'INV-BPN-001/XI/2026',
                invoiceDate: '2026-11-01',
                dueDate: '2026-11-01',
                purchaseOrderId: $po1->id,
                items: $po1->items->map(fn ($item) => [
                    'product_variant_id' => $item->product_variant_id,
                    'quantity' => (float) $item->ordered_qty,
                    'unit_price' => (float) $item->unit_price,
                    'discount_amount' => 0,
                    'tax_rate' => 0,
                ])->all(),
                goodsReceiptIds: [$gr1->id],
                notes: 'Pelunasan tunai langsung saat barang tiba',
                userId: $ownerId
            );

            $payable1 = Payable::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('supplier_invoice_id', $inv1->id)
                ->first();

            if ($payable1) {
                $apService->settlePayment(
                    tenantId: $tenantId,
                    payableId: $payable1->id,
                    amount: (float) $payable1->remaining_amount,
                    paymentMethodId: $cashPaymentMethodId,
                    financialAccountId: $cashAccountId,
                    userId: $ownerId,
                    notes: 'Pelunasan tunai sembako Supplier A (1 Nov 2026)'
                );
                $inv1->update([
                    'paid_amount' => $inv1->total_amount,
                    'outstanding_amount' => 0,
                    'status' => 'paid',
                ]);
            }

            // =====================================================================
            // SIMULASI 2: 2 NOVEMBER — TERIMA BARANG SUPPLIER B (10 DAPUR, TEMPO)
            // =====================================================================
            Carbon::setTestNow(Carbon::parse('2026-11-02 10:15:00'));

            $po2Quantities = [48, 48, 80, 60, 50, 60, 30, 48, 60, 50];
            $po2 = $poService->createPurchaseOrder(
                tenantId: $tenantId,
                branchId: $branchId,
                supplierId: $supplierB->id,
                items: array_map(fn ($item, $i) => [
                    'product_variant_id' => $item['variant']->id,
                    'ordered_qty' => $po2Quantities[$i],
                    'unit_price' => $item['cost_price'],
                ], $dapurItems, array_keys($dapurItems)),
                expectedDeliveryDate: '2026-11-02',
                notes: 'Restock 10 item kebutuhan dapur (Pembayaran Tempo 30 Hari)',
                userId: $ownerId
            );

            $gr2 = $grService->receiveFromPurchaseOrder(
                tenantId: $tenantId,
                purchaseOrderId: $po2->id,
                warehouseId: $warehouseId,
                receivedItems: $po2->items->map(fn ($item) => [
                    'purchase_order_item_id' => $item->id,
                    'received_qty' => (float) $item->ordered_qty,
                    'rejected_qty' => 0,
                    'unit_cost' => (float) $item->unit_price,
                ])->all(),
                deliveryOrderNumber: 'SJ-DSA-20261102',
                userId: $ownerId,
                notes: 'Barang dapur diterima lengkap, tagihan tempo 30 hari',
                landedCost: 0.0
            );

            $invoiceService->createSupplierInvoice(
                tenantId: $tenantId,
                branchId: $branchId,
                supplierId: $supplierB->id,
                supplierInvoiceNumber: 'INV-DSA-1102/2026',
                invoiceDate: '2026-11-02',
                dueDate: '2026-12-02',
                purchaseOrderId: $po2->id,
                items: $po2->items->map(fn ($item) => [
                    'product_variant_id' => $item->product_variant_id,
                    'quantity' => (float) $item->ordered_qty,
                    'unit_price' => (float) $item->unit_price,
                    'discount_amount' => 0,
                    'tax_rate' => 0,
                ])->all(),
                goodsReceiptIds: [$gr2->id],
                notes: 'Pembelian tempo 30 hari (Jatuh tempo 2 Desember 2026)',
                userId: $ownerId
            );

            // =====================================================================
            // SIMULASI 3: 3 NOVEMBER — PO KE SUPPLIER C (KAMAR MANDI, MENUNGGU GRN)
            // =====================================================================
            Carbon::setTestNow(Carbon::parse('2026-11-03 14:00:00'));

            $po3Quantities = [36, 24, 48, 36, 36];
            $poService->createPurchaseOrder(
                tenantId: $tenantId,
                branchId: $branchId,
                supplierId: $supplierC->id,
                items: array_map(fn ($item, $i) => [
                    'product_variant_id' => $item['variant']->id,
                    'ordered_qty' => $po3Quantities[$i],
                    'unit_price' => $item['cost_price'],
                ], $kamarMandiItems, array_keys($kamarMandiItems)),
                expectedDeliveryDate: '2026-11-15',
                notes: 'PO kebutuhan kamar mandi & cuci (Menunggu pengiriman Supplier C)',
                userId: $ownerId
            );

            // =====================================================================
            // SIMULASI 4: 5 NOVEMBER — PEMBELI UMUM BELANJA TUNAI 4 ITEM
            // =====================================================================
            Carbon::setTestNow(Carbon::parse('2026-11-05 08:00:00'));
            $shiftNov5 = $shiftService->openShift(
                tenantId: $tenantId,
                branchId: $branchId,
                cashRegisterId: $cashRegisterId,
                userId: $cashierId,
                terminalId: $terminalId,
                openingCash: 500000,
                notes: 'Shift Kasir 5 November 2026'
            );

            Carbon::setTestNow(Carbon::parse('2026-11-05 11:20:00'));
            $generalGuest = Customer::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'customer_code' => 'CUST-UMUM',
                'customer_type' => 'individual',
                'name' => 'Pembeli Umum',
                'display_name' => 'Pembeli Umum',
                'is_general_guest' => true,
                'is_active' => true,
                'verification_status' => 'approved',
            ]);

            $sale1Items = [
                ['product_variant_id' => $sembakoItems[0]['variant']->id, 'quantity' => 2, 'unit_price' => $sembakoItems[0]['sell_price']], // Beras 5kg
                ['product_variant_id' => $sembakoItems[1]['variant']->id, 'quantity' => 2, 'unit_price' => $sembakoItems[1]['sell_price']], // Minyak 2L
                ['product_variant_id' => $sembakoItems[2]['variant']->id, 'quantity' => 3, 'unit_price' => $sembakoItems[2]['sell_price']], // Gula 1kg
                ['product_variant_id' => $dapurItems[6]['variant']->id, 'quantity' => 1, 'unit_price' => $dapurItems[6]['sell_price']],     // Indomie Dus
            ];
            $sale1Total = $this->calculateItemsTotal($retailPriceListId, $sale1Items);

            $posService->checkout([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'user_id' => $cashierId,
                'pos_terminal_id' => $terminalId,
                'cashier_shift_id' => $shiftNov5->id,
                'customer_id' => $generalGuest->id,
                'order_type' => 'pos',
                'notes' => 'Belanja tunai pembeli umum 4 item (5 Nov 2026)',
                'items' => $sale1Items,
                'payments' => [
                    [
                        'payment_method_id' => $cashPaymentMethodId,
                        'tender_amount' => 450000,
                    ],
                ],
            ]);

            Carbon::setTestNow(Carbon::parse('2026-11-05 21:00:00'));
            $shiftService->closeShift(
                tenantId: $tenantId,
                shiftId: $shiftNov5->id,
                actualCash: 500000 + $sale1Total,
                notes: 'Tutup shift 5 November 2026'
            );

            // =====================================================================
            // SIMULASI 5: 10 NOVEMBER — PENDAFTARAN RESELLER & PELANGGAN TERDAFTAR
            // =====================================================================
            Carbon::setTestNow(Carbon::parse('2026-11-10 13:45:00'));

            $reseller = Customer::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'customer_code' => 'RSL-2026-001',
                'customer_type' => 'business',
                'name' => 'Ibu Siti Aminah',
                'display_name' => 'Ibu Siti Aminah (Toko Berkah Jaya)',
                'business_name' => 'Toko Berkah Jaya',
                'phone' => '+6281234567890',
                'email' => 'siti.berkahjaya@gmail.com',
                'identity_number' => '3506015508880002',
                'contact_person' => 'Ibu Siti Aminah',
                'notes' => 'Reseller resmi terdaftar 10 November 2026',
                'is_general_guest' => false,
                'is_active' => true,
                'verification_status' => 'approved',
                'verified_by' => $ownerId,
                'verified_at' => Carbon::now(),
            ]);

            CustomerAddress::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'customer_id' => $reseller->id,
                'label' => 'Toko Utama Reseller',
                'recipient_name' => 'Ibu Siti Aminah',
                'phone' => '+6281234567890',
                'address' => 'Jl. Merdeka Selatan No. 45, Kec. Kras, Kab. Kediri',
                'city' => 'Kediri',
                'province' => 'Jawa Timur',
                'postal_code' => '64172',
                'is_default' => true,
            ]);

            CustomerCreditProfile::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'customer_id' => $reseller->id,
                'credit_limit' => 20000000,
                'payment_term_days' => 14,
                'allow_overdue_sales' => false,
                'status' => 'active',
                'approved_by' => $ownerId,
                'approved_at' => Carbon::now(),
            ]);

            $resellerRecipient = CustomerRecipient::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'customer_id' => $reseller->id,
                'name' => 'Bpk. Agus Pratama (Kurir Toko Berkah)',
                'phone' => '081299887766',
                'notes' => 'Penerima titipan / kurir pengambilan barang milik Reseller Ibu Siti Aminah',
            ]);

            // Pelanggan terdaftar untuk transaksi ke-7 (11 November, Tunai, Penerima Sendiri)
            $memberCustomer = Customer::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'customer_code' => 'MBR-2026-002',
                'customer_type' => 'individual',
                'name' => 'Bpk. Hendra Wijaya',
                'display_name' => 'Bpk. Hendra Wijaya',
                'phone' => '+6281398765432',
                'email' => 'hendra.wijaya@gmail.com',
                'is_general_guest' => false,
                'is_active' => true,
                'verification_status' => 'approved',
                'verified_by' => $ownerId,
                'verified_at' => Carbon::now(),
            ]);

            $selfRecipient = CustomerRecipient::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'customer_id' => $memberCustomer->id,
                'name' => 'Bpk. Hendra Wijaya (Penerima Sendiri)',
                'phone' => '+6281398765432',
                'notes' => 'Diambil dan diterima langsung oleh pelanggan bersangkutan',
            ]);

            // =====================================================================
            // SIMULASI 6 & 7: 11 NOVEMBER — RESELLER TEMPO (10 ITEM, PENERIMA ORANG LAIN)
            //                               & PELANGGAN TUNAI (7 ITEM, PENERIMA SENDIRI)
            // =====================================================================
            Carbon::setTestNow(Carbon::parse('2026-11-11 08:00:00'));
            $shiftNov11 = $shiftService->openShift(
                tenantId: $tenantId,
                branchId: $branchId,
                cashRegisterId: $cashRegisterId,
                userId: $cashierId,
                terminalId: $terminalId,
                openingCash: 500000,
                notes: 'Shift Kasir 11 November 2026'
            );

            // 6. Reseller belanja Tempo 10 item barang, penerima orang lain
            Carbon::setTestNow(Carbon::parse('2026-11-11 10:30:00'));
            $sale2Items = [
                ['product_variant_id' => $sembakoItems[0]['variant']->id, 'quantity' => 5, 'unit_price' => $sembakoItems[0]['sell_price']],  // Beras 5kg
                ['product_variant_id' => $sembakoItems[1]['variant']->id, 'quantity' => 6, 'unit_price' => $sembakoItems[1]['sell_price']],  // Minyak 2L
                ['product_variant_id' => $sembakoItems[2]['variant']->id, 'quantity' => 10, 'unit_price' => $sembakoItems[2]['sell_price']], // Gula 1kg
                ['product_variant_id' => $sembakoItems[4]['variant']->id, 'quantity' => 8, 'unit_price' => $sembakoItems[4]['sell_price']],  // Terigu 1kg
                ['product_variant_id' => $dapurItems[0]['variant']->id, 'quantity' => 6, 'unit_price' => $dapurItems[0]['sell_price']],    // Kecap Bango
                ['product_variant_id' => $dapurItems[1]['variant']->id, 'quantity' => 6, 'unit_price' => $dapurItems[1]['sell_price']],    // Saus ABC
                ['product_variant_id' => $dapurItems[4]['variant']->id, 'quantity' => 5, 'unit_price' => $dapurItems[4]['sell_price']],    // Teh Sariwangi
                ['product_variant_id' => $dapurItems[5]['variant']->id, 'quantity' => 6, 'unit_price' => $dapurItems[5]['sell_price']],    // Kopi Kapal Api
                ['product_variant_id' => $dapurItems[6]['variant']->id, 'quantity' => 5, 'unit_price' => $dapurItems[6]['sell_price']],    // Indomie Dus
                ['product_variant_id' => $dapurItems[7]['variant']->id, 'quantity' => 6, 'unit_price' => $dapurItems[7]['sell_price']],    // SKM Frisian Flag
            ];
            $sale2Total = $this->calculateItemsTotal($retailPriceListId, $sale2Items);

            $posService->checkout([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'user_id' => $cashierId,
                'pos_terminal_id' => $terminalId,
                'cashier_shift_id' => $shiftNov11->id,
                'customer_id' => $reseller->id,
                'recipient_id' => $resellerRecipient->id,
                'recipient_name' => $resellerRecipient->name,
                'order_type' => 'pos',
                'notes' => 'Belanja reseller pembayaran tempo 10 item, diambil oleh kurir/penerima lain',
                'items' => $sale2Items,
                'payments' => [
                    [
                        'payment_method_id' => $tempoPaymentMethodId,
                        'tender_amount' => $sale2Total,
                    ],
                ],
            ]);

            // 7. Pelanggan tunai dengan penerima sendiri 7 item barang
            Carbon::setTestNow(Carbon::parse('2026-11-11 15:15:00'));
            $sale3Items = [
                ['product_variant_id' => $sembakoItems[3]['variant']->id, 'quantity' => 3, 'unit_price' => $sembakoItems[3]['sell_price']], // Telur 1kg
                ['product_variant_id' => $dapurItems[2]['variant']->id, 'quantity' => 4, 'unit_price' => $dapurItems[2]['sell_price']],   // Garam Refina
                ['product_variant_id' => $dapurItems[3]['variant']->id, 'quantity' => 4, 'unit_price' => $dapurItems[3]['sell_price']],   // Royco
                ['product_variant_id' => $dapurItems[8]['variant']->id, 'quantity' => 5, 'unit_price' => $dapurItems[8]['sell_price']],   // Margarin Blue Band
                ['product_variant_id' => $dapurItems[9]['variant']->id, 'quantity' => 3, 'unit_price' => $dapurItems[9]['sell_price']],   // Ladaku Renceng
                ['product_variant_id' => $dapurItems[0]['variant']->id, 'quantity' => 2, 'unit_price' => $dapurItems[0]['sell_price']],   // Kecap Bango
                ['product_variant_id' => $sembakoItems[2]['variant']->id, 'quantity' => 4, 'unit_price' => $sembakoItems[2]['sell_price']], // Gula 1kg
            ];
            $sale3Total = $this->calculateItemsTotal($retailPriceListId, $sale3Items);

            $posService->checkout([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'user_id' => $cashierId,
                'pos_terminal_id' => $terminalId,
                'cashier_shift_id' => $shiftNov11->id,
                'customer_id' => $memberCustomer->id,
                'recipient_id' => $selfRecipient->id,
                'recipient_name' => $selfRecipient->name,
                'order_type' => 'pos',
                'notes' => 'Belanja pelanggan tunai 7 item, penerima sendiri',
                'items' => $sale3Items,
                'payments' => [
                    [
                        'payment_method_id' => $cashPaymentMethodId,
                        'tender_amount' => 400000,
                    ],
                ],
            ]);

            Carbon::setTestNow(Carbon::parse('2026-11-11 21:00:00'));
            $shiftService->closeShift(
                tenantId: $tenantId,
                shiftId: $shiftNov11->id,
                actualCash: 500000 + $sale3Total,
                notes: 'Tutup shift 11 November 2026'
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    private function seedProducts(int $tenantId, int $ownerId, int $retailPriceListId, int $categoryId, array $rows): array
    {
        $items = [];
        foreach ($rows as [$name, $variantName, $sku, $barcode, $costPrice, $sellPrice, $unitId]) {
            $product = Product::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'product_category_id' => $categoryId,
                'product_code' => $sku,
                'product_name' => $name,
                'slug' => Str::slug($name) . '-' . strtolower(Str::random(4)),
                'product_type' => 'goods',
                'has_variants' => false,
                'is_active' => true,
                'created_by' => $ownerId,
            ]);

            $variant = ProductVariant::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'product_id' => $product->id,
                'variant_name' => $variantName,
                'sku' => $sku,
                'base_unit_id' => $unitId,
                'cost_method' => 'fifo',
                'is_default' => true,
                'is_active' => true,
            ]);

            ProductBarcode::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'product_variant_id' => $variant->id,
                'unit_id' => $unitId,
                'barcode' => $barcode,
                'is_primary' => true,
            ]);

            DB::table('price_list_items')->insert([
                'tenant_id' => $tenantId,
                'price_list_id' => $retailPriceListId,
                'product_variant_id' => $variant->id,
                'unit_id' => $unitId,
                'min_quantity' => 1,
                'unit_price' => $sellPrice,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $items[] = [
                'product' => $product,
                'variant' => $variant,
                'cost_price' => (float) $costPrice,
                'sell_price' => (float) $sellPrice,
            ];
        }

        return $items;
    }

    private function calculateItemsTotal(int $priceListId, array $items): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $price = (float) DB::table('price_list_items')
                ->where('price_list_id', $priceListId)
                ->where('product_variant_id', $item['product_variant_id'])
                ->value('unit_price');
            $total += $price * (float) $item['quantity'];
        }

        return $total;
    }

    private function cleanTenantData(int $tenantId, int $cashAccountId): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            $saleIds = DB::table('sales')->where('tenant_id', $tenantId)->pluck('id');
            if ($saleIds->isNotEmpty()) {
                foreach (['sale_items', 'sale_payments', 'sale_discounts', 'sale_taxes'] as $t) {
                    if (Schema::hasTable($t)) {
                        DB::table($t)->whereIn('sale_id', $saleIds)->delete();
                    }
                }
            }

            $poIds = DB::table('purchase_orders')->where('tenant_id', $tenantId)->pluck('id');
            if ($poIds->isNotEmpty() && Schema::hasTable('purchase_order_items')) {
                DB::table('purchase_order_items')->whereIn('purchase_order_id', $poIds)->delete();
            }

            $grIds = DB::table('goods_receipts')->where('tenant_id', $tenantId)->pluck('id');
            if ($grIds->isNotEmpty() && Schema::hasTable('goods_receipt_items')) {
                DB::table('goods_receipt_items')->whereIn('goods_receipt_id', $grIds)->delete();
            }

            $invIds = DB::table('supplier_invoices')->where('tenant_id', $tenantId)->pluck('id');
            if ($invIds->isNotEmpty()) {
                foreach (['supplier_invoice_items', 'supplier_invoice_receipts'] as $t) {
                    if (Schema::hasTable($t)) {
                        DB::table($t)->whereIn('supplier_invoice_id', $invIds)->delete();
                    }
                }
            }

            $journalIds = DB::table('journal_entries')->where('tenant_id', $tenantId)->pluck('id');
            if ($journalIds->isNotEmpty() && Schema::hasTable('journal_entry_lines')) {
                DB::table('journal_entry_lines')->whereIn('journal_entry_id', $journalIds)->delete();
            }

            $shiftIds = DB::table('cashier_shifts')->where('tenant_id', $tenantId)->pluck('id');
            if ($shiftIds->isNotEmpty() && Schema::hasTable('cashier_shift_payments')) {
                DB::table('cashier_shift_payments')->whereIn('cashier_shift_id', $shiftIds)->delete();
            }

            $tenantTables = [
                'sale_items',
                'sale_payments',
                'sales',
                'payment_allocations',
                'payments',
                'cash_movements',
                'cashier_shift_payments',
                'cashier_shifts',
                'sales_returns',
                'sales_return_items',
                'purchase_landed_cost_allocations',
                'purchase_landed_costs',
                'supplier_invoice_receipts',
                'supplier_invoice_items',
                'supplier_invoices',
                'goods_receipt_items',
                'goods_receipts',
                'purchase_order_items',
                'purchase_orders',
                'purchase_returns',
                'purchase_return_items',
                'supplier_advances',
                'supplier_credit_notes',
                'payables',
                'receivables',
                'financial_transactions',
                'journal_entries',
                'inventory_cost_layers',
                'inventory_transactions',
                'inventory_balances',
                'stock_count_adjustments',
                'stock_count_items',
                'stock_counts',
                'stock_opname_items',
                'stock_opnames',
                'stock_transfer_items',
                'stock_transfers',
                'price_list_items',
                'product_barcodes',
                'product_unit_conversions',
                'product_variants',
                'products',
                'product_categories',
                'suppliers',
                'customer_recipients',
                'customer_credit_profiles',
                'customer_addresses',
                'customer_loyalty_points',
                'customers',
                'integration_outbox',
                'daily_sales_summaries',
                'daily_product_summaries',
                'activity_logs',
                'audit_logs',
            ];

            foreach ($tenantTables as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id')) {
                    DB::table($table)->where('tenant_id', $tenantId)->delete();
                }
            }

            DB::table('financial_accounts')
                ->where('tenant_id', $tenantId)
                ->where('id', $cashAccountId)
                ->update(['current_balance' => 25000000, 'updated_at' => now()]);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}
