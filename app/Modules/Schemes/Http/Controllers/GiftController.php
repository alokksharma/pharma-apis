<?php

namespace App\Modules\Schemes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Schemes\Models\GiftItem;
use App\Modules\Schemes\Models\GiftMovement;
use App\Modules\Schemes\Models\GiftWarehouseStock;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GiftController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = GiftItem::query()->with(['warehouseStocks.warehouse:id,name,code']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'success' => true,
            'data' => [
                'gifts' => $query->latest()->get(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();
        $companyId = $request->input('company_id') ?? app(OrgContextManager::class)->getCompanyId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:80', Rule::unique('gift_items', 'sku')->where('tenant_id', $tenantId)],
            'category' => ['nullable', 'string', 'max:80'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'validity_date' => ['nullable', 'date'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string'],
            'initial_warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
            'initial_quantity' => ['nullable', 'numeric', 'min:0'],
        ]);

        $gift = DB::transaction(function () use ($validated, $tenantId, $companyId, $request): GiftItem {
            $gift = GiftItem::create([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'name' => $validated['name'],
                'sku' => strtoupper($validated['sku']),
                'category' => $validated['category'] ?? 'Merchandise',
                'unit_cost' => $validated['unit_cost'] ?? 0,
                'validity_date' => $validated['validity_date'] ?? null,
                'reorder_level' => $validated['reorder_level'] ?? 0,
                'description' => $validated['description'] ?? null,
                'is_active' => true,
            ]);

            $warehouseId = $validated['initial_warehouse_id'] ?? app(OrgContextManager::class)->getWarehouseId();
            $initialQty = (float) ($validated['initial_quantity'] ?? 0);

            if ($warehouseId && $initialQty > 0) {
                GiftWarehouseStock::create([
                    'tenant_id' => $tenantId,
                    'warehouse_id' => $warehouseId,
                    'gift_item_id' => $gift->id,
                    'quantity' => $initialQty,
                    'reserved_quantity' => 0,
                ]);

                GiftMovement::create([
                    'tenant_id' => $tenantId,
                    'company_id' => $companyId,
                    'warehouse_id' => $warehouseId,
                    'gift_item_id' => $gift->id,
                    'reference_type' => 'gift_opening',
                    'reference_id' => $gift->id,
                    'movement_type' => 'opening',
                    'quantity_in' => $initialQty,
                    'quantity_out' => 0,
                    'notes' => 'Opening gift stock',
                    'created_by' => $request->user('api')->id,
                    'movement_date' => now(),
                ]);
            }

            return $gift;
        });

        return response()->json([
            'success' => true,
            'message' => 'Promotional gift created successfully.',
            'data' => ['gift' => $gift->load('warehouseStocks.warehouse:id,name,code')],
        ], 201);
    }

    public function receiveStock(Request $request, GiftItem $gift): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();

        $validated = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'movement_type' => ['nullable', 'in:opening,purchase,return,adjustment'],
            'notes' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated, $gift, $tenantId, $request): void {
            $stock = GiftWarehouseStock::query()
                ->where('warehouse_id', $validated['warehouse_id'])
                ->where('gift_item_id', $gift->id)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                $stock = GiftWarehouseStock::create([
                    'tenant_id' => $tenantId,
                    'warehouse_id' => $validated['warehouse_id'],
                    'gift_item_id' => $gift->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                ]);
            }

            $stock->increment('quantity', $validated['quantity']);

            GiftMovement::create([
                'tenant_id' => $tenantId,
                'company_id' => $gift->company_id,
                'warehouse_id' => $validated['warehouse_id'],
                'gift_item_id' => $gift->id,
                'movement_type' => $validated['movement_type'] ?? 'purchase',
                'quantity_in' => $validated['quantity'],
                'quantity_out' => 0,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user('api')->id,
                'movement_date' => now(),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Gift stock updated successfully.',
            'data' => ['gift' => $gift->load('warehouseStocks.warehouse:id,name,code')],
        ]);
    }
}
