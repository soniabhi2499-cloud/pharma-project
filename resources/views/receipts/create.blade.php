<x-layouts.app title="Record receipt">
    <x-page-header title="Record receipt" subtitle="Money collected from a customer. Apply it to their invoices; anything left is kept as an advance." />

    @unless ($customer)
        <form method="GET" action="{{ route('receipts.create') }}" class="card card-body max-w-xl space-y-3">
            <x-select name="customer" label="Customer" :options="$customers" placeholder="— Choose customer —" required data-searchable="Search customers…" data-autosubmit />
            <button type="submit" class="btn btn-primary">Continue</button>
        </form>
    @else
        <x-error-banner :keys="['receipt']" />
        <form method="POST" action="{{ route('receipts.store') }}" class="space-y-6" data-allocation-form>
            @csrf
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
            <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

            <section class="card card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-baseline justify-between gap-2">
                    <p class="text-sm">Customer: <a href="{{ route('customers.show', $customer) }}" class="font-semibold text-brand-700 hover:underline">{{ $customer->firm_name }}</a></p>
                    <a href="{{ route('receipts.create') }}" class="text-sm text-brand-700 hover:underline">Change customer</a>
                </div>
                <x-input name="amount" type="number" step="0.01" min="0.01" label="Amount ₹" required data-receipt-amount />
                <x-input name="receipt_date" type="date" label="Receipt date" :value="today()->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
                <x-select name="mode" label="Mode" :options="$modes" value="cash" required />
                <x-input name="reference" label="Cheque no. / UTR / UPI ref" maxlength="100" hint="Required for cheque and bank transfer." />
                <x-input name="instrument_date" type="date" label="Cheque date" />
                <x-input name="bank" label="Bank" maxlength="100" />
                <div class="sm:col-span-2"><x-input name="notes" label="Notes" maxlength="2000" /></div>
            </section>

            <section class="card" aria-labelledby="alloc-heading">
                <h2 id="alloc-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Apply to invoices</h2>
                @include('receipts.partials.allocation-table', ['invoices' => $invoices])
            </section>

            <div class="flex justify-end gap-2">
                <a href="{{ route('receipts.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save receipt</button>
            </div>
        </form>
    @endunless
</x-layouts.app>
