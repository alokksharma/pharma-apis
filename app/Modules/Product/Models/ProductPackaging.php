<?php

namespace App\Modules\Product\Models;

use App\Models\Product;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPackaging extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'product_packaging';

    protected $fillable = [
        'tenant_id',
        'product_id',
        'unit_name',
        'conversion_to_base',
        'is_base_unit',
        'is_purchase_unit',
        'is_sales_unit',
        'barcode',
    ];

    protected function casts(): array
    {
        return [
            'conversion_to_base' => 'decimal:4',
            'is_base_unit' => 'boolean',
            'is_purchase_unit' => 'boolean',
            'is_sales_unit' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
