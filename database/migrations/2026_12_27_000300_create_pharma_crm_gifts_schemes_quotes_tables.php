<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('name');
            $table->string('code', 50)->nullable();
            $table->string('customer_type', 40)->default('retailer');
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('state_code', 10)->nullable();
            $table->string('state_name', 100)->nullable();
            $table->string('pincode', 20)->nullable();
            $table->decimal('credit_limit', 15, 2)->default(0);
            $table->unsignedInteger('payment_terms_days')->default(0);
            $table->decimal('outstanding_balance', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'company_id', 'is_active']);
        });

        Schema::create('customer_licences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('licence_type', 50)->default('Form 20B/21B');
            $table->string('licence_number', 100);
            $table->date('issued_date')->nullable();
            $table->date('expiry_date');
            $table->string('verification_status', 30)->default('verified');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'customer_id', 'expiry_date']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('name');
            $table->string('code', 50)->nullable();
            $table->string('supplier_type', 40)->default('distributor');
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('state_code', 10)->nullable();
            $table->string('state_name', 100)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_no', 60)->nullable();
            $table->string('bank_ifsc', 30)->nullable();
            $table->unsignedInteger('payment_terms_days')->default(30);
            $table->decimal('outstanding_payable', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'company_id', 'is_active']);
        });

        Schema::create('supplier_licences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('licence_type', 50)->default('Form 20B/21B');
            $table->string('licence_number', 100);
            $table->date('issued_date')->nullable();
            $table->date('expiry_date');
            $table->string('verification_status', 30)->default('verified');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'supplier_id', 'expiry_date']);
        });

        Schema::create('gift_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('name');
            $table->string('sku', 80);
            $table->string('category', 80)->default('Merchandise');
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->date('validity_date')->nullable();
            $table->unsignedInteger('reorder_level')->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'sku']);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('gift_warehouse_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('gift_item_id')->constrained('gift_items')->cascadeOnDelete();
            $table->decimal('quantity', 14, 2)->default(0);
            $table->decimal('reserved_quantity', 14, 2)->default(0);
            $table->timestamps();

            $table->unique(['warehouse_id', 'gift_item_id']);
        });

        Schema::create('gift_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('gift_item_id')->constrained('gift_items')->cascadeOnDelete();
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->enum('movement_type', ['opening', 'purchase', 'scheme_issue', 'direct_issue', 'return', 'adjustment']);
            $table->decimal('quantity_in', 14, 2)->default(0);
            $table->decimal('quantity_out', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->dateTime('movement_date');
            $table->timestamps();

            $table->index(['tenant_id', 'gift_item_id', 'warehouse_id']);
        });

        Schema::create('schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('name');
            $table->string('code', 60);
            $table->enum('scheme_type', ['free_qty', 'sample_offer', 'gift_offer', 'combo_discount'])->default('free_qty');
            $table->date('starts_at');
            $table->date('ends_at');
            $table->decimal('min_order_qty', 14, 2)->default(0);
            $table->decimal('min_order_value', 15, 2)->default(0);
            $table->decimal('max_free_qty', 14, 2)->nullable();
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_stackable')->default(true);
            $table->decimal('budget_cap', 15, 2)->nullable();
            $table->decimal('budget_used', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active', 'starts_at', 'ends_at'], 'idx_schemes_active_window');
        });

        Schema::create('scheme_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('scheme_id')->constrained('schemes')->cascadeOnDelete();
            $table->foreignId('trigger_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->enum('reward_type', ['free_qty', 'discount_percent', 'discount_flat', 'sample_pack', 'gift_item']);
            $table->foreignId('reward_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('reward_gift_item_id')->nullable()->constrained('gift_items')->nullOnDelete();
            $table->decimal('reward_qty', 14, 2)->default(0);
            $table->decimal('reward_value', 14, 2)->default(0);
            $table->boolean('is_selectable')->default(false);
            $table->timestamps();
        });

        Schema::create('promotional_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->string('issue_number', 60);
            $table->enum('issue_type', ['sample', 'gift']);
            $table->enum('recipient_type', ['customer', 'doctor', 'salesperson'])->default('customer');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('recipient_name');
            $table->date('issue_date');
            $table->text('reason')->nullable();
            $table->string('status', 30)->default('issued');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->unique(['tenant_id', 'issue_number']);
        });

        Schema::create('promotional_issue_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotional_issue_id')->constrained('promotional_issues')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('gift_item_id')->nullable()->constrained('gift_items')->nullOnDelete();
            $table->string('batch_number', 80)->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('quantity', 14, 2);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sales_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers');
            $table->string('quotation_number', 60);
            $table->date('quotation_date');
            $table->date('valid_until')->nullable();
            $table->string('place_of_supply_state_code', 10)->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('taxable_amount', 15, 2)->default(0);
            $table->decimal('cgst_amount', 15, 2)->default(0);
            $table->decimal('sgst_amount', 15, 2)->default(0);
            $table->decimal('igst_amount', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->string('status', 30)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->unique(['tenant_id', 'quotation_number']);
            $table->index(['tenant_id', 'customer_id', 'quotation_date']);
        });

        Schema::create('sales_quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_quotation_id')->constrained('sales_quotations')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->string('unit_name', 50)->default('Unit');
            $table->decimal('conversion_to_base', 14, 4)->default(1);
            $table->decimal('quantity', 14, 2);
            $table->decimal('free_quantity', 14, 2)->default(0);
            $table->decimal('unit_price', 14, 4);
            $table->decimal('discount_percent', 6, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('gst_rate', 6, 2)->default(12);
            $table->decimal('taxable_amount', 15, 2);
            $table->decimal('cgst_amount', 15, 2)->default(0);
            $table->decimal('sgst_amount', 15, 2)->default(0);
            $table->decimal('igst_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->timestamps();
        });

        Schema::create('sales_quotation_promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_quotation_id')->constrained('sales_quotations')->cascadeOnDelete();
            $table->foreignId('scheme_id')->constrained('schemes');
            $table->string('reward_type', 40);
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('gift_item_id')->nullable()->constrained('gift_items')->nullOnDelete();
            $table->decimal('quantity', 14, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quotation_promotions');
        Schema::dropIfExists('sales_quotation_items');
        Schema::dropIfExists('sales_quotations');
        Schema::dropIfExists('promotional_issue_items');
        Schema::dropIfExists('promotional_issues');
        Schema::dropIfExists('scheme_rewards');
        Schema::dropIfExists('schemes');
        Schema::dropIfExists('gift_movements');
        Schema::dropIfExists('gift_warehouse_stocks');
        Schema::dropIfExists('gift_items');
        Schema::dropIfExists('supplier_licences');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customer_licences');
        Schema::dropIfExists('customers');
    }
};
