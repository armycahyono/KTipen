<?php

namespace App\Modules\Inventory\Http\Controllers\Concerns;

use App\Core\Authorization\AccessContext;
use App\Core\Authorization\PermissionService;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait AuthorizesInventory
{
    /**
     * @return array{user: User, ctx: AccessContext, allowedWarehouseIds: int[], canViewCost: bool}
     */
    protected function authorizeInventory(Request $request, int $tenantId, array $anyPermissions): array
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
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan inventori ini.');
        }

        $allowedWarehouseIds = $this->resolveAllowedWarehouseIds($user, $tenantId, $ctx);
        $canViewCost = $ctx->isOwner || $ctx->hasPermission('inventory.view_cost');

        return [
            'user' => $user,
            'ctx' => $ctx,
            'allowedWarehouseIds' => $allowedWarehouseIds,
            'canViewCost' => $canViewCost,
        ];
    }

    /**
     * Default-deny warehouse access: Owner gets all tenant warehouses; non-owner strictly uses user_warehouse_access.
     *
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

    protected function resolveBranchId(Request $request): ?int
    {
        $raw = $request->input('branch_id') ?? $request->header('X-Branch-ID');
        return ($raw !== null && $raw !== '' && ctype_digit((string) $raw)) ? (int) $raw : null;
    }
}
