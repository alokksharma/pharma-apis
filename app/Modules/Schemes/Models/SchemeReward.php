<?php

namespace App\Modules\Schemes\Models;

use App\Models\Product;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeReward extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'scheme_id',
        'trigger_product_id',
        'reward_type',
        'reward_product_id',
        'reward_gift_item_id',
        'reward_qty',
        'reward_value',
        'is_selectable',
    ];

    protected function casts(): array
    {
        return [
            'reward_qty' => 'decimal:2',
            'reward_value' => 'decimal:2',
            'is_selectable' => 'boolean',
        ];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(Scheme::class, 'scheme_id');
    }

    public function triggerProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'trigger_product_id');
    }

    public function rewardProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'reward_product_id');
    }

    public function rewardGiftItem(): BelongsTo
    {
        return $this->belongsTo(GiftItem::class, 'reward_gift_item_id');
    }
}
