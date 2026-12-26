<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('domain')->nullable()->unique();
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('license_no', 100)->nullable();
            $table->string('document_path')->nullable();
            $table->string('plan')->default('free_trial'); // free_trial, starter, pro, enterprise
            $table->timestamp('trial_ends_at')->nullable();
            $table->string('status')->default('active'); // active, suspended, inactive
            $table->timestamps();
        });

        // Add tenant_id to the users table
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('tenant_id')
                ->nullable()
                ->after('id')
                ->constrained('tenants')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });

        Schema::dropIfExists('tenants');
    }
};
