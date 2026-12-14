<?php

namespace App\Services\Reports;

use App\Enums\DispatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\SalesReturn;
use App\Support\Money;
use App\Support\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Booked, dispatched, billed and returned quantities and values in a period, by product or by customer.
 * Each stage is counted by its own document date: orders by order date, dispatches by dispatch date,
 * invoices by invoice date, returns by return date. Free quantities are not included.
 */
class SalesReport extends Report
{
    public function title(): string
    {
        return 'Customer & product sales';
    }

    public function description(): string
    {
        return 'Booked, dispatched, billed and returned quantity and value, by product or by customer.';
    }

    public function rules(): array
    {
        return [
            'group' => ['nullable', 'in:product,customer'],
            'customer_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('customers')],
            'product_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('products')],
            'territory_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('territories')],
        ];
    }

    public function filters(): array
    {
        return [
            ['name' => 'group', 'label' => 'Group by', 'options' => ['product' => 'Product', 'customer' => 'Customer']],
            ['name' => 'customer_id', 'label' => 'Customer', 'options' => Options::customers(), 'placeholder' => 'All customers'],
            ['name' => 'product_id', 'label' => 'Product', 'options' => Options::products(), 'placeholder' => 'All products'],
            ['name' => 'territory_id', 'label' => 'Territory', 'options' => Options::territories(), 'placeholder' => 'All territories'],
        ];
    }

    public function build(Period $period, array $filters): array
    {
        $byCustomer = ($filters['group'] ?? 'product') === 'customer';
        $productId = $filters['product_id'] ?? null;

        // Customer and territory filters, applied to whichever column holds the customer.
        $scope = function (Builder $q, string $customerColumn, string $productColumn) use ($filters, $productId) {
            $q->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where($customerColumn, $id))
                ->when($filters['territory_id'] ?? null, fn ($q, $id) => $q->whereIn($customerColumn, Customer::where('territory_id', $id)->select('id')))
                ->when($productId, fn ($q, $id) => $q->where($productColumn, $id));

            return $q;
        };
        $sum = function (Builder $q, string $customerColumn, string $productColumn, string $qty, string $value) use ($byCustomer) {
            $key = $byCustomer ? $customerColumn : $productColumn;

            return $q->toBase()->groupBy($key)
                ->get([DB::raw($key.' as k'), DB::raw("SUM({$qty}) as qty"), DB::raw("SUM({$value}) as value")])
                ->keyBy('k');
        };

        $booked = $sum($scope(Order::query()->join('order_lines', 'order_lines.order_id', '=', 'orders.id')
            ->whereIn('orders.status', array_map(fn ($s) => $s->value, OrderStatus::booked()))
            ->whereDate('orders.order_date', '>=', $period->from)->whereDate('orders.order_date', '<=', $period->to),
            'orders.customer_id', 'order_lines.product_id'),
            'orders.customer_id', 'order_lines.product_id', 'order_lines.qty - order_lines.cancelled_qty', 'order_lines.net_amount');

        $dispatched = $sum($scope(Dispatch::query()->join('dispatch_lines', 'dispatch_lines.dispatch_id', '=', 'dispatches.id')
            ->join('order_lines', 'order_lines.id', '=', 'dispatch_lines.order_line_id')
            ->where('dispatches.status', '!=', DispatchStatus::Reversed->value)
            ->whereDate('dispatches.dispatch_date', '>=', $period->from)->whereDate('dispatches.dispatch_date', '<=', $period->to),
            'dispatches.customer_id', 'order_lines.product_id'),
            'dispatches.customer_id', 'order_lines.product_id', 'dispatch_lines.qty', 'dispatch_lines.amount');

        $invoices = fn () => $scope(Invoice::query()
            ->where('invoices.status', DocumentStatus::Active->value)->where('invoices.is_opening', false)
            ->whereDate('invoices.invoice_date', '>=', $period->from)->whereDate('invoices.invoice_date', '<=', $period->to),
            'invoices.customer_id', 'invoice_lines.product_id');
        $billed = $sum($invoices()->join('invoice_lines', 'invoice_lines.invoice_id', '=', 'invoices.id'),
            'invoices.customer_id', 'invoice_lines.product_id', 'invoice_lines.qty', 'invoice_lines.line_total');

        $returned = $sum($scope(SalesReturn::query()->join('sales_return_lines', 'sales_return_lines.sales_return_id', '=', 'sales_returns.id')
            ->where('sales_returns.status', DocumentStatus::Active->value)
            ->whereDate('sales_returns.return_date', '>=', $period->from)->whereDate('sales_returns.return_date', '<=', $period->to),
            'sales_returns.customer_id', 'sales_return_lines.product_id'),
            'sales_returns.customer_id', 'sales_return_lines.product_id', 'sales_return_lines.qty', 'sales_return_lines.amount');

