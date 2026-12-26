<?php

namespace App\Modules\Tenant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenant\Models\Company;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function index(): JsonResponse
    {
        $companies = Company::query()
            ->with(['gstRegistrations', 'branches.warehouses'])
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => ['companies' => $companies],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('companies', 'code')->where('tenant_id', $tenantId),
            ],
            'pan' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'state_code' => ['nullable', 'string', 'max:10'],
            'state_name' => ['nullable', 'string', 'max:100'],
            'currency' => ['nullable', 'string', 'max:10'],
            'is_active' => ['sometimes', 'boolean'],
            'gstin' => ['nullable', 'string', 'max:20'],
        ]);

        $company = DB::transaction(function () use ($validated, $tenantId): Company {
            $company = Company::create([
                'tenant_id' => $tenantId,
                'name' => $validated['name'],
                'code' => strtoupper($validated['code']),
                'pan' => $validated['pan'] ?? null,
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'] ?? null,
                'state_code' => $validated['state_code'] ?? null,
                'state_name' => $validated['state_name'] ?? null,
                'currency' => $validated['currency'] ?? 'INR',
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if (! empty($validated['gstin'])) {
                $company->gstRegistrations()->create([
                    'tenant_id' => $tenantId,
                    'gstin' => strtoupper($validated['gstin']),
                    'state_code' => $validated['state_code'] ?? '00',
                    'state_name' => $validated['state_name'] ?? 'Default',
                    'registration_type' => 'regular',
                    'is_default' => true,
                    'is_active' => true,
                ]);
            }

            return $company;
        });

        return response()->json([
            'success' => true,
            'message' => 'Company created successfully.',
            'data' => ['company' => $company->load(['gstRegistrations', 'branches.warehouses'])],
        ], 201);
    }

    public function show(Company $company): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ['company' => $company->load(['gstRegistrations', 'branches.warehouses'])],
        ]);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('companies', 'code')->where('tenant_id', $tenantId)->ignore($company->id),
            ],
            'pan' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'state_code' => ['nullable', 'string', 'max:10'],
            'state_name' => ['nullable', 'string', 'max:100'],
            'currency' => ['nullable', 'string', 'max:10'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['code'])) {
            $validated['code'] = strtoupper($validated['code']);
        }

        $company->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Company updated successfully.',
            'data' => ['company' => $company->load(['gstRegistrations', 'branches.warehouses'])],
        ]);
    }
}
