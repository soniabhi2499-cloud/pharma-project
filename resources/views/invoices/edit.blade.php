<x-layouts.app :title="'Edit invoice '.$invoice->invoice_number">
    <x-page-header :title="'Edit invoice '.$invoice->invoice_number" subtitle="Billed products and amounts are fixed. If they are wrong, cancel this invoice and record it again." />
    <x-error-banner :keys="['invoice']" />

    <form method="POST" action="{{ route('invoices.update', $invoice) }}" class="card card-body max-w-2xl space-y-4">
        @csrf @method('PUT')
        <input type="hidden" name="lock_version" value="{{ $invoice->lock_version }}">
        <p class="text-sm text-slate-600">Customer: <strong>{{ $invoice->customer->firm_name }}</strong></p>
        <x-input name="invoice_number" label="Invoice no." :value="$invoice->invoice_number" required maxlength="50" />
        <x-input name="invoice_date" type="date" label="Invoice date" :value="$invoice->invoice_date->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
        <x-input name="credit_days" type="number" label="Credit period (days)" :value="$invoice->credit_days" min="0" max="365" required hint="The due date is recalculated from the invoice date." />
        <x-textarea name="remarks" label="Remarks" :value="$invoice->remarks" />
        <div class="flex justify-end gap-2">
            <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>
</x-layouts.app>
