<?php

namespace App\Modules\SaaS\Application\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NotificationFeedService
{
    public function getFeed(User $user, int $tenantId, ?int $activeBranchId = null): array
    {
        $isSupervisorOrAbove = $this->isSupervisorOrAbove($user, $tenantId);
        $allowedBranchIds = $user->accessibleBranchIds($tenantId);
        $allowedWarehouseIds = $user->accessibleWarehouseIds($tenantId);

        $items = [];

        // 1. Pesanan Online Masuk (Kasir & Supervisor/Owner)
        if (Schema::hasTable('sales_orders')) {
            $orderQuery = DB::table('sales_orders as so')
                ->where('so.tenant_id', $tenantId)
                ->whereIn('so.status', ['pending', 'new']);

            $pendingOrders = $orderQuery
                ->orderByDesc('so.id')
                ->limit(5)
                ->get(['so.id', 'so.order_number', 'so.customer_name', 'so.grand_total', 'so.created_at']);

            foreach ($pendingOrders as $order) {
                $totalFmt = number_format((float) ($order->grand_total ?? 0), 0, ',', '.');
                $items[] = [
                    'id' => "online_order:{$order->id}",
                    'category' => 'transaksi',
                    'severity' => 'warning',
                    'title' => "Pesanan Online {$order->order_number}",
                    'message' => ($order->customer_name ?: 'Pelanggan') . " • Rp {$totalFmt} menunggu konfirmasi.",
                    'time' => $this->formatRelativeTime($order->created_at),
                    'created_at' => (string) ($order->created_at ?? ''),
                    'action_tab' => 'omnichannel',
                ];
            }
        }

        // 2. Approval Diskon / Void
        if (Schema::hasTable('approval_requests')) {
            if ($isSupervisorOrAbove) {
                $appQuery = DB::table('approval_requests as ar')
                    ->leftJoin('users as req', 'req.id', '=', 'ar.requested_by')
                    ->where('ar.tenant_id', $tenantId)
                    ->where('ar.status', 'pending');

                if ($allowedBranchIds !== null && !empty($allowedBranchIds)) {
                    $appQuery->where(function ($q) use ($allowedBranchIds) {
                        $q->whereIn('ar.branch_id', $allowedBranchIds)->orWhereNull('ar.branch_id');
                    });
                }

                $pendingApprovals = $appQuery
                    ->orderByDesc('ar.id')
                    ->limit(5)
                    ->get(['ar.id', 'ar.request_number', 'ar.action_requested', 'ar.threshold_amount', 'req.name as requester_name', 'ar.created_at']);

                foreach ($pendingApprovals as $ap) {
                    $amtFmt = number_format((float) ($ap->threshold_amount ?? 0), 0, ',', '.');
                    $items[] = [
                        'id' => "approval_pending:{$ap->id}",
                        'category' => 'transaksi',
                        'severity' => 'warning',
                        'title' => "Butuh Persetujuan ({$ap->request_number})",
                        'message' => ($ap->requester_name ?: 'Kasir') . " meminta {$ap->action_requested} senilai Rp {$amtFmt}.",
                        'time' => $this->formatRelativeTime($ap->created_at),
                        'created_at' => (string) ($ap->created_at ?? ''),
                        'action_tab' => 'pos',
                    ];
                }
            } else {
                // Untuk Kasir: status permintaan persetujuan miliknya dalam 24 jam terakhir
                $myApprovals = DB::table('approval_requests')
                    ->where('tenant_id', $tenantId)
                    ->where('requested_by', $user->id)
                    ->whereIn('status', ['approved', 'rejected'])
                    ->where('updated_at', '>=', now()->subDay())
                    ->orderByDesc('id')
                    ->limit(3)
                    ->get(['id', 'request_number', 'status', 'action_requested', 'updated_at']);

                foreach ($myApprovals as $ap) {
                    $isApproved = $ap->status === 'approved';
                    $items[] = [
                        'id' => "approval_result:{$ap->id}:{$ap->status}",
                        'category' => 'transaksi',
                        'severity' => $isApproved ? 'info' : 'danger',
                        'title' => $isApproved
                            ? "Persetujuan {$ap->request_number} Disetujui"
                            : "Persetujuan {$ap->request_number} Ditolak",
                        'message' => "Permintaan {$ap->action_requested} Anda telah " . ($isApproved ? 'disetujui supervisor.' : 'ditolak supervisor.'),
                        'time' => $this->formatRelativeTime($ap->updated_at),
                        'created_at' => (string) ($ap->updated_at ?? ''),
                        'action_tab' => 'pos',
                    ];
                }
            }
        }

        // 3. Notifikasi Khusus Supervisor / Admin / Owner
        if ($isSupervisorOrAbove) {
            // 3A. Persediaan Menipis / Habis
            if (Schema::hasTable('inventory_balances')) {
                $stockQuery = DB::table('inventory_balances as ib')
                    ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
                    ->join('products as p', 'p.id', '=', 'pv.product_id')
                    ->leftJoin('warehouses as w', 'w.id', '=', 'ib.warehouse_id')
                    ->where('ib.tenant_id', $tenantId)
                    ->where('p.is_active', true)
                    ->where('pv.is_active', true)
                    ->where(function ($q) {
                        $q->where('ib.available_qty', '<=', 0)
                            ->orWhere(function ($q2) {
                                $q2->where('ib.min_stock_qty', '>', 0)
                                    ->whereColumn('ib.available_qty', '<=', 'ib.min_stock_qty');
                            });
                    });

                if ($allowedWarehouseIds !== null) {
                    if (empty($allowedWarehouseIds)) {
                        $stockQuery->whereRaw('1 = 0');
                    } else {
                        $stockQuery->whereIn('ib.warehouse_id', $allowedWarehouseIds);
                    }
                }

                $lowStocks = $stockQuery
                    ->orderBy('ib.available_qty')
                    ->limit(6)
                    ->get([
                        'ib.id',
                        'p.product_name',
                        'ib.available_qty',
                        'w.name as warehouse_name',
                        'ib.updated_at',
                    ]);

                foreach ($lowStocks as $ls) {
                    $qty = (float) $ls->available_qty;
                    $qtyFmt = number_format($qty, 0, ',', '.');
                    $items[] = [
                        'id' => "low_stock:{$ls->id}",
                        'category' => 'persediaan',
                        'severity' => $qty <= 0 ? 'danger' : 'warning',
                        'title' => $qty <= 0 ? "Stok Habis: {$ls->product_name}" : "Stok Menipis: {$ls->product_name}",
                        'message' => "Sisa {$qtyFmt}" . ($ls->warehouse_name ? " di {$ls->warehouse_name}." : '.'),
                        'time' => $this->formatRelativeTime($ls->updated_at),
                        'created_at' => (string) ($ls->updated_at ?? ''),
                        'action_tab' => 'inventory',
                    ];
                }
            }

            // 3B. Piutang Pelanggan Jatuh Tempo (<= H+3)
            if (Schema::hasTable('receivables')) {
                $dueLimit = now()->addDays(3)->toDateString();
                $recQuery = DB::table('receivables as r')
                    ->leftJoin('customers as c', 'c.id', '=', 'r.customer_id')
                    ->where('r.tenant_id', $tenantId)
                    ->where('r.remaining_amount', '>', 0.01)
                    ->whereDate('r.due_date', '<=', $dueLimit);

                if ($allowedBranchIds !== null && !empty($allowedBranchIds)) {
                    $recQuery->whereIn('r.branch_id', $allowedBranchIds);
                }

                $dueReceivables = $recQuery
                    ->orderBy('r.due_date')
                    ->limit(4)
                    ->get(['r.id', 'r.due_date', 'r.remaining_amount', 'c.name as customer_name', 'r.updated_at']);

                foreach ($dueReceivables as $rec) {
                    $amtFmt = number_format((float) $rec->remaining_amount, 0, ',', '.');
                    $isOverdue = $rec->due_date && $rec->due_date < now()->toDateString();
                    $items[] = [
                        'id' => "receivable_due:{$rec->id}",
                        'category' => 'transaksi',
                        'severity' => $isOverdue ? 'danger' : 'warning',
                        'title' => $isOverdue ? 'Piutang Lewat Jatuh Tempo' : 'Piutang Mendekati Jatuh Tempo',
                        'message' => ($rec->customer_name ?: 'Pelanggan') . " • Sisa Rp {$amtFmt} (Tempo {$rec->due_date}).",
                        'time' => $this->formatRelativeTime($rec->updated_at),
                        'created_at' => (string) ($rec->updated_at ?? ''),
                        'action_tab' => 'finance',
                    ];
                }
            }

            // 3C. Hutang Supplier Jatuh Tempo (<= H+3)
            if (Schema::hasTable('payables')) {
                $dueLimit = now()->addDays(3)->toDateString();
                $payQuery = DB::table('payables as p')
                    ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
                    ->where('p.tenant_id', $tenantId)
                    ->where('p.remaining_amount', '>', 0.01)
                    ->whereDate('p.due_date', '<=', $dueLimit);

                if ($allowedBranchIds !== null && !empty($allowedBranchIds)) {
                    $payQuery->whereIn('p.branch_id', $allowedBranchIds);
                }

                $duePayables = $payQuery
                    ->orderBy('p.due_date')
                    ->limit(4)
                    ->get(['p.id', 'p.due_date', 'p.remaining_amount', 's.name as supplier_name', 'p.updated_at']);

                foreach ($duePayables as $pay) {
                    $amtFmt = number_format((float) $pay->remaining_amount, 0, ',', '.');
                    $isOverdue = $pay->due_date && $pay->due_date < now()->toDateString();
                    $items[] = [
                        'id' => "payable_due:{$pay->id}",
                        'category' => 'transaksi',
                        'severity' => $isOverdue ? 'danger' : 'warning',
                        'title' => $isOverdue ? 'Hutang Supplier Lewat Tempo' : 'Hutang Supplier Segera Jatuh Tempo',
                        'message' => ($pay->supplier_name ?: 'Supplier') . " • Sisa Rp {$amtFmt} (Tempo {$pay->due_date}).",
                        'time' => $this->formatRelativeTime($pay->updated_at),
                        'created_at' => (string) ($pay->updated_at ?? ''),
                        'action_tab' => 'finance',
                    ];
                }
            }

            // 3D. Selisih Kas Tutup Shift (7 hari terakhir)
            if (Schema::hasTable('cashier_shifts')) {
                $shiftQuery = DB::table('cashier_shifts as cs')
                    ->leftJoin('users as u', 'u.id', '=', 'cs.user_id')
                    ->where('cs.tenant_id', $tenantId)
                    ->where('cs.status', 'closed')
                    ->where('cs.closed_at', '>=', now()->subDays(7))
                    ->whereRaw('ABS(cs.cash_difference) >= 1000');

                if ($allowedBranchIds !== null && !empty($allowedBranchIds)) {
                    $shiftQuery->whereIn('cs.branch_id', $allowedBranchIds);
                }

                $variances = $shiftQuery
                    ->orderByDesc('cs.id')
                    ->limit(3)
                    ->get(['cs.id', 'cs.shift_number', 'cs.cash_difference', 'cs.closed_at', 'u.name as cashier_name']);

                foreach ($variances as $v) {
                    $diff = (float) $v->cash_difference;
                    $diffFmt = number_format(abs($diff), 0, ',', '.');
                    $items[] = [
                        'id' => "shift_variance:{$v->id}",
                        'category' => 'sistem',
                        'severity' => 'warning',
                        'title' => "Selisih Kas Shift {$v->shift_number}",
                        'message' => ($v->cashier_name ?: 'Kasir') . ($diff < 0 ? " kurang Rp {$diffFmt}" : " lebih Rp {$diffFmt}") . '.',
                        'time' => $this->formatRelativeTime($v->closed_at),
                        'created_at' => (string) ($v->closed_at ?? ''),
                        'action_tab' => 'reports',
                    ];
                }
            }
        }

        // Cocokkan status sudah dibaca per user + tenant
        $keys = array_values(array_unique(array_map(static fn ($i) => $i['id'], $items)));
        $readKeys = [];
        if (!empty($keys) && Schema::hasTable('user_notification_reads')) {
            $readKeys = DB::table('user_notification_reads')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->id)
                ->whereIn('notification_key', $keys)
                ->pluck('notification_key')
                ->all();
        }
        $readSet = array_flip($readKeys);

