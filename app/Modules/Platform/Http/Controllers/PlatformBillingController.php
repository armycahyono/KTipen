<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Authorization\PermissionService;
use App\Http\Controllers\Controller;
use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use App\Modules\SaaS\Application\Services\TenantAuditLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PlatformBillingController extends Controller
{
    private function ensureSuperAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (!$user || !in_array($user->role, ['super_admin', 'platform_finance'], true)) {
            return ApiResponse::error(
                title: 'Akses Billing Platform Ditolak',
                message: 'Hanya Super Admin atau Tim Finance Platform yang dapat mengakses endpoint ini.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_SUPER_ADMIN_ONLY'
            );
        }

        return null;
    }

    public static function getBillingBanksFromAccounts(): array
    {
        if (
            !Schema::hasTable('platform_finance_accounts')
            || !Schema::hasColumn('platform_finance_accounts', 'is_billing_channel')
        ) {
            return [];
        }

        PlatformFinanceController::ensureDefaultAccounts();

        $rows = DB::table('platform_finance_accounts')
            ->where('account_type', 'bank')
            ->where('is_active', true)
            ->where('is_billing_channel', true)
            ->orderBy('id')
            ->get();

        return $rows->map(function ($acc) {
            $bankName = trim((string) ($acc->bank_name ?? ''));
            if ($bankName === '') {
                $bankName = preg_replace('/^Bank\s+/i', '', (string) $acc->name) ?: (string) $acc->name;
            }
            return [
                'account_id' => (int) $acc->id,
                'code' => (string) $acc->code,
                'bank_name' => $bankName,
                'account_number' => (string) ($acc->account_number ?? ''),
                'account_holder' => (string) ($acc->account_holder ?? ''),
                'name' => (string) $acc->name,
            ];
        })->values()->all();
    }

    public static function syncPaymentConfigBanksSnapshot(): void
    {
        $raw = DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'platform_payment_config')
            ->value('setting_value');

        $decoded = $raw ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return;
        }

        $decoded['manual_banks'] = self::getBillingBanksFromAccounts();
        DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'platform_payment_config')
            ->update(['setting_value' => json_encode($decoded), 'updated_at' => now()]);
    }

    public function getPaymentConfig(): array
    {
        $raw = DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'platform_payment_config')
            ->value('setting_value');

        $decoded = $raw ? json_decode($raw, true) : null;
        $cfg = is_array($decoded) ? $decoded : [];

        $defaultBanks = [
            ['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT SalamPOS Teknologi Indonesia'],
            ['bank_name' => 'Mandiri', 'account_number' => '1400098765432', 'account_holder' => 'PT SalamPOS Teknologi Indonesia'],
        ];

        $hasFinanceAccounts = Schema::hasTable('platform_finance_accounts')
            && Schema::hasColumn('platform_finance_accounts', 'is_billing_channel');

        $manualBanks = $hasFinanceAccounts
            ? self::getBillingBanksFromAccounts()
            : (is_array($cfg['manual_banks'] ?? null) ? $cfg['manual_banks'] : $defaultBanks);

        $availableBankAccounts = [];
        if ($hasFinanceAccounts) {
            $availableBankAccounts = DB::table('platform_finance_accounts')
                ->where('account_type', 'bank')
                ->where('is_active', true)
                ->orderBy('id')
                ->get()
                ->map(function ($acc) {
                    $bName = trim((string) ($acc->bank_name ?? ''));
                    if ($bName === '') {
                        $bName = preg_replace('/^Bank\s+/i', '', (string) $acc->name) ?: (string) $acc->name;
                    }
                    return [
                        'id' => (int) $acc->id,
                        'code' => (string) $acc->code,
                        'name' => (string) $acc->name,
                        'bank_name' => $bName,
                        'account_number' => (string) ($acc->account_number ?? ''),
                        'account_holder' => (string) ($acc->account_holder ?? ''),
                        'is_billing_channel' => (bool) ($acc->is_billing_channel ?? false),
                    ];
                })
                ->values()
                ->all();
        }

        $qrisPath = !empty($cfg['qris_image_path']) ? (string) $cfg['qris_image_path'] : null;
        $qrisTs = (int) ($cfg['qris_updated_ts'] ?? 0);
        $hasQrisImage = !empty($qrisPath) && Storage::disk('public')->exists($qrisPath);

        return [
            'manual_transfer_enabled' => array_key_exists('manual_transfer_enabled', $cfg) ? (bool) $cfg['manual_transfer_enabled'] : true,
            'manual_banks' => $manualBanks,
            'available_bank_accounts' => $availableBankAccounts,
            'qris_enabled' => (bool) ($cfg['qris_enabled'] ?? false),
            'qris_merchant_name' => (string) ($cfg['qris_merchant_name'] ?? 'PT SalamPOS Teknologi Indonesia'),
            'qris_nmid' => (string) ($cfg['qris_nmid'] ?? ''),
            'qris_notes' => (string) ($cfg['qris_notes'] ?? 'Scan kode QRIS melalui M-Banking atau E-Wallet (GoPay, OVO, DANA, ShopeePay, LinkAja), pastikan nominal sesuai hingga 3 digit terakhir, lalu unggah bukti bayar.'),
            'qris_image_path' => $qrisPath,
            'qris_updated_ts' => $qrisTs,
            'has_qris_image' => $hasQrisImage,
            'qris_image_url' => $hasQrisImage ? url('/api/v1/saas/qris-image') . '?v=' . ($qrisTs ?: 1) : null,
            'gateway_enabled' => (bool) ($cfg['gateway_enabled'] ?? false),
            'gateway_provider' => (string) ($cfg['gateway_provider'] ?? 'midtrans'),
            'gateway_mode' => (string) ($cfg['gateway_mode'] ?? 'sandbox'),
            'gateway_client_key' => (string) ($cfg['gateway_client_key'] ?? ''),
            'gateway_server_key' => (string) ($cfg['gateway_server_key'] ?? ''),
        ];
    }

    private function savePaymentConfigRecord(array $payload): void
    {
        $encoded = json_encode($payload);
        $exists = DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'platform_payment_config')
            ->exists();

        if ($exists) {
            DB::table('tenant_settings')
                ->where('tenant_id', 1)
                ->where('setting_key', 'platform_payment_config')
                ->update(['setting_value' => $encoded, 'updated_at' => now()]);
        } else {
            DB::table('tenant_settings')->insert([
                'tenant_id' => 1,
                'setting_key' => 'platform_payment_config',
                'setting_value' => $encoded,
                'setting_type' => 'json',
                'is_encrypted' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function getAddonPricing(): array
    {
        $raw = DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'platform_addon_pricing')
            ->value('setting_value');

        $decoded = $raw ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return [
                'branch_monthly' => 50000,
                'cashier_monthly' => 25000,
                'product_500_monthly' => 20000,
                'is_active' => true,
            ];
        }

        return [
            'branch_monthly' => max(0, (float) ($decoded['branch_monthly'] ?? 50000)),
            'cashier_monthly' => max(0, (float) ($decoded['cashier_monthly'] ?? 25000)),
            'product_500_monthly' => max(0, (float) ($decoded['product_500_monthly'] ?? 20000)),
            'is_active' => array_key_exists('is_active', $decoded) ? (bool) $decoded['is_active'] : true,
        ];
    }

    public function addonPricing(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        return ApiResponse::success($this->getAddonPricing(), 'Konfigurasi harga Add-On kuota.');
    }

    public function updateAddonPricing(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $validated = $request->validate([
            'branch_monthly' => ['required', 'numeric', 'min:0'],
            'cashier_monthly' => ['required', 'numeric', 'min:0'],
            'product_500_monthly' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $payload = [
            'branch_monthly' => (float) $validated['branch_monthly'],
            'cashier_monthly' => (float) $validated['cashier_monthly'],
            'product_500_monthly' => (float) $validated['product_500_monthly'],
            'is_active' => $validated['is_active'] ?? true,
        ];

        $encoded = json_encode($payload);
        $exists = DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'platform_addon_pricing')
            ->exists();

        if ($exists) {
            DB::table('tenant_settings')
                ->where('tenant_id', 1)
                ->where('setting_key', 'platform_addon_pricing')
                ->update(['setting_value' => $encoded, 'updated_at' => now()]);
        } else {
            DB::table('tenant_settings')->insert([
                'tenant_id' => 1,
                'setting_key' => 'platform_addon_pricing',
                'setting_value' => $encoded,
                'setting_type' => 'json',
                'is_encrypted' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return ApiResponse::success($payload, 'Harga Add-On kuota berhasil diperbarui.');
    }

    public function overview(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $statusFilter = trim((string) $request->query('status', 'all'));

        $invoicesQuery = DB::table('saas_invoices as inv')
            ->join('tenants as t', 't.id', '=', 'inv.tenant_id')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'inv.subscription_plan_id')
            ->leftJoin('users as vf', 'vf.id', '=', 'inv.verified_by_user_id')
            ->select(
                'inv.*',
                't.name as tenant_name',
                't.business_code',
                'sp.name as plan_name',
                'vf.name as verified_by_name'
            )
            ->orderByDesc('inv.id');

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $invoicesQuery->where('inv.status', $statusFilter);
        }

        $invoices = $invoicesQuery->limit(100)->get();

        $paidThisMonth = (float) DB::table('saas_invoices')
            ->where('status', 'paid')
            ->whereMonth('paid_at', now()->month)
            ->whereYear('paid_at', now()->year)
            ->sum('total_payable');

        $pendingVerificationCount = DB::table('saas_invoices')->where('status', 'pending_verification')->count();
        $unpaidCount = DB::table('saas_invoices')->where('status', 'unpaid')->count();
        $overdueCount = DB::table('saas_invoices')
            ->whereIn('status', ['unpaid', 'overdue'])
            ->where('due_date', '<', now())
            ->count();

        $subscriptions = DB::table('tenant_subscriptions as ts')
            ->join('tenants as t', 't.id', '=', 'ts.tenant_id')
            ->join('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
            ->select(
                'ts.id',
                'ts.tenant_id',
                't.name as tenant_name',
                't.business_code',
                'sp.id as plan_id',
                'sp.name as plan_name',
                'sp.price_monthly',
                'sp.price_yearly',
                'ts.billing_cycle',
                'ts.status',
                'ts.start_date',
                'ts.end_date'
            )
            ->orderByDesc('ts.id')
            ->get();

        return ApiResponse::success([
            'summary' => [
                'paid_this_month' => $paidThisMonth,
                'pending_verification_count' => $pendingVerificationCount,
                'unpaid_count' => $unpaidCount,
                'overdue_count' => $overdueCount,
            ],
            'invoices' => $invoices,
            'subscriptions' => $subscriptions,
            'payment_config' => $this->getPaymentConfig(),
        ], 'Ringkasan billing, invoice, dan metode pembayaran SaaS.');
    }

    public function updatePaymentConfig(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $validated = $request->validate([
            'manual_transfer_enabled' => ['required', 'boolean'],
            'selected_bank_account_ids' => ['nullable', 'array'],
            'selected_bank_account_ids.*' => ['integer', 'exists:platform_finance_accounts,id'],
            'manual_banks' => ['nullable', 'array'],
            'manual_banks.*.account_id' => ['nullable', 'integer'],
            'qris_enabled' => ['required', 'boolean'],
            'qris_merchant_name' => ['nullable', 'string', 'max:120'],
            'qris_nmid' => ['nullable', 'string', 'max:80'],
            'qris_notes' => ['nullable', 'string', 'max:500'],
            'gateway_enabled' => ['required', 'boolean'],
            'gateway_provider' => ['required', 'in:midtrans,xendit,tripay'],
            'gateway_mode' => ['required', 'in:sandbox,production'],
            'gateway_client_key' => ['nullable', 'string', 'max:255'],
            'gateway_server_key' => ['nullable', 'string', 'max:255'],
        ]);

        if (
            Schema::hasTable('platform_finance_accounts')
            && Schema::hasColumn('platform_finance_accounts', 'is_billing_channel')
        ) {
            PlatformFinanceController::ensureDefaultAccounts();
            $selectedIds = array_key_exists('selected_bank_account_ids', $validated)
                ? array_values(array_unique(array_map('intval', $validated['selected_bank_account_ids'] ?? [])))
                : collect($validated['manual_banks'] ?? [])
                    ->pluck('account_id')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

            $now = now();
            DB::table('platform_finance_accounts')
                ->where('account_type', 'bank')
                ->update(['is_billing_channel' => false, 'updated_at' => $now]);

            if (!empty($selectedIds)) {
                DB::table('platform_finance_accounts')
                    ->where('account_type', 'bank')
                    ->where('is_active', true)
                    ->whereIn('id', $selectedIds)
                    ->update(['is_billing_channel' => true, 'updated_at' => $now]);
            }

            $syncedBanks = self::getBillingBanksFromAccounts();
        } else {
            $syncedBanks = $validated['manual_banks'] ?? [];
        }

        $current = $this->getPaymentConfig();
        $payload = [
            'manual_transfer_enabled' => (bool) $validated['manual_transfer_enabled'],
            'manual_banks' => $syncedBanks,
            'qris_enabled' => (bool) $validated['qris_enabled'],
            'qris_merchant_name' => trim((string) ($validated['qris_merchant_name'] ?? '')) ?: 'PT SalamPOS Teknologi Indonesia',
            'qris_nmid' => trim((string) ($validated['qris_nmid'] ?? '')),
            'qris_notes' => trim((string) ($validated['qris_notes'] ?? '')) ?: $current['qris_notes'],
            'qris_image_path' => $current['qris_image_path'] ?? null,
            'qris_updated_ts' => $current['qris_updated_ts'] ?? 0,
            'gateway_enabled' => (bool) $validated['gateway_enabled'],
            'gateway_provider' => $validated['gateway_provider'],
            'gateway_mode' => $validated['gateway_mode'],
            'gateway_client_key' => (string) ($validated['gateway_client_key'] ?? ''),
            'gateway_server_key' => (string) ($validated['gateway_server_key'] ?? ''),
        ];

        $this->savePaymentConfigRecord($payload);

        return ApiResponse::success($this->getPaymentConfig(), 'Konfigurasi kanal pembayaran berhasil disimpan.');
    }

    public function uploadQrisImage(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $request->validate([
            'qris_image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $current = $this->getPaymentConfig();
        if (!empty($current['qris_image_path']) && Storage::disk('public')->exists($current['qris_image_path'])) {
            Storage::disk('public')->delete($current['qris_image_path']);
        }

        $storedPath = $request->file('qris_image')->store('platform/qris', 'public');
        $payload = [
            'manual_transfer_enabled' => (bool) $current['manual_transfer_enabled'],
            'manual_banks' => $current['manual_banks'],
            'qris_enabled' => (bool) $current['qris_enabled'],
            'qris_merchant_name' => $current['qris_merchant_name'],
            'qris_nmid' => $current['qris_nmid'],
            'qris_notes' => $current['qris_notes'],
            'qris_image_path' => $storedPath,
            'qris_updated_ts' => time(),
            'gateway_enabled' => (bool) $current['gateway_enabled'],
            'gateway_provider' => $current['gateway_provider'],
            'gateway_mode' => $current['gateway_mode'],
            'gateway_client_key' => $current['gateway_client_key'],
            'gateway_server_key' => $current['gateway_server_key'],
        ];

        $this->savePaymentConfigRecord($payload);

        return ApiResponse::success($this->getPaymentConfig(), 'Gambar kode QRIS berhasil diunggah.');
    }

    public function showQrisImage()
    {
        $cfg = $this->getPaymentConfig();
        $path = $cfg['qris_image_path'] ?? null;
        if (empty($path) || !Storage::disk('public')->exists($path)) {
            abort(404, 'Gambar QRIS belum tersedia.');
        }

        return response()->file(Storage::disk('public')->path($path), [
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function createInvoiceForTenant(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'duration_months' => ['required', 'integer', 'in:1,12'],
            'payment_mode' => ['nullable', 'in:manual_transfer,qris,payment_gateway'],
            'renew_active_addons' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $invoice = app(SubscriptionBillingService::class)->createSubscriptionInvoice(
            tenantId: (int) $validated['tenant_id'],
            planId: (int) $validated['subscription_plan_id'],
            months: (int) $validated['duration_months'],
            paymentMode: $validated['payment_mode'] ?? 'manual_transfer',
            paymentChannel: null,
            notes: $validated['notes'] ?? null,
            legacyAddons: [],
            addonPricingConfig: $this->getAddonPricing(),
            renewActiveAddons: (bool) ($validated['renew_active_addons'] ?? false)
        );

        TenantAuditLogger::logPlatform(
            $request,
            (int) $validated['tenant_id'],
            'INVOICE_ISSUED',
            "Invoice langganan {$invoice->invoice_number} diterbitkan oleh Tim Platform (Durasi {$invoice->duration_months} bulan, Total Rp " . number_format((float) $invoice->total_payable, 0, ',', '.') . ").",
            'normal',
            'SaasInvoice',
            (int) $invoice->id
        );

        return ApiResponse::success($invoice, 'Invoice tagihan berhasil diterbitkan.', Response::HTTP_CREATED);
    }

    public function verifyInvoice(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $validated = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'sender_bank' => ['nullable', 'string', 'max:80'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'admin_notes' => ['nullable', 'string', 'max:500'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ]);

        $invoice = DB::table('saas_invoices')->where('id', $id)->first();
        if (!$invoice) {
            return ApiResponse::error(
                title: 'Invoice Tidak Ditemukan',
                message: "Invoice ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_INVOICE_NOT_FOUND'
            );
        }

        // State machine guard: invoice terminal (paid/cancelled/expired) tidak boleh ditimpa atau ditolak (BF-SAAS-006)
        if (in_array((string) $invoice->status, ['paid', 'cancelled', 'expired'], true)) {
            return ApiResponse::error(
                title: 'Invoice Sudah Final',
                message: "Invoice {$invoice->invoice_number} berstatus '{$invoice->status}' dan tidak dapat diverifikasi ulang atau ditolak.",
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_INVOICE_FINALIZED'
            );
        }

        if ($validated['action'] === 'reject') {
            $reason = $validated['rejection_reason'] ?? 'Bukti pembayaran tidak valid / dana belum masuk.';
            $rejected = DB::transaction(function () use ($id, $reason, $request) {
                $locked = DB::table('saas_invoices')->where('id', $id)->lockForUpdate()->first();
                if (!$locked || in_array((string) $locked->status, ['paid', 'cancelled', 'expired'], true)) {
                    return false;
                }
                DB::table('saas_invoices')->where('id', $id)->update([
                    'status' => 'rejected',
                    'rejection_reason' => $reason,
                    'verified_by_user_id' => $request->user()->id,
                    'updated_at' => now(),
                ]);
                return true;
            });

            if (!$rejected) {
                return ApiResponse::error(
                    title: 'Invoice Sudah Final',
                    message: 'Status invoice telah berubah menjadi final dan tidak dapat ditolak.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_INVOICE_FINALIZED'
                );
            }

            TenantAuditLogger::logPlatform(
                $request,
                (int) $invoice->tenant_id,
                'INVOICE_PAYMENT_REJECTED',
                "Pembayaran invoice {$invoice->invoice_number} ditolak saat verifikasi: {$reason}",
                'important',
                'SaasInvoice',
                $id
            );

            return ApiResponse::success(['status' => 'rejected'], 'Pembayaran invoice ditolak.');
        }

        $finalSenderName = trim((string) ($validated['sender_name'] ?? $invoice->sender_name ?? ''));
        $finalSenderBank = trim((string) ($validated['sender_bank'] ?? $invoice->sender_bank ?? ''));

        if ($invoice->status !== 'pending_verification' && ($finalSenderName === '' || $finalSenderBank === '')) {
            return ApiResponse::error(
                title: 'Keterangan Pembayaran Wajib Diisi',
                message: 'Untuk melunasi invoice yang belum dikonfirmasi tenant, wajib mencantumkan Nama Pembayar dan Bank/Kanal Penerimaan sebagai bukti audit.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_VERIFICATION_DETAILS_REQUIRED'
            );
        }

        $proofPath = $invoice->proof_path;
        if ($request->hasFile('proof')) {
            $proofPath = $request->file('proof')->store("saas_proofs/tenant_{$invoice->tenant_id}", 'local');
        }

        $mergedNotes = trim((string) ($invoice->notes ?? ''));
        $adminNoteText = trim((string) ($validated['admin_notes'] ?? ''));
        if ($adminNoteText !== '') {
            $mergedNotes = ($mergedNotes !== '' ? $mergedNotes . "\n" : '') . "[Catatan Verifikasi]: {$adminNoteText}";
        }

        DB::table('saas_invoices')->where('id', $id)->update([
            'sender_name' => $finalSenderName !== '' ? $finalSenderName : $invoice->sender_name,
            'sender_bank' => $finalSenderBank !== '' ? $finalSenderBank : $invoice->sender_bank,
            'proof_path' => $proofPath,
            'notes' => $mergedNotes !== '' ? $mergedNotes : null,
            'rejection_reason' => null,
            'updated_at' => now(),
        ]);

        $invoice = DB::table('saas_invoices')->where('id', $id)->first();
        $gatewayRef = trim((string) ($validated['payment_reference'] ?? ''));

        app(SubscriptionBillingService::class)->markInvoicePaidAndActivate(
            (int) $invoice->id,
            (int) $request->user()->id,
            $gatewayRef !== '' ? $gatewayRef : null
        );

        return ApiResponse::success(['status' => 'paid'], 'Pembayaran diverifikasi & masa aktif tenant diperpanjang.');
    }

    public function showProof(Request $request, int $id)
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $invoice = DB::table('saas_invoices')->where('id', $id)->first();
        if (!$invoice || !$invoice->proof_path || !Storage::disk('local')->exists($invoice->proof_path)) {
            abort(404, 'Bukti transfer tidak ditemukan.');
        }

        return Storage::disk('local')->response($invoice->proof_path);
    }

    // =========================================================================
    // TENANT-SIDE ENDPOINTS
    // =========================================================================

    private function ensureTenantBillingAuthorized(Request $request, string $message): ?JsonResponse
    {
        if (!PermissionService::hasAnyRoleForRequest($request, ['owner', 'admin'])) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: $message,
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_BILLING_ACTION'
            );
        }

        return null;
    }

    public function tenantInvoices(Request $request): JsonResponse
    {
        if ($err = $this->ensureTenantBillingAuthorized($request, 'Hanya Owner atau Admin Toko yang berhak melihat tagihan langganan.')) {
            return $err;
        }

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            return ApiResponse::error(
                title: 'Tenant Tidak Teridentifikasi',
                message: 'Akun Anda belum terhubung ke toko aktif.',
                statusCode: Response::HTTP_BAD_REQUEST,
                errorCode: 'ERR_TENANT_UNRESOLVED'
            );
        }

        $invoices = DB::table('saas_invoices as inv')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'inv.subscription_plan_id')
            ->where('inv.tenant_id', $tenantId)
            ->select('inv.*', 'sp.name as plan_name', 'sp.code as plan_code')
            ->orderByDesc('inv.id')
            ->limit(50)
            ->get();

        $itemsByInv = Schema::hasTable('saas_invoice_items')
            ? DB::table('saas_invoice_items')
                ->whereIn('saas_invoice_id', $invoices->pluck('id')->all())
                ->orderBy('id')
                ->get()
                ->groupBy('saas_invoice_id')
            : collect();

        $invoices = $invoices->map(function ($inv) use ($itemsByInv) {
            $inv->items = ($itemsByInv->get($inv->id) ?? collect())->values()->all();

            return $inv;
        });

        $cfg = $this->getPaymentConfig();
        $publicConfig = [
            'manual_transfer_enabled' => (bool) ($cfg['manual_transfer_enabled'] ?? true),
            'manual_banks' => $cfg['manual_banks'] ?? [],
            'qris_enabled' => (bool) ($cfg['qris_enabled'] ?? false),
            'qris_merchant_name' => $cfg['qris_merchant_name'] ?? 'PT SalamPOS Teknologi Indonesia',
            'qris_nmid' => $cfg['qris_nmid'] ?? '',
            'qris_notes' => $cfg['qris_notes'] ?? '',
            'has_qris_image' => (bool) ($cfg['has_qris_image'] ?? false),
            'qris_image_url' => $cfg['qris_image_url'] ?? null,
            'gateway_enabled' => (bool) ($cfg['gateway_enabled'] ?? false),
            'gateway_provider' => $cfg['gateway_provider'] ?? 'midtrans',
        ];

        return ApiResponse::success([
            'invoices' => $invoices,
            'payment_config' => $publicConfig,
            'addon_pricing' => $this->getAddonPricing(),
        ], 'Daftar tagihan langganan toko.');
    }

    public function tenantCreateInvoice(Request $request): JsonResponse
    {
        if ($err = $this->ensureTenantBillingAuthorized($request, 'Hanya Owner atau Admin Toko yang berhak menerbitkan invoice langganan.')) {
            return $err;
        }

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            return ApiResponse::error(
                title: 'Tenant Tidak Teridentifikasi',
                message: 'Akun Anda belum terhubung ke toko aktif.',
                statusCode: Response::HTTP_BAD_REQUEST,
                errorCode: 'ERR_TENANT_UNRESOLVED'
            );
        }
        $validated = $request->validate([
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'duration_months' => ['required', 'integer', 'in:1,12'],
            'payment_mode' => ['required', 'in:manual_transfer,qris,payment_gateway'],
            'payment_channel' => ['nullable', 'string', 'max:80'],
            'addon_branches' => ['nullable', 'integer', 'min:0', 'max:100'],
            'addon_cashiers' => ['nullable', 'integer', 'min:0', 'max:200'],
            'addon_product_packs' => ['nullable', 'integer', 'min:0', 'max:200'],
            'renew_active_addons' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $addons = [
            'addon_branches' => (int) ($validated['addon_branches'] ?? 0),
            'addon_cashiers' => (int) ($validated['addon_cashiers'] ?? 0),
            'addon_product_packs' => (int) ($validated['addon_product_packs'] ?? 0),
        ];

        $invoice = app(SubscriptionBillingService::class)->createSubscriptionInvoice(
            tenantId: $tenantId,
            planId: (int) $validated['subscription_plan_id'],
            months: (int) $validated['duration_months'],
            paymentMode: $validated['payment_mode'],
            paymentChannel: $validated['payment_channel'] ?? null,
            notes: $validated['notes'] ?? null,
            legacyAddons: $addons,
            addonPricingConfig: $this->getAddonPricing(),
            renewActiveAddons: (bool) ($validated['renew_active_addons'] ?? false)
        );

        TenantAuditLogger::logPlatform(
            $request,
            $tenantId,
            'INVOICE_ISSUED',
            "Invoice langganan {$invoice->invoice_number} dibuat dari Pengaturan Toko (Durasi {$invoice->duration_months} bulan, Total Rp " . number_format((float) $invoice->total_payable, 0, ',', '.') . ").",
            'normal',
            'SaasInvoice',
            (int) $invoice->id
        );

        return ApiResponse::success($invoice, 'Invoice langganan berhasil diterbitkan.', Response::HTTP_CREATED);
    }

    public function tenantCreateAddonInvoice(Request $request): JsonResponse
    {
        if ($err = $this->ensureTenantBillingAuthorized($request, 'Hanya Owner atau Admin Toko yang berhak membeli add-on.')) {
            return $err;
        }

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            return ApiResponse::error(
                title: 'Tenant Tidak Teridentifikasi',
                message: 'Akun Anda belum terhubung ke toko aktif.',
                statusCode: Response::HTTP_BAD_REQUEST,
                errorCode: 'ERR_TENANT_UNRESOLVED'
            );
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.addon_code' => ['required_without:items.*.addon_product_id', 'string', 'max:50'],
            'items.*.addon_product_id' => ['required_without:items.*.addon_code', 'integer'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'billing_cycle' => ['nullable', 'in:monthly,yearly'],
            'payment_mode' => ['required', 'in:manual_transfer,qris,payment_gateway'],
            'payment_channel' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $invoice = app(SubscriptionBillingService::class)->createAddonPurchaseInvoice(
            tenantId: $tenantId,
            requestedItems: $validated['items'],
            paymentMode: $validated['payment_mode'],
            paymentChannel: $validated['payment_channel'] ?? null,
            notes: $validated['notes'] ?? null,
            billingCycle: $validated['billing_cycle'] ?? null
        );

        return ApiResponse::success($invoice, 'Invoice pembelian add-on berhasil diterbitkan.', Response::HTTP_CREATED);
    }

    public function tenantCancelInvoice(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureTenantBillingAuthorized($request, 'Hanya Owner atau Admin Toko yang berhak membatalkan tagihan langganan.')) {
            return $err;
        }

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            return ApiResponse::error(
                title: 'Tenant Tidak Teridentifikasi',
                message: 'Akun Anda belum terhubung ke toko aktif.',
                statusCode: Response::HTTP_BAD_REQUEST,
                errorCode: 'ERR_TENANT_UNRESOLVED'
            );
        }

        try {
            $invoice = app(SubscriptionBillingService::class)->cancelInvoice($id, $tenantId, $request->input('reason'));
        } catch (\RuntimeException) {
            return ApiResponse::error(
                title: 'Invoice Tidak Ditemukan',
                message: 'Tagihan tidak ditemukan untuk toko Anda.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_INVOICE_NOT_FOUND'
            );
        }

        return ApiResponse::success($invoice, 'Invoice berhasil dibatalkan.');
    }

    public function cancelInvoice(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $invoice = app(SubscriptionBillingService::class)->cancelInvoice($id, null, $request->input('reason'));

        return ApiResponse::success($invoice, 'Invoice berhasil dibatalkan oleh Platform.');
    }

    public function tenantUploadProof(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureTenantBillingAuthorized($request, 'Hanya Owner atau Admin Toko yang berhak mengunggah bukti pembayaran langganan.')) {
            return $err;
        }

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            return ApiResponse::error(
                title: 'Tenant Tidak Teridentifikasi',
                message: 'Akun Anda belum terhubung ke toko aktif.',
                statusCode: Response::HTTP_BAD_REQUEST,
                errorCode: 'ERR_TENANT_UNRESOLVED'
            );
        }
        $invoice = DB::table('saas_invoices')->where('id', $id)->where('tenant_id', $tenantId)->first();

        if (!$invoice) {
            return ApiResponse::error(
                title: 'Invoice Tidak Ditemukan',
                message: 'Tagihan tidak ditemukan untuk toko Anda.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_INVOICE_NOT_FOUND'
            );
        }

        // State machine guard: hanya invoice unpaid/rejected/overdue yang boleh menerima unggahan bukti (BF-SAAS-006)
        if (!in_array((string) $invoice->status, ['unpaid', 'rejected', 'overdue', 'pending'], true)) {
            return ApiResponse::error(
                title: 'Tagihan Tidak Dapat Diperbarui',
                message: "Tagihan {$invoice->invoice_number} berstatus '{$invoice->status}' tidak dapat menerima unggahan bukti pembayaran baru.",
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_INVOICE_NOT_PAYABLE'
            );
        }

        $validated = $request->validate([
            'sender_name' => ['required', 'string', 'max:120'],
            'sender_bank' => ['required', 'string', 'max:80'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ]);

        $proofPath = $invoice->proof_path;
        if ($request->hasFile('proof')) {
            $proofPath = $request->file('proof')->store("saas_proofs/tenant_{$tenantId}", 'local');
        }

        DB::table('saas_invoices')->where('id', $id)->update([
            'sender_name' => $validated['sender_name'],
            'sender_bank' => $validated['sender_bank'],
            'proof_path' => $proofPath,
            'status' => 'pending_verification',
            'rejection_reason' => null,
            'updated_at' => now(),
        ]);

        TenantAuditLogger::logPlatform(
            $request,
            $tenantId,
            'INVOICE_PROOF_SUBMITTED',
            "Konfirmasi pembayaran invoice {$invoice->invoice_number} dikirim oleh toko (Pengirim: {$validated['sender_name']} - {$validated['sender_bank']}).",
            'normal',
            'SaasInvoice',
            $id
        );

        return ApiResponse::success(['status' => 'pending_verification'], 'Konfirmasi transfer dikirim. Menunggu verifikasi Tim Finance.');
    }

    public function gatewayWebhook(Request $request, string $provider): JsonResponse
    {
        $cfg = $this->getPaymentConfig();
        $serverKey = trim((string) ($cfg['gateway_server_key'] ?: config('services.payment_gateway.webhook_secret', '')));
        if ($serverKey === '') {
            return ApiResponse::error(
                title: 'Signature Webhook Tidak Valid',
                message: 'Kunci verifikasi webhook payment gateway belum diatur.',
                statusCode: Response::HTTP_UNAUTHORIZED,
                errorCode: 'ERR_INVALID_WEBHOOK_SIGNATURE'
            );
        }

        $invoiceNumber = (string) ($request->input('order_id') ?? $request->input('external_id') ?? '');
        $txStatus = strtolower((string) ($request->input('transaction_status') ?? $request->input('status') ?? ''));
        $normalizedProvider = strtolower(trim($provider));

        // Verifikasi keaslian pengirim webhook secara ketat per-provider (tanpa fall-through)
        $isValidSignature = match ($normalizedProvider) {
            'midtrans' => (function () use ($request, $invoiceNumber, $serverKey): bool {
                $signatureKey = (string) $request->input('signature_key', '');
                $statusCode = (string) $request->input('status_code', '');
                $grossAmount = (string) $request->input('gross_amount', '');
                if ($signatureKey === '' || $statusCode === '' || $grossAmount === '') {
                    return false;
                }
                $expected = hash('sha512', $invoiceNumber . $statusCode . $grossAmount . $serverKey);
                return hash_equals($expected, $signatureKey);
            })(),
            'xendit' => (function () use ($request, $serverKey): bool {
                $callbackToken = (string) $request->header('X-CALLBACK-TOKEN', '');
                return $callbackToken !== '' && hash_equals($serverKey, $callbackToken);
            })(),
            default => (function () use ($request, $serverKey): bool {
                $hmacHeader = (string) $request->header('X-Webhook-Signature', '');
                if ($hmacHeader !== '') {
                    $expectedHmac = hash_hmac('sha256', (string) $request->getContent(), $serverKey);
                    return hash_equals($expectedHmac, $hmacHeader);
                }
                $secretHeader = (string) $request->header('X-Webhook-Secret', '');
                return $secretHeader !== '' && hash_equals($serverKey, $secretHeader);
            })(),
        };

        if (!$isValidSignature) {
            return ApiResponse::error(
                title: 'Signature Webhook Tidak Valid',
                message: 'Verifikasi keaslian pengirim webhook gagal.',
                statusCode: Response::HTTP_UNAUTHORIZED,
                errorCode: 'ERR_INVALID_WEBHOOK_SIGNATURE'
            );
        }

        if ($invoiceNumber === '') {
            return ApiResponse::error(
                title: 'Order ID Kosong',
                message: 'Payload webhook wajib menyertakan order_id atau external_id.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_INVALID_WEBHOOK_PAYLOAD'
            );
        }

        return DB::transaction(function () use ($request, $invoiceNumber, $txStatus, $provider) {
            $invoice = DB::table('saas_invoices')
                ->where('invoice_number', $invoiceNumber)
                ->lockForUpdate()
                ->first();

            if (!$invoice) {
                return ApiResponse::error(
                    title: 'Invoice Tidak Ditemukan',
                    message: 'Order ID tidak cocok dengan invoice mana pun.',
                    statusCode: Response::HTTP_NOT_FOUND,
                    errorCode: 'ERR_INVOICE_NOT_FOUND'
                );
            }

            if (in_array($invoice->status, ['cancelled', 'expired'], true)) {
                return ApiResponse::error(
                    title: 'Invoice Tidak Berlaku',
                    message: 'Invoice sudah kedaluwarsa atau dibatalkan.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_INVOICE_NOT_PAYABLE'
                );
            }

            // Idempotency: invoice yang sudah berstatus paid tidak boleh memperpanjang langganan ulang
            if ($invoice->status === 'paid') {
                return ApiResponse::success(
                    ['received' => true, 'already_paid' => true],
                    'Webhook idempotent: invoice sudah berstatus lunas.'
                );
            }

            $rawPaidAmount = $request->input('gross_amount') ?? $request->input('paid_amount') ?? $request->input('amount');
            $fraudStatus = strtolower(trim((string) $request->input('fraud_status', '')));
            $isCaptureAccepted = $txStatus !== 'capture' || $fraudStatus === '' || $fraudStatus === 'accept';
            $isSettlementStatus = in_array($txStatus, ['settlement', 'capture', 'paid', 'success'], true) && $isCaptureAccepted;
            if ($isSettlementStatus && $rawPaidAmount === null) {
                return ApiResponse::error(
                    title: 'Nominal Pembayaran Kosong',
                    message: 'Payload pelunasan webhook wajib menyertakan nominal pembayaran.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_AMOUNT_MISMATCH'
                );
            }
            if ($rawPaidAmount !== null && round((float) $rawPaidAmount) !== round((float) $invoice->total_payable)) {
                return ApiResponse::error(
                    title: 'Nominal Pembayaran Tidak Cocok',
                    message: 'Nominal yang dibayarkan tidak sama dengan total tagihan invoice.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_AMOUNT_MISMATCH'
                );
            }

            if ($isSettlementStatus) {
                $txRef = (string) ($request->input('transaction_id') ?? 'auto');
                app(SubscriptionBillingService::class)->markInvoicePaidAndActivate(
                    (int) $invoice->id,
                    null,
                    "{$provider}:{$txRef}"
                );
            } elseif ($txStatus === 'capture' && $fraudStatus === 'challenge') {
                return ApiResponse::success(
                    ['received' => true, 'fraud_challenge' => true],
                    'Transaksi Midtrans berstatus challenge (FDS); menunggu verifikasi.'
                );
            } elseif (in_array($txStatus, ['deny', 'cancel', 'failure', 'failed'], true) || ($txStatus === 'capture' && $fraudStatus === 'deny')) {
                DB::table('saas_invoices')->where('id', $invoice->id)->update([
                    'status' => 'failed',
                    'updated_at' => now(),
                ]);
            } elseif ($txStatus === 'expire') {
                DB::table('saas_invoices')->where('id', $invoice->id)->update([
                    'status' => 'expired',
                    'updated_at' => now(),
                ]);
            }

            return ApiResponse::success(['received' => true], 'Webhook diproses.');
        });
    }
}
