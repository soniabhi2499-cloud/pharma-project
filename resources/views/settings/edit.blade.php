<x-layouts.app title="Settings">
    <x-page-header title="Workspace settings" subtitle="Business details used across orders, invoices and reports." />

    <form method="POST" action="{{ route('settings.update') }}" class="card card-body max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <fieldset class="grid gap-4 sm:grid-cols-2">
            <legend class="mb-2 font-semibold text-ink-900 sm:col-span-2">Business</legend>
            <x-input name="name" label="Display name" :value="$workspace->name" required />
            <x-input name="legal_name" label="Legal name" :value="$workspace->legal_name" />
            <x-input name="phone" label="Phone" :value="$workspace->phone" />
            <x-input name="email" type="email" label="Email" :value="$workspace->email" />
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-2">
            <legend class="mb-2 font-semibold text-ink-900 sm:col-span-2">Address</legend>
            <div class="sm:col-span-2"><x-input name="address" label="Address" :value="$workspace->address" /></div>
            <x-input name="city" label="City" :value="$workspace->city" />
            <x-input name="state" label="State" :value="$workspace->state" />
            <x-input name="pincode" label="Pincode" :value="$workspace->pincode" inputmode="numeric" maxlength="6" />
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-2">
            <legend class="mb-2 font-semibold text-ink-900 sm:col-span-2">Compliance &amp; terms</legend>
            <x-input name="gstin" label="GSTIN" :value="$workspace->gstin" maxlength="15" class="uppercase" />
            <x-input name="drug_licence_no" label="Drug licence no." :value="$workspace->drug_licence_no" />
            <x-input name="default_credit_days" type="number" label="Default credit period (days)" :value="$workspace->default_credit_days" min="0" max="365" required
                hint="Used for new customers unless they have their own credit period." />
            <x-input name="order_prefix" label="Order number prefix" :value="$workspace->order_prefix" maxlength="10" required class="uppercase"
                :hint="'Orders are numbered '.($workspace->order_prefix ?: 'SO').'/'.\App\Support\DocumentNumber::financialYear(today()).'/0001 and restart every financial year.'" />
            <x-input name="expense_km_rate" type="number" step="0.01" min="0" label="Travel allowance per km (₹)" :value="$workspace->expense_km_rate"
                hint="When set, a travel expense with kilometres is worked out as km × this rate. Leave blank to enter travel amounts by hand." />
        </fieldset>

        <div class="flex justify-end border-t border-slate-100 pt-4">
            <button type="submit" class="btn btn-primary">Save settings</button>
        </div>
    </form>
</x-layouts.app>
