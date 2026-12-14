<?php

namespace App\Services\Fulfilment;

use App\Enums\DispatchStatus;
use App\Models\Dispatch;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\User;
use App\Services\Orders\OrderService;
use App\Support\DocumentNumber;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dispatch quantities are checked against the order line's remaining quantity inside a transaction that
 * locks the order, so two dispatches saved at once can never send more than was ordered.
 */
class DispatchService
{
    public function __construct(private OrderService $orders) {}

    /**
     * @param  array<string, mixed>  $header  dispatch_date, reference, transporter, tracking_number, expected_delivery_date, remarks
     * @param  array<int|string, array{qty?: mixed, free_qty?: mixed}>  $quantities  keyed by order line id
     */
    public function create(Order $order, User $user, array $header, array $quantities): Dispatch
    {
        return DB::transaction(function () use ($order, $user, $header, $quantities) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->status->isOpen()) {
                throw ValidationException::withMessages(['order' => 'Only confirmed orders with pending quantity can be dispatched.']);
            }
            if (Carbon::parse($header['dispatch_date'])->lt($order->order_date)) {
                throw ValidationException::withMessages(['dispatch_date' => 'The dispatch date cannot be before the order date ('.$order->order_date->format('d M Y').').']);
            }

            /** @var \Illuminate\Support\Collection<int, OrderLine> $lines */
            $lines = $order->lines()->lockForUpdate()->get()->keyBy('id');
            $errors = [];
            $rows = [];

            foreach ($quantities as $lineId => $q) {
                $qty = (int) ($q['qty'] ?? 0);
                $free = (int) ($q['free_qty'] ?? 0);
                if ($qty === 0 && $free === 0) {
                    continue;
                }
                $line = $lines->get((int) $lineId);
                if (! $line) {
                    $errors["lines.{$lineId}.qty"] = 'This line is not on the order.';
                } elseif ($qty < 0 || $qty > $line->pendingQty()) {
                    $errors["lines.{$lineId}.qty"] = "{$line->product_name}: only {$line->pendingQty()} remaining to dispatch.";
                } elseif ($free < 0 || $free > $line->pendingFreeQty()) {
                    $errors["lines.{$lineId}.free_qty"] = "{$line->product_name}: only {$line->pendingFreeQty()} free remaining to dispatch.";
                } else {
                    $rows[] = [$line, $qty, $free];
                }
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            if (! $rows) {
                throw ValidationException::withMessages(['lines' => 'Enter the quantity dispatched on at least one line.']);
            }

            $dispatch = new Dispatch($header);
            $dispatch->user_id = $user->id;
            $dispatch->order_id = $order->id;
            $dispatch->customer_id = $order->customer_id;
            $dispatch->dispatch_number = DocumentNumber::next($order->workspace_id, 'dispatch', 'DS', Carbon::parse($header['dispatch_date']));
            $dispatch->save();

            $values = [];
            foreach ($rows as [$line, $qty, $free]) {
                $amount = $line->valueOf($qty);
                $values[] = $amount;
                $dispatch->lines()->create(['order_line_id' => $line->id, 'qty' => $qty, 'free_qty' => $free, 'amount' => $amount]);

                $line->dispatched_qty += $qty;
                $line->dispatched_free_qty += $free;
                $line->save();
            }

            $dispatch->value = Money::add(...$values);
            $dispatch->save();

            $this->orders->event($order, 'dispatched', "Dispatched {$dispatch->dispatch_number} · ".Money::inr($dispatch->value)
                .($dispatch->transporter ? " · {$dispatch->transporter}" : ''));
            $this->finish($order);

            return $dispatch;
        });
    }

    public function markDelivered(Dispatch $dispatch, string $deliveredOn, ?string $remarks, ?int $lockVersion): Dispatch
    {
        return DB::transaction(function () use ($dispatch, $deliveredOn, $remarks, $lockVersion) {
            $order = Order::whereKey($dispatch->order_id)->lockForUpdate()->firstOrFail();
            $dispatch = $this->lockAndCheck($dispatch, $lockVersion);

            if ($dispatch->status !== DispatchStatus::InTransit) {
                throw ValidationException::withMessages(['dispatch' => 'This dispatch is already '.strtolower($dispatch->status->label()).'.']);
            }
            if (Carbon::parse($deliveredOn)->lt($dispatch->dispatch_date)) {
                throw ValidationException::withMessages(['delivered_on' => 'Delivery cannot be before the dispatch date.']);
            }

            $dispatch->status = DispatchStatus::Delivered;
            $dispatch->delivered_on = $deliveredOn;
            $dispatch->delivery_remarks = $remarks;
            $dispatch->lock_version++;
            $dispatch->save();

            $this->orders->event($order, 'delivered', "{$dispatch->dispatch_number} delivered on ".$dispatch->delivered_on->format('d M Y'));
            $this->finish($order);

            return $dispatch;
        });
    }

    /** Undoes a wrongly entered dispatch. The record stays, marked reversed, and its quantity is pending again. */
    public function reverse(Dispatch $dispatch, string $reason, ?int $lockVersion): Dispatch
    {
        return DB::transaction(function () use ($dispatch, $reason, $lockVersion) {
            $order = Order::whereKey($dispatch->order_id)->lockForUpdate()->firstOrFail();
            $dispatch = $this->lockAndCheck($dispatch, $lockVersion);

            if (! $dispatch->isActive()) {
                throw ValidationException::withMessages(['dispatch' => 'This dispatch is already reversed.']);
            }
            $invoice = Invoice::active()->where('dispatch_id', $dispatch->id)->first();
            if ($invoice) {
                throw ValidationException::withMessages(['dispatch' => "Invoice {$invoice->invoice_number} is linked to this dispatch. Cancel the invoice first."]);
            }

            $lines = OrderLine::whereIn('id', $dispatch->lines()->pluck('order_line_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($dispatch->lines as $dl) {
                $line = $lines[$dl->order_line_id];
                if ($line->dispatched_qty - $dl->qty < $line->returned_qty || $line->dispatched_free_qty - $dl->free_qty < $line->returned_free_qty) {
                    throw ValidationException::withMessages(['dispatch' => "{$line->product_name}: returns are logged against this quantity. Cancel those returns first."]);
                }
            }
            foreach ($dispatch->lines as $dl) {
                $line = $lines[$dl->order_line_id];
                $line->dispatched_qty -= $dl->qty;
                $line->dispatched_free_qty -= $dl->free_qty;
                $line->save();
            }

            $dispatch->status = DispatchStatus::Reversed;
            $dispatch->reversed_at = now();
            $dispatch->reversal_reason = $reason;
            $dispatch->lock_version++;
            $dispatch->save();

            $this->orders->event($order, 'dispatch_reversed', "Dispatch {$dispatch->dispatch_number} reversed — {$reason}");
            $this->finish($order);

            return $dispatch;
        });
    }

    private function finish(Order $order): void
    {
        $this->orders->refreshStatus($order);
        $order->lock_version++;
        $order->save();
    }

    private function lockAndCheck(Dispatch $dispatch, ?int $lockVersion): Dispatch
    {
        $fresh = Dispatch::whereKey($dispatch->id)->lockForUpdate()->firstOrFail();
        if ($lockVersion !== null && $fresh->lock_version !== $lockVersion) {
            throw ValidationException::withMessages(['dispatch' => 'This dispatch was changed by someone else after you opened it. Reload the page and try again.']);
        }

        return $fresh;
    }
}
