<?php

namespace App\Modules\SaaS\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Authorization\PermissionService;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TenantAuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!PermissionService::hasAnyRoleForRequest($request, ['owner', 'admin', 'supervisor', 'manager'])) {
            return ApiResponse::error(
                title: 'Akses Audit Ditolak',
                message: 'Hanya Owner, Admin, atau Supervisor yang berwenang mengakses halaman Log Aktivitas.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_AUDIT_FORBIDDEN'
            );
        }

        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0 || ($user && !$user->canAccessTenant($tenantId))) {
            return ApiResponse::error(
                title: 'Akses Tenant Ditolak',
                message: 'Tenant tidak teridentifikasi atau Anda tidak memiliki akses.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_TENANT_ACCESS'
            );
        }

        $platformDb = DB::connection('platform');
        $opDb = DB::connection('operational');

        $tenant = $platformDb->table('tenants')->where('id', $tenantId)->first();
        if (!$tenant) {
            return ApiResponse::error(
                title: 'Toko Tidak Ditemukan',
                message: 'Data organisasi toko tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TENANT_NOT_FOUND'
            );
        }

        $branches = $opDb->table('branches')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get(['id', 'name']);
        $branchMap = $branches->pluck('name', 'id');

        $actors = $opDb->table('tenant_users as tu')
            ->join('users as u', 'u.id', '=', 'tu.user_id')
            ->leftJoin('user_role_assignments as ura', function ($join) use ($tenantId) {
                $join->on('ura.user_id', '=', 'u.id')->where('ura.tenant_id', '=', $tenantId);
            })
            ->leftJoin('roles as r', 'r.id', '=', 'ura.role_id')
            ->where('tu.tenant_id', $tenantId)
            ->where('tu.membership_status', 'active')
            ->groupBy('u.id', 'u.name')
            ->orderBy('u.name')
            ->get([
                'u.id',
                'u.name',
                DB::raw("COALESCE(MAX(r.name), 'staff') as role"),
            ]);

        $actorRoleMap = $actors->pluck('role', 'id');

        // =====================================================================
        // 1. AKTIVITAS INTERNAL TOKO (ktipen_operational)
        // =====================================================================
        $internal = [];

        $opAuditLogs = $opDb->table('operational_audit_logs as al')
            ->leftJoin('users as u', 'u.id', '=', 'al.user_id')
            ->where('al.tenant_id', $tenantId)
            ->orderByDesc('al.id')
            ->limit(120)
            ->get([
                'al.id',
                'al.branch_id',
                'al.user_id',
                'al.module',
                'al.action',
                'al.severity',
                'al.subject_type',
                'al.subject_id',
                'al.description',
                'al.old_values',
                'al.new_values',
                'al.ip_address',
                'al.created_at',
                'u.name as actor_name',
            ]);

        foreach ($opAuditLogs as $row) {
            $oldVals = is_string($row->old_values) ? json_decode($row->old_values, true) : $row->old_values;
            $newVals = is_string($row->new_values) ? json_decode($row->new_values, true) : $row->new_values;
            $actionUpper = strtoupper((string) $row->action);
            $severity = in_array($row->severity, ['normal', 'important', 'critical'], true)
                ? $row->severity
                : $this->inferSeverity($actionUpper);

            $internal[] = [
                'id' => 'audit-' . $row->id,
                'domain' => 'internal',
                'module' => $row->module ?: 'system',
                'action' => $actionUpper,
                'description' => $row->description,
                'actor_id' => $row->user_id ? (int) $row->user_id : null,
                'actor_name' => $row->actor_name ?: 'Sistem Toko',
                'actor_role' => $row->user_id ? ($actorRoleMap[(int) $row->user_id] ?? 'staff') : 'system',
                'branch_id' => $row->branch_id ? (int) $row->branch_id : null,
                'branch_name' => $row->branch_id ? ($branchMap[(int) $row->branch_id] ?? 'Cabang #' . $row->branch_id) : 'Semua Cabang / Pusat',
                'severity' => $severity,
                'subject_type' => $row->subject_type,
                'subject_id' => $row->subject_id ? (int) $row->subject_id : null,
                'old_values' => is_array($oldVals) && !empty($oldVals) ? $oldVals : null,
                'new_values' => is_array($newVals) && !empty($newVals) ? $newVals : null,
                'impersonated_by' => null,
                'ip_address' => $row->ip_address ?: '127.0.0.1',
                'created_at' => $row->created_at,
            ];
        }

        // Shift Kasir (Buka & Tutup Shift)
        $shifts = $opDb->table('cashier_shifts as cs')
            ->leftJoin('users as u', 'u.id', '=', 'cs.user_id')
            ->where('cs.tenant_id', $tenantId)
            ->orderByDesc('cs.id')
            ->limit(40)
            ->get([
                'cs.id',
                'cs.branch_id',
                'cs.user_id',
                'cs.shift_number',
                'cs.opened_at',
                'cs.closed_at',
                'cs.opening_cash',
                'cs.expected_cash',
                'cs.actual_cash',
                'cs.cash_difference',
                'cs.total_sales_amount',
                'cs.status',
                'u.name as actor_name',
            ]);

        foreach ($shifts as $s) {
            $bName = $s->branch_id ? ($branchMap[(int) $s->branch_id] ?? 'Cabang #' . $s->branch_id) : 'Cabang Utama';
            $role = $s->user_id ? ($actorRoleMap[(int) $s->user_id] ?? 'cashier') : 'cashier';

            $internal[] = [
                'id' => 'shopen-' . $s->id,
                'domain' => 'internal',
                'module' => 'shift',
                'action' => 'SHIFT_OPENED',
                'description' => "Membuka shift kasir {$s->shift_number} dengan modal awal Rp " . number_format((float) $s->opening_cash, 0, ',', '.') . '.',
                'actor_id' => $s->user_id ? (int) $s->user_id : null,
                'actor_name' => $s->actor_name ?: 'Kasir',
                'actor_role' => $role,
                'branch_id' => $s->branch_id ? (int) $s->branch_id : null,
                'branch_name' => $bName,
                'severity' => 'normal',
                'subject_type' => 'CashierShift',
                'subject_id' => (int) $s->id,
                'old_values' => null,
                'new_values' => [
                    'shift_number' => $s->shift_number,
                    'opening_cash' => (float) $s->opening_cash,
                ],
                'impersonated_by' => null,
                'ip_address' => '-',
                'created_at' => $s->opened_at ?: now()->toDateTimeString(),
            ];

            if ($s->closed_at) {
                $diff = (float) ($s->cash_difference ?? 0);
                $hasVariance = abs($diff) > 0.01;
                $internal[] = [
                    'id' => 'shclose-' . $s->id,
                    'domain' => 'internal',
                    'module' => 'shift',
                    'action' => 'SHIFT_CLOSED',
                    'description' => "Menutup shift {$s->shift_number} (Kas Aktual Rp " . number_format((float) $s->actual_cash, 0, ',', '.') . ', Selisih Rp ' . number_format($diff, 0, ',', '.') . ').',
                    'actor_id' => $s->user_id ? (int) $s->user_id : null,
                    'actor_name' => $s->actor_name ?: 'Kasir',
                    'actor_role' => $role,
                    'branch_id' => $s->branch_id ? (int) $s->branch_id : null,
                    'branch_name' => $bName,
                    'severity' => $hasVariance ? 'critical' : 'normal',
                    'subject_type' => 'CashierShift',
                    'subject_id' => (int) $s->id,
                    'old_values' => ['expected_cash' => (float) $s->expected_cash],
                    'new_values' => [
                        'actual_cash' => (float) $s->actual_cash,
                        'cash_difference' => $diff,
                        'total_sales_amount' => (float) $s->total_sales_amount,
                    ],
                    'impersonated_by' => null,
                    'ip_address' => '-',
                    'created_at' => $s->closed_at,
                ];
            }
        }

        // Transaksi POS & Pembatalan/Retur
        $salesRows = $opDb->table('sales as s')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->where('s.tenant_id', $tenantId)
            ->whereNull('s.deleted_at')
            ->orderByDesc('s.id')
            ->limit(50)
            ->get([
                's.id',
                's.branch_id',
                's.user_id',
                's.invoice_number',
                's.grand_total',
                's.discount_amount',
                's.status',
                's.payment_status',
                's.created_at',
                'u.name as actor_name',
            ]);

        foreach ($salesRows as $sale) {
            $bName = $sale->branch_id ? ($branchMap[(int) $sale->branch_id] ?? 'Cabang #' . $sale->branch_id) : 'Cabang Utama';
            $isVoid = in_array(strtolower((string) $sale->status), ['voided', 'void', 'cancelled', 'refunded'], true);
            $hasDiscount = (float) ($sale->discount_amount ?? 0) > 0;
            $desc = $isVoid
                ? "Pembatalan / retur transaksi {$sale->invoice_number} senilai Rp " . number_format((float) $sale->grand_total, 0, ',', '.') . '.'
                : "Transaksi penjualan POS {$sale->invoice_number} sebesar Rp " . number_format((float) $sale->grand_total, 0, ',', '.')
                    . ($hasDiscount ? ' (Diskon Rp ' . number_format((float) $sale->discount_amount, 0, ',', '.') . ')' : '') . '.';

            $internal[] = [
                'id' => 'sale-' . $sale->id,
                'domain' => 'internal',
                'module' => 'sales',
                'action' => $isVoid ? 'SALE_VOIDED' : 'POS_SALE',
                'description' => $desc,
                'actor_id' => $sale->user_id ? (int) $sale->user_id : null,
                'actor_name' => $sale->actor_name ?: 'Kasir',
                'actor_role' => $sale->user_id ? ($actorRoleMap[(int) $sale->user_id] ?? 'cashier') : 'cashier',
                'branch_id' => $sale->branch_id ? (int) $sale->branch_id : null,
                'branch_name' => $bName,
                'severity' => $isVoid ? 'critical' : ($hasDiscount ? 'important' : 'normal'),
                'subject_type' => 'Sale',
                'subject_id' => (int) $sale->id,
                'old_values' => null,
                'new_values' => [
                    'invoice_number' => $sale->invoice_number,
                    'grand_total' => (float) $sale->grand_total,
                    'discount_amount' => (float) ($sale->discount_amount ?? 0),
                    'status' => $sale->status,
                ],
                'impersonated_by' => null,
                'ip_address' => '-',
                'created_at' => $sale->created_at,
            ];
        }

        // Mutasi Stok & Opname
        $invTxRows = $opDb->table('inventory_transactions as it')
            ->leftJoin('warehouses as w', 'w.id', '=', 'it.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'it.user_id')
            ->where('it.tenant_id', $tenantId)
            ->orderByDesc('it.id')
            ->limit(40)
            ->get([
                'it.id',
                'it.branch_id',
                'it.transaction_number',
                'it.transaction_type',
                'it.notes',
                'it.transaction_date',
                'it.created_at',
                'it.user_id',
                'w.name as warehouse_name',
                'u.name as actor_name',
            ]);

        foreach ($invTxRows as $it) {
            $bId = $it->branch_id ? (int) $it->branch_id : null;
            $bName = $bId ? ($branchMap[$bId] ?? 'Cabang #' . $bId) : ($it->warehouse_name ?: 'Gudang Pusat');
            $txTypeLower = strtolower((string) $it->transaction_type);
            $isSensitiveStock = in_array($txTypeLower, ['adjustment_in', 'adjustment_out', 'adjustment', 'opname', 'reversal'], true);

            $internal[] = [
                'id' => 'invtx-' . $it->id,
                'domain' => 'internal',
                'module' => 'inventory',
                'action' => 'STOCK_' . strtoupper((string) $it->transaction_type),
                'description' => "Mutasi inventori {$it->transaction_number} ({$it->transaction_type}) di " . ($it->warehouse_name ?: 'Gudang')
                    . (!empty($it->notes) ? " — {$it->notes}" : '.'),
                'actor_id' => $it->user_id ? (int) $it->user_id : null,
                'actor_name' => $it->actor_name ?: 'Sistem Stok',
                'actor_role' => $it->user_id ? ($actorRoleMap[(int) $it->user_id] ?? 'staff') : 'system',
                'branch_id' => $bId,
                'branch_name' => $bName,
                'severity' => $isSensitiveStock ? 'important' : 'normal',
                'subject_type' => 'InventoryTransaction',
                'subject_id' => (int) $it->id,
                'old_values' => null,
                'new_values' => [
                    'transaction_number' => $it->transaction_number,
                    'transaction_type' => $it->transaction_type,
                    'warehouse' => $it->warehouse_name,
                ],
                'impersonated_by' => null,
                'ip_address' => '-',
                'created_at' => $it->created_at ?: $it->transaction_date,
            ];
        }

        // =====================================================================
        // 2. AKTIVITAS DENGAN PLATFORM KTIPEN (ktipen_platform)
        // =====================================================================
        $platform = [];

        $platLogs = $platformDb->table('platform_audit_logs as pal')
            ->leftJoin('platform_users as pu', 'pu.id', '=', 'pal.platform_user_id')
            ->where('pal.tenant_id', $tenantId)
            ->orderByDesc('pal.id')
            ->limit(100)
            ->get([
                'pal.id',
                'pal.platform_user_id',
                'pal.module',
                'pal.action',
                'pal.severity',
                'pal.description',
                'pal.subject_type',
                'pal.subject_id',
                'pal.ip_address',
                'pal.created_at',
                'pu.name as actor_name',
                'pu.role as actor_role',
            ]);

        foreach ($platLogs as $row) {
            $actionUpper = strtoupper((string) $row->action);
            $platform[] = [
                'id' => 'plat-' . $row->id,
                'domain' => 'platform',
                'module' => $row->module ?: 'platform',
                'action' => $actionUpper,
                'description' => $row->description,
                'actor_id' => $row->platform_user_id ? (int) $row->platform_user_id : null,
                'actor_name' => $row->actor_name ? "{$row->actor_name} (Tim Platform KTipen)" : 'Sistem Platform KTipen',
                'actor_role' => $row->actor_role ?: 'platform',
                'branch_id' => null,
                'branch_name' => 'Platform KTipen',
                'severity' => in_array($row->severity, ['normal', 'important', 'critical'], true) ? $row->severity : 'normal',
                'subject_type' => $row->subject_type,
                'subject_id' => $row->subject_id ? (int) $row->subject_id : null,
                'old_values' => null,
                'new_values' => null,
                'impersonated_by' => null,
                'is_support_session' => str_contains($actionUpper, 'SUPPORT'),
                'ip_address' => $row->ip_address ?: '127.0.0.1',
                'created_at' => $row->created_at,
            ];
        }

        // Invoice Langganan SaaS (platform.invoices)
        $invoices = $platformDb->table('invoices as inv')
            ->leftJoin('tenant_subscriptions as ts', 'ts.id', '=', 'inv.tenant_subscription_id')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
            ->where('inv.tenant_id', $tenantId)
            ->orderByDesc('inv.id')
            ->limit(30)
            ->get([
                'inv.id',
                'inv.invoice_number',
                'inv.amount as total_amount',
                'inv.status',
                'inv.paid_at',
                'inv.created_at',
                'sp.name as plan_name',
            ]);

        foreach ($invoices as $inv) {
            $platform[] = [
                'id' => 'inv-issue-' . $inv->id,
                'domain' => 'platform',
                'module' => 'billing',
                'action' => $inv->status === 'paid' ? 'INVOICE_PAID' : 'INVOICE_ISSUED',
                'description' => "Invoice {$inv->invoice_number} (" . ($inv->plan_name ?: 'Langganan') . ') senilai Rp ' . number_format((float) $inv->total_amount, 0, ',', '.') . " (Status: {$inv->status}).",
                'actor_id' => null,
                'actor_name' => 'Sistem Billing KTipen',
                'actor_role' => 'platform',
                'branch_id' => null,
                'branch_name' => 'Platform KTipen',
                'severity' => $inv->status === 'paid' ? 'important' : 'normal',
                'subject_type' => 'Invoice',
                'subject_id' => (int) $inv->id,
                'old_values' => null,
                'new_values' => [
                    'invoice_number' => $inv->invoice_number,
                    'total_amount' => (float) $inv->total_amount,
                    'status' => $inv->status,
                ],
                'impersonated_by' => null,
                'is_support_session' => false,
                'ip_address' => '-',
                'created_at' => $inv->paid_at ?: $inv->created_at,
            ];
        }

        // Tiket Bantuan (platform.support_tickets)
        $tickets = $platformDb->table('support_tickets')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'ticket_code', 'subject', 'status', 'creator_name', 'assigned_to_name', 'follow_up_note', 'created_at']);

        foreach ($tickets as $tkt) {
            $platform[] = [
                'id' => 'tkt-' . $tkt->id,
                'domain' => 'platform',
                'module' => 'support',
                'action' => 'SUPPORT_TICKET',
                'description' => "Tiket {$tkt->ticket_code}: \"{$tkt->subject}\" (Status: {$tkt->status}).",
                'actor_id' => null,
                'actor_name' => $tkt->creator_name ?: 'Admin Toko',
                'actor_role' => 'tenant_admin',
                'branch_id' => null,
                'branch_name' => 'Platform KTipen',
                'severity' => 'normal',
                'subject_type' => 'SupportTicket',
                'subject_id' => (int) $tkt->id,
                'old_values' => null,
                'new_values' => !empty($tkt->follow_up_note) ? ['follow_up_note' => $tkt->follow_up_note] : null,
                'impersonated_by' => null,
                'is_support_session' => false,
                'ip_address' => '-',
                'created_at' => $tkt->created_at,
            ];
        }

        // Onboarding Toko
        $platform[] = [
            'id' => 'onboard-' . $tenant->id,
            'domain' => 'platform',
            'module' => 'platform',
            'action' => 'TENANT_ONBOARDED',
            'description' => "Organisasi toko \"{$tenant->name}\" ({$tenant->slug}) resmi terdaftar di KTipen.",
            'actor_id' => null,
            'actor_name' => 'Sistem Onboarding KTipen',
            'actor_role' => 'platform',
            'branch_id' => null,
            'branch_name' => 'Platform KTipen',
            'severity' => 'normal',
            'subject_type' => 'Tenant',
            'subject_id' => (int) $tenant->id,
            'old_values' => null,
            'new_values' => ['slug' => $tenant->slug],
            'impersonated_by' => null,
            'is_support_session' => false,
            'ip_address' => '-',
            'created_at' => $tenant->created_at,
        ];

        usort($internal, fn ($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
        usort($platform, fn ($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));

        $todayStr = now()->toDateString();
        $summary = [
            'internal_today_count' => collect($internal)->filter(fn ($i) => str_starts_with((string) $i['created_at'], $todayStr))->count(),
            'sensitive_count' => collect($internal)->filter(fn ($i) => in_array($i['severity'], ['important', 'critical'], true))->count(),
            'platform_events_count' => count($platform),
            'support_sessions_count' => collect($platform)->filter(fn ($i) => !empty($i['is_support_session']))->count(),
        ];

        $search = strtolower(trim((string) $request->query('search', '')));
        $branchFilter = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $actorFilter = $request->query('actor_id') ? (int) $request->query('actor_id') : null;
        $moduleFilter = strtolower(trim((string) $request->query('module', 'all')));
        $severityFilter = strtolower(trim((string) $request->query('severity', 'all')));
        $dateFrom = $request->query('date_from') ? Carbon::parse((string) $request->query('date_from'))->startOfDay()->toDateTimeString() : null;
        $dateTo = $request->query('date_to') ? Carbon::parse((string) $request->query('date_to'))->endOfDay()->toDateTimeString() : null;

        $filterCommon = function (array $item, bool $isInternal) use ($search, $branchFilter, $actorFilter, $moduleFilter, $severityFilter, $dateFrom, $dateTo): bool {
            if ($search !== '') {
                $haystack = strtolower(($item['action'] ?? '') . ' ' . ($item['description'] ?? '') . ' ' . ($item['actor_name'] ?? ''));
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }
            if ($severityFilter === 'sensitive' && !in_array($item['severity'], ['important', 'critical'], true)) {
                return false;
            }
            if ($dateFrom && (string) $item['created_at'] < $dateFrom) {
                return false;
            }
            if ($dateTo && (string) $item['created_at'] > $dateTo) {
                return false;
            }
            if ($isInternal) {
                if ($branchFilter && (int) ($item['branch_id'] ?? 0) !== $branchFilter) {
                    return false;
                }
                if ($actorFilter && (int) ($item['actor_id'] ?? 0) !== $actorFilter) {
                    return false;
                }
                if ($moduleFilter !== '' && $moduleFilter !== 'all' && strtolower((string) $item['module']) !== $moduleFilter) {
                    return false;
                }
            }
            return true;
        };

        $filteredInternal = array_slice(array_values(array_filter($internal, fn ($i) => $filterCommon($i, true))), 0, 150);
        $filteredPlatform = array_slice(array_values(array_filter($platform, fn ($i) => $filterCommon($i, false))), 0, 150);

        return ApiResponse::success([
            'summary' => $summary,
            'branches' => $branches,
            'actors' => $actors,
            'internal_activities' => $filteredInternal,
            'platform_activities' => $filteredPlatform,
        ], 'Riwayat audit dan aktivitas tenant berhasil diambil.');
    }

    private function inferSeverity(string $action): string
    {
        if (
            str_contains($action, 'CRITICAL')
            || str_contains($action, 'DELETE')
            || str_contains($action, 'VOID')
            || str_contains($action, 'CANCEL')
            || str_contains($action, 'PRICE')
            || str_contains($action, 'RESET')
        ) {
            return 'critical';
        }
        if (str_contains($action, 'UPDATED') || str_contains($action, 'CREATED')) {
            return 'important';
        }
        return 'normal';
    }
}
