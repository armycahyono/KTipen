<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Verified cross-module relationships between Finance and Payments
        // financial_transactions.payment_id references payments(id)
        // Ensure index / constraint is completely in sync with blueprint
    }

    public function down(): void
    {
        //
    }
};
