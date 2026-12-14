<?php

namespace App\Services\Receivables;

use App\Enums\CreditNoteStatus;
use App\Enums\DocumentStatus;
use App\Enums\ReceiptStatus;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Invoice balances and unapplied advances as they stood at the end of a given day.
 *
 * Everything is counted from its effective date: an invoice from its invoice date, an allocation from
 * its allocation date, a credit note from its confirmation. A reversed receipt, cancelled invoice or
 * cancelled credit note counts until the moment it was reversed or cancelled. Overdue age is always
 * measured from the invoice due date.
 */
class Ageing
{
    public const BANDS = [
        'not_due' => 'Not yet due',
        '1_30' => '1–30 days',
        '31_60' => '31–60 days',
        '61_90' => '61–90 days',
        '90_plus' => '90+ days',
    ];

    /**
     * Invoices with a balance at the end of $asOf.
     *
     * @return Collection<int, object{invoice: Invoice, balance: string, overdue_days: int, band: string}>
     */
    public function invoices(Carbon $asOf, ?int $customerId = null, ?int $territoryId = null): Collection
    {
        $end = $asOf->copy()->endOfDay();

        $invoices = Invoice::query()
            ->whereDate('invoice_date', '<=', $asOf)
            ->where(fn ($q) => $q->where('status', DocumentStatus::Active->value)->orWhere('cancelled_at', '>', $end))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->when($territoryId, fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('territory_id', $territoryId)))
            ->withSum(['allocations as paid_as_of' => fn ($q) => $q->whereDate('allocated_on', '<=', $asOf)
                ->whereHas('receipt', fn ($r) => $this->receiptStanding($r, $end))], 'amount')
            ->withSum(['creditNotes as credited_as_of' => fn ($q) => $q->whereNotNull('confirmed_at')->where('confirmed_at', '<=', $end)
                ->where(fn ($c) => $c->where('status', CreditNoteStatus::Confirmed->value)->orWhere('cancelled_at', '>', $end))], 'amount')
            ->with('customer:id,code,firm_name,territory_id')
            ->orderBy('due_date')->orderBy('id')
            ->get();

        return $invoices
            ->map(function (Invoice $invoice) use ($asOf) {
                $balance = Money::sub(Money::sub((string) $invoice->total, Money::round((string) ($invoice->paid_as_of ?? '0'))), Money::round((string) ($invoice->credited_as_of ?? '0')));
                $days = $invoice->due_date->lt($asOf->copy()->startOfDay()) ? (int) $invoice->due_date->diffInDays($asOf->copy()->startOfDay()) : 0;

                return (object) ['invoice' => $invoice, 'balance' => $balance, 'overdue_days' => $days, 'band' => self::band($days)];
            })
            ->filter(fn ($row) => bccomp($row->balance, '0', 2) > 0)
            ->values();
    }

    /**
     * Unapplied advance per customer at the end of $asOf.
     *
     * @return Collection<int, string> customer id => amount
     */
    public function advances(Carbon $asOf, ?int $customerId = null, ?int $territoryId = null): Collection
    {
        $end = $asOf->copy()->endOfDay();

        return Receipt::query()
            ->whereDate('receipt_date', '<=', $asOf)
            ->where(fn ($r) => $this->receiptStanding($r, $end))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->when($territoryId, fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('territory_id', $territoryId)))
            ->withSum(['allocations as allocated_as_of' => fn ($q) => $q->whereDate('allocated_on', '<=', $asOf)], 'amount')
            ->get(['id', 'customer_id', 'amount'])
            ->groupBy('customer_id')
            ->map(fn ($receipts) => Money::add(...$receipts->map(fn ($r) => Money::sub((string) $r->amount, Money::round((string) ($r->allocated_as_of ?? '0'))))->all()))
            ->filter(fn ($amount) => bccomp($amount, '0', 2) > 0);
    }

    /**
     * Totals by band, overall and per customer.
     *
     * @return array{totals: array<string, string>, customers: Collection<int, array<string, mixed>>}
     */
    public function summary(Carbon $asOf, ?int $customerId = null, ?int $territoryId = null): array
    {
        $rows = $this->invoices($asOf, $customerId, $territoryId);
        $advances = $this->advances($asOf, $customerId, $territoryId);
        $blank = fn () => array_fill_keys(array_merge(['outstanding', 'overdue'], array_keys(self::BANDS), ['advance', 'net']), '0.00');

        $customers = collect();
        foreach ($rows as $row) {
            $id = $row->invoice->customer_id;
            $entry = $customers->get($id, ['customer' => $row->invoice->customer, 'invoices' => 0] + $blank());
            $entry['invoices']++;
            $entry[$row->band] = Money::add($entry[$row->band], $row->balance);
            $entry['outstanding'] = Money::add($entry['outstanding'], $row->balance);
            if ($row->band !== 'not_due') {
                $entry['overdue'] = Money::add($entry['overdue'], $row->balance);
            }
            $customers->put($id, $entry);
        }

        // Customers who only hold an advance still appear, so advances are never hidden.
        $missing = $advances->keys()->diff($customers->keys());
        $extra = \App\Models\Customer::whereIn('id', $missing)->get(['id', 'code', 'firm_name', 'territory_id'])->keyBy('id');
        foreach ($advances as $id => $amount) {
            $entry = $customers->get($id, ['customer' => $extra->get($id), 'invoices' => 0] + $blank());
            $entry['advance'] = $amount;
            $customers->put($id, $entry);
        }

        $customers = $customers->map(function ($entry) {
            $entry['net'] = Money::sub($entry['outstanding'], $entry['advance']);

            return $entry;
        })->sortByDesc(fn ($e) => (float) $e['overdue'] * 1e6 + (float) $e['outstanding'])->values();

        $totals = $blank();
        foreach ($customers as $entry) {
            foreach (array_keys($totals) as $key) {
                $totals[$key] = Money::add($totals[$key], $entry[$key]);
            }
        }

        return ['totals' => $totals, 'customers' => $customers, 'invoices' => $rows];
    }

    public static function band(int $overdueDays): string
    {
        return match (true) {
            $overdueDays <= 0 => 'not_due',
            $overdueDays <= 30 => '1_30',
            $overdueDays <= 60 => '31_60',
            $overdueDays <= 90 => '61_90',
            default => '90_plus',
        };
    }

    /** A receipt counts at $end if it is active, or was reversed only after $end. */
    private function receiptStanding(Builder $query, Carbon $end): Builder
    {
        return $query->where(fn ($r) => $r->where('status', ReceiptStatus::Active->value)->orWhere('reversed_at', '>', $end));
    }
}
