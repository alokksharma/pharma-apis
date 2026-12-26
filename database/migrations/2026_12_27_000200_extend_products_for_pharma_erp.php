<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 50)->nullable();
            $table->string('country', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'name']);
        });

        Schema::create('product_compositions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('salt_name');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'salt_name']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('tenant_id')->constrained('companies')->nullOnDelete();
            $table->foreignId('manufacturer_id')->nullable()->after('brand_id')->constrained('manufacturers')->nullOnDelete();
            $table->string('product_code', 100)->nullable()->after('sku');
            $table->string('generic_name')->nullable()->after('name');
            $table->string('barcode', 100)->nullable()->after('product_code');
            $table->string('hsn_code', 20)->nullable()->after('barcode');
            $table->decimal('gst_rate', 6, 2)->default(12.00)->after('hsn_code');
            $table->string('dosage_form', 80)->nullable()->after('gst_rate');
            $table->string('pack_size', 80)->nullable()->after('dosage_form');
            $table->string('base_unit', 50)->default('Unit')->after('pack_size');
            $table->string('strength', 80)->nullable()->after('base_unit');
            $table->string('prescription_type', 40)->default('OTC')->after('strength');
            $table->string('product_classification', 40)->default('commercial')->after('prescription_type');
            $table->string('storage_condition', 80)->nullable()->after('product_classification');
            $table->boolean('is_not_for_sale')->default(false)->after('storage_condition');
            $table->decimal('min_stock', 14, 2)->default(0)->after('stock');
            $table->decimal('max_stock', 14, 2)->default(0)->after('min_stock');
            $table->decimal('reorder_level', 14, 2)->default(0)->after('max_stock');
            $table->decimal('max_discount_percent', 5, 2)->default(100)->after('reorder_level');

            $table->index(['tenant_id', 'company_id', 'product_classification'], 'idx_products_tenant_company_class');
            $table->index(['tenant_id', 'hsn_code']);
        });

        Schema::create('product_packaging', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('unit_name', 50);
            $table->decimal('conversion_to_base', 14, 4);
            $table->boolean('is_base_unit')->default(false);
            $table->boolean('is_purchase_unit')->default(false);
            $table->boolean('is_sales_unit')->default(false);
            $table->string('barcode', 100)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'unit_name']);
        });

        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('barcode', 100);
            $table->string('unit_name', 50)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'barcode']);
        });

        Schema::create('product_composition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('composition_id')->constrained('product_compositions')->cascadeOnDelete();
            $table->string('strength', 80)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'composition_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_composition_items');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('product_packaging');

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('idx_products_tenant_company_class');
            $table->dropIndex(['tenant_id', 'hsn_code']);
            $table->dropConstrainedForeignId('manufacturer_id');
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn([
                'product_code',
                'generic_name',
                'barcode',
                'hsn_code',
                'gst_rate',
                'dosage_form',
                'pack_size',
                'base_unit',
                'strength',
                'prescription_type',
                'product_classification',
                'storage_condition',
                'is_not_for_sale',
                'min_stock',
                'max_stock',
                'reorder_level',
                'max_discount_percent',
            ]);
        });

        Schema::dropIfExists('product_compositions');
        Schema::dropIfExists('manufacturers');
    }
};
