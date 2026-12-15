<?php

namespace App\Modules\Sales\Http\Controllers\Concerns;

use App\Core\Authorization\AccessContext;
use App\Core\Authorization\PermissionService;
use App\Models\User;
use App\Modules\SaaS\Domain\Models\Branch;
use App\Modules\Inventory\Domain\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait AuthorizesSales
{
    /**
     * @return array{
     *   user: User,
     *   ctx: AccessContext,
     *   allowedBranchIds: int[],
     *   allowedWarehouseIds: int[],
     *   canDiscount: bool,
     *   canViewCost: bool
     * }
     */
    protected function authorizeSales(Request $request, int $tenantId, array $anyPermissions): array
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (!$user instanceof User) {
            abort(401, 'Autentikasi operasional diperlukan.');
        }

        $ctx = app(PermissionService::class)->resolveAccessContext((int) $user->id, $tenantId);

        $allowed = $ctx->isOwner;
        if (!$allowed) {
            foreach ($anyPermissions as $perm) {
                if ($ctx->hasPermission($perm)) {
                    $allowed = true;
                    break;
                }
            }
        }

        if (!$allowed) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan penjualan ini.');
        }

        return [
            'user' => $user,
            'ctx' => $ctx,
            'allowedBranchIds' => $this->resolveAllowedBranchIds($user, $tenantId, $ctx),
            'allowedWarehouseIds' => $this->resolveAllowedWarehouseIds($user, $tenantId, $ctx),
            'canDiscount' => $ctx->isOwner || $ctx->hasPermission('sales.discount'),
            'canViewCost' => $ctx->isOwner || $ctx->hasPermission('sales.view_cost'),
        ];
    }

    /**
     * @return int[]
     */
    protected function resolveAllowedBranchIds(User $user, int $tenantId, AccessContext $ctx): array
    {
        if ($ctx->isOwner) {
            return Branch::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return DB::connection('operational')
            ->table('user_branch_access as uba')
            ->join('branches as b', 'b.id', '=', 'uba.branch_id')
            ->where('uba.tenant_id', $tenantId)
            ->where('uba.user_id', $user->id)
            ->where('b.tenant_id', $tenantId)
            ->whereNull('b.deleted_at')
            ->pluck('b.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return int[]
     */
    protected function resolveAllowedWarehouseIds(User $user, int $tenantId, AccessContext $ctx): array
    {
        if ($ctx->isOwner) {
            return Warehouse::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return DB::connection('operational')
            ->table('user_warehouse_access as uwa')
            ->join('warehouses as w', 'w.id', '=', 'uwa.warehouse_id')
            ->where('uwa.tenant_id', $tenantId)
            ->where('uwa.user_id', $user->id)
            ->where('w.tenant_id', $tenantId)
            ->whereNull('w.deleted_at')
            ->pluck('w.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
