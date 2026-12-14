<?php

namespace App\Services\Fulfilment;

use App\Enums\CreditNoteStatus;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\SalesReturn;
use App\Models\User;
use App\Services\Orders\OrderService;
use App\Support\DocumentNumber;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A return is logged against its original transaction: an invoice, or an order's dispatched goods.
 * It does not change what the customer owes; a confirmed credit note does that.
 * When a replacement is agreed, the returned quantity is pending dispatch on the order again.
 */
class ReturnService
{
    public function __construct(private OrderService $orders) {}

    /**
     * @param  array<string, mixed>  $header  invoice_id or order_id, return_date, reason, replacement, remarks
     * @param  array<int|string, array{qty?: mixed, free_qty?: mixed}>  $quantities  keyed by invoice line id (invoice) or order line id (order)
     */
    public function create(User $user, array $header, array $quantities): SalesReturn
    {
        return DB::transaction(function () use ($user, $header, $quantities) {
            $invoice = null;
            $invoiceLines = collect();

            if (! empty($header['invoice_id'])) {
                $invoice = Invoice::whereKey($header['invoice_id'])->lockForUpdate()->firstOrFail();
                if (! $invoice->isActive()) {
                    throw ValidationException::withMessages(['invoice_id' => 'This invoice is cancelled.']);
                }
                $header['order_id'] = $invoice->order_id;
                $invoiceLines = $invoice->lines()->lockForUpdate()->get()->keyBy('id');
            }

            $order = ! empty($header['order_id']) ? Order::whereKey($header['order_id'])->lockForUpdate()->firstOrFail() : null;
            if (! $invoice && (! $order || $order->isDraft())) {
                throw ValidationException::withMessages(['order_id' => 'Choose the invoice or confirmed order the goods came from.']);
            }
            $orderLines = $order ? $order->lines()->lockForUpdate()->get()->keyBy('id') : collect();
            $replacement = (bool) ($header['replacement'] ?? false);

            $errors = [];
            $rows = [];
            foreach ($quantities as $key => $q) {
                $qty = (int) ($q['qty'] ?? 0);
                $free = (int) ($q['free_qty'] ?? 0);
                if ($qty === 0 && $free === 0) {
                    continue;
                }
                if ($qty < 0 || $free < 0) {
                    $errors["lines.{$key}.qty"] = 'Quantities cannot be negative.';

                    continue;
                }

                /** @var InvoiceLine|null $invoiceLine */
                $invoiceLine = $invoice ? $invoiceLines->get((int) $key) : null;
                /** @var OrderLine|null $orderLine */
                $orderLine = $invoice ? ($invoiceLine?->order_line_id ? $orderLines->get($invoiceLine->order_line_id) : null) : $orderLines->get((int) $key);

                if (! $invoiceLine && ! $orderLine) {
                    $errors["lines.{$key}.qty"] = 'This line is not on the original transaction.';

                    continue;
                }
                $name = $invoiceLine?->product_name ?? $orderLine->product_name;

                if ($invoiceLine && ($qty > $invoiceLine->returnableQty() || $free > $invoiceLine->returnableFreeQty())) {
                    $errors["lines.{$key}.qty"] = "{$name}: at most {$invoiceLine->returnableQty()} + {$invoiceLine->returnableFreeQty()} free can be returned against this invoice.";

                    continue;
                }
                // Goods can only come back if they were dispatched.
                if ($orderLine && ($qty > $orderLine->returnableQty() || $free > $orderLine->returnableFreeQty())) {
                    $errors["lines.{$key}.qty"] = "{$name}: only {$orderLine->returnableQty()} + {$orderLine->returnableFreeQty()} free dispatched and not yet returned.";

                    continue;
                }
                if ($replacement && ! $orderLine) {
                    $errors["lines.{$key}.qty"] = "{$name} is not on an order, so a replacement cannot be scheduled. Untick replacement or log it against the order.";

                    continue;
                }
                $rows[] = [$invoiceLine, $orderLine, $qty, $free];
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            if (! $rows) {
                throw ValidationException::withMessages(['lines' => 'Enter the returned quantity on at least one line.']);
            }

            $return = new SalesReturn([
                'customer_id' => $invoice?->customer_id ?? $order->customer_id,
                'invoice_id' => $invoice?->id,
                'order_id' => $order?->id,
                'return_date' => $header['return_date'],
                'reason' => $header['reason'],
                'replacement' => $replacement,
                'remarks' => $header['remarks'] ?? null,
            ]);
            $return->user_id = $user->id;
            $return->return_number = DocumentNumber::next($user->workspace_id, 'return', 'SR', Carbon::parse($header['return_date']));
            $return->save();

            $values = [];
            $summary = [];
            foreach ($rows as [$invoiceLine, $orderLine, $qty, $free]) {
                $amount = $invoiceLine
                    ? Money::proportion((string) $invoiceLine->line_total, $qty, $invoiceLine->qty)
                    : $orderLine->valueOf($qty);
                $values[] = $amount;

                $return->lines()->create([
                    'invoice_line_id' => $invoiceLine?->id,
                    'order_line_id' => $orderLine?->id,
                    'product_id' => $invoiceLine?->product_id ?? $orderLine->product_id,
                    'product_name' => $invoiceLine?->product_name ?? $orderLine->product_name,
                    'product_code' => $invoiceLine?->product_code ?? $orderLine->product_code,
                    'qty' => $qty,
                    'free_qty' => $free,
                    'rate' => $invoiceLine?->rate ?? $orderLine->rate,
                    'amount' => $amount,
                ]);

                if ($invoiceLine) {
                    $invoiceLine->returned_qty += $qty;
                    $invoiceLine->returned_free_qty += $free;
                    $invoiceLine->save();
                }
                if ($orderLine) {
                    $orderLine->returned_qty += $qty;
                    $orderLine->returned_free_qty += $free;
                    if ($replacement) {
                        $orderLine->replacement_qty += $qty;
                        $orderLine->replacement_free_qty += $free;
                    }
                    $orderLine->save();
                }
                $summary[] = ($invoiceLine?->product_name ?? $orderLine->product_name).' '.$qty.($free ? " + {$free} free" : '');
            }

            $return->value = Money::add(...$values);
            $return->save();

            if ($order) {
                $this->orders->event($order, 'returned', "Return {$return->return_number}: ".implode('; ', $summary)
                    .' — '.$return->reason->label().($replacement ? ' (replacement agreed)' : ''));
                $this->finish($order);
            }

            return $return;
        });
    }

    /** Cancels a wrongly logged return and puts the counters back. */
    public function cancel(SalesReturn $return, string $reason): SalesReturn
    {
        return DB::transaction(function () use ($return, $reason) {
            $order = $return->order_id ? Order::whereKey($return->order_id)->lockForUpdate()->firstOrFail() : null;
            $return = SalesReturn::whereKey($return->id)->lockForUpdate()->firstOrFail();

            if (! $return->isActive()) {
                throw ValidationException::withMessages(['return' => 'This return is already cancelled.']);
            }
            if ($return->creditNotes()->where('status', '!=', CreditNoteStatus::Cancelled->value)->exists()) {
                throw ValidationException::withMessages(['return' => 'A credit note is recorded for this return. Cancel it first.']);
            }

            $lines = $return->lines()->get();
            $orderLines = OrderLine::whereIn('id', $lines->pluck('order_line_id')->filter())->lockForUpdate()->get()->keyBy('id');
            $invoiceLines = InvoiceLine::whereIn('id', $lines->pluck('invoice_line_id')->filter())->lockForUpdate()->get()->keyBy('id');

            foreach ($lines as $line) {
                $orderLine = $orderLines->get($line->order_line_id);
                if ($return->replacement && $orderLine && ($orderLine->pendingQty() < $line->qty || $orderLine->pendingFreeQty() < $line->free_qty)) {
                    throw ValidationException::withMessages(['return' => "{$line->product_name}: the replacement has already been dispatched, so this return cannot be cancelled."]);
                }
            }

            foreach ($lines as $line) {
                if ($invoiceLine = $invoiceLines->get($line->invoice_line_id)) {
                    $invoiceLine->returned_qty -= $line->qty;
                    $invoiceLine->returned_free_qty -= $line->free_qty;
                    $invoiceLine->save();
                }
                if ($orderLine = $orderLines->get($line->order_line_id)) {
                    $orderLine->returned_qty -= $line->qty;
                    $orderLine->returned_free_qty -= $line->free_qty;
                    if ($return->replacement) {
                        $orderLine->replacement_qty -= $line->qty;
                        $orderLine->replacement_free_qty -= $line->free_qty;
                    }
                    $orderLine->save();
                }
            }

            $return->status = \App\Enums\DocumentStatus::Cancelled;
            $return->cancelled_at = now();
            $return->cancel_reason = $reason;
            $return->save();

            if ($order) {
                $this->orders->event($order, 'return_cancelled', "Return {$return->return_number} cancelled — {$reason}");
                $this->finish($order);
            }

            return $return;
        });
    }

    private function finish(Order $order): void
    {
        $this->orders->refreshStatus($order);
        $order->lock_version++;
        $order->save();
    }
}
