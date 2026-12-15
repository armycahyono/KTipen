<?php

namespace App\Modules\Expense\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Expense\Application\Services\ExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function __construct(
        protected ExpenseService $expenseService,
        protected TenantContext $tenantContext
    ) {}

    public function categories(): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $categories = $this->expenseService->listCategories($tenantId);

        return ApiResponse::success($categories, 'Kategori pengeluaran berhasil diambil.');
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:32',
            'description' => 'nullable|string|max:500',
            'is_active' => 'sometimes|boolean',
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $category = $this->expenseService->createCategory($tenantId, $validated);

        return ApiResponse::success($category, 'Kategori pengeluaran berhasil dibuat.', 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'description' => 'nullable|string|max:500',
            'is_active' => 'sometimes|boolean',
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $category = $this->expenseService->updateCategory($tenantId, $id, $validated);

        return ApiResponse::success($category, 'Kategori pengeluaran berhasil diperbarui.');
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $branchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;
        $categoryId = $request->filled('expense_category_id') ? (int) $request->query('expense_category_id') : null;
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        $expenses = $this->expenseService->listExpenses(
            $tenantId,
            $branchId,
            $categoryId,
            $request->query('date_from'),
            $request->query('date_to'),
            $perPage
        );

        return ApiResponse::success($expenses, 'Daftar pengeluaran berhasil diambil.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => 'required|integer|min:1',
            'expense_category_id' => 'required|integer|min:1',
            'expense_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:1000',
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $userId = (int) $request->user()->id;

        if (!$request->user()->canAccessBranch((int) $validated['branch_id'])) {
            return ApiResponse::error(
                title: 'Akses Cabang Ditolak',
                message: 'Anda tidak memiliki izin mencatat pengeluaran untuk cabang ini.',
                statusCode: 403,
                errorCode: 'ERR_BRANCH_FORBIDDEN'
            );
        }

        $expense = $this->expenseService->createExpense($tenantId, $userId, $validated);

        return ApiResponse::success($expense, 'Pengeluaran berhasil dicatat.', 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->expenseService->deleteExpense($tenantId, $id);

        return ApiResponse::success(null, 'Pengeluaran berhasil dihapus.');
    }

    public function summary(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $branchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;

        $summary = $this->expenseService->summary(
            $tenantId,
            $branchId,
            $request->query('date_from'),
            $request->query('date_to')
        );

        return ApiResponse::success($summary, 'Ringkasan pengeluaran berhasil diambil.');
    }
}
