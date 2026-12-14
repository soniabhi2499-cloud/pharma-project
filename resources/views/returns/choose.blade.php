<x-layouts.app title="Log a return">
    <x-page-header title="Log a return" subtitle="First choose the original transaction the goods came from." />
    <div class="grid max-w-3xl gap-6 md:grid-cols-2">
        <form method="GET" action="{{ route('returns.create') }}" class="card card-body space-y-3">
            <h2 class="font-semibold text-ink-900">Against an invoice</h2>
            <p class="text-xs text-slate-500">Best when the goods were billed. The credit note is then recorded against that invoice.</p>
            <x-select name="invoice" label="Invoice" :options="$invoices" placeholder="— Choose invoice —" required data-searchable="Search invoices…" />
            <button type="submit" class="btn btn-primary">Continue</button>
        </form>
        <form method="GET" action="{{ route('returns.create') }}" class="card card-body space-y-3">
            <h2 class="font-semibold text-ink-900">Against an order</h2>
            <p class="text-xs text-slate-500">For goods dispatched on an order but not (yet) invoiced.</p>
            <x-select name="order" label="Order" :options="$orders" placeholder="— Choose order —" required data-searchable="Search orders…" />
            <button type="submit" class="btn btn-primary">Continue</button>
        </form>
    </div>
</x-layouts.app>
