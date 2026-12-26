<?php

namespace Tests\Feature\Api;

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Passport;
use Tests\TestCase;

class MultiTenantBaseApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_and_read_only_their_own_tenant_catalog_data(): void
    {
        $tenantA = Tenant::create([
            'name' => 'Clinic Alpha',
            'slug' => 'clinic-alpha',
            'plan' => 'pro',
            'status' => 'active',
        ]);

        $tenantB = Tenant::create([
            'name' => 'Retail Beta',
            'slug' => 'retail-beta',
            'plan' => 'starter',
            'status' => 'active',
        ]);

        $userA = User::create([
            'tenant_id' => $tenantA->id,
            'name' => 'User A',
            'email' => 'usera@example.com',
            'password' => Hash::make('password123'),
        ]);

        $userB = User::create([
            'tenant_id' => $tenantB->id,
            'name' => 'User B',
            'email' => 'userb@example.com',
            'password' => Hash::make('password123'),
        ]);

        // Seed scoped records for Tenant A & Tenant B
        $catA = Category::create(['tenant_id' => $tenantA->id, 'name' => 'Alpha Cat', 'slug' => 'alpha-cat']);
        $brandA = Brand::create(['tenant_id' => $tenantA->id, 'name' => 'Alpha Brand', 'slug' => 'alpha-brand']);
        Product::create([
            'tenant_id' => $tenantA->id,
            'category_id' => $catA->id,
            'brand_id' => $brandA->id,
            'name' => 'Alpha Service Item',
            'sku' => 'A-01',
            'price' => 100.00,
            'stock' => 10,
            'status' => 'active',
        ]);

        $catB = Category::create(['tenant_id' => $tenantB->id, 'name' => 'Beta Cat', 'slug' => 'beta-cat']);
        $brandB = Brand::create(['tenant_id' => $tenantB->id, 'name' => 'Beta Brand', 'slug' => 'beta-brand']);
        Product::create([
            'tenant_id' => $tenantB->id,
            'category_id' => $catB->id,
            'brand_id' => $brandB->id,
            'name' => 'Beta Product Item',
            'sku' => 'B-01',
            'price' => 200.00,
            'stock' => 20,
            'status' => 'active',
        ]);

        // Authenticate as User A and even try spoofing X-Tenant-ID to Tenant B
        Passport::actingAs($userA, [], 'api');

        $response = $this->withHeaders(['X-Tenant-ID' => 'retail-beta'])
            ->getJson('/api/products');

        $response->assertOk()
            ->assertJsonPath('tenant.id', $tenantA->id)
            ->assertJsonCount(1, 'data.products.data')
            ->assertJsonPath('data.products.data.0.name', 'Alpha Service Item');

        // Verify Tenant B user sees only Tenant B data
        Passport::actingAs($userB, [], 'api');

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('tenant.id', $tenantB->id)
            ->assertJsonCount(1, 'data.products.data')
            ->assertJsonPath('data.products.data.0.name', 'Beta Product Item');
    }

    public function test_admin_api_guard_can_manage_tenants(): void
    {
        $admin = Admin::create([
            'name' => 'API Super Admin',
            'email' => 'api.admin@example.com',
            'password' => Hash::make('password123'),
            'role' => 'Super Admin',
            'status' => 'active',
        ]);

        Passport::actingAs($admin, [], 'admin-api');

        $this->postJson('/api/admin/tenants', [
            'name' => 'New Clinic App',
            'user_name' => 'Clinic Owner',
            'user_email' => 'owner@newclinic.test',
            'user_password' => 'password123',
        ])->assertCreated()
            ->assertJsonPath('data.tenant.name', 'New Clinic App');

        $this->getJson('/api/admin/tenants')
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
