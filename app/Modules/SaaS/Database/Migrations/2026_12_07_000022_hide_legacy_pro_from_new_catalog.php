<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscription_plans') && Schema::hasColumn('subscription_plans', 'is_available_for_new')) {
            DB::table('subscription_plans')
                ->where('code', 'PRO')
                ->update([
                    'is_available_for_new' => false,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Non-destruktif; tidak mengembalikan PRO ke katalog publik baru.
    }
};
