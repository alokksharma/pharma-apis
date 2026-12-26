<?php

namespace App\Modules\Schemes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Schemes\Models\GiftMovement;
use App\Modules\Schemes\Models\GiftWarehouseStock;
use App\Modules\Schemes\Models\PromotionalIssue;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Modules\Tenant\Services\SequenceGeneratorService;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PromotionalIssueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PromotionalIssue::query()
            ->with([
                'customer:id,name,customer_type',
                'warehouse:id,name,code',
                'items.product:id,name,sku',
                'items.giftItem:id,name,sku',
            ]);

        if ($request->filled('issue_type')) {
            $query->where('issue_type', $request->query('issue_type'));
        }

        return response()->json([
            'success' => true,
            'data' => [
                'issues' => $query->latest()->paginate((int) $request->query('per_page', 20)),
            ],
        ]);
    }

    public function store(Request $request, SequenceGeneratorService $sequence): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();
        $org = app(OrgContextManager::class);
        $companyId = $request->input('company_id') ?? $org->getCompanyId();
        $branchId = $request->input('branch_id') ?? $org->getBranchId();

        $validated = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
            'issue_type' => ['required', 'in:sample,gift'],
            'recipient_type' => ['required', 'in:customer,doctor,salesperson'],
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('tenant_id', $tenantId)],
            'recipient_name' => ['required', 'string', 'max:255'],
            'issue_date' => ['required', 'date'],
            'reason' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'items.*.gift_item_id' => ['nullable', Rule::exists('gift_items', 'id')->where('tenant_id', $tenantId)],
            'items.*.batch_number' => ['nullable', 'string', 'max:80'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $issue = DB::transaction(function () use ($validated, $tenantId, $companyId, $branchId, $request, $sequence): PromotionalIssue {
                $prefix = $validated['issue_type'] === 'sample' ? 'SMP' : 'GFT';
                $issueNumber = $companyId
                    ? $sequence->nextNumber($tenantId, $companyId, 'promotional_'.$validated['issue_type'], $prefix, $branchId)
                    : $prefix.'-'.now()->format('YmdHis');

                $issue = PromotionalIssue::create([
                    'tenant_id' => $tenantId,
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'warehouse_id' => $validated['warehouse_id'],
                    'issue_number' => $issueNumber,
                    'issue_type' => $validated['issue_type'],
                    'recipient_type' => $validated['recipient_type'],
                    'customer_id' => $validated['customer_id'] ?? null,
                    'recipient_name' => $validated['recipient_name'],
                    'issue_date' => $validated['issue_date'],
                    'reason' => $validated['reason'] ?? null,
                    'status' => 'issued',
                    'created_by' => $request->user('api')->id,
                ]);

                foreach ($validated['items'] as $item) {
                    $issue->items()->create([
                        'product_id' => $item['product_id'] ?? null,
                        'gift_item_id' => $item['gift_item_id'] ?? null,
                        'batch_number' => $item['batch_number'] ?? null,
                        'expiry_date' => $item['expiry_date'] ?? null,
                        'quantity' => $item['quantity'],
                        'unit_cost' => $item['unit_cost'] ?? 0,
                    ]);

                    if ($validated['issue_type'] === 'gift' && ! empty($item['gift_item_id'])) {
                        $stock = GiftWarehouseStock::query()
                            ->where('warehouse_id', $validated['warehouse_id'])
                            ->where('gift_item_id', $item['gift_item_id'])
                            ->lockForUpdate()
                            ->first();

                        $available = $stock ? ((float) $stock->quantity - (float) $stock->reserved_quantity) : 0;
                        if ($available < (float) $item['quantity']) {
                            throw new \RuntimeException('Insufficient promotional gift stock in selected warehouse.');
                        }

                        $stock->decrement('quantity', $item['quantity']);

                        GiftMovement::create([
                            'tenant_id' => $tenantId,
                            'company_id' => $companyId,
                            'warehouse_id' => $validated['warehouse_id'],
                            'gift_item_id' => $item['gift_item_id'],
                            'reference_type' => 'promotional_issue',
                            'reference_id' => $issue->id,
                            'movement_type' => 'direct_issue',
                            'quantity_in' => 0,
                            'quantity_out' => $item['quantity'],
                            'notes' => $validated['reason'] ?? 'Direct gift issue',
                            'created_by' => $request->user('api')->id,
                            'movement_date' => now(),
                        ]);
                    }
                }

                return $issue;
            });
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'error_code' => 'INSUFFICIENT_GIFT_STOCK',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => ucfirst($validated['issue_type']).' issue recorded successfully.',
            'data' => [
                'issue' => $issue->load([
                    'customer:id,name',
                    'warehouse:id,name,code',
                    'items.product:id,name,sku',
                    'items.giftItem:id,name,sku',
                ]),
            ],
        ], 201);
    }
}
