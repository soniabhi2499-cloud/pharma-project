@php use App\Support\Money; use App\Enums\CreditNoteStatus; $tabs = ['all' => 'All'] + CreditNoteStatus::options(); @endphp
<x-layouts.app title="Credit notes">
    <x-page-header title="Credit notes" subtitle="Credit issued by the company against an invoice. It reduces the invoice balance only once confirmed.">
        @can('fulfilment.manage')
            <a href="{{ route('credit-notes.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Record credit note</a>
        @endcan
    </x-page-header>

    @if ($pendingCount)
        <p class="mb-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-800">{{ $pendingCount }} credit {{ Str::plural('note', $pendingCount) }} awaiting confirmation.</p>
    @endif

    <nav class="scroll-x mb-4" aria-label="Credit note status">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('credit-notes.index', array_merge(request()->except('page', 'status'), ['status' => $key])) }}"
                @class(['chip', 'chip-active' => $filters['status'] === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3 sm:items-end">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Credit note, invoice no. or customer" />
        <x-select name="customer_id" label="Customer" :options="$customers" :value="$filters['customer_id'] ?? ''" placeholder="All customers" />
        <div class="flex gap-2"><button type="submit" class="btn btn-secondary">Filter</button><a href="{{ route('credit-notes.index') }}" class="btn btn-secondary">Reset</a></div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Credit note</th><th>Customer</th><th>Invoice</th><th>Return</th><th>Reason</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($notes as $note)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('credit-notes.show', $note) }}" class="font-medium text-brand-700 hover:underline">{{ $note->credit_note_number }}</a><div class="text-xs text-slate-500">{{ $note->credit_date->format('d M Y') }}</div></td>
                        <td>{{ $note->customer->firm_name }}</td>
                        <td class="whitespace-nowrap"><a href="{{ route('invoices.show', $note->invoice_id) }}" class="text-brand-700 hover:underline">{{ $note->invoice->invoice_number }}</a></td>
                        <td class="whitespace-nowrap">{{ $note->salesReturn?->return_number ?? '—' }}</td>
                        <td class="text-sm">{{ $note->reason }}</td>
                        <td class="text-right tabular-nums">{{ Money::inr($note->amount) }}</td>
                        <td><span class="badge {{ $note->status->badgeClasses() }}">{{ $note->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">No credit notes match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $notes->links() }}</div>
</x-layouts.app>
