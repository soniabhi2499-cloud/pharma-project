<?php

namespace App\Services\Fulfilment;

use App\Enums\CreditNoteStatus;
use App\Enums\DocumentStatus;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use App\Services\Orders\OrderService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records the company's invoices for tracking (not a statutory invoice generator). Amounts are recomputed
 * here from quantity, rate, discount and GST; the round-off brings the total in line with the paper invoice.
 */
class InvoiceService
{
    public function __construct(private OrderService $orders) {}

    /**
     * @param  array<string, mixed>  $header  invoice_number, customer_id, order_id, dispatch_id, invoice_date, credit_days, round_off, remarks
     * @param  list<array{product_id: int, order_line_id?: ?int, qty: int, free_qty?: ?int, rate: string, discount_percent?: ?string}>  $lines
     */
    public function create(User $user, array $header, array $lines): Invoice
    {
        return DB::transaction(function () use ($user, $header, $lines) {
            $order = null;
            $orderLines = collect();

            if (! empty($header['order_id'])) {
                $order = Order::whereKey($header['order_id'])->lockForUpdate()->firstOrFail();
                if ($order->isDraft()) {
                    throw ValidationException::withMessages(['order_id' => 'Confirm the order before recording an invoice against it.']);
                }
                $header['customer_id'] = $order->customer_id;
                $orderLines = $order->lines()->lockForUpdate()->get()->keyBy('id');
            }

            if (! empty($header['dispatch_id'])) {
                $dispatch = Dispatch::find($header['dispatch_id']);
                if (! $dispatch || ! $dispatch->isActive() || $dispatch->order_id !== $order?->id) {
                    throw ValidationException::withMessages(['dispatch_id' => 'The dispatch must be an active dispatch of this order.']);
                }
            }

            $customer = Customer::findOrFail($header['customer_id']);
            $number = Invoice::normaliseNumber($header['invoice_number']);
            $this->assertNumberIsFree($number);

            $products = Product::whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
            $errors = [];
            $rows = [];

            foreach ($lines as $i => $input) {
                $product = $products->get((int) $input['product_id']);
                $qty = (int) $input['qty'];
                $free = (int) ($input['free_qty'] ?? 0);
                $orderLine = null;

                if (! empty($input['order_line_id'])) {
                    /** @var OrderLine|null $orderLine */
                    $orderLine = $orderLines->get((int) $input['order_line_id']);
                    if (! $orderLine || $orderLine->product_id !== $product->id) {
                        $errors["lines.{$i}.product_id"] = 'This line does not match a product on the order.';

                        continue;
                    }
                    if ($qty > $orderLine->unbilledQty()) {
                        $errors["lines.{$i}.qty"] = "{$orderLine->product_name}: only {$orderLine->unbilledQty()} left to bill on this order.";
                    }
                    if ($free > $orderLine->unbilledFreeQty()) {
                        $errors["lines.{$i}.free_qty"] = "{$orderLine->product_name}: only {$orderLine->unbilledFreeQty()} free left to bill.";
                    }
                }
                $rows[] = [$input, $product, $orderLine, $qty, $free];
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $invoice = new Invoice([
                'invoice_number' => $number,
                'customer_id' => $customer->id,
                'order_id' => $order?->id,
                'dispatch_id' => $header['dispatch_id'] ?? null,
                'invoice_date' => $header['invoice_date'],
                'credit_days' => $header['credit_days'] ?? $customer->credit_days ?? 0,
                'round_off' => Money::round((string) ($header['round_off'] ?? '0')),
                'remarks' => $header['remarks'] ?? null,
            ]);
            $invoice->user_id = $user->id;
            $invoice->due_date = Carbon::parse($invoice->invoice_date)->addDays($invoice->credit_days);
            $invoice->save();

            $sequence = 0;
            foreach ($rows as [$input, $product, $orderLine, $qty, $free]) {
                $rate = Money::round((string) $input['rate']);
                $discount = Money::round((string) ($input['discount_percent'] ?? '0'));
                // An order line keeps the GST rate it was booked with.
                $gst = (string) ($orderLine?->gst_rate ?? $product->gst_rate);

                $invoice->lines()->create(Money::line($qty, $rate, $discount, $gst) + [
                    'order_line_id' => $orderLine?->id,
                    'product_id' => $product->id,
                    'sequence' => ++$sequence,
                    'product_code' => $orderLine?->product_code ?? $product->code,
                    'product_name' => $orderLine?->product_name ?? $product->name,
                    'pack_size' => $orderLine?->pack_size ?? $product->pack_size,
                    'unit' => $orderLine?->unit ?? $product->unit,
                    'qty' => $qty,
                    'free_qty' => $free,
                    'rate' => $rate,
                    'discount_percent' => $discount,
                    'gst_rate' => $gst,
                ]);

                if ($orderLine) {
                    $orderLine->billed_qty += $qty;
                    $orderLine->billed_free_qty += $free;
                    $orderLine->save();
                }
            }

            $this->recalculate($invoice);

            if ($order) {
                $this->orders->event($order, 'invoiced', "Invoice {$invoice->invoice_number} recorded · ".Money::inr($invoice->total));
            }

            return $invoice;
        });
    }

    /**
     * Records a due that existed before the CRM was used: an "opening" invoice with no lines.
     *
     * @param  array<string, mixed>  $data  customer_id, invoice_number, invoice_date, due_date (or credit_days), amount, remarks
     */
    public function createOpening(User $user, array $data): Invoice
    {
        return DB::transaction(function () use ($user, $data) {
            $customer = Customer::findOrFail($data['customer_id']);
            $number = Invoice::normaliseNumber($data['invoice_number']);
            $this->assertNumberIsFree($number);

            $date = Carbon::parse($data['invoice_date']);
            $due = ! empty($data['due_date'])
                ? Carbon::parse($data['due_date'])
                : $date->copy()->addDays((int) ($data['credit_days'] ?? $customer->credit_days ?? 0));
            if ($due->lt($date)) {
                throw ValidationException::withMessages(['due_date' => 'The due date cannot be before the invoice date.']);
            }

            $amount = Money::round((string) $data['amount']);
            $invoice = new Invoice([
                'invoice_number' => $number,
                'customer_id' => $customer->id,
                'invoice_date' => $date->toDateString(),
                'credit_days' => (int) $date->diffInDays($due),
                'remarks' => $data['remarks'] ?? null,
            ]);
            $invoice->is_opening = true;
            $invoice->user_id = $user->id;
            $invoice->due_date = $due->toDateString();
            $invoice->gross_total = $amount;
            $invoice->taxable_total = $amount;
            $invoice->total = $amount;
            self::refreshBalance($invoice);
            $invoice->save();

            return $invoice;
        });
    }

    /** Number, date, credit period and remarks can be corrected; lines are fixed (cancel and re-enter instead). */
    public function updateHeader(Invoice $invoice, array $data, ?int $lockVersion): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $lockVersion) {
            $invoice = $this->lockAndCheck($invoice, $lockVersion);
            if (! $invoice->isActive()) {
                throw ValidationException::withMessages(['invoice' => 'A cancelled invoice cannot be edited.']);
            }

            $number = Invoice::normaliseNumber($data['invoice_number']);
            $this->assertNumberIsFree($number, $invoice->id);

            $invoice->fill([
                'invoice_number' => $number,
                'invoice_date' => $data['invoice_date'],
                'credit_days' => $data['credit_days'],
                'remarks' => $data['remarks'] ?? null,
            ]);
            $invoice->due_date = Carbon::parse($invoice->invoice_date)->addDays($invoice->credit_days);

            if ($invoice->isDirty()) {
                $invoice->lock_version++;
                $invoice->save();
            }

            return $invoice;
        });
    }

    /** Cancels a wrongly entered invoice. Its billed quantity becomes billable again; the record is kept. */
    public function cancel(Invoice $invoice, string $reason, ?int $lockVersion): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason, $lockVersion) {
            $invoice = $this->lockAndCheck($invoice, $lockVersion);

            if (! $invoice->isActive()) {
                throw ValidationException::withMessages(['invoice' => 'This invoice is already cancelled.']);
            }
            if ($invoice->creditNotes()->where('status', '!=', CreditNoteStatus::Cancelled->value)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Credit notes are recorded against this invoice. Cancel them first.']);
            }
            if ($invoice->returns()->where('status', DocumentStatus::Active->value)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Returns are logged against this invoice. Cancel them first.']);
            }
            if (bccomp((string) $invoice->paid_amount, '0', 2) > 0) {
                throw ValidationException::withMessages(['invoice' => 'Payments are allocated to this invoice. Reverse them first.']);
            }

            $lines = $invoice->lines()->whereNotNull('order_line_id')->get();
            $orderLines = OrderLine::whereIn('id', $lines->pluck('order_line_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($lines as $line) {
                $orderLine = $orderLines[$line->order_line_id];
                $orderLine->billed_qty -= $line->qty;
                $orderLine->billed_free_qty -= $line->free_qty;
                $orderLine->save();
            }

            $invoice->status = DocumentStatus::Cancelled;
            $invoice->cancelled_at = now();
            $invoice->cancel_reason = $reason;
            $invoice->balance = '0.00';
            $invoice->lock_version++;
            $invoice->save();

            if ($invoice->order_id) {
                $this->orders->event(Order::findOrFail($invoice->order_id), 'invoice_cancelled', "Invoice {$invoice->invoice_number} cancelled — {$reason}");
            }

            return $invoice;
        });
    }

    /** balance = total − confirmed credit notes − payments. */
    public static function refreshBalance(Invoice $invoice): void
    {
        $invoice->balance = $invoice->isActive()
            ? Money::sub(Money::sub((string) $invoice->total, (string) $invoice->credited_amount), (string) $invoice->paid_amount)
            : '0.00';
    }

    private function recalculate(Invoice $invoice): void
    {
        $lines = $invoice->lines()->get();
        $sum = fn (string $column) => Money::add(...$lines->map(fn ($l) => (string) $l->{$column})->all());

        $invoice->gross_total = $sum('gross_amount');
        $invoice->discount_total = $sum('discount_amount');
        $invoice->taxable_total = $sum('taxable_amount');
        $invoice->tax_total = $sum('tax_amount');
        $invoice->total = Money::add($sum('line_total'), (string) $invoice->round_off);
        self::refreshBalance($invoice);
        $invoice->save();
    }

    private function assertNumberIsFree(string $number, ?int $exceptId = null): void
    {
        $taken = Invoice::active()->where('invoice_number', $number)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['invoice_number' => "Invoice {$number} is already recorded."]);
        }
    }

    private function lockAndCheck(Invoice $invoice, ?int $lockVersion): Invoice
    {
        $fresh = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
        if ($lockVersion !== null && $fresh->lock_version !== $lockVersion) {
            throw ValidationException::withMessages(['invoice' => 'This invoice was changed by someone else after you opened it. Reload the page and try again.']);
        }

        return $fresh;
    }
}
