<?php

namespace App\Modules\Schemes\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scheme extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'name',
        'code',
        'scheme_type',
        'starts_at',
        'ends_at',
        'min_order_qty',
        'min_order_value',
        'max_free_qty',
        'priority',
        'is_stackable',
        'budget_cap',
        'budget_used',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'min_order_qty' => 'decimal:2',
            'min_order_value' => 'decimal:2',
            'max_free_qty' => 'decimal:2',
            'priority' => 'integer',
            'is_stackable' => 'boolean',
            'budget_cap' => 'decimal:2',
            'budget_used' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(SchemeReward::class, 'scheme_id');
    }
}
