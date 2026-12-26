<?php

namespace App\Modules\Customer\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'name',
        'code',
        'customer_type',
        'gstin',
        'pan',
        'contact_person',
        'mobile',
        'email',
        'billing_address',
        'shipping_address',
        'state_code',
        'state_name',
        'pincode',
        'credit_limit',
        'payment_terms_days',
        'outstanding_balance',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'outstanding_balance' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function licences(): HasMany
    {
        return $this->hasMany(CustomerLicence::class, 'customer_id');
    }
}
