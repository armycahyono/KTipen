<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'recipient_id')) {
                $table->unsignedBigInteger('recipient_id')->nullable()->after('customer_id')->index();
                $table->foreign('recipient_id')
                    ->references('id')
                    ->on('customer_recipients')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('sales', 'recipient_name')) {
                $table->string('recipient_name', 150)->nullable()->after('recipient_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'recipient_id')) {
                $table->dropForeign(['recipient_id']);
                $table->dropColumn('recipient_id');
            }
            if (Schema::hasColumn('sales', 'recipient_name')) {
                $table->dropColumn('recipient_name');
            }
        });
    }
};
