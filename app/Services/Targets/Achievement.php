<?php

namespace App\Services\Targets;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Receipt;
use App\Models\Target;
use App\Models\Visit;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What an executive (or the whole team) achieved against a monthly target.
 *  - Orders: net value of booked orders they booked (orders.user_id), by order date, net of cancellations.
 *  - Collections: active receipts they recorded (receipts.user_id), by receipt date. Reversed receipts don't count.
 *  - Meetings: their visits where the contact was met.
 *  - Products: quantity (net of cancellations) and value of those products on their booked orders.
 * A team target (no executive) counts everyone's work.
 */
final class Achievement
{
    /**
     * @param  Carbon|null  $from  limits the month to this window (e.g. month to date); defaults to the whole month
     * @return array{from: Carbon, to: Carbon, order_value: string, collection_value: string, meetings: int, products: array<int, array{qty: int, value: string}>}
     */
    public static function of(Target $target, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $start = $target->month->copy()->startOfMonth()->max($from ?? $target->month);
        $end = $target->month->copy()->endOfMonth()->startOfDay()->min($to ?? $target->month->copy()->endOfMonth());
        $userId = $target->user_id;

        if ($start->gt($end)) {
            return ['from' => $start, 'to' => $end, 'order_value' => '0.00', 'collection_value' => '0.00', 'meetings' => 0, 'products' => []];
        }

        $orders = Order::query()
            ->whereIn('orders.status', array_map(fn ($s) => $s->value, OrderStatus::booked()))
            ->whereDate('orders.order_date', '>=', $start)->whereDate('orders.order_date', '<=', $end)
            ->when($userId, fn ($q, $id) => $q->where('orders.user_id', $id));

        $productIds = $target->relationLoaded('products') ? $target->products->pluck('product_id')->all() : $target->products()->pluck('product_id')->all();
        $products = $productIds ? (clone $orders)->join('order_lines', 'order_lines.order_id', '=', 'orders.id')
            ->whereIn('order_lines.product_id', $productIds)->toBase()->groupBy('order_lines.product_id')
            ->get(['order_lines.product_id', DB::raw('SUM(order_lines.qty - order_lines.cancelled_qty) as qty'), DB::raw('SUM(order_lines.net_amount) as value')])
            ->mapWithKeys(fn ($r) => [(int) $r->product_id => ['qty' => (int) $r->qty, 'value' => Money::round((string) $r->value)]])->all() : [];

        return [
            'from' => $start,
            'to' => $end,
            'order_value' => Money::round((string) (clone $orders)->sum('orders.net_total')),
            'collection_value' => Money::round((string) Receipt::active()
                ->whereDate('receipt_date', '>=', $start)->whereDate('receipt_date', '<=', $end)
                ->when($userId, fn ($q, $id) => $q->where('user_id', $id))->sum('amount')),
            'meetings' => Visit::where('is_successful', true)
                ->whereBetween('visited_at', [$start->toDateString().' 00:00:00', $end->toDateString().' 23:59:59'])
                ->when($userId, fn ($q, $id) => $q->where('user_id', $id))->count(),
            'products' => $products,
        ];
    }

    /** Achieved as a percentage of target, or null without a target. */
    public static function pct(string|int|float|null $achieved, string|int|float|null $target): ?float
    {
        return $target !== null && (float) $target > 0 ? round((float) $achieved * 100 / (float) $target, 1) : null;
    }
}
