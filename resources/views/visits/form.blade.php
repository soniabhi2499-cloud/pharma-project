@php
    $editing = $visit->exists;
    $rows = old('products', $lines);
    $visitedAt = old('visited_at', $visit->visited_at?->format('Y-m-d\TH:i'));
@endphp
<x-layouts.app :title="$editing ? 'Edit visit' : 'Log visit'">
    <x-page-header :title="$editing ? 'Edit visit' : 'Log visit'"
        :subtitle="$planItem ? 'From the plan for '.$planItem->plan->plan_date->format('l, d M Y') : null" />

    <form method="POST" action="{{ $editing ? route('visits.update', $visit) : route('visits.store') }}"
        class="card card-body max-w-4xl space-y-6" data-doctor-products='@json($doctorProducts)'>
        @csrf
        @if ($editing) @method('PUT') @endif
        @if ($planItem) <input type="hidden" name="beat_plan_item_id" value="{{ $planItem->id }}"> @endif

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <x-select name="contact" label="Doctor / stockist / chemist" :options="$contacts" :value="$contactKey"
                    placeholder="— Choose —" required data-searchable="Search by name, clinic or city…" data-contact-select />
            </div>
            <x-input name="visited_at" type="datetime-local" label="Date & time" :value="$visitedAt" required :max="now()->format('Y-m-d\TH:i')" />
            <x-select name="purpose" label="Purpose" :options="$purposes" :value="$visit->purpose?->value" required />
            <x-select name="outcome" label="Outcome" :options="$outcomes" :value="$visit->outcome?->value" required
                hint="“Not available” records an attempt, not a meeting." />
            <x-input name="next_follow_up_date" type="date" label="Next follow-up" :value="$visit->next_follow_up_date?->format('Y-m-d')" :min="now()->addDay()->format('Y-m-d')" />
        </div>

        <fieldset id="product-rows" data-rows>
            <legend class="mb-2 font-semibold text-ink-900">Products discussed</legend>
            <p class="form-hint mb-2">Interest and expected units are a demand indication only, not an order.</p>
            <div class="hidden gap-2 px-1 text-xs font-medium text-slate-500 sm:grid sm:grid-cols-[1fr_6rem_7rem_8rem_2.5rem]">
                <span>Product</span><span>Samples</span><span>Interest</span><span>Units / month</span><span></span>
            </div>
            <div data-row-list class="space-y-2">
                @foreach ($rows as $i => $row)
                    @include('visits.partials.product-row', ['index' => $i, 'row' => $row])
                @endforeach
            </div>
            <template data-row-template>
                @include('visits.partials.product-row', ['index' => '__INDEX__', 'row' => []])
            </template>
            <button type="button" class="btn btn-secondary btn-sm mt-2" data-add-row="product-rows"><x-icon name="plus" class="h-4 w-4" /> Add product</button>
            @if ($errors->has('products') || $errors->has('products.*'))
                <p class="form-error">{{ $errors->first('products') ?: collect($errors->get('products.*'))->flatten()->first() }}</p>
            @endif
        </fieldset>

        <x-textarea name="notes" label="Notes" :value="$visit->notes" rows="3" placeholder="What was discussed, objections, next steps…" />

        <div class="rounded-md border border-slate-200 p-3">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-secondary btn-sm" data-capture-location>Capture my location</button>
                <button type="button" class="btn btn-secondary btn-sm" data-clear-location>Clear</button>
                <span class="text-xs text-slate-500" data-location-status aria-live="polite">
                    @if (old('latitude', $visit->latitude)) Location saved. @else Optional. Your browser asks for permission. @endif
                </span>
            </div>
            <input type="hidden" name="latitude" value="{{ old('latitude', $visit->latitude) }}">
            <input type="hidden" name="longitude" value="{{ old('longitude', $visit->longitude) }}">
            <input type="hidden" name="location_accuracy" value="{{ old('location_accuracy', $visit->location_accuracy) }}">
        </div>

        <div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4">
            <a href="{{ $editing ? route('visits.show', $visit) : url()->previous(route('visits.index')) }}" class="btn btn-secondary">Cancel</a>
            @unless ($editing || $planItem)
                <button type="submit" name="after" value="another" class="btn btn-secondary">Save &amp; log another</button>
            @endunless
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Save visit' }}</button>
        </div>
    </form>
</x-layouts.app>
