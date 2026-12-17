<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('platform_finance_accounts')) {
            Schema::table('platform_finance_accounts', function (Blueprint $table) {
                if (!Schema::hasColumn('platform_finance_accounts', 'bank_name')) {
                    $table->string('bank_name', 60)->nullable()->after('account_type');
                }
                if (!Schema::hasColumn('platform_finance_accounts', 'is_billing_channel')) {
                    $table->boolean('is_billing_channel')->default(false)->after('is_active');
                }
            });

            DB::table('platform_finance_accounts')
                ->where('code', 'BANK-BCA')
                ->update(['bank_name' => 'BCA', 'is_billing_channel' => true]);

            DB::table('platform_finance_accounts')
                ->where('code', 'BANK-MANDIRI')
                ->update(['bank_name' => 'Mandiri', 'is_billing_channel' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('platform_finance_accounts')) {
            Schema::table('platform_finance_accounts', function (Blueprint $table) {
                if (Schema::hasColumn('platform_finance_accounts', 'is_billing_channel')) {
                    $table->dropColumn('is_billing_channel');
                }
                if (Schema::hasColumn('platform_finance_accounts', 'bank_name')) {
                    $table->dropColumn('bank_name');
                }
            });
        }
    }
};
