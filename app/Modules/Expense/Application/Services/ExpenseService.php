<?php

namespace App\Modules\Expense\Application\Services;

use App\Core\Support\DocumentSequence;
use App\Modules\Expense\Domain\Models\Expense;
use App\Modules\Expense\Domain\Models\ExpenseCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ExpenseService
{
    public function listCategories(int $tenantId): Collection
    {
        return ExpenseCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get();
    }

    public function createCategory(int $tenantId, array $data): ExpenseCategory
    {
        return ExpenseCategory::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'code' => $data['code'] ?? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $data['name']), 0, 8)) . '-' . random_int(100, 999),
            'name' => trim((string) $data['name']),
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function updateCategory(int $tenantId, int $categoryId, array $data): ExpenseCategory
    {
        $category = ExpenseCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($categoryId);

        $category->fill(array_intersect_key($data, array_flip([
            'name',
            'description',
            'is_active',
        ])));
        $category->save();

        return $category;
    }

    public function listExpenses(
        int $tenantId,
        ?int $branchId = null,
        ?int $categoryId = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        int $perPage = 25
    ): LengthAwarePaginator {
        $query = Expense::withoutGlobalScopes()
            ->with(['category:id,name', 'branch:id,name', 'creator:id,name'])
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }
        if ($categoryId !== null) {
            $query->where('expense_category_id', $categoryId);
        }
        if ($dateFrom !== null) {
            $query->whereDate('expense_date', '>=', $dateFrom);
        }
        if ($dateTo !== null) {
            $query->whereDate('expense_date', '<=', $dateTo);
        }

        return $query->orderByDesc('expense_date')->orderByDesc('id')->paginate($perPage);
    }

    public function createExpense(int $tenantId, int $userId, array $data): Expense
    {
        ExpenseCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $data['expense_category_id'])
            ->firstOrFail();

        return Expense::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => (int) $data['branch_id'],
            'expense_category_id' => (int) $data['expense_category_id'],
            'expense_number' => DocumentSequence::next($tenantId, 'EXP', 'expenses', 'expense_number'),
            'expense_date' => $data['expense_date'],
            'amount' => $data['amount'],
            'notes' => $data['notes'] ?? null,
            'created_by_user_id' => $userId,
        ]);
    }

    public function deleteExpense(int $tenantId, int $expenseId): void
    {
        $expense = Expense::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($expenseId);

        $expense->delete();
    }

    public function summary(int $tenantId, ?int $branchId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $query = Expense::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }
        if ($dateFrom !== null) {
            $query->whereDate('expense_date', '>=', $dateFrom);
        }
        if ($dateTo !== null) {
            $query->whereDate('expense_date', '<=', $dateTo);
        }

        $totalAmount = (float) (clone $query)->sum('amount');
        $totalCount = (int) (clone $query)->count();
        $byCategory = (clone $query)
            ->selectRaw('expense_category_id, SUM(amount) as total_amount, COUNT(*) as total_count')
            ->groupBy('expense_category_id')
            ->with('category:id,name')
            ->get();

        return [
            'total_amount' => $totalAmount,
            'total_count' => $totalCount,
            'by_category' => $byCategory,
        ];
    }
}
