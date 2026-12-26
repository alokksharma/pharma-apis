<?php

namespace App\Modules\Schemes\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiftItem extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'name',
        'sku',
        'category',
        'unit_cost',
        'validity_date',
        'reorder_level',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:2',
            'validity_date' => 'date',
            'reorder_level' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(GiftWarehouseStock::class, 'gift_item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(GiftMovement::class, 'gift_item_id');
    }
}
