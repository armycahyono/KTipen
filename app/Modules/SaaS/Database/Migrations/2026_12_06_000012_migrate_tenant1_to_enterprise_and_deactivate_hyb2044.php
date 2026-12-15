<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('subscription_plans') || !Schema::hasTable('tenant_subscriptions')) {
            return;
        }

        DB::transaction(function () {
            $now = now();
            $hyb2044 = DB::table('subscription_plans')->where('code', 'HYB2044')->first();
            $enterprise = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->first();

            if (!$hyb2044 || !$enterprise) {
                return;
            }

            // 1. Rekonsiliasi subscription Tenant ID 1 (Toko Salam) dari HYB2044 -> ENTERPRISE
            // Pertahankan start_date, end_date (2027-04-04), billing_cycle, status, dan tanpa membuat invoice/subscription baru.
            $sub = DB::table('tenant_subscriptions')
                ->where('tenant_id', 1)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($sub && (int) $sub->subscription_plan_id === (int) $hyb2044->id) {
                DB::table('tenant_subscriptions')
                    ->where('id', $sub->id)
                    ->update([
                        'subscription_plan_id' => $enterprise->id,
                        'updated_at' => $now,
                    ]);
            }

            // 2. Nonaktifkan HYB2044 (is_active = false) hanya jika tidak ada lagi ketergantungan subscription aktif/historis
            $remainingSubs = DB::table('tenant_subscriptions')
                ->where('subscription_plan_id', $hyb2044->id)
                ->exists();
            $remainingUnpaidInvoices = Schema::hasTable('saas_invoices')
                && DB::table('saas_invoices')
                    ->where('subscription_plan_id', $hyb2044->id)
                    ->where('status', 'unpaid')
                    ->exists();

            if (!$remainingSubs && !$remainingUnpaidInvoices) {
                DB::table('subscription_plans')
                    ->where('id', $hyb2044->id)
                    ->update([
                        'is_active' => false,
                        'updated_at' => $now,
                    ]);
            }
        });
    }

    public function down(): void
    {
        // Non-destructive reconciliation; no rollback needed.
    }
};
