<?php

namespace App\Models;

use App\Modules\Product\Models\Manufacturer;
use App\Modules\Product\Models\ProductBarcode;
use App\Modules\Product\Models\ProductCompositionItem;
use App\Modules\Product\Models\ProductPackaging;
use App\Modules\Tenant\Models\Company;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use BelongsToTenant, HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'products';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'company_id',
        'category_id',
        'brand_id',
        'manufacturer_id',
        'name',
        'generic_name',
        'sku',
        'product_code',
        'barcode',
        'hsn_code',
        'gst_rate',
        'dosage_form',
        'pack_size',
        'base_unit',
        'strength',
        'prescription_type',
        'product_classification',
        'storage_condition',
        'is_not_for_sale',
        'price',
        'stock',
        'min_stock',
        'max_stock',
        'reorder_level',
        'max_discount_percent',
        'description',
        'status',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'gst_rate' => 'decimal:2',
            'stock' => 'integer',
            'min_stock' => 'decimal:2',
            'max_stock' => 'decimal:2',
            'reorder_level' => 'decimal:2',
            'max_discount_percent' => 'decimal:2',
            'is_not_for_sale' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * Category this product belongs to.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * Brand associated with this product.
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class, 'manufacturer_id');
    }

    public function packaging(): HasMany
    {
        return $this->hasMany(ProductPackaging::class, 'product_id');
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class, 'product_id');
    }

    public function compositionItems(): HasMany
    {
        return $this->hasMany(ProductCompositionItem::class, 'product_id');
    }
}
