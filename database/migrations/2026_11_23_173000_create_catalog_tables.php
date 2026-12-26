<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for generic multi-tenant catalog tables (Categories & Brands)
     * and link them cleanly to products.
     */
    public function up(): void
    {
        // 1. Hierarchical Categories Table
        if (! Schema::hasTable('categories')) {
            Schema::create('categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->text('description')->nullable();
                $table->string('status')->default('active');
                $table->timestamps();

                $table->index(['tenant_id', 'parent_id']);
                $table->index(['name']);
            });
        }

        // 2. Brands Table
        if (! Schema::hasTable('brands')) {
            Schema::create('brands', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->text('description')->nullable();
                $table->string('status')->default('active');
                $table->timestamps();

                $table->index(['tenant_id', 'name']);
            });
        }

        // 3. Link optional category_id & brand_id to products
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'category_id')) {
                    $table->foreignId('category_id')->nullable()->after('tenant_id')->constrained('categories')->nullOnDelete();
                }
                if (! Schema::hasColumn('products', 'brand_id')) {
                    $table->foreignId('brand_id')->nullable()->after('category_id')->constrained('brands')->nullOnDelete();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (Schema::hasColumn('products', 'brand_id')) {
                    $table->dropForeign(['brand_id']);
                    $table->dropColumn('brand_id');
                }
                if (Schema::hasColumn('products', 'category_id')) {
                    $table->dropForeign(['category_id']);
                    $table->dropColumn('category_id');
                }
            });
        }

        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
