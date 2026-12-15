<?php

namespace App\Modules\Expense\Application\Services;

use App\Modules\Expense\Domain\Models\Expense;
use App\Modules\Expense\Domain\Models\ExpenseCategory;
use App\Modules\Inventory\Application\Services\StockLedgerService;
use App\Modules\SaaS\Domain\Models\Branch;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KtipenExpenseService
{
    public function __construct(
        protected StockLedgerService $ledger
    ) {}

    public function ensureDefaultCategories(int $tenantId): void
    {
        $hasStandardDefaults = ExpenseCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('code', ['LISTRIK', 'AIR', 'SEWA', 'GAJI'])
            ->exists();
        if ($hasStandardDefaults) {
            return;
        }

        $defaults = [
            ['code' => 'LISTRIK', 'name' => 'Listrik', 'description' => 'Tagihan listrik dan token PLN'],
            ['code' => 'AIR', 'name' => 'Air', 'description' => 'Tagihan air PDAM / air bersih'],
            ['code' => 'INTERNET', 'name' => 'Internet', 'description' => 'Langganan internet & pulsa operasional'],
            ['code' => 'SEWA', 'name' => 'Sewa', 'description' => 'Sewa toko, kios, atau gudang'],
            ['code' => 'TRANSPORTASI', 'name' => 'Transportasi', 'description' => 'BBM, ongkir, dan operasional kurir'],
            ['code' => 'PERLENGKAPAN', 'name' => 'Perlengkapan', 'description' => 'Kantong plastik, kertas struk, ATK'],
            ['code' => 'GAJI', 'name' => 'Gaji', 'description' => 'Gaji dan tunjangan karyawan'],
            ['code' => 'PERAWATAN', 'name' => 'Perawatan', 'description' => 'Servis peralatan & kebersihan'],
            ['code' => 'LAIN_LAIN', 'name' => 'Lain-lain', 'description' => 'Pengeluaran operasional lainnya'],
        ];

        foreach ($defaults as $cat) {
            ExpenseCategory::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenantId, 'code' => $cat['code']],
                [
                    'name' => $cat['name'],
                    'description' => $cat['description'],
                    'is_active' => true,
                ]
            );
        }
    }

    public function listCategories(int $tenantId, array $filters = []): Collection
    {
        $this->ensureDefaultCategories($tenantId);

        $status = (string) ($filters['status'] ?? 'all');
        $query = ExpenseCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->withCount(['expenses' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenantId)])
            ->orderBy('name');

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->get();
    }

    public function createCategory(int $tenantId, array $data, ?int $userId = null): ExpenseCategory
    {
        $code = !empty($data['code'])
            ? strtoupper(trim((string) $data['code']))
            : strtoupper(Str::slug((string) $data['name'], '_'));

        if ($code === '') {
            $code = 'EXP_' . strtoupper(Str::random(5));
        }

        $exists = ExpenseCategory::withoutGlobalScopes()->withTrashed()->where('tenant_id', $tenantId)->where('code', $code)->exists();
        if ($exists) {
            throw ValidationException::withMessages(['code' => ["Kode kategori pengeluaran '{$code}' sudah digunakan."]]);
        }

        $cat = ExpenseCategory::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);

        $this->logAudit($tenantId, null, $userId, 'EXPENSE_CATEGORY_CREATED', 'ExpenseCategory', $cat->id, "Menambahkan kategori pengeluaran {$cat->name}.");

        return $cat;
    }

    public function updateCategory(int $tenantId, int $categoryId, array $data, ?int $userId = null): ExpenseCategory
    {
        $cat = ExpenseCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $categoryId)
            ->firstOrFail();

        $cat->update([
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $cat->name,
            'description' => array_key_exists('description', $data) ? ($data['description'] !== null ? trim((string) $data['description']) : null) : $cat->description,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $cat->is_active,
        ]);

        $this->logAudit($tenantId, null, $userId, 'EXPENSE_CATEGORY_UPDATED', 'ExpenseCategory', $cat->id, "Memperbarui kategori pengeluaran {$cat->name}.");

        return $cat->fresh();
    }

    public function listExpenses(int $tenantId, array $allowedBranchIds, array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $branchId = !empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $categoryId = !empty($filters['expense_category_id']) ? (int) $filters['expense_category_id'] : null;
        $status = (string) ($filters['status'] ?? '');

        $query = Expense::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with([
                'branch:id,code,name',
                'category:id,code,name,is_active',
                'paymentMethod:id,code,name,type,is_cash',
                'creator:id,name',
            ])
            ->orderByDesc('expense_date')
            ->orderByDesc('id');

        if (empty($allowedBranchIds)) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('branch_id', $allowedBranchIds);
        }

        if ($branchId !== null) {
            if (!in_array($branchId, $allowedBranchIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke cabang ini.');
            }
            $query->where('branch_id', $branchId);
        }

        if ($categoryId !== null) {
            $query->where('expense_category_id', $categoryId);
        }

        if (in_array($status, ['recorded', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('expense_number', 'like', "%{$escaped}%")
                    ->orWhere('description', 'like', "%{$escaped}%")
                    ->orWhere('recipient', 'like', "%{$escaped}%");
            });
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('expense_date', '>=', (string) $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate('expense_date', '<=', (string) $filters['date_to']);
        }

        return $query->paginate($perPage);
    }

    public function showExpense(int $tenantId, int $expenseId, array $allowedBranchIds): Expense
    {
        $expense = Expense::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $expenseId)
            ->with([
                'branch:id,code,name',
                'category:id,code,name,is_active',
                'paymentMethod:id,code,name,type,is_cash',
                'creator:id,name',
            ])
            ->firstOrFail();

        if (!in_array((int) $expense->branch_id, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang pada pengeluaran ini.');
        }

        return $expense;
    }

    public function createExpense(int $tenantId, int $userId, array $data, array $allowedBranchIds): Expense
    {
        $branchId = (int) $data['branch_id'];
        if (!in_array($branchId, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }

        $branchOk = Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $branchId)->where('status', 'active')->exists();
        if (!$branchOk) {
            throw ValidationException::withMessages(['branch_id' => ['Cabang tidak ditemukan atau nonaktif.']]);
        }

        $category = ExpenseCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $data['expense_category_id'])
            ->first();
        if (!$category || !$category->is_active) {
            throw ValidationException::withMessages(['expense_category_id' => ['Kategori pengeluaran tidak ditemukan atau berstatus nonaktif.']]);
        }

        $amount = $this->ledger->toDecimal($data['amount'] ?? 0, 4);
        if (bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages(['amount' => ['Nominal pengeluaran harus lebih besar dari nol.']]);
        }

        $pmId = !empty($data['payment_method_id']) ? (int) $data['payment_method_id'] : null;
        if ($pmId !== null) {
            $pmOk = PaymentMethod::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $pmId)->where('is_active', true)->exists();
            if (!$pmOk) {
                throw ValidationException::withMessages(['payment_method_id' => ['Metode pembayaran tidak ditemukan atau nonaktif.']]);
            }
        }

        $expense = DB::connection('operational')->transaction(function () use ($tenantId, $userId, $branchId, $category, $amount, $pmId, $data): Expense {
            $number = $this->nextExpenseNumber($tenantId);

            return Expense::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'expense_category_id' => $category->id,
                'expense_number' => $number,
                'expense_date' => $data['expense_date'] ?? now()->toDateString(),
                'amount' => $amount,
                'payment_method_id' => $pmId,
                'recipient' => isset($data['recipient']) ? trim((string) $data['recipient']) : null,
                'description' => trim((string) ($data['description'] ?? $category->name)),
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'status' => 'recorded',
                'created_by_user_id' => $userId,
            ]);
        });

        $this->logAudit($tenantId, $branchId, $userId, 'EXPENSE_CREATED', 'Expense', $expense->id, "Mencatat pengeluaran {$expense->expense_number} ({$category->name}) sebesar {$amount}.");

        return $expense->load(['branch:id,code,name', 'category:id,code,name', 'paymentMethod:id,code,name,type,is_cash', 'creator:id,name']);
    }

    public function updateExpense(int $tenantId, int $expenseId, int $userId, array $data, array $allowedBranchIds): Expense
    {
        $expense = $this->showExpense($tenantId, $expenseId, $allowedBranchIds);

        if ($expense->status !== 'recorded') {
            throw ValidationException::withMessages(['status' => ['Pengeluaran yang sudah dibatalkan tidak dapat diubah.']]);
        }

        if (array_key_exists('amount', $data)) {
            $amount = $this->ledger->toDecimal($data['amount'], 4);
            if (bccomp($amount, '0', 4) <= 0) {
                throw ValidationException::withMessages(['amount' => ['Nominal pengeluaran harus lebih besar dari nol.']]);
            }
        } else {
            $amount = $expense->amount;
        }

        if (array_key_exists('expense_category_id', $data)) {
            $cat = ExpenseCategory::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $data['expense_category_id'])
                ->where('is_active', true)
                ->first();
            if (!$cat) {
                throw ValidationException::withMessages(['expense_category_id' => ['Kategori pengeluaran tidak ditemukan atau nonaktif.']]);
            }
            $catId = $cat->id;
        } else {
            $catId = $expense->expense_category_id;
        }

        $expense->update([
            'expense_category_id' => $catId,
            'expense_date' => $data['expense_date'] ?? $expense->expense_date,
            'amount' => $amount,
            'recipient' => array_key_exists('recipient', $data) ? ($data['recipient'] !== null ? trim((string) $data['recipient']) : null) : $expense->recipient,
            'description' => array_key_exists('description', $data) ? trim((string) $data['description']) : $expense->description,
            'notes' => array_key_exists('notes', $data) ? ($data['notes'] !== null ? trim((string) $data['notes']) : null) : $expense->notes,
        ]);

        $this->logAudit($tenantId, (int) $expense->branch_id, $userId, 'EXPENSE_UPDATED', 'Expense', $expense->id, "Memperbarui pengeluaran {$expense->expense_number}.");

        return $expense->fresh(['branch:id,code,name', 'category:id,code,name', 'paymentMethod:id,code,name,type,is_cash', 'creator:id,name']);
    }

    public function cancelExpense(int $tenantId, int $expenseId, int $userId, string $reason, array $allowedBranchIds): Expense
    {
        $expense = $this->showExpense($tenantId, $expenseId, $allowedBranchIds);

        if ($expense->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => ['Pengeluaran ini sudah dibatalkan sebelumnya.']]);
        }

        $expense->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancelled_by' => $userId,
            'cancel_reason' => trim($reason),
        ]);

        $this->logAudit($tenantId, (int) $expense->branch_id, $userId, 'EXPENSE_CANCELLED', 'Expense', $expense->id, "Membatalkan pengeluaran {$expense->expense_number}. Alasan: {$reason}");

        return $expense->fresh(['branch:id,code,name', 'category:id,code,name', 'paymentMethod:id,code,name,type,is_cash']);
    }

    private function nextExpenseNumber(int $tenantId): string
    {
        $period = now()->format('Ym');
        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', 'expense')
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => 'expense',
                'prefix' => 'EXP',
                'period_key' => $period,
                'last_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $next = 1;
        } else {
            $next = (int) $seq->last_number + 1;
            DB::connection('operational')->table('document_sequences')->where('id', $seq->id)->update(['last_number' => $next, 'updated_at' => now()]);
        }

        return sprintf('EXP-%s-%05d', $period, $next);
    }

    private function logAudit(int $tenantId, ?int $branchId, ?int $userId, string $action, string $subjectType, int $subjectId, string $description): void
    {
        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'module' => 'expense',
            'action' => $action,
            'severity' => 'info',
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
