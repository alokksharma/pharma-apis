<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customer\Models\Customer;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Customer::query()->with('licences');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('gstin', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%");
            });
        }

        if ($request->filled('customer_type')) {
            $query->where('customer_type', $request->query('customer_type'));
        }

        return response()->json([
            'success' => true,
            'data' => [
                'customers' => $query->latest()->paginate((int) $request->query('per_page', 20)),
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
            'customer_type' => ['nullable', 'in:retailer,wholesaler,hospital,clinic,doctor,distributor'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'pan' => ['nullable', 'string', 'max:20'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'billing_address' => ['nullable', 'string'],
            'shipping_address' => ['nullable', 'string'],
            'state_code' => ['nullable', 'string', 'max:10'],
            'state_name' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'licence_number' => ['nullable', 'string', 'max:100'],
            'licence_type' => ['nullable', 'string', 'max:50'],
            'licence_expiry_date' => ['nullable', 'date'],
        ]);

        $customer = DB::transaction(function () use ($validated, $tenantId, $companyId): Customer {
            $customer = Customer::create([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
                'customer_type' => $validated['customer_type'] ?? 'retailer',
                'gstin' => isset($validated['gstin']) ? strtoupper($validated['gstin']) : null,
                'pan' => isset($validated['pan']) ? strtoupper($validated['pan']) : null,
                'contact_person' => $validated['contact_person'] ?? null,
                'mobile' => $validated['mobile'] ?? null,
                'email' => $validated['email'] ?? null,
                'billing_address' => $validated['billing_address'] ?? null,
                'shipping_address' => $validated['shipping_address'] ?? ($validated['billing_address'] ?? null),
                'state_code' => $validated['state_code'] ?? null,
                'state_name' => $validated['state_name'] ?? null,
                'pincode' => $validated['pincode'] ?? null,
                'credit_limit' => $validated['credit_limit'] ?? 0,
                'payment_terms_days' => $validated['payment_terms_days'] ?? 0,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if (! empty($validated['licence_number'])) {
                $customer->licences()->create([
                    'tenant_id' => $tenantId,
                    'licence_type' => $validated['licence_type'] ?? 'Form 20B/21B',
                    'licence_number' => $validated['licence_number'],
                    'expiry_date' => $validated['licence_expiry_date'] ?? now()->addYear()->toDateString(),
                    'verification_status' => 'verified',
                    'is_active' => true,
                ]);
            }

            return $customer;
        });

        return response()->json([
            'success' => true,
            'message' => 'Customer created successfully.',
            'data' => ['customer' => $customer->load('licences')],
        ], 201);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'customer_type' => ['nullable', 'in:retailer,wholesaler,hospital,clinic,doctor,distributor'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'pan' => ['nullable', 'string', 'max:20'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'billing_address' => ['nullable', 'string'],
            'shipping_address' => ['nullable', 'string'],
            'state_code' => ['nullable', 'string', 'max:10'],
            'state_name' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $customer->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Customer updated successfully.',
            'data' => ['customer' => $customer->load('licences')],
        ]);
    }

    public function export(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['name', 'code', 'customer_type', 'gstin', 'mobile', 'email', 'state_code', 'credit_limit', 'outstanding_balance']);

            Customer::query()->orderBy('id')->chunkById(500, function ($rows) use ($out): void {
                foreach ($rows as $c) {
                    fputcsv($out, [
                        $c->name,
                        $c->code,
                        $c->customer_type,
                        $c->gstin,
                        $c->mobile,
                        $c->email,
                        $c->state_code,
                        $c->credit_limit,
                        $c->outstanding_balance,
                    ]);
                }
            });

            fclose($out);
        }, 'customers_export_'.now()->format('Ymd_His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
