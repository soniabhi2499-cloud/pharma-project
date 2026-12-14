<?php

namespace App\Services\Fulfilment;

use App\Enums\CreditNoteStatus;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\SalesReturn;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A credit note is recorded as pending and changes nothing until it is confirmed.
 * Confirming it reduces the invoice balance; cancelling a confirmed note restores it.
 */
class CreditNoteService
{
    /** @param array<string, mixed> $data credit_note_number, invoice_id, sales_return_id, credit_date, amount, reason */
    public function create(User $user, array $data): CreditNote
    {
        return DB::transaction(function () use ($user, $data) {
            $invoice = Invoice::whereKey($data['invoice_id'])->lockForUpdate()->firstOrFail();
            if (! $invoice->isActive()) {
                throw ValidationException::withMessages(['invoice_id' => 'This invoice is cancelled.']);
            }
            if (Carbon::parse($data['credit_date'])->lt($invoice->invoice_date)) {
                throw ValidationException::withMessages(['credit_date' => 'The credit note date cannot be before the invoice date.']);
            }

            if (! empty($data['sales_return_id'])) {
                $return = SalesReturn::findOrFail($data['sales_return_id']);
                if (! $return->isActive() || $return->customer_id !== $invoice->customer_id
                    || ($return->invoice_id && $return->invoice_id !== $invoice->id)) {
                    throw ValidationException::withMessages(['sales_return_id' => 'The return must be an active return of this invoice\'s customer.']);
                }
            }

            $number = Invoice::normaliseNumber($data['credit_note_number']);
            if (CreditNote::where('status', '!=', CreditNoteStatus::Cancelled->value)->where('credit_note_number', $number)->exists()) {
                throw ValidationException::withMessages(['credit_note_number' => "Credit note {$number} is already recorded."]);
            }

            $amount = Money::round((string) $data['amount']);
            $this->assertWithinBalance($invoice, $amount, 'amount');

            $note = new CreditNote([
                'credit_note_number' => $number,
                'invoice_id' => $invoice->id,
                'sales_return_id' => $data['sales_return_id'] ?? null,
                'credit_date' => $data['credit_date'],
                'amount' => $amount,
                'reason' => $data['reason'],
            ]);
            $note->user_id = $user->id;
            $note->customer_id = $invoice->customer_id;
            $note->save();

            return $note;
        });
    }

    public function confirm(CreditNote $note, User $user, ?int $lockVersion): CreditNote
    {
        return DB::transaction(function () use ($note, $user, $lockVersion) {
            $invoice = Invoice::whereKey($note->invoice_id)->lockForUpdate()->firstOrFail();
            $note = $this->lockAndCheck($note, $lockVersion);

            if ($note->status !== CreditNoteStatus::Pending) {
                throw ValidationException::withMessages(['credit_note' => 'Only a credit note awaiting confirmation can be confirmed.']);
            }
            if (! $invoice->isActive()) {
                throw ValidationException::withMessages(['credit_note' => 'The invoice is cancelled.']);
            }
            $this->assertWithinBalance($invoice, (string) $note->amount, 'credit_note');

            $invoice->credited_amount = Money::add((string) $invoice->credited_amount, (string) $note->amount);
            InvoiceService::refreshBalance($invoice);
            $invoice->lock_version++;
            $invoice->save();

            $note->status = CreditNoteStatus::Confirmed;
            $note->confirmed_at = now();
            $note->confirmed_by = $user->id;
            $note->lock_version++;
            $note->save();

            return $note;
        });
    }

    public function cancel(CreditNote $note, string $reason, ?int $lockVersion): CreditNote
    {
        return DB::transaction(function () use ($note, $reason, $lockVersion) {
            $invoice = Invoice::whereKey($note->invoice_id)->lockForUpdate()->firstOrFail();
            $note = $this->lockAndCheck($note, $lockVersion);

            if ($note->status === CreditNoteStatus::Cancelled) {
                throw ValidationException::withMessages(['credit_note' => 'This credit note is already cancelled.']);
            }

            if ($note->status === CreditNoteStatus::Confirmed) {
                $invoice->credited_amount = Money::sub((string) $invoice->credited_amount, (string) $note->amount);
                InvoiceService::refreshBalance($invoice);
                $invoice->lock_version++;
                $invoice->save();
            }

            $note->status = CreditNoteStatus::Cancelled;
            $note->cancelled_at = now();
            $note->cancel_reason = $reason;
            $note->lock_version++;
            $note->save();

            return $note;
        });
    }

    private function assertWithinBalance(Invoice $invoice, string $amount, string $field): void
    {
        if (bccomp($amount, (string) $invoice->balance, 2) > 0) {
            throw ValidationException::withMessages([$field => 'The credit cannot be more than the invoice balance of '.Money::inr($invoice->balance).'.']);
        }
    }

    private function lockAndCheck(CreditNote $note, ?int $lockVersion): CreditNote
    {
        $fresh = CreditNote::whereKey($note->id)->lockForUpdate()->firstOrFail();
        if ($lockVersion !== null && $fresh->lock_version !== $lockVersion) {
            throw ValidationException::withMessages(['credit_note' => 'This credit note was changed by someone else after you opened it. Reload the page and try again.']);
        }

        return $fresh;
    }
}
