<?php

namespace App\Services\Reports;

use App\Enums\DispatchStatus;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\OrderLine;
use App\Support\Money;
use App\Support\Period;

/** Open order lines waiting for dispatch (as of now) and the dispatches made in the period. */
class OrderDispatchReport extends Report
{
    public function title(): string
    {
        return 'Order & dispatch status';
    }

    public function description(): string
    {
        return 'Open order lines with pending quantity and value, overdue dispatches, and dispatches made in the period.';
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('customers')],
            'product_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('products')],
            'territory_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('territories')],
            'late' => ['nullable', 'in:1'],
        ];
    }

    public function filters(): array
    {
        return [
            ['name' => 'customer_id', 'label' => 'Customer', 'options' => Options::customers(), 'placeholder' => 'All customers'],
            ['name' => 'product_id', 'label' => 'Product', 'options' => Options::products(), 'placeholder' => 'All products'],
            ['name' => 'territory_id', 'label' => 'Territory', 'options' => Options::territories(), 'placeholder' => 'All territories'],
            ['name' => 'late', 'label' => 'Open lines', 'options' => ['1' => 'Overdue only'], 'placeholder' => 'All open lines'],
        ];
    }

    public function build(Period $period, array $filters): array
    {
        $customerIds = fn () => Customer::where('territory_id', $filters['territory_id'])->select('id');
        $today = today();

        $lines = OrderLine::query()
            ->whereHas('order', fn ($q) => $q
                ->whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::PartiallyDispatched->value])
                ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
                ->when($filters['territory_id'] ?? null, fn ($q) => $q->whereIn('customer_id', $customerIds()))
                ->when($filters['late'] ?? null, fn ($q) => $q->whereDate('expected_dispatch_date', '<', $today)))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->with('order:id,order_number,order_date,customer_id,expected_dispatch_date,status', 'order.customer:id,firm_name')
            ->get()
            ->filter(fn (OrderLine $l) => $l->pendingQty() > 0)
            ->sortBy(fn (OrderLine $l) => [$l->order->expected_dispatch_date?->toDateString() ?? '9999', $l->order->order_date->toDateString(), $l->order_id, $l->sequence]);

        $open = ['qty' => 0, 'value' => '0.00', 'late' => 0, 'late_value' => '0.00'];
        $openRows = [];
        foreach ($lines as $line) {
            $pending = $line->pendingQty();
            $value = $line->valueOf($pending);
            $expected = $line->order->expected_dispatch_date;
            $late = $expected && $expected->lt($today) ? (int) $expected->diffInDays($today) : null;

            $open['qty'] += $pending;
            $open['value'] = Money::add($open['value'], $value);
            if ($late) {
                $open['late']++;
                $open['late_value'] = Money::add($open['late_value'], $value);
            }

            $openRows[] = [
                self::link($line->order->reference(), route('orders.show', $line->order_id)),
                $line->order->order_date->format('d M Y'),
                $line->order->customer?->firm_name,
                $line->product_name.($line->pack_size ? ' '.$line->pack_size : ''),
                $line->qty, $line->cancelled_qty, $line->dispatched_qty, $line->replacement_qty, $pending, $value,
                $expected?->format('d M Y') ?? '',
                $late,
            ];
        }

        $dispatches = Dispatch::query()
            ->whereDate('dispatch_date', '>=', $period->from)->whereDate('dispatch_date', '<=', $period->to)
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['territory_id'] ?? null, fn ($q) => $q->whereIn('customer_id', $customerIds()))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->whereHas('lines', fn ($l) => $l->whereIn('order_line_id', OrderLine::where('product_id', $id)->select('id'))))
            ->with('order:id,order_number', 'customer:id,firm_name')
            ->orderBy('dispatch_date')->orderBy('id')->get();

        $sent = ['value' => '0.00', 'count' => 0, 'delivered' => 0, 'transit_late' => 0];
        $dispatchRows = [];
        foreach ($dispatches as $d) {
            $active = $d->status !== DispatchStatus::Reversed;
            $late = $d->status === DispatchStatus::InTransit && $d->expected_delivery_date?->lt($today)
                ? (int) $d->expected_delivery_date->diffInDays($today) : null;
            if ($active) {
                $sent['value'] = Money::add($sent['value'], (string) $d->value);
                $sent['count']++;
                $sent['delivered'] += $d->status === DispatchStatus::Delivered ? 1 : 0;
                $sent['transit_late'] += $late ? 1 : 0;
            }
            $dispatchRows[] = [
                self::link($d->dispatch_number, route('dispatches.show', $d)),
                $d->dispatch_date->format('d M Y'),
                $d->order ? self::link($d->order->reference(), route('orders.show', $d->order_id)) : '',
                $d->customer?->firm_name,
                $active ? (string) $d->value : null,
                $d->status->label(),
                $d->expected_delivery_date?->format('d M Y') ?? '',
                $d->delivered_on?->format('d M Y') ?? '',
                $late,
            ];
        }

        return [
            'summary' => [
                ['label' => 'Pending dispatch (now)', 'value' => Money::inr($open['value']), 'hint' => number_format($open['qty']).' units on '.$lines->pluck('order_id')->unique()->count().' open orders'],
                ['label' => 'Overdue lines', 'value' => $open['late'], 'hint' => Money::inr($open['late_value']).' past the expected dispatch date', 'tone' => $open['late'] ? 'bad' : null],
                ['label' => 'Dispatched in period', 'value' => Money::inr($sent['value']), 'hint' => $sent['count'].' dispatches · '.$sent['delivered'].' delivered'],
                ['label' => 'Deliveries overdue', 'value' => $sent['transit_late'], 'hint' => 'In transit past the expected delivery date', 'tone' => $sent['transit_late'] ? 'bad' : null],
            ],
            'tables' => [
                [
                    'title' => 'Open order lines',
                    'note' => 'As of now, whatever the period. Pending = ordered − cancelled − dispatched + replacements due. Value at booked prices.',
                    'columns' => [['Order', 'text'], ['Order date', 'text'], ['Customer', 'text'], ['Product', 'text'], ['Ordered', 'int'], ['Cancelled', 'int'], ['Dispatched', 'int'], ['Replace', 'int'], ['Pending', 'int'], ['Pending value', 'money'], ['Expected', 'text'], ['Days late', 'int']],
                    'rows' => $openRows,
                    'totals' => ['Total', '', '', '', null, null, null, null, $open['qty'], $open['value'], '', null],
                    'empty' => 'Nothing waiting for dispatch.',
                ],
                [
                    'title' => 'Dispatches in period',
                    'note' => 'Reversed dispatches are listed but not counted.',
                    'columns' => [['Dispatch', 'text'], ['Date', 'text'], ['Order', 'text'], ['Customer', 'text'], ['Value', 'money'], ['Status', 'text'], ['Expected delivery', 'text'], ['Delivered on', 'text'], ['Days late', 'int']],
                    'rows' => $dispatchRows,
                    'totals' => ['Total', '', '', '', $sent['value'], '', '', '', null],
                    'empty' => 'No dispatches in this period.',
                ],
            ],
        ];
    }
}
