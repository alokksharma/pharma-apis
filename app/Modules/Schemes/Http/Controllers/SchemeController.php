<?php

namespace App\Modules\Schemes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Schemes\Models\Scheme;
use App\Modules\Schemes\Services\SchemeEvaluatorService;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SchemeController extends Controller
{
    public function index(): JsonResponse
    {
        $schemes = Scheme::query()
            ->with([
                'rewards.triggerProduct:id,name,sku',
                'rewards.rewardProduct:id,name,sku,product_classification',
                'rewards.rewardGiftItem:id,name,sku',
            ])
            ->orderBy('priority')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => ['schemes' => $schemes],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();
        $companyId = $request->input('company_id') ?? app(OrgContextManager::class)->getCompanyId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique('schemes', 'code')->where('tenant_id', $tenantId)],
            'scheme_type' => ['required', 'in:free_qty,sample_offer,gift_offer,combo_discount'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'min_order_qty' => ['nullable', 'numeric', 'min:0'],
            'min_order_value' => ['nullable', 'numeric', 'min:0'],
            'max_free_qty' => ['nullable', 'numeric', 'min:0'],
            'priority' => ['nullable', 'integer', 'min:1'],
            'is_stackable' => ['sometimes', 'boolean'],
            'budget_cap' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'rewards' => ['required', 'array', 'min:1'],
            'rewards.*.trigger_product_id' => ['nullable', Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'rewards.*.reward_type' => ['required', 'in:free_qty,discount_percent,discount_flat,sample_pack,gift_item'],
            'rewards.*.reward_product_id' => ['nullable', Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'rewards.*.reward_gift_item_id' => ['nullable', Rule::exists('gift_items', 'id')->where('tenant_id', $tenantId)],
            'rewards.*.reward_qty' => ['nullable', 'numeric', 'min:0'],
            'rewards.*.reward_value' => ['nullable', 'numeric', 'min:0'],
            'rewards.*.is_selectable' => ['sometimes', 'boolean'],
        ]);

        $scheme = DB::transaction(function () use ($validated, $tenantId, $companyId): Scheme {
            $scheme = Scheme::create([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'name' => $validated['name'],
                'code' => strtoupper($validated['code']),
                'scheme_type' => $validated['scheme_type'],
                'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
                'min_order_qty' => $validated['min_order_qty'] ?? 0,
                'min_order_value' => $validated['min_order_value'] ?? 0,
                'max_free_qty' => $validated['max_free_qty'] ?? null,
                'priority' => $validated['priority'] ?? 1,
                'is_stackable' => $validated['is_stackable'] ?? true,
                'budget_cap' => $validated['budget_cap'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            foreach ($validated['rewards'] as $reward) {
                $scheme->rewards()->create([
                    'tenant_id' => $tenantId,
                    'trigger_product_id' => $reward['trigger_product_id'] ?? null,
                    'reward_type' => $reward['reward_type'],
                    'reward_product_id' => $reward['reward_product_id'] ?? null,
                    'reward_gift_item_id' => $reward['reward_gift_item_id'] ?? null,
                    'reward_qty' => $reward['reward_qty'] ?? 0,
                    'reward_value' => $reward['reward_value'] ?? 0,
                    'is_selectable' => (bool) ($reward['is_selectable'] ?? false),
                ]);
            }

            return $scheme;
        });

        return response()->json([
            'success' => true,
            'message' => 'Promotional scheme created successfully.',
            'data' => [
                'scheme' => $scheme->load([
                    'rewards.triggerProduct:id,name,sku',
                    'rewards.rewardProduct:id,name,sku,product_classification',
                    'rewards.rewardGiftItem:id,name,sku',
                ]),
            ],
        ], 201);
    }

    public function evaluate(Request $request, SchemeEvaluatorService $evaluator): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.line_total' => ['required', 'numeric', 'min:0'],
        ]);

        $rewards = $evaluator->evaluate($tenantId, $validated['items'], $validated['date'] ?? null);

        return response()->json([
            'success' => true,
            'data' => ['rewards' => $rewards],
        ]);
    }
}
