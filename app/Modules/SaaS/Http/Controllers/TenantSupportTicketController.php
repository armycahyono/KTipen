<?php

namespace App\Modules\SaaS\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TenantSupportTicketController extends Controller
{
    /**
     * Daftar tiket bantuan milik tenant yang sedang login.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0 || !$user || !$user->canAccessTenant($tenantId)) {
            return ApiResponse::error(
                title: 'Akses Tenant Ditolak',
                message: 'Tenant tidak teridentifikasi atau Anda tidak memiliki akses.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_TENANT_ACCESS'
            );
        }

        $rows = DB::connection('platform')
            ->table('support_tickets')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'ticket_code' => (string) $r->ticket_code,
                'subject' => (string) $r->subject,
                'description' => (string) $r->description,
                'priority' => in_array($r->priority, ['low', 'normal', 'high'], true) ? $r->priority : 'normal',
                'status' => (string) $r->status,
                'assigned_to_name' => $r->assigned_to_name ?: 'Tim Support KTipen',
                'creator_name' => $r->creator_name ?: 'Admin Toko',
                'follow_up_note' => $r->follow_up_note ?: '',
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])
            ->values();

        return ApiResponse::success($rows, 'Daftar tiket bantuan toko berhasil dimuat.');
    }

    /**
     * Buat tiket bantuan baru dari tenant.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0 || !$user || !$user->canAccessTenant($tenantId)) {
            return ApiResponse::error(
                title: 'Akses Tenant Ditolak',
                message: 'Tenant tidak teridentifikasi atau Anda tidak memiliki akses.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_TENANT_ACCESS'
            );
        }

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:1000'],
            'priority' => ['required', 'in:low,normal,high'],
        ]);

        $now = now();
        $ticketCode = 'TKT-' . now()->format('ym') . '-' . strtoupper(Str::random(5));

        $id = DB::connection('platform')->table('support_tickets')->insertGetId([
            'tenant_id' => $tenantId,
            'created_by_user_id' => (int) $user->id,
            'creator_name' => (string) $user->name,
            'ticket_code' => $ticketCode,
            'subject' => trim($validated['subject']),
            'description' => trim($validated['description']),
            'priority' => $validated['priority'],
            'status' => 'open',
            'assigned_to_name' => 'Tim Support KTipen',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            DB::connection('operational')->table('operational_audit_logs')->insert([
                'tenant_id' => $tenantId,
                'branch_id' => $request->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null,
                'user_id' => (int) $user->id,
                'module' => 'support',
                'action' => 'TENANT_SUPPORT_TICKET_CREATED',
                'severity' => 'normal',
                'subject_type' => 'SupportTicket',
                'subject_id' => $id,
                'description' => "Membuat tiket bantuan {$ticketCode}: \"{$validated['subject']}\".",
                'ip_address' => $request->ip(),
                'created_at' => $now,
            ]);
        } catch (\Throwable) {
        }

        return ApiResponse::success([
            'id' => $id,
            'ticket_code' => $ticketCode,
        ], "Tiket bantuan {$ticketCode} berhasil dikirim ke Tim Support KTipen.", Response::HTTP_CREATED);
    }
}
