<?php

namespace App\Modules\Catalog\Http\Controllers\Concerns;

use App\Core\Authorization\PermissionService;
use App\Models\User;
use Illuminate\Http\Request;

trait AuthorizesCatalog
{
    protected function authorizeCatalog(Request $request, int $tenantId, array $anyPermissions): void
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (!$user instanceof User) {
            abort(401, 'Autentikasi operasional diperlukan.');
        }

        $ctx = app(PermissionService::class)->resolveAccessContext((int) $user->id, $tenantId);
        if ($ctx->isOwner) {
            return;
        }

        foreach ($anyPermissions as $permission) {
            if ($ctx->hasPermission($permission)) {
                return;
            }
        }

        abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan katalog ini.');
    }
}
