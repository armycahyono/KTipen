<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('platform_finance_accounts')) {
            Schema::create('platform_finance_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name', 120);
                $table->string('account_type', 30)->default('bank'); // bank, ewallet, gateway, cash
                $table->string('account_number', 60)->nullable();
                $table->string('account_holder', 120)->nullable();
                $table->decimal('opening_balance', 15, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('platform_finance_transactions')) {
            Schema::create('platform_finance_transactions', function (Blueprint $table) {
                $table->id();
                $table->string('tx_number', 50)->unique();
                $table->unsignedBigInteger('account_id')->index();
                $table->unsignedBigInteger('to_account_id')->nullable()->index();
                $table->string('tx_type', 20)->index(); // income, expense, transfer
                $table->string('category', 80)->index();
                $table->decimal('amount', 15, 2);
                $table->date('tx_date')->index();
                $table->string('description', 500);
                $table->string('reference_number', 120)->nullable();
                $table->unsignedBigInteger('saas_invoice_id')->nullable()->unique();
                $table->string('proof_path', 255)->nullable();
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_finance_transactions');
        Schema::dropIfExists('platform_finance_accounts');
    }
};
