<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        $schema = Schema::connection('operational');

        if ($schema->hasTable('product_categories')) {
            $schema->table('product_categories', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('product_categories', 'description')) {
                    $table->string('description', 255)->nullable()->after('slug');
                }
                if (!$schema->hasColumn('product_categories', 'sort_order')) {
                    $table->integer('sort_order')->default(0)->after('description');
                }
                $table->index(['tenant_id', 'is_active', 'sort_order'], 'pcat_tenant_active_sort_idx');
            });
        }

        if ($schema->hasTable('products')) {
            $schema->table('products', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('products', 'product_type')) {
                    $table->string('product_type', 24)->default('goods')->after('product_name');
                }
                $table->index(['tenant_id', 'category_id'], 'prod_tenant_cat_idx');
                $table->index(['tenant_id', 'product_type'], 'prod_tenant_type_idx');
            });
        }

        if ($schema->hasTable('product_variants')) {
            $schema->table('product_variants', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('product_variants', 'is_default')) {
                    $table->boolean('is_default')->default(false)->after('variant_name');
                }
                $table->index(['tenant_id', 'product_id', 'is_default'], 'pvar_tenant_prod_def_idx');
            });
        }

        if ($schema->hasTable('product_barcodes')) {
            $schema->table('product_barcodes', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('product_barcodes', 'unit_id')) {
                    $table->foreignId('unit_id')
                        ->nullable()
                        ->after('product_variant_id')
                        ->constrained('units')
                        ->nullOnDelete();
                }
                $table->index(['tenant_id', 'product_variant_id'], 'pbc_tenant_var_idx');
            });
        }

        if (!$schema->hasTable('product_unit_conversions')) {
            $schema->create('product_unit_conversions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
                $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
                $table->decimal('conversion_factor', 15, 6);
                $table->decimal('selling_price', 15, 4)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['tenant_id', 'product_id', 'unit_id'], 'puc_tenant_prod_unit_uq');
                $table->index(['tenant_id', 'product_variant_id'], 'puc_tenant_var_idx');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('operational');

        $schema->dropIfExists('product_unit_conversions');

        if ($schema->hasTable('product_barcodes')) {
            $schema->table('product_barcodes', function (Blueprint $table) use ($schema) {
                $table->dropIndex('pbc_tenant_var_idx');
                if ($schema->hasColumn('product_barcodes', 'unit_id')) {
                    $table->dropForeign(['unit_id']);
                    $table->dropColumn('unit_id');
                }
            });
        }

        if ($schema->hasTable('product_variants')) {
            $schema->table('product_variants', function (Blueprint $table) use ($schema) {
                $table->dropIndex('pvar_tenant_prod_def_idx');
                if ($schema->hasColumn('product_variants', 'is_default')) {
                    $table->dropColumn('is_default');
                }
            });
        }

        if ($schema->hasTable('products')) {
            $schema->table('products', function (Blueprint $table) use ($schema) {
                $table->dropIndex('prod_tenant_cat_idx');
                $table->dropIndex('prod_tenant_type_idx');
                if ($schema->hasColumn('products', 'product_type')) {
                    $table->dropColumn('product_type');
                }
            });
        }

        if ($schema->hasTable('product_categories')) {
            $schema->table('product_categories', function (Blueprint $table) use ($schema) {
                $table->dropIndex('pcat_tenant_active_sort_idx');
                if ($schema->hasColumn('product_categories', 'sort_order')) {
                    $table->dropColumn('sort_order');
                }
                if ($schema->hasColumn('product_categories', 'description')) {
                    $table->dropColumn('description');
                }
            });
        }
    }
};
