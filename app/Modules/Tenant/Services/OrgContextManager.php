<?php

namespace App\Modules\Tenant\Services;

use App\Modules\Tenant\Models\Branch;
use App\Modules\Tenant\Models\Company;
use App\Modules\Tenant\Models\Warehouse;

class OrgContextManager
{
    protected ?Company $company = null;

    protected ?Branch $branch = null;

    protected ?Warehouse $warehouse = null;

    public function setCompany(?Company $company): void
    {
        $this->company = $company;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function getCompanyId(): ?int
    {
        return $this->company?->id;
    }

    public function setBranch(?Branch $branch): void
    {
        $this->branch = $branch;
    }

    public function getBranch(): ?Branch
    {
        return $this->branch;
    }

    public function getBranchId(): ?int
    {
        return $this->branch?->id;
    }

    public function setWarehouse(?Warehouse $warehouse): void
    {
        $this->warehouse = $warehouse;
    }

    public function getWarehouse(): ?Warehouse
    {
        return $this->warehouse;
    }

    public function getWarehouseId(): ?int
    {
        return $this->warehouse?->id;
    }

    public function clear(): void
    {
        $this->company = null;
        $this->branch = null;
        $this->warehouse = null;
    }
}
