<x-layouts.app title="Opening dues">
    <x-page-header title="Opening dues" subtitle="Bills that were unpaid before you started using the CRM. Enter each one with its original number and date, so it ages correctly.">
        <a href="{{ route('opening-dues.import') }}" class="btn btn-secondary"><x-icon name="upload" class="h-4 w-4" /> Import from Excel</a>
    </x-page-header>

    <form method="POST" action="{{ route('opening-dues.store') }}" class="card card-body max-w-2xl space-y-4">
        @csrf
        <x-select name="customer_id" label="Customer" :options="$customers" :value="$customer?->id" placeholder="— Choose customer —" required data-searchable="Search customers…" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="invoice_number" label="Original bill no." required maxlength="50" />
            <x-input name="amount" type="number" step="0.01" min="0.01" label="Amount still unpaid ₹" required />
            <x-input name="invoice_date" type="date" label="Bill date" :max="today()->format('Y-m-d')" required />
            <x-input name="due_date" type="date" label="Due date" hint="Blank = bill date + the customer's credit period." />
        </div>
        <x-input name="remarks" label="Remarks" maxlength="2000" />
        <div class="flex flex-wrap justify-end gap-2">
            <button type="submit" name="another" value="1" class="btn btn-secondary">Save &amp; add another</button>
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>
</x-layouts.app>
