@php
    $editing = $doctor->exists;
    $days = old('visiting_days', $doctor->visiting_days ?? []);
    $chosen = array_map('intval', old('product_ids', $selectedProducts));
    $time = fn ($t) => $t ? substr($t, 0, 5) : null;
@endphp
<x-layouts.app :title="$editing ? 'Edit doctor' : 'Add doctor'">
    <x-page-header :title="$editing ? 'Edit '.$doctor->name : 'Add doctor'" />

    <form method="POST" action="{{ $editing ? route('doctors.update', $doctor) : route('doctors.store') }}" class="card card-body max-w-4xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <fieldset class="grid gap-4 sm:grid-cols-3">
            <legend class="mb-2 font-semibold text-ink-900">Doctor</legend>
            <div class="sm:col-span-2"><x-input name="name" label="Name" :value="$doctor->name" required maxlength="120" placeholder="Dr. …" /></div>
            <x-input name="code" label="Code" :value="$doctor->code" maxlength="30" class="uppercase" :hint="$editing ? null : 'Leave blank to generate (DR-0001).'" />
            <x-input name="speciality" label="Speciality" :value="$doctor->speciality" list="speciality-options" />
            <x-input name="qualification" label="Qualification" :value="$doctor->qualification" placeholder="e.g. MBBS, MD" />
            <x-select name="category" label="Category" :options="$categories" :value="$doctor->category?->value" placeholder="— None —" />
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-3">
            <legend class="mb-2 font-semibold text-ink-900">Clinic &amp; contact</legend>
            <div class="sm:col-span-2"><x-input name="clinic_name" label="Clinic / hospital" :value="$doctor->clinic_name" /></div>
            <x-input name="phone" label="Phone" :value="$doctor->phone" inputmode="tel" />
            <div class="sm:col-span-2"><x-input name="address" label="Address" :value="$doctor->address" /></div>
            <x-input name="email" type="email" label="Email" :value="$doctor->email" />
            <x-input name="city" label="City" :value="$doctor->city" />
            <x-input name="pincode" label="Pincode" :value="$doctor->pincode" inputmode="numeric" maxlength="6" />
            <x-select name="territory_id" label="Territory" :options="$territories" :value="$doctor->territory_id" placeholder="— None —" />
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-3">
            <legend class="mb-2 font-semibold text-ink-900">Visiting</legend>
            <div class="sm:col-span-3">
                <span class="form-label">Visiting days</span>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Models\Doctor::WEEKDAYS as $key => $label)
                        <label class="flex cursor-pointer items-center gap-1.5 rounded-md border border-slate-300 px-3 py-1.5 text-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50">
                            <input type="checkbox" name="visiting_days[]" value="{{ $key }}" @checked(in_array($key, $days, true)) class="rounded border-slate-300 text-brand-600">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('visiting_days.*') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <x-input name="visit_time_from" type="time" label="Available from" :value="$time($doctor->visit_time_from)" />
            <x-input name="visit_time_to" type="time" label="Available to" :value="$time($doctor->visit_time_to)" />
            <x-input name="visit_frequency" type="number" min="1" max="31" label="Visits per month" :value="$doctor->visit_frequency" hint="Used to remind you when a visit is due." />
            <div class="sm:col-span-3">
                <x-select name="preferred_stockist_id" label="Preferred stockist" :options="$stockists" :value="$doctor->preferred_stockist_id" placeholder="— None —"
                    hint="The stockist that usually supplies this doctor's area. For reference only; it does not book any sale." />
            </div>
        </fieldset>

        <fieldset>
            <legend class="mb-2 font-semibold text-ink-900">Products promoted</legend>
            @if ($products->isEmpty())
                <p class="text-sm text-slate-500">No products yet. Add products first to map them to doctors.</p>
            @else
                <input type="search" placeholder="Filter products…" class="form-input mb-2 max-w-xs" data-filter-target="product-list" aria-label="Filter products">
                <div id="product-list" class="grid max-h-64 gap-1 overflow-y-auto rounded-md border border-slate-200 p-2 sm:grid-cols-2">
                    @foreach ($products as $product)
                        <label class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-slate-50" data-filter-item="{{ strtolower($product->name.' '.$product->code.' '.$product->composition) }}">
                            <input type="checkbox" name="product_ids[]" value="{{ $product->id }}" @checked(in_array($product->id, $chosen, true)) class="rounded border-slate-300 text-brand-600">
                            <span>{{ $product->name }} <span class="text-xs text-slate-500">{{ $product->code }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('product_ids.*') <p class="form-error">{{ $message }}</p> @enderror
            @endif
        </fieldset>

        <x-textarea name="notes" label="Notes" :value="$doctor->notes" />
        <datalist id="speciality-options">@foreach ($specialities as $speciality)<option value="{{ $speciality }}">@endforeach</datalist>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
            <a href="{{ $editing ? route('doctors.show', $doctor) : route('doctors.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add doctor' }}</button>
        </div>
    </form>
</x-layouts.app>
