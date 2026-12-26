<?php

namespace App\Http\Middleware;

use App\Modules\Tenant\Models\Branch;
use App\Modules\Tenant\Models\Company;
use App\Modules\Tenant\Models\Warehouse;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveOrgContext
{
    /**
     * Resolve active Company, Branch, and Warehouse within the authenticated tenant.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = app(TenantManager::class)->getTenantId();
        $orgManager = app(OrgContextManager::class);
        $orgManager->clear();

        if (! $tenantId) {
            return $next($request);
        }

        $companyId = $request->header('X-Company-Id');
        if ($companyId !== null && $companyId !== '') {
            $company = Company::query()
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $companyId)
                ->first();

            if (! $company) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized or invalid company context for active tenant.',
                ], 403);
            }

            $orgManager->setCompany($company);
        } else {
            $orgManager->setCompany(
                Company::query()->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('id')->first(),
            );
        }

        $branchId = $request->header('X-Branch-Id');
        if ($branchId !== null && $branchId !== '') {
            $branchQuery = Branch::query()
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $branchId);

            if ($orgManager->getCompanyId()) {
                $branchQuery->where('company_id', $orgManager->getCompanyId());
            }

            $branch = $branchQuery->first();
            if (! $branch) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized or invalid branch context for active company.',
                ], 403);
            }

            $orgManager->setBranch($branch);
        } elseif ($orgManager->getCompanyId()) {
            $orgManager->setBranch(
                Branch::query()
                    ->where('tenant_id', $tenantId)
                    ->where('company_id', $orgManager->getCompanyId())
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->first(),
            );
        }

        $warehouseId = $request->header('X-Warehouse-Id');
        if ($warehouseId !== null && $warehouseId !== '') {
            $whQuery = Warehouse::query()
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $warehouseId);

            if ($orgManager->getBranchId()) {
                $whQuery->where('branch_id', $orgManager->getBranchId());
            }

            $warehouse = $whQuery->first();
            if (! $warehouse) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized or invalid warehouse context.',
                ], 403);
            }

            $orgManager->setWarehouse($warehouse);
        } elseif ($orgManager->getBranchId()) {
            $orgManager->setWarehouse(
                Warehouse::query()
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $orgManager->getBranchId())
                    ->where('is_active', true)
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->first(),
            );
        }

        return $next($request);
    }
}
