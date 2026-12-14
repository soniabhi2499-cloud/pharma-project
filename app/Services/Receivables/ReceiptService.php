<?php

namespace App\Services\Receivables;

use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Fulfilment\InvoiceService;
use App\Support\DocumentNumber;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records collections and applies them to invoices. Every write locks the invoices it touches, so an
 * invoice can never be paid beyond its balance, and a receipt never allocates more than its amount.
 */
class ReceiptService
{
    /**
     * @param  array<string, mixed>  $data  customer_id, receipt_date, amount, mode, reference, instrument_date, bank, notes
     * @param  array<int|string, mixed>  $allocations  invoice id => amount (blank or zero entries are ignored)
     * @return array{0: Receipt, 1: bool} the receipt, and whether it was created now (false: the same form was submitted before)
     */
    public function record(User $user, array $data, array $allocations, ?string $idempotencyKey): array
    {
        if ($idempotencyKey && ($existing = Receipt::where('idempotency_key', $idempotencyKey)->first())) {
            return [$existing, false];
        }

        try {
            $receipt = DB::transaction(function () use ($user, $data, $allocations, $idempotencyKey) {
                $amount = Money::round((string) $data['amount']);
                if (bccomp($amount, '0', 2) <= 0) {
                    throw ValidationException::withMessages(['amount' => 'The amount must be more than zero.']);
                }

                $reference = trim((string) ($data['reference'] ?? '')) ?: null;
                if ($reference && Receipt::active()->where('customer_id', $data['customer_id'])
                    ->where('mode', $data['mode'])->where('reference', $reference)->exists()) {
                    throw ValidationException::withMessages(['reference' => "A receipt with reference {$reference} is already recorded for this customer."]);
                }

                $receipt = new Receipt(array_merge($data, ['amount' => $amount, 'reference' => $reference]));
                $receipt->user_id = $user->id;
                $receipt->idempotency_key = $idempotencyKey;
                $receipt->receipt_number = DocumentNumber::next($user->workspace_id, 'receipt', 'RC', Carbon::parse($data['receipt_date']));
                $receipt->allocated_amount = '0.00';
                $receipt->unallocated_amount = $amount;
                $receipt->save();

                $this->apply($receipt, $user, $allocations, $receipt->receipt_date);

                return $receipt;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two submissions of the same form raced; the first one won.
            if ($idempotencyKey && ($existing = Receipt::where('idempotency_key', $idempotencyKey)->first())) {
                return [$existing, false];
            }
            throw $e;
        }

        return [$receipt, true];
    }

    /** Applies the unallocated part (advance) of a receipt to invoices. */
    public function allocate(Receipt $receipt, User $user, array $allocations, ?int $lockVersion): Receipt
    {
        return DB::transaction(function () use ($receipt, $user, $allocations, $lockVersion) {
            $receipt = $this->lockAndCheck($receipt, $lockVersion);
            if (! $receipt->isActive()) {
                throw ValidationException::withMessages(['receipt' => 'This receipt is reversed.']);
            }

            $this->apply($receipt, $user, $allocations, today(), requireSome: true);

            return $receipt;
        });
    }

    /** Reverses a receipt entered by mistake (or a bounced cheque). Its allocations stop counting; the record is kept. */
    public function reverse(Receipt $receipt, string $reason, ?int $lockVersion): Receipt
    {
        return DB::transaction(function () use ($receipt, $reason, $lockVersion) {
            $receipt = $this->lockAndCheck($receipt, $lockVersion);
            if (! $receipt->isActive()) {
                throw ValidationException::withMessages(['receipt' => 'This receipt is already reversed.']);
            }

            $allocations = $receipt->allocations()->get();
            $invoices = Invoice::whereIn('id', $allocations->pluck('invoice_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($allocations as $allocation) {
                $invoice = $invoices[$allocation->invoice_id];
                $invoice->paid_amount = Money::sub((string) $invoice->paid_amount, (string) $allocation->amount);
                InvoiceService::refreshBalance($invoice);
                $invoice->lock_version++;
                $invoice->save();
            }

            $receipt->status = \App\Enums\ReceiptStatus::Reversed;
            $receipt->reversed_at = now();
            $receipt->reversal_reason = $reason;
            $receipt->lock_version++;
            $receipt->save();

            return $receipt;
        });
    }

    /**
     * @param  array<int|string, mixed>  $allocations  invoice id => amount
     */
    private function apply(Receipt $receipt, User $user, array $allocations, Carbon $on, bool $requireSome = false): void
    {
        $wanted = [];
        foreach ($allocations as $invoiceId => $value) {
            if ($value === null || trim((string) $value) === '' || ! is_numeric($value)) {
                continue;
            }
            $value = Money::round((string) $value);
            if (bccomp($value, '0', 2) < 0) {
                throw ValidationException::withMessages(["allocations.{$invoiceId}" => 'Allocations cannot be negative.']);
            }
            if (bccomp($value, '0', 2) > 0) {
                $wanted[(int) $invoiceId] = $value;
            }
        }

        if ($wanted === []) {
            if ($requireSome) {
                throw ValidationException::withMessages(['allocations' => 'Enter an amount against at least one invoice.']);
            }

            return;
        }

        $total = Money::add(...array_values($wanted));
        if (bccomp($total, (string) $receipt->unallocated_amount, 2) > 0) {
            throw ValidationException::withMessages(['allocations' => 'Allocations ('.Money::inr($total).') are more than the amount available ('.Money::inr($receipt->unallocated_amount).').']);
        }

        $invoices = Invoice::whereIn('id', array_keys($wanted))->lockForUpdate()->get()->keyBy('id');
        $errors = [];
        foreach ($wanted as $invoiceId => $value) {
            $invoice = $invoices->get($invoiceId);
            if (! $invoice || $invoice->customer_id !== $receipt->customer_id || ! $invoice->isActive()) {
                $errors["allocations.{$invoiceId}"] = 'This is not an active invoice of the customer.';
            } elseif (bccomp($value, (string) $invoice->balance, 2) > 0) {
                $errors["allocations.{$invoiceId}"] = "Invoice {$invoice->invoice_number}: more than its balance of ".Money::inr($invoice->balance).'.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($wanted as $invoiceId => $value) {
            $invoice = $invoices[$invoiceId];
            $receipt->allocations()->create([
                'invoice_id' => $invoice->id,
                'user_id' => $user->id,
                'amount' => $value,
                // An allocation cannot take effect before the invoice exists.
                'allocated_on' => $on->max($invoice->invoice_date)->toDateString(),
            ]);

            $invoice->paid_amount = Money::add((string) $invoice->paid_amount, $value);
            InvoiceService::refreshBalance($invoice);
            $invoice->lock_version++;
            $invoice->save();
        }

        $receipt->allocated_amount = Money::add((string) $receipt->allocated_amount, $total);
        $receipt->unallocated_amount = Money::sub((string) $receipt->amount, (string) $receipt->allocated_amount);
        $receipt->lock_version++;
        $receipt->save();
    }

    private function lockAndCheck(Receipt $receipt, ?int $lockVersion): Receipt
    {
        $fresh = Receipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
        if ($lockVersion !== null && $fresh->lock_version !== $lockVersion) {
            throw ValidationException::withMessages(['receipt' => 'This receipt was changed by someone else after you opened it. Reload the page and try again.']);
        }

        return $fresh;
    }
}
