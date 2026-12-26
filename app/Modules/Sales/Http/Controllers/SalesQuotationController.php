<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Schemes\Services\SchemeEvaluatorService;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Modules\Tenant\Services\SequenceGeneratorService;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SalesQuotationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SalesQuotation::query()
            ->with([
                'customer:id,name,customer_type,gstin,state_code',
                'items.product:id,name,sku,base_unit,hsn_code',
                'promotions.product:id,name,sku',
                'promotions.giftItem:id,name,sku',
            ]);

        if ($search = $request->query('search')) {
            $query->where('quotation_number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
        }

        return response()->json([
            'success' => true,
            'data' => [
                'quotations' => $query->latest()->paginate((int) $request->query('per_page', 15)),
            ],
        ]);
    }

    public function store(
        Request $request,
        SequenceGeneratorService $sequence,
        SchemeEvaluatorService $schemeEvaluator,
    ): JsonResponse {
        $tenantId = app(TenantManager::class)->getTenantId();
        $org = app(OrgContextManager::class);
        $companyId = $request->input('company_id') ?? $org->getCompanyId();
        $branchId = $request->input('branch_id') ?? $org->getBranchId();
        $warehouseId = $request->input('warehouse_id') ?? $org->getWarehouseId();

        $validated = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('tenant_id', $tenantId)],
            'quotation_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quotation_date'],
            'notes' => ['nullable', 'string'],
            'apply_schemes' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'items.*.unit_name' => ['nullable', 'string', 'max:50'],
            'items.*.conversion_to_base' => ['nullable', 'numeric', 'gt:0'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.free_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $customer = Customer::query()->where('tenant_id', $tenantId)->findOrFail($validated['customer_id']);
        $companyStateCode = $org->getCompany()?->state_code;
        $isInterState = $companyStateCode && $customer->state_code && $companyStateCode !== $customer->state_code;

        $productIds = collect($validated['items'])->pluck('product_id')->unique()->all();
        $products = Product::query()->where('tenant_id', $tenantId)->whereIn('id', $productIds)->get()->keyBy('id');

        foreach ($validated['items'] as $item) {
            $product = $products->get($item['product_id']);
            if ($product && ($product->is_not_for_sale || $product->product_classification === 'sample_pack')) {
                return response()->json([
                    'success' => false,
                    'message' => "Product '{$product->name}' is marked Not For Sale (Sample Pack) and cannot be billed as a paid item.",
                    'error_code' => 'SAMPLE_NOT_FOR_SALE',
                ], 422);
            }
        }

        $quotation = DB::transaction(function () use (
            $validated,
            $tenantId,
            $companyId,
            $branchId,
            $warehouseId,
            $customer,
            $isInterState,
            $products,
            $sequence,
            $schemeEvaluator,
            $request,
        ): SalesQuotation {
            $quoteNumber = $companyId
                ? $sequence->nextNumber($tenantId, $companyId, 'sales_quotation', 'QTN', $branchId)
                : 'QTN-'.now()->format('YmdHis');

            $subtotal = 0.0;
            $discountTotal = 0.0;
            $taxableTotal = 0.0;
            $cgstTotal = 0.0;
            $sgstTotal = 0.0;
            $igstTotal = 0.0;
            $linePayloads = [];
            $schemeCart = [];

            foreach ($validated['items'] as $line) {
                $product = $products->get($line['product_id']);
                $qty = (float) $line['quantity'];
                $unitPrice = (float) $line['unit_price'];
                $discPct = (float) ($line['discount_percent'] ?? 0);
                $gstRate = (float) ($product->gst_rate ?? 12.00);

                $lineGross = round($qty * $unitPrice, 2);
                $lineDiscount = round($lineGross * ($discPct / 100), 2);
                $lineTaxable = round($lineGross - $lineDiscount, 2);
                $lineTax = round($lineTaxable * ($gstRate / 100), 2);

                $cgst = $isInterState ? 0.0 : round($lineTax / 2, 2);
                $sgst = $isInterState ? 0.0 : round($lineTax - $cgst, 2);
                $igst = $isInterState ? $lineTax : 0.0;
                $lineTotal = round($lineTaxable + $cgst + $sgst + $igst, 2);

                $subtotal += $lineGross;
                $discountTotal += $lineDiscount;
                $taxableTotal += $lineTaxable;
                $cgstTotal += $cgst;
                $sgstTotal += $sgst;
                $igstTotal += $igst;

                $linePayloads[] = [
                    'product_id' => $product->id,
                    'unit_name' => $line['unit_name'] ?? ($product->base_unit ?? 'Unit'),
                    'conversion_to_base' => (float) ($line['conversion_to_base'] ?? 1),
                    'quantity' => $qty,
                    'free_quantity' => (float) ($line['free_quantity'] ?? 0),
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discPct,
                    'discount_amount' => $lineDiscount,
                    'gst_rate' => $gstRate,
                    'taxable_amount' => $lineTaxable,
                    'cgst_amount' => $cgst,
                    'sgst_amount' => $sgst,
                    'igst_amount' => $igst,
                    'total_amount' => $lineTotal,
                ];

                $schemeCart[] = [
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'line_total' => $lineTaxable,
                ];
            }

            $quotation = SalesQuotation::create([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'customer_id' => $customer->id,
                'quotation_number' => $quoteNumber,
                'quotation_date' => $validated['quotation_date'],
                'valid_until' => $validated['valid_until'] ?? null,
                'place_of_supply_state_code' => $customer->state_code,
                'subtotal' => round($subtotal, 2),
                'discount_amount' => round($discountTotal, 2),
                'taxable_amount' => round($taxableTotal, 2),
                'cgst_amount' => round($cgstTotal, 2),
                'sgst_amount' => round($sgstTotal, 2),
                'igst_amount' => round($igstTotal, 2),
                'grand_total' => round($taxableTotal + $cgstTotal + $sgstTotal + $igstTotal, 2),
                'status' => 'draft',
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user('api')->id,
            ]);

            foreach ($linePayloads as $lp) {
                $quotation->items()->create($lp);
            }

            if ($request->boolean('apply_schemes', true)) {
                $rewards = $schemeEvaluator->evaluate($tenantId, $schemeCart, $validated['quotation_date']);
                foreach ($rewards as $reward) {
                    $quotation->promotions()->create([
                        'scheme_id' => $reward['scheme_id'],
                        'reward_type' => $reward['reward_type'],
                        'product_id' => $reward['product_id'],
                        'gift_item_id' => $reward['gift_item_id'],
                        'quantity' => $reward['quantity'],
                        'discount_amount' => $reward['discount_amount'],
                        'description' => $reward['scheme_name'],
                    ]);
                }
            }

            return $quotation;
        });

        return response()->json([
            'success' => true,
            'message' => 'Sales quotation created successfully.',
            'data' => [
                'quotation' => $quotation->load([
                    'customer:id,name,customer_type,gstin,state_code',
                    'items.product:id,name,sku,base_unit,hsn_code',
                    'promotions.product:id,name,sku',
                    'promotions.giftItem:id,name,sku',
                ]),
            ],
        ], 201);
    }
}
