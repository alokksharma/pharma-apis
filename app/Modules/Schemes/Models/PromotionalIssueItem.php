<?php

namespace App\Modules\Schemes\Models;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionalIssueItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'promotional_issue_id',
        'product_id',
        'gift_item_id',
        'batch_number',
        'expiry_date',
        'quantity',
        'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'quantity' => 'decimal:2',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(PromotionalIssue::class, 'promotional_issue_id');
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
