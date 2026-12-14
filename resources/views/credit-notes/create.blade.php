@php use App\Support\Money; @endphp
<x-layouts.app title="Record credit note">
    <x-page-header title="Record credit note" subtitle="Enter the credit note as the company issued it. It is saved as awaiting confirmation and changes no balance until confirmed." />

    <form method="POST" action="{{ route('credit-notes.store') }}" class="card card-body max-w-2xl space-y-4">
        @csrf
        @if ($return)
            <input type="hidden" name="sales_return_id" value="{{ $return->id }}">
            <p class="rounded-md bg-slate-50 px-3 py-2 text-sm">For return <a href="{{ route('returns.show', $return) }}" class="font-medium text-brand-700 hover:underline">{{ $return->return_number }}</a> · value {{ Money::inr($return->value) }}</p>
        @endif
        <x-select name="invoice_id" label="Invoice" :options="$invoiceOptions" :value="$invoice?->id" placeholder="— Choose invoice —" required data-searchable="Search invoices…"
            hint="Only invoices with a balance are listed." />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="credit_note_number" label="Credit note no." required maxlength="50" />
            <x-input name="credit_date" type="date" label="Credit note date" :value="today()->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
        </div>
        <x-input name="amount" type="number" step="0.01" min="0.01" label="Amount ₹ (incl. GST)" :value="$return ? $return->value : null" required />
        <x-input name="reason" label="Reason" :value="$return ? 'Goods returned ('.$return->reason->label().')' : null" required maxlength="255" placeholder="e.g. Rate difference, scheme, goods returned" />
        <div class="flex justify-end gap-2">
            <a href="{{ $return ? route('returns.show', $return) : ($invoice ? route('invoices.show', $invoice) : route('credit-notes.index')) }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save credit note</button>
        </div>
    </form>
</x-layouts.app>
