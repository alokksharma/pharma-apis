<?php

namespace App\Modules\Supplier\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Supplier::query()->with('licences');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('gstin', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'success' => true,
            'data' => [
                'suppliers' => $query->latest()->paginate((int) $request->query('per_page', 20)),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantId();
        $companyId = $request->input('company_id') ?? app(OrgContextManager::class)->getCompanyId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'supplier_type' => ['nullable', 'in:manufacturer,distributor,cnf,stockist'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'pan' => ['nullable', 'string', 'max:20'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'state_code' => ['nullable', 'string', 'max:10'],
            'state_name' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account_no' => ['nullable', 'string', 'max:60'],
            'bank_ifsc' => ['nullable', 'string', 'max:30'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'licence_number' => ['nullable', 'string', 'max:100'],
            'licence_expiry_date' => ['nullable', 'date'],
        ]);

        $supplier = DB::transaction(function () use ($validated, $tenantId, $companyId): Supplier {
            $supplier = Supplier::create([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
                'supplier_type' => $validated['supplier_type'] ?? 'distributor',
                'gstin' => isset($validated['gstin']) ? strtoupper($validated['gstin']) : null,
                'pan' => isset($validated['pan']) ? strtoupper($validated['pan']) : null,
                'contact_person' => $validated['contact_person'] ?? null,
                'mobile' => $validated['mobile'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'state_code' => $validated['state_code'] ?? null,
                'state_name' => $validated['state_name'] ?? null,
                'bank_name' => $validated['bank_name'] ?? null,
                'bank_account_no' => $validated['bank_account_no'] ?? null,
                'bank_ifsc' => $validated['bank_ifsc'] ?? null,
                'payment_terms_days' => $validated['payment_terms_days'] ?? 30,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if (! empty($validated['licence_number'])) {
                $supplier->licences()->create([
                    'tenant_id' => $tenantId,
                    'licence_type' => 'Form 20B/21B',
                    'licence_number' => $validated['licence_number'],
                    'expiry_date' => $validated['licence_expiry_date'] ?? now()->addYear()->toDateString(),
                    'verification_status' => 'verified',
                    'is_active' => true,
                ]);
            }

            return $supplier;
        });

        return response()->json([
            'success' => true,
            'message' => 'Supplier created successfully.',
            'data' => ['supplier' => $supplier->load('licences')],
        ], 201);
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'supplier_type' => ['nullable', 'in:manufacturer,distributor,cnf,stockist'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $supplier->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Supplier updated successfully.',
            'data' => ['supplier' => $supplier->load('licences')],
        ]);
    }
}
