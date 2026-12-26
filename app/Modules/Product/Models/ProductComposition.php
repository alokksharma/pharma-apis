<?php

namespace App\Modules\Product\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductComposition extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'salt_name',
        'description',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ProductCompositionItem::class, 'composition_id');
    }
}
