@php($editing = $customer->exists)
<x-layouts.app :title="$editing ? 'Edit customer' : 'Add customer'">
    <x-page-header :title="$editing ? 'Edit '.$customer->firm_name : 'Add stockist or chemist'" />

    <form method="POST" action="{{ $editing ? route('customers.update', $customer) : route('customers.store') }}" class="card card-body max-w-4xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <fieldset class="grid gap-4 sm:grid-cols-3">
            <legend class="mb-2 font-semibold text-ink-900">Firm</legend>
            <div class="sm:col-span-2"><x-input name="firm_name" label="Firm name" :value="$customer->firm_name" required maxlength="150" /></div>
            <x-select name="type" label="Type" :options="$types" :value="$customer->type?->value" required />
            <x-input name="code" label="Code" :value="$customer->code" maxlength="30" class="uppercase" :hint="$editing ? null : 'Leave blank to generate (CU-0001).'" />
            <x-input name="contact_person" label="Contact person" :value="$customer->contact_person" />
            <x-select name="territory_id" label="Territory" :options="$territories" :value="$customer->territory_id" placeholder="— None —" />
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-3">
            <legend class="mb-2 font-semibold text-ink-900">Contact &amp; address</legend>
            <x-input name="phone" label="Phone" :value="$customer->phone" inputmode="tel" />
            <x-input name="alt_phone" label="Alternate phone" :value="$customer->alt_phone" inputmode="tel" />
            <x-input name="email" type="email" label="Email" :value="$customer->email" />
            <div class="sm:col-span-3"><x-input name="address" label="Address" :value="$customer->address" /></div>
            <x-input name="city" label="City" :value="$customer->city" />
            <x-input name="pincode" label="Pincode" :value="$customer->pincode" inputmode="numeric" maxlength="6" />
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-3">
            <legend class="mb-2 font-semibold text-ink-900">Licences &amp; terms</legend>
            <x-input name="gstin" label="GSTIN" :value="$customer->gstin" maxlength="15" class="uppercase" />
            <x-input name="drug_licence_no" label="Drug licence no." :value="$customer->drug_licence_no" class="uppercase" />
            <x-input name="credit_days" type="number" label="Credit period (days)" :value="$customer->credit_days" min="0" max="365" required hint="Sets the due date of this customer's invoices." />
            <div class="sm:col-span-3"><x-textarea name="notes" label="Notes" :value="$customer->notes" /></div>
        </fieldset>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
            <a href="{{ $editing ? route('customers.show', $customer) : route('customers.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add customer' }}</button>
        </div>
    </form>
</x-layouts.app>
