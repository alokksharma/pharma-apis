<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Passport;
use Tests\TestCase;

class PharmaErpPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantWithUser(string $slug, string $email): array
    {
        $tenant = Tenant::create([
            'name' => ucfirst($slug).' Pharma',
            'slug' => $slug,
            'plan' => 'pro',
            'status' => 'active',
        ]);

        $user = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Admin '.$slug,
            'email' => $email,
            'password' => Hash::make('password123'),
        ]);

        return [$tenant, $user];
    }

    public function test_org_hierarchy_and_cross_tenant_company_header_isolation(): void
    {
        [$tenantA, $userA] = $this->createTenantWithUser('alpha-dist', 'alpha@pharma.test');
        [$tenantB, $userB] = $this->createTenantWithUser('beta-dist', 'beta@pharma.test');

        Passport::actingAs($userA, [], 'api');

        $companyRes = $this->postJson('/api/companies', [
            'name' => 'Alpha Medicos Pvt Ltd',
            'code' => 'ALP-01',
            'gstin' => '27AABCU9603R1ZM',
            'state_code' => '27',
            'state_name' => 'Maharashtra',
        ])->assertCreated();

        $companyId = $companyRes->json('data.company.id');

        $branchRes = $this->postJson('/api/branches', [
            'company_id' => $companyId,
            'name' => 'Mumbai Central Branch',
            'code' => 'MUM-01',
            'state_code' => '27',
        ])->assertCreated();

        $branchId = $branchRes->json('data.branch.id');

        $this->postJson('/api/warehouses', [
            'branch_id' => $branchId,
            'name' => 'Cold Chain Depot',
            'code' => 'WH-COLD',
            'storage_type' => 'cold_chain',
            'is_default' => true,
        ])->assertCreated()
            ->assertJsonPath('data.warehouse.company_id', $companyId);

        // Tenant B user attempting to spoof Tenant A's X-Company-Id must receive 403
        Passport::actingAs($userB, [], 'api');
        $this->withHeaders(['X-Company-Id' => (string) $companyId])
            ->getJson('/api/tenant/info')
            ->assertForbidden();
    }

    public function test_pharma_product_packaging_salts_duplicate_sku_and_sample_sale_block(): void
    {
        [, $userA] = $this->createTenantWithUser('alpha-cat', 'cat-a@pharma.test');
        [, $userB] = $this->createTenantWithUser('beta-cat', 'cat-b@pharma.test');

        Passport::actingAs($userA, [], 'api');

        // Create commercial product with structured packaging, barcodes & salt composition
        $this->postJson('/api/products', [
            'name' => 'Paracetamol 500mg',
            'generic_name' => 'Paracetamol',
            'sku' => 'PARA-500',
            'hsn_code' => '30049099',
            'gst_rate' => 12,
            'base_unit' => 'Tablet',
            'prescription_type' => 'OTC',
            'product_classification' => 'commercial',
            'price' => 25.00,
            'packaging' => [
                ['unit_name' => 'Tablet', 'conversion_to_base' => 1, 'is_base_unit' => true],
                ['unit_name' => 'Strip', 'conversion_to_base' => 10, 'is_sales_unit' => true],
                ['unit_name' => 'Box', 'conversion_to_base' => 100, 'is_purchase_unit' => true],
            ],
            'barcodes' => [
                ['barcode' => '8901112223334', 'unit_name' => 'Strip', 'is_primary' => true],
            ],
            'compositions' => [
                ['salt_name' => 'Acetaminophen', 'strength' => '500mg'],
            ],
        ])->assertCreated()
            ->assertJsonCount(3, 'data.product.packaging')
            ->assertJsonCount(1, 'data.product.barcodes');

        // Search by salt composition works
        $this->getJson('/api/products?search=Acetaminophen')
            ->assertOk()
            ->assertJsonCount(1, 'data.products.data');

        // Duplicate SKU in same tenant rejected
        $this->postJson('/api/products', [
            'name' => 'Duplicate SKU Item',
            'sku' => 'PARA-500',
            'price' => 10,
        ])->assertStatus(422);

        // Same SKU allowed in Tenant B
        Passport::actingAs($userB, [], 'api');
        $this->postJson('/api/products', [
            'name' => 'Beta Paracetamol',
            'sku' => 'PARA-500',
            'price' => 20,
        ])->assertCreated();
    }

    public function test_quotation_gst_sample_and_gift_offer_evaluation_and_gift_ledger(): void
    {
        [, $user] = $this->createTenantWithUser('promo-dist', 'promo@pharma.test');
        Passport::actingAs($user, [], 'api');

        $company = $this->postJson('/api/companies', [
            'name' => 'Promo Pharma',
            'code' => 'PRM-1',
            'state_code' => '27',
        ])->assertCreated()->json('data.company');

        $branch = $this->postJson('/api/branches', [
            'company_id' => $company['id'],
            'name' => 'HQ Branch',
            'code' => 'BR-1',
            'state_code' => '27',
        ])->assertCreated()->json('data.branch');

        $warehouse = $this->postJson('/api/warehouses', [
            'branch_id' => $branch['id'],
            'name' => 'Main Warehouse',
            'code' => 'WH-1',
            'is_default' => true,
        ])->assertCreated()->json('data.warehouse');

        $headers = [
            'X-Company-Id' => (string) $company['id'],
            'X-Branch-Id' => (string) $branch['id'],
            'X-Warehouse-Id' => (string) $warehouse['id'],
        ];

        $commercialProduct = $this->withHeaders($headers)->postJson('/api/products', [
            'name' => 'Azithromycin 500mg Box',
            'sku' => 'AZI-500',
            'gst_rate' => 12,
            'price' => 100.00,
            'product_classification' => 'commercial',
        ])->assertCreated()->json('data.product');

        $sampleProduct = $this->withHeaders($headers)->postJson('/api/products', [
            'name' => 'New Launch Sample Pack',
            'sku' => 'SMP-NEW-01',
            'gst_rate' => 0,
            'price' => 0,
            'product_classification' => 'sample_pack',
        ])->assertCreated()->json('data.product');

        $gift = $this->withHeaders($headers)->postJson('/api/gifts', [
            'name' => 'Branded BP Monitor',
            'sku' => 'GFT-BP-01',
            'unit_cost' => 1200,
            'initial_warehouse_id' => $warehouse['id'],
            'initial_quantity' => 5,
        ])->assertCreated()->json('data.gift');

        // Create Scheme attaching Sample Pack + Promotional Gift when order qty >= 10
        $this->withHeaders($headers)->postJson('/api/schemes', [
            'name' => 'Launch Sample + BP Monitor Offer',
            'code' => 'OFFER-SMP-GFT',
            'scheme_type' => 'sample_offer',
            'starts_at' => now()->subDay()->toDateString(),
            'ends_at' => now()->addDays(30)->toDateString(),
            'min_order_qty' => 10,
            'rewards' => [
                [
                    'trigger_product_id' => $commercialProduct['id'],
                    'reward_type' => 'sample_pack',
                    'reward_product_id' => $sampleProduct['id'],
                    'reward_qty' => 2,
                ],
                [
                    'trigger_product_id' => $commercialProduct['id'],
                    'reward_type' => 'gift_item',
                    'reward_gift_item_id' => $gift['id'],
                    'reward_qty' => 1,
                ],
            ],
        ])->assertCreated();

        // Intra-state customer (State 27 -> CGST + SGST)
        $customer = $this->withHeaders($headers)->postJson('/api/customers', [
            'name' => 'City Care Pharmacy',
            'customer_type' => 'retailer',
            'state_code' => '27',
            'licence_number' => 'MH-20B-1234',
        ])->assertCreated()->json('data.customer');

        // Sample pack cannot be billed as paid item on quotation
        $this->withHeaders($headers)->postJson('/api/sales/quotations', [
            'customer_id' => $customer['id'],
            'quotation_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $sampleProduct['id'], 'quantity' => 1, 'unit_price' => 50],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'SAMPLE_NOT_FOR_SALE');

        // Valid quotation auto-calculates CGST+SGST and attaches Sample + Gift offers
        $quoteRes = $this->withHeaders($headers)->postJson('/api/sales/quotations', [
            'customer_id' => $customer['id'],
            'quotation_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $commercialProduct['id'], 'quantity' => 10, 'unit_price' => 100],
            ],
        ])->assertCreated();

        $quoteRes->assertJsonPath('data.quotation.taxable_amount', '1000.00')
            ->assertJsonPath('data.quotation.cgst_amount', '60.00')
            ->assertJsonPath('data.quotation.sgst_amount', '60.00')
            ->assertJsonPath('data.quotation.igst_amount', '0.00')
            ->assertJsonPath('data.quotation.grand_total', '1120.00')
            ->assertJsonCount(2, 'data.quotation.promotions');

        // Direct gift issue decrements warehouse gift stock; exceeding stock fails cleanly
        $this->withHeaders($headers)->postJson('/api/promotional-issues', [
            'warehouse_id' => $warehouse['id'],
            'issue_type' => 'gift',
            'recipient_type' => 'doctor',
            'recipient_name' => 'Dr. Sharma',
            'issue_date' => now()->toDateString(),
            'items' => [
                ['gift_item_id' => $gift['id'], 'quantity' => 3],
            ],
        ])->assertCreated();

        $this->withHeaders($headers)->postJson('/api/promotional-issues', [
            'warehouse_id' => $warehouse['id'],
            'issue_type' => 'gift',
            'recipient_type' => 'doctor',
            'recipient_name' => 'Dr. Verma',
            'issue_date' => now()->toDateString(),
            'items' => [
                ['gift_item_id' => $gift['id'], 'quantity' => 4], // Only 2 left
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'INSUFFICIENT_GIFT_STOCK');
    }

    public function test_excel_csv_bulk_import_dry_run_commit_and_tenant_scoped_export(): void
    {
        [$tenantA, $userA] = $this->createTenantWithUser('imp-a', 'impa@pharma.test');
        [$tenantB] = $this->createTenantWithUser('imp-b', 'impb@pharma.test');

        Product::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Secret Tenant B Drug',
            'sku' => 'SEC-B-1',
            'price' => 50,
            'status' => 'active',
        ]);

        Passport::actingAs($userA, [], 'api');

        $this->get('/api/products/import-template')->assertOk();

        $csvContent = implode("\n", [
            'name,generic_name,sku,product_code,barcode,category,brand,manufacturer,hsn_code,gst_rate,dosage_form,pack_size,base_unit,strength,prescription_type,product_classification,price,min_stock,reorder_level,status',
            'Amoxicillin 500mg,Amoxicillin,AMOX-500,P100,890001,Capsules,Mox,Sun Pharma,300410,12,Capsule,10 Caps,Strip,500mg,Schedule H,commercial,85.00,50,100,active',
            'Dup Row,Amoxicillin,AMOX-500,P101,890002,Capsules,Mox,Sun Pharma,300410,12,Capsule,10 Caps,Strip,500mg,Schedule H,commercial,85.00,50,100,active',
        ]);

        $file = UploadedFile::fake()->createWithContent('products.csv', $csvContent);

        // Dry run catches duplicate SKU inside file
        $this->postJson('/api/products/import', [
            'file' => $file,
            'dry_run' => true,
        ])->assertOk()
            ->assertJsonPath('data.valid_count', 1)
            ->assertJsonPath('data.error_count', 1)
            ->assertJsonPath('data.imported_count', 0);

        // Commit imports valid row
        $file2 = UploadedFile::fake()->createWithContent('products.csv', $csvContent);
        $this->postJson('/api/products/import', [
            'file' => $file2,
            'dry_run' => false,
        ])->assertOk()
            ->assertJsonPath('data.imported_count', 1);

        $this->assertDatabaseHas('products', [
            'tenant_id' => $tenantA->id,
            'sku' => 'AMOX-500',
        ]);

        // Export contains Tenant A product and never Tenant B product
        $exportResponse = $this->get('/api/products/export')->assertOk();
        $csvOutput = $exportResponse->streamedContent();
        $this->assertStringContainsString('Amoxicillin 500mg', $csvOutput);
        $this->assertStringNotContainsString('Secret Tenant B Drug', $csvOutput);
    }
}
