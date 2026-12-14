<?php

namespace App\Services\Receivables;

use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Running account of one customer: invoices (and opening dues) are debits; receipts and confirmed credit
 * notes are credits. Reversals and cancellations appear as separate entries on the day they happened,
 * so the original record and its correction are both visible.
 */
class CustomerLedger
{
    /**
     * @return array{opening: string, closing: string, debits: string, credits: string,
     *     entries: list<array{date: Carbon, type: string, number: string, description: string, debit: string, credit: string, balance: string, url: ?string}>}
     */
    public function build(Customer $customer, Carbon $from, Carbon $to): array
    {
        $all = $this->entries($customer);
        $fromDay = $from->copy()->startOfDay();
        $toDay = $to->copy()->endOfDay();

        $opening = '0.00';
        $debits = $credits = '0.00';
        $rows = [];
        foreach ($all as $entry) {
            if ($entry['date']->lt($fromDay)) {
                $opening = Money::sub(Money::add($opening, $entry['debit']), $entry['credit']);
            } elseif ($entry['date']->lte($toDay)) {
                $rows[] = $entry;
            }
        }

        $balance = $opening;
        foreach ($rows as &$row) {
            $balance = Money::sub(Money::add($balance, $row['debit']), $row['credit']);
            $row['balance'] = $balance;
            $debits = Money::add($debits, $row['debit']);
            $credits = Money::add($credits, $row['credit']);
        }

        return ['opening' => $opening, 'entries' => $rows, 'debits' => $debits, 'credits' => $credits, 'closing' => $balance];
    }

    /**
     * Today's position from the live balances; equals the ledger's closing balance up to today.
     *
     * @return array{outstanding: string, advance: string, net: string}
     */
    public function position(Customer $customer): array
    {
        $outstanding = Money::round((string) Invoice::outstanding()->where('customer_id', $customer->id)->sum('balance'));
        $advance = Money::round((string) Receipt::active()->where('customer_id', $customer->id)->sum('unallocated_amount'));

        return ['outstanding' => $outstanding, 'advance' => $advance, 'net' => Money::sub($outstanding, $advance)];
    }

    /** @return list<array<string, mixed>> sorted by date */
    private function entries(Customer $customer): array
    {
        $entries = [];
        $add = function (Carbon $date, int $order, string $type, string $number, string $description, string $debit, string $credit, ?string $url) use (&$entries) {
            $entries[] = compact('date', 'order', 'type', 'number', 'description', 'debit', 'credit', 'url');
        };

        foreach (Invoice::where('customer_id', $customer->id)->with('order:id,order_number')->get() as $invoice) {
            $url = route('invoices.show', $invoice);
            $add($invoice->invoice_date->copy()->startOfDay(), 1, $invoice->is_opening ? 'Opening due' : 'Invoice', $invoice->invoice_number,
                ($invoice->is_opening ? 'Opening balance' : ($invoice->order ? 'Order '.$invoice->order->order_number : 'Invoice')).' · due '.$invoice->due_date->format('d M Y'),
                (string) $invoice->total, '0.00', $url);
            if ($invoice->cancelled_at) {
                $add($invoice->cancelled_at->copy(), 4, 'Invoice cancelled', $invoice->invoice_number, (string) $invoice->cancel_reason, '0.00', (string) $invoice->total, $url);
            }
        }

        foreach (Receipt::where('customer_id', $customer->id)->get() as $receipt) {
            $url = route('receipts.show', $receipt);
            $add($receipt->receipt_date->copy()->startOfDay(), 2, 'Receipt', $receipt->receipt_number,
                $receipt->mode->shortLabel().($receipt->reference ? ' · '.$receipt->reference : ''), '0.00', (string) $receipt->amount, $url);
            if ($receipt->reversed_at) {
                $add($receipt->reversed_at->copy(), 4, 'Receipt reversed', $receipt->receipt_number, (string) $receipt->reversal_reason, (string) $receipt->amount, '0.00', $url);
            }
        }

        foreach (CreditNote::where('customer_id', $customer->id)->whereNotNull('confirmed_at')->with('invoice:id,invoice_number')->get() as $note) {
            $url = route('credit-notes.show', $note);
            $add($note->confirmed_at->copy(), 3, 'Credit note', $note->credit_note_number,
                'Against '.$note->invoice->invoice_number.' · '.$note->reason, '0.00', (string) $note->amount, $url);
            if ($note->cancelled_at) {
                $add($note->cancelled_at->copy(), 4, 'Credit note cancelled', $note->credit_note_number, (string) $note->cancel_reason, (string) $note->amount, '0.00', $url);
            }
        }

        usort($entries, fn ($a, $b) => [$a['date']->toDateString(), $a['order'], $a['date']] <=> [$b['date']->toDateString(), $b['order'], $b['date']]);

        return $entries;
    }
}
