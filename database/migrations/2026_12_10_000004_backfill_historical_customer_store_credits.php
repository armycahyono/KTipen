<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            !Schema::hasTable('customers')
            || !Schema::hasColumn('customers', 'store_credit_balance')
            || !Schema::hasTable('customer_store_credit_ledgers')
            || !Schema::hasTable('payment_refunds')
            || !Schema::hasTable('sales_returns')
            || !Schema::hasTable('sales')
        ) {
            return;
        }

        DB::transaction(function () {
            $historicalRefunds = DB::table('payment_refunds as pr')
                ->join('sales as s', 's.id', '=', 'pr.sale_id')
                ->leftJoin('sales_returns as sr', function ($join) {
                    $join->on('sr.sale_id', '=', 'pr.sale_id')
                        ->where('sr.tenant_id', '=', DB::raw('pr.tenant_id'));
                })
                ->where('pr.refund_method', 'store_credit')
                ->where('pr.status', 'completed')
                ->where('pr.refund_amount', '>', 0)
                ->whereNotNull('s.customer_id')
                ->select([
                    'pr.id as refund_id',
                    'pr.tenant_id',
                    's.customer_id',
                    'pr.refund_number',
                    'pr.refund_amount as amount',
                    'pr.created_by_user_id',
                ])
                ->distinct()
                ->orderBy('pr.id')
                ->get();

            foreach ($historicalRefunds as $row) {
                $idempotencyKey = "hist_pr_sc_{$row->refund_id}";
                $alreadyBackfilled = DB::table('customer_store_credit_ledgers')
                    ->where('tenant_id', $row->tenant_id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->exists();

                if ($alreadyBackfilled) {
                    continue;
                }

                $customer = DB::table('customers')
                    ->where('tenant_id', $row->tenant_id)
                    ->where('id', $row->customer_id)
                    ->lockForUpdate()
                    ->first();

                if (!$customer) {
                    continue;
                }

                $amt = round((float) $row->amount, 4);
                $balBefore = round((float) ($customer->store_credit_balance ?? 0), 4);
                $balAfter = round($balBefore + $amt, 4);

                DB::table('customers')
                    ->where('id', $customer->id)
                    ->update([
                        'store_credit_balance' => $balAfter,
                        'updated_at' => now(),
                    ]);

                DB::table('customer_store_credit_ledgers')->insert([
                    'tenant_id' => $row->tenant_id,
                    'customer_id' => $customer->id,
                    'transaction_type' => 'credit_from_return',
                    'amount' => $amt,
                    'balance_before' => $balBefore,
                    'balance_after' => $balAfter,
                    'reference_type' => 'payment_refund',
                    'reference_id' => $row->refund_id,
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $row->created_by_user_id,
                    'notes' => "Backfill saldo store credit historis dari refund {$row->refund_number}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Non-destructive backfill: do not delete historical customer store credit balances on rollback
    }
};
