<?php

namespace App\Modules\Schemes\Services;

use App\Modules\Schemes\Models\Scheme;
use Illuminate\Support\Carbon;

class SchemeEvaluatorService
{
    /**
     * Evaluate active promotional schemes (free qty, discounts, sample packs, and gifts)
     * against a cart of line items.
     *
     * @param  array<int, array{product_id:int, quantity:float, line_total:float}>  $items
     * @return array<int, array<string, mixed>>
     */
    public function evaluate(int $tenantId, array $items, ?string $date = null): array
    {
        $evalDate = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();
        $totalQty = collect($items)->sum('quantity');
        $totalValue = collect($items)->sum('line_total');
        $qtyByProduct = collect($items)->groupBy('product_id')->map(fn ($rows) => $rows->sum('quantity'));

        $schemes = Scheme::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereDate('starts_at', '<=', $evalDate)
            ->whereDate('ends_at', '>=', $evalDate)
            ->with(['rewards.rewardProduct:id,name,sku,product_classification', 'rewards.rewardGiftItem:id,name,sku,unit_cost'])
            ->orderBy('priority')
            ->get();

        $applied = [];

        foreach ($schemes as $scheme) {
            if ($scheme->min_order_qty > 0 && $totalQty < (float) $scheme->min_order_qty) {
                continue;
            }
            if ($scheme->min_order_value > 0 && $totalValue < (float) $scheme->min_order_value) {
                continue;
            }
            if ($scheme->budget_cap !== null && (float) $scheme->budget_used >= (float) $scheme->budget_cap) {
                continue;
            }

            foreach ($scheme->rewards as $reward) {
                if ($reward->trigger_product_id !== null) {
                    $orderedForProduct = (float) ($qtyByProduct->get($reward->trigger_product_id) ?? 0);
                    if ($orderedForProduct <= 0 || ($scheme->min_order_qty > 0 && $orderedForProduct < (float) $scheme->min_order_qty)) {
                        continue;
                    }
                }

                $qty = (float) $reward->reward_qty;
                if ($scheme->max_free_qty !== null && in_array($reward->reward_type, ['free_qty', 'sample_pack'], true)) {
                    $qty = min($qty, (float) $scheme->max_free_qty);
                }

                $applied[] = [
                    'scheme_id' => $scheme->id,
                    'scheme_name' => $scheme->name,
                    'scheme_code' => $scheme->code,
                    'scheme_type' => $scheme->scheme_type,
                    'reward_type' => $reward->reward_type,
                    'product_id' => $reward->reward_product_id,
                    'product_name' => $reward->rewardProduct?->name,
                    'gift_item_id' => $reward->reward_gift_item_id,
                    'gift_name' => $reward->rewardGiftItem?->name,
                    'quantity' => $qty,
                    'discount_amount' => $reward->reward_type === 'discount_flat'
                        ? (float) $reward->reward_value
                        : ($reward->reward_type === 'discount_percent'
                            ? round($totalValue * ((float) $reward->reward_value / 100), 2)
                            : 0.0),
                    'is_selectable' => $reward->is_selectable,
                ];
            }

            if (! $scheme->is_stackable && count($applied) > 0) {
                break;
            }
        }

        return $applied;
    }
}
