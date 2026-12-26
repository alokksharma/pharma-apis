<?php

namespace App\Modules\Sales\Models;

use App\Models\Product;
use App\Modules\Schemes\Models\GiftItem;
use App\Modules\Schemes\Models\Scheme;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesQuotationPromotion extends Model
{
    use HasFactory;

    protected $fillable = [
        'sales_quotation_id',
        'scheme_id',
        'reward_type',
        'product_id',
        'gift_item_id',
        'quantity',
        'discount_amount',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'discount_amount' => 'decimal:2',
        ];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(Scheme::class, 'scheme_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function giftItem(): BelongsTo
    {
        return $this->belongsTo(GiftItem::class, 'gift_item_id');
    }
}
