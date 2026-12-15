<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_service_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->enum('service_type', [
                'whatsapp_gateway',
                'smtp_email',
                'sms_gateway',
                'courier_aggregator',
                'payment_gateway',
                'accounting_external'
            ]);
            $table->string('provider_name', 100);
            $table->text('credential_payload_encrypted');
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'service_type'], 'uq_ext_cred_tenant_service');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_service_credentials');
    }
};