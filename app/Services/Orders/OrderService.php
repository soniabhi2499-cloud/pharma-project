<?php

namespace App\Services\Orders;

use App\Enums\DispatchStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use App\Support\DocumentNumber;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The server is the authority for order values and status: line amounts are recomputed here from
 * quantity, rate, discount and the product's GST rate, whatever the browser showed.
 */
class OrderService
{
    /**
     * Creates or replaces a draft order.
     *
     * @param  array<string, mixed>  $header  customer_id, doctor_id, visit_id, order_date, expected_dispatch_date, remarks
     * @param  list<array{product_id: int, qty: int, free_qty?: ?int, rate: string, discount_percent?: ?string}>  $lines
     */
    public function saveDraft(User $user, array $header, array $lines, ?Order $order = null, ?int $lockVersion = null): Order
    {
        return DB::transaction(function () use ($user, $header, $lines, $order, $lockVersion) {
            $creating = $order === null;

            if ($creating) {
                $order = new Order;
                $order->user_id = $user->id;
            } else {
                $order = $this->lockAndCheck($order, $lockVersion);
                if (! $order->isDraft()) {
                    throw ValidationException::withMessages(['order' => 'Only draft orders can be edited line by line.']);
                }
            }

            $order->fill($header);
            $order->lock_version = ($order->lock_version ?? 0) + 1;
            $order->save();

            $this->replaceLines($order, $lines);
            $this->recalculate($order);

            $this->event($order, $creating ? 'created' : 'edited', $creating ? 'Draft created' : 'Draft edited');

            return $order;
        });
    }

    /** Draft → Confirmed: assigns the order number. */
    public function confirm(Order $order, ?int $lockVersion = null): Order
    {
        return DB::transaction(function () use ($order, $lockVersion) {
            $order = $this->lockAndCheck($order, $lockVersion);

            if (! $order->isDraft()) {
                throw ValidationException::withMessages(['order' => 'This order is already '.$order->status->label().'.']);
            }
            if (! $order->lines()->exists()) {
                throw ValidationException::withMessages(['order' => 'Add at least one product before confirming.']);
            }
            if (! $order->customer->is_active) {
                throw ValidationException::withMessages(['order' => 'The customer is archived. Restore the customer or choose another one.']);
            }

            $order->order_number = DocumentNumber::next(
                $order->workspace_id, 'order', $order->workspace->order_prefix ?: 'SO', Carbon::parse($order->order_date),
            );
            $order->status = OrderStatus::Confirmed;
            $order->confirmed_at = now();
            $order->lock_version++;
            $order->save();

            $this->event($order, 'confirmed', 'Confirmed as '.$order->order_number.' · '.Money::inr($order->grand_total));

            return $order;
        });
    }

    /** Fields that may change after confirmation. Lines change only through cancellation (and, later, dispatch). */
    public function updateHeader(Order $order, array $header, ?int $lockVersion): Order
    {
        return DB::transaction(function () use ($order, $header, $lockVersion) {
            $order = $this->lockAndCheck($order, $lockVersion);
            $order->fill(array_intersect_key($header, array_flip(['doctor_id', 'expected_dispatch_date', 'remarks'])));

            if ($order->isDirty()) {
                $changed = implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), array_keys($order->getDirty())));
                $order->lock_version++;
                $order->save();
                $this->event($order, 'edited', 'Updated '.$changed);
            }

