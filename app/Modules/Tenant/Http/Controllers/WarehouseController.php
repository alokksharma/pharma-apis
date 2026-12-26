<?php

namespace App\Modules\Tenant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenant\Models\Branch;
use App\Modules\Tenant\Models\Warehouse;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Warehouse::query()->with(['company:id,name,code', 'branch:id,name,code']);

        if ($request->filled('company_id')) {
            $query->where('company_id', (int) $request->query('company_id'));
        }
        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->query('branch_id'));
        }

        return response()->json([
            'success' => true,
            'data' => ['warehouses' => $query->orderBy('name')->get()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();

        $validated = $request->validate([
            'branch_id' => ['required', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('warehouses', 'code')->where('branch_id', $request->input('branch_id')),
            ],
            'storage_type' => ['nullable', 'in:ambient,cold_chain,quarantine,narcotics'],
            'address' => ['nullable', 'string'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $branch = Branch::query()->where('tenant_id', $tenantId)->findOrFail($validated['branch_id']);

        $warehouse = Warehouse::create([
            'tenant_id' => $tenantId,
            'company_id' => $branch->company_id,
            'branch_id' => $branch->id,
            'name' => $validated['name'],
            'code' => strtoupper($validated['code']),
            'storage_type' => $validated['storage_type'] ?? 'ambient',
            'address' => $validated['address'] ?? null,
            'is_default' => $validated['is_default'] ?? false,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Warehouse created successfully.',
            'data' => ['warehouse' => $warehouse->load(['company:id,name,code', 'branch:id,name,code'])],
        ], 201);
    }

    public function update(Request $request, Warehouse $warehouse): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('warehouses', 'code')->where('branch_id', $warehouse->branch_id)->ignore($warehouse->id),
            ],
            'storage_type' => ['nullable', 'in:ambient,cold_chain,quarantine,narcotics'],
            'address' => ['nullable', 'string'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['code'])) {
            $validated['code'] = strtoupper($validated['code']);
        }

        $warehouse->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Warehouse updated successfully.',
            'data' => ['warehouse' => $warehouse->load(['company:id,name,code', 'branch:id,name,code'])],
        ]);
    }
}
