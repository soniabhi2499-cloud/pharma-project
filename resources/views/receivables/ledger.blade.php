@php use App\Support\Money; @endphp
<x-layouts.app :title="'Ledger · '.$customer->firm_name">
    <x-page-header :title="'Ledger · '.$customer->firm_name" :subtitle="$customer->code.' · '.$from->format('d M Y').' to '.$to->format('d M Y')">
        <a href="{{ route('ledger.export', ['customer' => $customer, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="btn btn-secondary"><x-icon name="download" class="h-4 w-4" /> Excel</a>
        @can('payments.manage')
            <a href="{{ route('receipts.create', ['customer' => $customer->id]) }}" class="btn btn-primary">Record receipt</a>
        @endcan
    </x-page-header>

    <div class="stagger mb-5 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-3">
        <div class="card card-body"><p class="text-sm text-slate-500">Unpaid invoices today</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($position['outstanding']) }}</p></div>
        <div class="card card-body"><p class="text-sm text-slate-500">Unapplied advance</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($position['advance']) }}</p><p class="mt-1 text-xs text-slate-500">Received but not yet applied to an invoice</p></div>
        <div class="card card-body"><p class="text-sm text-slate-500">Net balance today</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($position['net']) }}</p><p class="mt-1 text-xs text-slate-500">{{ (float) $position['net'] < 0 ? 'Customer is in credit' : 'Owed by the customer' }}</p></div>
    </div>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3 sm:items-end">
        <x-input name="from" type="date" label="From" :value="$from->toDateString()" />
        <x-input name="to" type="date" label="To" :value="$to->toDateString()" />
        <div class="flex gap-2"><button type="submit" class="btn btn-secondary">Show</button><a href="{{ route('ledger.show', $customer) }}" class="btn btn-secondary">This financial year</a></div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Date</th><th>Entry</th><th>Details</th><th class="text-right">Debit</th><th class="text-right">Credit</th><th class="text-right">Balance</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <tr class="bg-slate-50 font-medium"><td>{{ $from->format('d M Y') }}</td><td colspan="4">Opening balance</td><td class="text-right tabular-nums">{{ Money::inr($ledger['opening']) }}</td></tr>
                @forelse ($ledger['entries'] as $entry)
                    <tr>
                        <td class="whitespace-nowrap">{{ $entry['date']->format('d M Y') }}</td>
                        <td class="whitespace-nowrap">
                            <span @class(['text-xs', 'text-red-700' => str_contains($entry['type'], 'reversed') || str_contains($entry['type'], 'cancelled'), 'text-slate-500' => ! (str_contains($entry['type'], 'reversed') || str_contains($entry['type'], 'cancelled'))])>{{ $entry['type'] }}</span><br>
                            <a href="{{ $entry['url'] }}" class="font-medium text-brand-700 hover:underline">{{ $entry['number'] }}</a>
                        </td>
                        <td class="text-sm text-slate-600">{{ $entry['description'] }}</td>
                        <td class="text-right tabular-nums">{{ (float) $entry['debit'] ? Money::inr($entry['debit']) : '' }}</td>
                        <td class="text-right tabular-nums">{{ (float) $entry['credit'] ? Money::inr($entry['credit']) : '' }}</td>
                        <td class="text-right tabular-nums">{{ Money::inr($entry['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-sm text-slate-500">No entries in this period.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="bg-slate-50 font-semibold">
                    <td>{{ $to->format('d M Y') }}</td><td colspan="2">Closing balance</td>
                    <td class="text-right tabular-nums">{{ Money::inr($ledger['debits']) }}</td>
                    <td class="text-right tabular-nums">{{ Money::inr($ledger['credits']) }}</td>
                    <td class="text-right tabular-nums">{{ Money::inr($ledger['closing']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">Invoices and opening dues are debits; receipts and confirmed credit notes are credits. A reversed receipt or cancelled document shows as a separate entry on the day it was reversed or cancelled. A positive balance is owed by the customer.</p>
</x-layouts.app>