        foreach ($items as &$item) {
            $item['unread'] = !isset($readSet[$item['id']]);
        }
        unset($item);

        // Tambahkan 1 item status sistem bila kosong (default sudah dibaca)
        if (empty($items)) {
            $items[] = [
                'id' => 'system:ready',
                'category' => 'sistem',
                'severity' => 'info',
                'title' => 'SalamPOS Siap Operasi',
                'message' => 'Tidak ada peringatan stok, piutang, atau antrean tertunda saat ini.',
                'time' => 'Baru saja',
                'created_at' => now()->toIso8601String(),
                'action_tab' => null,
                'unread' => false,
            ];
        }

        $unreadCount = count(array_filter($items, static fn ($i) => !empty($i['unread'])));

        return [
            'notifications' => $items,
            'unread_count' => $unreadCount,
        ];
    }

    public function markAsRead(int $tenantId, int $userId, array $keys): void
    {
        if (empty($keys) || !Schema::hasTable('user_notification_reads')) {
            return;
        }

        $now = now();
        $rows = [];
        foreach (array_unique($keys) as $k) {
            $clean = trim((string) $k);
            if ($clean === '' || strlen($clean) > 120) {
                continue;
            }
            $rows[] = [
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'notification_key' => $clean,
                'read_at' => $now,
            ];
        }

        if (!empty($rows)) {
            DB::table('user_notification_reads')->upsert(
                $rows,
                ['tenant_id', 'user_id', 'notification_key'],
                ['read_at']
            );
        }
    }

    private function isSupervisorOrAbove(User $user, int $tenantId): bool
    {
        if (in_array(strtolower((string) $user->role), ['super_admin', 'owner', 'admin', 'supervisor', 'manager', 'platform_support', 'platform_finance'], true)) {
            return true;
        }
        if (DB::table('tenants')->where('id', $tenantId)->where('owner_user_id', $user->id)->exists()) {
            return true;
        }
        return DB::table('user_role_assignments as ura')
            ->join('roles as r', 'r.id', '=', 'ura.role_id')
            ->where('ura.tenant_id', $tenantId)
            ->where('ura.user_id', $user->id)
            ->whereIn('r.name', ['owner', 'admin', 'supervisor', 'manager'])
            ->exists();
    }

    private function formatRelativeTime(?string $dateTime): string
    {
        if (!$dateTime) {
            return 'Baru saja';
        }
        try {
            return Carbon::parse($dateTime)->locale('id')->diffForHumans();
        } catch (\Throwable) {
            return 'Baru saja';
        }
    }
}
