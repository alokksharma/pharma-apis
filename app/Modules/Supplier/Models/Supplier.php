<?php

namespace App\Modules\Supplier\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'name',
        'code',
        'supplier_type',
        'gstin',
        'pan',
        'contact_person',
        'mobile',
        'email',
        'address',
        'state_code',
        'state_name',
        'bank_name',
        'bank_account_no',
        'bank_ifsc',
        'payment_terms_days',
        'outstanding_payable',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'outstanding_payable' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function licences(): HasMany
    {
        return $this->hasMany(SupplierLicence::class, 'supplier_id');
    }
}