            return $order;
        });
    }

    /**
     * Cancels unfulfilled quantity on one or more lines.
     *
     * @param  array<int, array{qty?: ?int, free_qty?: ?int}>  $quantities  keyed by order line id
     */
    public function cancelQuantities(Order $order, User $user, array $quantities, string $reason, ?int $lockVersion = null): Order
    {
        return DB::transaction(function () use ($order, $user, $quantities, $reason, $lockVersion) {
            $order = $this->lockAndCheck($order, $lockVersion);

            if (! $order->status->isOpen()) {
                throw ValidationException::withMessages(['order' => 'Only confirmed orders with pending quantity can be cancelled.']);
            }

            $lines = $order->lines()->lockForUpdate()->get()->keyBy('id');
            $errors = [];
            $summary = [];

            foreach ($quantities as $lineId => $q) {
                $qty = (int) ($q['qty'] ?? 0);
                $free = (int) ($q['free_qty'] ?? 0);
                if ($qty === 0 && $free === 0) {
                    continue;
                }

                /** @var OrderLine|null $line */
                $line = $lines->get($lineId);
                if (! $line) {
                    $errors["lines.{$lineId}.qty"] = 'This line is not on the order.';

                    continue;
                }
                if ($qty < 0 || $qty > $line->pendingQty()) {
                    $errors["lines.{$lineId}.qty"] = "{$line->product_name}: you can cancel at most {$line->pendingQty()}.";

                    continue;
                }
                if ($free < 0 || $free > $line->pendingFreeQty()) {
                    $errors["lines.{$lineId}.free_qty"] = "{$line->product_name}: you can cancel at most {$line->pendingFreeQty()} free.";

                    continue;
                }

                $before = $line->net_amount;
                $line->cancelled_qty += $qty;
                $line->cancelled_free_qty += $free;
                $line->net_amount = Money::proportion($line->line_total, $line->qty - $line->cancelled_qty, $line->qty);
                $line->save();

                $line->cancellations()->create([
                    'user_id' => $user->id,
                    'qty' => $qty,
                    'free_qty' => $free,
                    'amount' => Money::sub($before, $line->net_amount),
                    'reason' => $reason,
                ]);

                $summary[] = $line->product_name.' '.$qty.($free ? " + {$free} free" : '');
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            if (! $summary) {
                throw ValidationException::withMessages(['lines' => 'Enter a quantity to cancel on at least one line.']);
            }

            $this->recalculate($order);
            $this->event($order, 'quantity_cancelled', 'Cancelled '.implode('; ', $summary).' — '.$reason);
            $this->refreshStatus($order);
            $order->lock_version++;
            $order->save();

            return $order;
        });
    }

    /** Cancels everything still pending on the order. */
    public function cancelRemaining(Order $order, User $user, string $reason, ?int $lockVersion = null): Order
    {
        $quantities = $order->lines()->get()
            ->mapWithKeys(fn (OrderLine $l) => [$l->id => ['qty' => $l->pendingQty(), 'free_qty' => $l->pendingFreeQty()]])
            ->all();

        return $this->cancelQuantities($order, $user, $quantities, $reason, $lockVersion);
    }

    /** Drafts were never booked, so they can be thrown away. The audit log keeps a copy. */
    public function discard(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lockAndCheck($order, null);
            if (! $order->isDraft()) {
                throw ValidationException::withMessages(['order' => 'Only drafts can be discarded. Cancel a confirmed order instead.']);
            }
            $order->delete();
        });
    }

    /**
     * Derives the status from line quantities and dispatch delivery. Called after cancellations, dispatches,
     * deliveries and returns; the caller saves the order.
     */
    public function refreshStatus(Order $order): void
    {
        if ($order->isDraft()) {
            return;
        }

        $lines = $order->lines()->get();
        $pending = $lines->sum(fn (OrderLine $l) => $l->pendingQty() + $l->pendingFreeQty());
        $dispatched = $lines->sum(fn (OrderLine $l) => $l->dispatched_qty + $l->dispatched_free_qty);

        // Delivery is confirmed per dispatch; the order is delivered once nothing is pending and every dispatch has arrived.
        $status = match (true) {
            $pending === 0 && $dispatched === 0 => OrderStatus::Cancelled,
            $pending === 0 => $order->dispatches()->where('status', DispatchStatus::InTransit->value)->exists()
                ? OrderStatus::Dispatched : OrderStatus::Delivered,
            $dispatched > 0 => OrderStatus::PartiallyDispatched,
            default => OrderStatus::Confirmed,
        };

        if ($status !== $order->status) {
            $order->status = $status;
            $order->cancelled_at = $status === OrderStatus::Cancelled ? now() : null;
            $order->delivered_at = $status === OrderStatus::Delivered ? now() : null;
            $this->event($order, 'status', 'Status: '.$status->label());
        }
    }

    private function replaceLines(Order $order, array $lines): void
    {
        $order->lines()->delete();

        $products = Product::whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $sequence = 0;

        foreach ($lines as $input) {
            $product = $products->get((int) $input['product_id']);
            $qty = (int) $input['qty'];
            $rate = Money::round((string) $input['rate']);
            $discount = Money::round((string) ($input['discount_percent'] ?? '0'));
            $amounts = Money::line($qty, $rate, $discount, (string) $product->gst_rate);

            $order->lines()->create($amounts + [
                'product_id' => $product->id,
                'sequence' => ++$sequence,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'pack_size' => $product->pack_size,
                'unit' => $product->unit,
                'mrp' => $product->mrp,
                'qty' => $qty,
                'free_qty' => (int) ($input['free_qty'] ?? 0),
                'rate' => $rate,
                'discount_percent' => $discount,
                'gst_rate' => $product->gst_rate,
                'net_amount' => $amounts['line_total'],
            ]);
        }
    }

    private function recalculate(Order $order): void
    {
        $lines = $order->lines()->get();
        $sum = fn (string $column) => Money::add(...$lines->map(fn ($l) => (string) $l->{$column})->all());

        $order->gross_total = $sum('gross_amount');
        $order->discount_total = $sum('discount_amount');
        $order->taxable_total = $sum('taxable_amount');
        $order->tax_total = $sum('tax_amount');
        $order->grand_total = $sum('line_total');
        $order->net_total = $sum('net_amount');
        $order->cancelled_total = Money::sub($order->grand_total, $order->net_total);
        $order->save();
    }

    /**
     * Locks the order row and rejects the change if someone else saved it since the form was opened.
     */
    private function lockAndCheck(Order $order, ?int $lockVersion): Order
    {
        $fresh = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

        if ($lockVersion !== null && $fresh->lock_version !== $lockVersion) {
            throw ValidationException::withMessages([
                'order' => 'This order was changed by someone else after you opened it. Reload the page and try again.',
            ]);
        }

        return $fresh;
    }

    /** Adds an entry to the order's timeline. */
    public function event(Order $order, string $event, string $description): void
    {
        OrderEvent::create([
            'order_id' => $order->id,
            'user_id' => auth()->id(),
            'event' => $event,
            'description' => $description,
        ]);
    }
}
