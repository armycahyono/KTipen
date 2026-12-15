<?php

namespace App\Modules\Expense\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Authorization\PermissionService;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Expense\Application\Services\KtipenExpenseService;
use App\Modules\SaaS\Domain\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KtipenExpenseController extends Controller
{
    public function __construct(
        protected KtipenExpenseService $expenseService,
        protected TenantContext $tenantContext
    ) {}

    private function authorizeExpense(Request $request, int $tenantId, array $anyPermissions): array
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
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan pengeluaran ini.');
        }

        $allowedBranches = $ctx->isOwner
            ? Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::connection('operational')->table('user_branch_access')->where('tenant_id', $tenantId)->where('user_id', $user->id)->pluck('branch_id')->map(fn ($id) => (int) $id)->all();

        return [
            'user' => $user,
            'allowedBranchIds' => $allowedBranches,
        ];
    }

    // =========================================================================
    // CATEGORIES
    // =========================================================================

    public function listCategories(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeExpense($request, $tenantId, ['expenses.view', 'expenses.manage', 'expense_categories.manage']);

        $items = $this->expenseService->listCategories($tenantId, [
            'status' => $request->query('status', 'all'),
        ]);

        return ApiResponse::success($items, 'Daftar kategori pengeluaran berhasil diambil.');
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeExpense($request, $tenantId, ['expense_categories.manage', 'expenses.manage']);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $cat = $this->expenseService->createCategory($tenantId, $validated, (int) $auth['user']->id);

        return ApiResponse::success($cat, 'Kategori pengeluaran berhasil ditambahkan.', 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeExpense($request, $tenantId, ['expense_categories.manage', 'expenses.manage']);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $cat = $this->expenseService->updateCategory($tenantId, $id, $validated, (int) $auth['user']->id);

        return ApiResponse::success($cat, 'Kategori pengeluaran berhasil diperbarui.');
    }

    public function updateCategoryStatus(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeExpense($request, $tenantId, ['expense_categories.manage', 'expenses.manage']);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $cat = $this->expenseService->updateCategory($tenantId, $id, ['is_active' => (bool) $validated['is_active']], (int) $auth['user']->id);

        return ApiResponse::success($cat, 'Status kategori pengeluaran berhasil diperbarui.');
    }

    // =========================================================================
    // EXPENSES
    // =========================================================================

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeExpense($request, $tenantId, ['expenses.view', 'expenses.manage']);

        $res = $this->expenseService->listExpenses($tenantId, $auth['allowedBranchIds'], [
            'search' => $request->query('search', $request->query('q')),
            'branch_id' => $request->query('branch_id'),
            'expense_category_id' => $request->query('expense_category_id'),
            'status' => $request->query('status'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'per_page' => $request->query('per_page', 20),
        ]);

        return ApiResponse::success([
            'items' => $res->items(),
            'pagination' => [
                'current_page' => $res->currentPage(),
                'last_page' => $res->lastPage(),
                'per_page' => $res->perPage(),
                'total' => $res->total(),
            ],
        ], 'Daftar pengeluaran berhasil diambil.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeExpense($request, $tenantId, ['expenses.view', 'expenses.manage']);

        $expense = $this->expenseService->showExpense($tenantId, $id, $auth['allowedBranchIds']);

        return ApiResponse::success($expense, 'Detail pengeluaran berhasil diambil.');
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeExpense($request, $tenantId, ['expenses.create', 'expenses.manage']);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'expense_category_id' => ['required', 'integer', 'min:1'],
            'expense_date' => ['nullable', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => ['nullable', 'integer', 'min:1'],
            'recipient' => ['nullable', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $expense = $this->expenseService->createExpense($tenantId, (int) $auth['user']->id, $validated, $auth['allowedBranchIds']);

        return ApiResponse::success($expense, 'Pengeluaran berhasil dicatat.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeExpense($request, $tenantId, ['expenses.update', 'expenses.manage']);

        $validated = $request->validate([
            'expense_category_id' => ['sometimes', 'integer', 'min:1'],
            'expense_date' => ['nullable', 'date'],
            'amount' => ['sometimes', 'numeric', 'gt:0'],
            'recipient' => ['nullable', 'string', 'max:150'],
            'description' => ['sometimes', 'required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $expense = $this->expenseService->updateExpense($tenantId, $id, (int) $auth['user']->id, $validated, $auth['allowedBranchIds']);

        return ApiResponse::success($expense, 'Pengeluaran berhasil diperbarui.');
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeExpense($request, $tenantId, ['expenses.cancel', 'expenses.manage']);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $expense = $this->expenseService->cancelExpense($tenantId, $id, (int) $auth['user']->id, $validated['reason'], $auth['allowedBranchIds']);

        return ApiResponse::success($expense, 'Pengeluaran berhasil dibatalkan.');
    }
}
