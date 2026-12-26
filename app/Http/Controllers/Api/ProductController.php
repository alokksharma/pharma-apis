<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Modules\Product\Models\ProductComposition;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * List products automatically scoped to the active tenant (with pharma filters).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::with([
            'category:id,name',
            'brand:id,name',
            'manufacturer:id,name,code',
            'packaging',
            'barcodes',
            'compositionItems.composition:id,salt_name',
        ]);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('generic_name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('product_code', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")
                    ->orWhere('hsn_code', 'like', "%{$search}%")
                    ->orWhereHas('compositionItems.composition', fn ($cq) => $cq->where('salt_name', 'like', "%{$search}%"))
                    ->orWhereHas('barcodes', fn ($bq) => $bq->where('barcode', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->query('category_id'));
        }

        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->query('brand_id'));
        }

        if ($request->filled('manufacturer_id')) {
            $query->where('manufacturer_id', $request->query('manufacturer_id'));
        }

        if ($request->filled('product_classification')) {
            $query->where('product_classification', $request->query('product_classification'));
        }

        if ($request->filled('prescription_type')) {
            $query->where('prescription_type', $request->query('prescription_type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $products = $query->latest()->paginate((int) $request->query('per_page', 15));
        $tenant = app(TenantManager::class)->getTenant();

        return response()->json([
            'success' => true,
            'tenant' => [
                'id' => $tenant?->id,
                'name' => $tenant?->name,
                'slug' => $tenant?->slug,
            ],
            'data' => [
                'products' => $products,
            ],
        ], 200);
    }

    /**
     * Create a product automatically assigned to the active tenant & company context.
     */
    public function store(Request $request): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();
        $companyId = $request->input('company_id') ?? app(OrgContextManager::class)->getCompanyId();

        $validator = $this->makeValidator($request, $tenantId, $companyId);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $product = DB::transaction(function () use ($request, $tenantId, $companyId): Product {
            $classification = $request->input('product_classification', 'commercial');
            $isNotForSale = $request->boolean('is_not_for_sale', $classification === 'sample_pack');

            $product = Product::create([
                ...$this->extractProductAttributes($request),
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'product_classification' => $classification,
                'is_not_for_sale' => $isNotForSale,
            ]);

            $this->syncRelations($product, $request, $tenantId);

            return $product;
        });

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully for current tenant',
            'data' => [
                'product' => $product->load([
                    'category:id,name',
                    'brand:id,name',
                    'manufacturer:id,name,code',
                    'packaging',
                    'barcodes',
                    'compositionItems.composition:id,salt_name',
                ]),
            ],
        ], 201);
    }

    /**
     * View product details (automatically protected by TenantScope).
     */
    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'product' => $product->load([
                    'category:id,name',
                    'brand:id,name',
                    'manufacturer:id,name,code',
                    'packaging',
                    'barcodes',
                    'compositionItems.composition:id,salt_name',
                ]),
            ],
        ], 200);
    }

    /**
     * Update an existing product.
     */
    public function update(Request $request, Product $product): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();
        $companyId = $request->input('company_id', $product->company_id);

        $validator = $this->makeValidator($request, $tenantId, $companyId, $product->id);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        DB::transaction(function () use ($request, $product, $tenantId): void {
            $attributes = $this->extractProductAttributes($request, true);
            if ($request->has('product_classification') && ! $request->has('is_not_for_sale')) {
                $attributes['is_not_for_sale'] = $request->input('product_classification') === 'sample_pack';
            }

            $product->update($attributes);
            $this->syncRelations($product, $request, $tenantId, true);
        });

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully',
            'data' => [
                'product' => $product->load([
                    'category:id,name',
                    'brand:id,name',
                    'manufacturer:id,name,code',
                    'packaging',
                    'barcodes',
                    'compositionItems.composition:id,salt_name',
                ]),
            ],
        ], 200);
    }

    /**
     * Delete a product.
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully',
        ], 200);
    }

    protected function makeValidator(Request $request, ?int $tenantId, ?int $companyId, ?int $ignoreId = null): \Illuminate\Validation\Validator
    {
        $isUpdate = $ignoreId !== null;
        $skuUniqueRule = Rule::unique('products', 'sku')
            ->where('tenant_id', $tenantId)
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId));

        if ($ignoreId !== null) {
            $skuUniqueRule->ignore($ignoreId);
        }

        return Validator::make($request->all(), [
            'name' => [$isUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:255'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'company_id' => ['nullable', Rule::exists('companies', 'id')->where('tenant_id', $tenantId)],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('tenant_id', $tenantId)],
            'brand_id' => ['nullable', Rule::exists('brands', 'id')->where('tenant_id', $tenantId)],
            'manufacturer_id' => ['nullable', Rule::exists('manufacturers', 'id')->where('tenant_id', $tenantId)],
            'sku' => ['nullable', 'string', 'max:100', $skuUniqueRule],
            'product_code' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'hsn_code' => ['nullable', 'string', 'max:20'],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'dosage_form' => ['nullable', 'string', 'max:80'],
            'pack_size' => ['nullable', 'string', 'max:80'],
            'base_unit' => ['nullable', 'string', 'max:50'],
            'strength' => ['nullable', 'string', 'max:80'],
            'prescription_type' => ['nullable', 'string', 'in:OTC,Schedule H,Schedule H1,Schedule X,Narcotic,Non-Drug'],
            'product_classification' => ['nullable', 'string', 'in:commercial,sample_pack,promotional_gift'],
            'storage_condition' => ['nullable', 'string', 'max:80'],
            'is_not_for_sale' => ['nullable', 'boolean'],
            'price' => [$isUpdate ? 'sometimes' : 'required', 'required', 'numeric', 'min:0'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'max_stock' => ['nullable', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'max_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', 'string', 'in:active,inactive,draft,archived'],
            'packaging' => ['nullable', 'array'],
            'packaging.*.unit_name' => ['required_with:packaging', 'string', 'max:50'],
            'packaging.*.conversion_to_base' => ['required_with:packaging', 'numeric', 'gt:0'],
            'packaging.*.is_base_unit' => ['sometimes', 'boolean'],
            'packaging.*.is_purchase_unit' => ['sometimes', 'boolean'],
            'packaging.*.is_sales_unit' => ['sometimes', 'boolean'],
            'packaging.*.barcode' => ['nullable', 'string', 'max:100'],
            'barcodes' => ['nullable', 'array'],
            'barcodes.*.barcode' => ['required_with:barcodes', 'string', 'max:100'],
            'barcodes.*.unit_name' => ['nullable', 'string', 'max:50'],
            'barcodes.*.is_primary' => ['sometimes', 'boolean'],
            'compositions' => ['nullable', 'array'],
            'compositions.*.salt_name' => ['required_with:compositions', 'string', 'max:255'],
            'compositions.*.strength' => ['nullable', 'string', 'max:80'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractProductAttributes(Request $request, bool $onlyPresent = false): array
    {
        $fields = [
            'company_id',
            'category_id',
            'brand_id',
            'manufacturer_id',
            'name',
            'generic_name',
            'sku',
            'product_code',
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
            'price',
            'stock',
            'min_stock',
            'max_stock',
            'reorder_level',
            'max_discount_percent',
            'description',
            'status',
        ];

        $data = $onlyPresent ? $request->only(array_keys($request->all())) : $request->only($fields);

        return array_intersect_key($data, array_flip($fields));
    }

    protected function syncRelations(Product $product, Request $request, ?int $tenantId, bool $replace = false): void
    {
        if ($request->has('packaging')) {
            if ($replace) {
                $product->packaging()->delete();
            }
            foreach ($request->input('packaging', []) as $pack) {
                $product->packaging()->create([
                    'tenant_id' => $tenantId,
                    'unit_name' => $pack['unit_name'],
                    'conversion_to_base' => $pack['conversion_to_base'],
                    'is_base_unit' => (bool) ($pack['is_base_unit'] ?? false),
                    'is_purchase_unit' => (bool) ($pack['is_purchase_unit'] ?? false),
                    'is_sales_unit' => (bool) ($pack['is_sales_unit'] ?? false),
                    'barcode' => $pack['barcode'] ?? null,
                ]);
            }
        }

        if ($request->has('barcodes')) {
            if ($replace) {
                $product->barcodes()->delete();
            }
            foreach ($request->input('barcodes', []) as $bc) {
                $product->barcodes()->create([
                    'tenant_id' => $tenantId,
                    'barcode' => $bc['barcode'],
                    'unit_name' => $bc['unit_name'] ?? null,
                    'is_primary' => (bool) ($bc['is_primary'] ?? false),
                ]);
            }
        }

        if ($request->has('compositions')) {
            if ($replace) {
                $product->compositionItems()->delete();
            }
            foreach ($request->input('compositions', []) as $comp) {
                $salt = ProductComposition::firstOrCreate([
                    'tenant_id' => $tenantId,
                    'salt_name' => trim($comp['salt_name']),
                ]);
                $product->compositionItems()->create([
                    'tenant_id' => $tenantId,
                    'composition_id' => $salt->id,
                    'strength' => $comp['strength'] ?? null,
                ]);
            }
        }
    }
}