        // Invoice round-off sits on the invoice, not on a line. By customer it is added to that
        // customer's billed value; by product it is its own row. Either way billed = invoice totals.
        $roundOff = $productId ? collect() : Invoice::query()
            ->where('invoices.status', DocumentStatus::Active->value)->where('invoices.is_opening', false)
            ->whereDate('invoices.invoice_date', '>=', $period->from)->whereDate('invoices.invoice_date', '<=', $period->to)
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['territory_id'] ?? null, fn ($q, $id) => $q->whereIn('customer_id', Customer::where('territory_id', $id)->select('id')))
            ->toBase()->groupBy('customer_id')->get(['customer_id', DB::raw('SUM(round_off) as r')])->pluck('r', 'customer_id');

        $keys = collect([$booked, $dispatched, $billed, $returned])->flatMap->keys()->unique();
        if ($byCustomer) {
            $keys = $keys->merge($roundOff->filter(fn ($r) => (float) $r != 0)->keys())->unique();
            $labels = Customer::whereIn('id', $keys)->get(['id', 'code', 'firm_name', 'type', 'city'])->keyBy('id');
        } else {
            $labels = Product::whereIn('id', $keys)->get(['id', 'code', 'name', 'pack_size'])->keyBy('id');
        }

        $totals = array_fill_keys(['bq', 'bv', 'dq', 'dv', 'iq', 'iv', 'rq', 'rv'], 0);
        $totals = array_merge($totals, ['bv' => '0.00', 'dv' => '0.00', 'iv' => '0.00', 'rv' => '0.00']);
        $rows = [];
        foreach ($keys as $key) {
            $label = $labels->get($key);
            $iv = Money::round((string) ($billed[$key]->value ?? '0'));
            if ($byCustomer) {
                $iv = Money::add($iv, (string) ($roundOff[$key] ?? '0'));
            }
            $values = [
                (int) ($booked[$key]->qty ?? 0), Money::round((string) ($booked[$key]->value ?? '0')),
                (int) ($dispatched[$key]->qty ?? 0), Money::round((string) ($dispatched[$key]->value ?? '0')),
                (int) ($billed[$key]->qty ?? 0), $iv,
                (int) ($returned[$key]->qty ?? 0), Money::round((string) ($returned[$key]->value ?? '0')),
            ];
            foreach (array_keys($totals) as $i => $t) {
                $totals[$t] = $i % 2 ? Money::add($totals[$t], $values[$i]) : $totals[$t] + $values[$i];
            }

            $head = $byCustomer
                ? [$label?->code, self::link($label?->firm_name ?? '#'.$key, $label ? route('customers.show', $label) : null), $label?->type->label(), $label?->city]
                : [$label?->code, self::link($label?->name ?? '#'.$key, $label ? route('products.show', $label) : null), $label?->pack_size];
            $rows[] = ['sort' => $values[1], 'row' => array_merge($head, $values)];
        }
        usort($rows, fn ($a, $b) => (float) $b['sort'] <=> (float) $a['sort']);
        $rows = array_column($rows, 'row');

        $totalRoundOff = Money::round((string) $roundOff->sum());
        if (! $byCustomer && (float) $totalRoundOff != 0) {
            $rows[] = ['', 'Invoice round-off', '', '', '', '', '', '', $totalRoundOff, '', ''];
            $totals['iv'] = Money::add($totals['iv'], $totalRoundOff);
        }

        $head = $byCustomer ? [['Code', 'text'], ['Customer', 'text'], ['Type', 'text'], ['City', 'text']] : [['Code', 'text'], ['Product', 'text'], ['Pack', 'text']];
        $blankHead = array_fill(0, count($head) - 1, '');

        return [
            'summary' => [
                ['label' => 'Booked', 'value' => Money::inr($totals['bv']), 'hint' => number_format($totals['bq']).' units, net of cancellations'],
                ['label' => 'Dispatched', 'value' => Money::inr($totals['dv']), 'hint' => number_format($totals['dq']).' units, reversed excluded'],
                ['label' => 'Billed', 'value' => Money::inr($totals['iv']), 'hint' => number_format($totals['iq']).' units · invoice totals incl. round-off'],
                ['label' => 'Returned', 'value' => Money::inr($totals['rv']), 'hint' => number_format($totals['rq']).' units'],
            ],
            'tables' => [[
                'title' => $byCustomer ? 'By customer' : 'By product',
                'note' => 'Each stage is counted by its own document date (order, dispatch, invoice, return). Free quantities are not included. Opening-balance invoices are left out.'
                    .($productId ? ' Invoice round-off is left out when one product is chosen.' : ''),
                'columns' => array_merge($head, [['Booked qty', 'int'], ['Booked value', 'money'], ['Dispatched qty', 'int'], ['Dispatched value', 'money'], ['Billed qty', 'int'], ['Billed value', 'money'], ['Returned qty', 'int'], ['Returned value', 'money']]),
                'rows' => $rows,
                'totals' => array_merge(['Total'], $blankHead, array_values($totals)),
                'empty' => 'No sales activity in this period.',
            ]],
        ];
    }
}
