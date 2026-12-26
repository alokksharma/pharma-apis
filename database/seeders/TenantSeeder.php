<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TenantSeeder extends Seeder
{
    /**
     * Run the database seeds to demonstrate multi-tenancy across independent organizations.
     */
    public function run(): void
    {
        $tenantManager = app(TenantManager::class);

        // ==========================================
        // 1. Tenant A: Alpha Organization
        // ==========================================
        $tenantA = Tenant::firstOrCreate(
            ['slug' => 'alpha'],
            [
                'name' => 'Alpha Organization',
                'domain' => 'alpha.localhost',
                'email' => 'contact@alpha.example.com',
                'phone' => '+1-555-0101',
                'license_no' => 'REG-ALPHA-001',
                'plan' => 'enterprise',
                'status' => 'active',
            ]
        );

        User::firstOrCreate(
            ['email' => 'alpha.admin@example.com'],
            [
                'tenant_id' => $tenantA->id,
                'name' => 'Alpha Admin',
                'password' => Hash::make('password123'),
            ]
        );

        $tenantManager->setTenant($tenantA);

        $catAlphaEquip = Category::firstOrCreate(
            ['name' => 'General Equipment', 'tenant_id' => $tenantA->id],
            ['slug' => 'general-equipment', 'status' => 'active']
        );
        $brandAlpha = Brand::firstOrCreate(
            ['name' => 'Alpha Pro', 'tenant_id' => $tenantA->id],
            ['slug' => 'alpha-pro', 'status' => 'active']
        );

        Product::firstOrCreate(
            ['sku' => 'ALP-ITEM-01', 'tenant_id' => $tenantA->id],
            [
                'category_id' => $catAlphaEquip->id,
                'brand_id' => $brandAlpha->id,
                'name' => 'Standard Workstation Unit',
                'price' => 450.00,
                'stock' => 25,
                'description' => 'Sample scoped product for Alpha Organization',
                'status' => 'active',
            ]
        );
        Product::firstOrCreate(
            ['sku' => 'ALP-ITEM-02', 'tenant_id' => $tenantA->id],
            [
                'category_id' => $catAlphaEquip->id,
                'brand_id' => $brandAlpha->id,
                'name' => 'Modular Storage Rack',
                'price' => 120.00,
                'stock' => 60,
                'description' => 'Sample storage item for Alpha Organization',
                'status' => 'active',
            ]
        );

        // ==========================================
        // 2. Tenant B: Beta Workspace
        // ==========================================
        $tenantB = Tenant::firstOrCreate(
            ['slug' => 'beta'],
            [
                'name' => 'Beta Workspace',
                'domain' => 'beta.localhost',
                'email' => 'contact@beta.example.com',
                'phone' => '+1-555-0202',
                'license_no' => 'REG-BETA-002',
                'plan' => 'pro',
                'status' => 'active',
            ]
        );

        User::firstOrCreate(
            ['email' => 'beta.admin@example.com'],
            [
                'tenant_id' => $tenantB->id,
                'name' => 'Beta Manager',
                'password' => Hash::make('password123'),
            ]
        );

        $tenantManager->setTenant($tenantB);

        $catBetaDevices = Category::firstOrCreate(
            ['name' => 'Smart Devices', 'tenant_id' => $tenantB->id],
            ['slug' => 'smart-devices', 'status' => 'active']
        );
        $brandBeta = Brand::firstOrCreate(
            ['name' => 'Beta Tech', 'tenant_id' => $tenantB->id],
            ['slug' => 'beta-tech', 'status' => 'active']
        );

        Product::firstOrCreate(
            ['sku' => 'BET-ITEM-01', 'tenant_id' => $tenantB->id],
            [
                'category_id' => $catBetaDevices->id,
                'brand_id' => $brandBeta->id,
                'name' => 'Digital Sensor Kit',
                'price' => 199.99,
                'stock' => 50,
                'description' => 'Sample scoped product for Beta Workspace',
                'status' => 'active',
            ]
        );
        Product::firstOrCreate(
            ['sku' => 'BET-ITEM-02', 'tenant_id' => $tenantB->id],
            [
                'category_id' => $catBetaDevices->id,
                'brand_id' => $brandBeta->id,
                'name' => 'Wireless Terminal',
                'price' => 129.50,
                'stock' => 85,
                'description' => 'Sample terminal item for Beta Workspace',
                'status' => 'active',
            ]
        );

        // Clear tenant context after seeding
        $tenantManager->clear();
    }
}
