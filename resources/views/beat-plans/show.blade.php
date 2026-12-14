@php
    $userQuery = $owner->is(auth()->user()) ? [] : ['user_id' => $owner->id];
    $dateKey = $day->toDateString();
    $isPastDay = $day->lt(today());
@endphp
<x-layouts.app :title="'Plan · '.$day->format('d M Y')">
    <x-page-header :title="$day->format('l, d M Y')" :subtitle="'Beat plan'.($owner->is(auth()->user()) ? '' : ' · '.$owner->name)">
        <a href="{{ route('beat-plans.show', ['date' => $day->copy()->subDay()->toDateString()] + $userQuery) }}" class="btn btn-secondary" aria-label="Previous day">←</a>
        <a href="{{ route('beat-plans.index', ['week' => $dateKey] + $userQuery) }}" class="btn btn-secondary">Week</a>
        <a href="{{ route('beat-plans.show', ['date' => $day->copy()->addDay()->toDateString()] + $userQuery) }}" class="btn btn-secondary" aria-label="Next day">→</a>
    </x-page-header>

    <div class="stagger grid-cols-2 mb-6 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ([['Planned', $counts['planned_total'], 'text-ink-900'], ['Completed', $counts['completed'], 'text-emerald-700'], ['Missed', $counts['missed'], 'text-red-700'], ['Rescheduled', $counts['rescheduled'], 'text-amber-700'], ['Pending', $counts['planned'], 'text-sky-700'], ['Unplanned visits', $counts['unplanned'], 'text-slate-700']] as [$label, $value, $color])
            <div class="card px-4 py-3">
                <p class="text-xs text-slate-500">{{ $label }}</p>
                <p class="text-xl font-extrabold tracking-tight tabular-nums {{ $color }}">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card" aria-labelledby="plan-heading">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
                    <h2 id="plan-heading" class="font-semibold text-ink-900">Visit order</h2>
                    @if ($plan?->territory)<span class="text-sm text-slate-500">Area: {{ $plan->territory->name }}</span>@endif
                </div>
                <ol class="divide-y divide-slate-100">
                    @forelse ($plan?->items ?? [] as $item)
                        @php($contact = $item->contact())
                        <li class="px-5 py-3">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="flex gap-3">
                                    <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600">{{ $loop->iteration }}</span>
                                    <div>
                                        <a href="{{ $item->contactRoute() }}" class="font-medium text-slate-900 hover:underline">{{ $item->contactName() }}</a>
                                        <span class="badge {{ $item->status->badgeClasses() }}">{{ $item->status->label() }}</span>
                                        <p class="text-xs text-slate-500">
                                            {{ $item->contactTypeEnum()->label() }}
                                            @if ($contact?->territory) · {{ $contact->territory->name }} @endif
                                            @if ($contact?->phone) · <a href="tel:{{ $contact->phone }}" class="hover:text-brand-600">{{ $contact->phone }}</a> @endif
                                            @if ($contact && ($url = \App\Support\Contacts::directionsUrl($contact))) · <a href="{{ $url }}" target="_blank" rel="noopener" class="hover:text-brand-600">Directions</a> @endif
                                        </p>
                                        @if ($item->visit)
                                            <p class="text-xs text-slate-600"><a href="{{ route('visits.show', $item->visit) }}" class="text-brand-700 hover:underline">Visit at {{ $item->visit->visited_at->format('h:i A') }}</a> · {{ $item->visit->outcome->label() }}</p>
                                        @endif
                                        @if ($item->rescheduled_to)
                                            <p class="text-xs text-amber-700">Moved to <a href="{{ route('beat-plans.show', ['date' => $item->rescheduled_to->toDateString()] + $userQuery) }}" class="underline">{{ $item->rescheduled_to->format('d M Y') }}</a></p>
                                        @endif
                                        @if ($item->remarks)<p class="text-xs text-slate-500">“{{ $item->remarks }}”</p>@endif
                                    </div>
                                </div>

                                @if ($canEdit)
                                    <div class="flex flex-wrap items-center gap-1">
                                        @foreach (['up' => '↑', 'down' => '↓'] as $direction => $arrow)
                                            <form method="POST" action="{{ route('plan-items.move', $item) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="direction" value="{{ $direction }}">
                                                <button type="submit" class="btn btn-secondary btn-sm" aria-label="Move {{ $direction }}" @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))>{{ $arrow }}</button>
                                            </form>
                                        @endforeach
                                        @if ($item->status === \App\Enums\PlanItemStatus::Planned)
                                            <a href="{{ route('visits.create', ['plan_item' => $item->id]) }}" class="btn btn-primary btn-sm">Log visit</a>
                                            <details class="relative">
                                                <summary class="btn btn-secondary btn-sm cursor-pointer list-none">More</summary>
                                                <div class="absolute right-0 z-30 mt-1 w-64 space-y-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-[var(--shadow-lift)] max-sm:fixed max-sm:inset-x-3 max-sm:bottom-28 max-sm:w-auto">
                                                    <form method="POST" action="{{ route('plan-items.missed', $item) }}" class="space-y-1">
                                                        @csrf @method('PATCH')
                                                        <input name="reason" maxlength="255" placeholder="Reason (optional)" class="form-input py-1 text-xs" aria-label="Reason missed">
                                                        <button type="submit" class="btn btn-secondary btn-sm w-full">Mark missed</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('plan-items.reschedule', $item) }}" class="space-y-1 border-t border-slate-100 pt-3">
                                                        @csrf @method('PATCH')
                                                        <input type="date" name="date" required min="{{ today()->format('Y-m-d') }}" class="form-input py-1 text-xs" aria-label="New date">
                                                        <input name="reason" maxlength="255" placeholder="Reason (optional)" class="form-input py-1 text-xs" aria-label="Reason rescheduled">
                                                        <button type="submit" class="btn btn-secondary btn-sm w-full">Reschedule</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('plan-items.destroy', $item) }}" class="border-t border-slate-100 pt-3" data-confirm="Remove {{ $item->contactName() }} from this plan?">
                                                        @csrf @method('DELETE')
                                                        <button type="submit" class="btn btn-secondary btn-sm w-full text-red-700">Remove from plan</button>
                                                    </form>
                                                </div>
                                            </details>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-slate-500">
                            Nothing planned for this day yet.@if ($canEdit) Add contacts from the list on the right.@endif
                        </li>
                    @endforelse
                </ol>
            </section>

            <section class="card" aria-labelledby="unplanned-heading">
                <h2 id="unplanned-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Visits outside the plan</h2>
                <ul class="divide-y divide-slate-100">
                    @forelse ($unplannedVisits as $visit)
                        <li class="flex items-center justify-between px-5 py-2.5 text-sm">
                            <span><a href="{{ route('visits.show', $visit) }}" class="font-medium text-brand-700 hover:underline">{{ $visit->contactName() }}</a>
                                <span class="text-xs text-slate-500">{{ $visit->contactTypeEnum()->label() }}</span></span>
                            <span class="text-xs text-slate-500">{{ $visit->visited_at->format('h:i A') }} · {{ $visit->outcome->label() }}</span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">None.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <div class="space-y-6">
            @if ($canEdit)
                <section class="card card-body" aria-labelledby="add-heading">
                    <h2 id="add-heading" class="font-semibold text-ink-900">Add contacts</h2>
                    <form method="GET" class="mt-2">
                        @foreach ($userQuery as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                        <x-select name="add_territory" label="Show area" :options="$territories" :value="$addTerritory" placeholder="All areas" onchange="this.form.submit()" />
                    </form>
                    <form method="POST" action="{{ route('beat-plans.items.store', ['date' => $dateKey] + $userQuery) }}" class="mt-3 space-y-2">
                        @csrf
                        @if (count($candidates))
                            <input type="search" placeholder="Filter…" class="form-input" data-filter-target="candidate-list" aria-label="Filter contacts">
                            <div id="candidate-list" class="max-h-96 space-y-0.5 overflow-y-auto rounded-md border border-slate-200 p-1">
                                @foreach ($candidates as $candidate)
                                    <label class="flex cursor-pointer items-start gap-2 rounded px-2 py-1.5 text-sm hover:bg-slate-50" data-filter-item="{{ strtolower($candidate['name'].' '.$candidate['detail'].' '.$candidate['type']) }}">
                                        <input type="checkbox" name="contacts[]" value="{{ $candidate['key'] }}" class="mt-0.5 rounded border-slate-300 text-brand-600">
                                        <span>
                                            {{ $candidate['name'] }}
                                            @if ($candidate['due'])<span class="badge bg-amber-50 text-amber-700">Due</span>@endif
                                            <span class="block text-xs text-slate-500">{{ $candidate['type'] }}@if ($candidate['detail']) · {{ $candidate['detail'] }}@endif</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('contacts') <p class="form-error">{{ $message }}</p> @enderror
                            <button type="submit" class="btn btn-primary w-full">Add to plan</button>
                        @else
                            <p class="text-sm text-slate-500">No more contacts in this area.</p>
                        @endif
                    </form>
                </section>

                <section class="card card-body space-y-3" aria-labelledby="details-heading">
                    <h2 id="details-heading" class="font-semibold text-ink-900">Plan details</h2>
                    <form method="POST" action="{{ route('beat-plans.update', ['date' => $dateKey] + $userQuery) }}" class="space-y-3">
                        @csrf @method('PUT')
                        <x-select name="territory_id" label="Area" :options="$territories" :value="$plan?->territory_id" placeholder="— None —" />
                        <x-textarea name="notes" label="Notes" :value="$plan?->notes" rows="2" />
                        <button type="submit" class="btn btn-secondary w-full">Save details</button>
                    </form>
                    @if ($plan && $plan->items->isNotEmpty())
                        <form method="POST" action="{{ route('beat-plans.copy', ['date' => $dateKey] + $userQuery) }}" class="space-y-2 border-t border-slate-100 pt-3">
                            @csrf
                            <x-input name="target_date" type="date" label="Copy this plan to" :min="today()->format('Y-m-d')" required hint="Repeats the same contacts and order on another day, e.g. next week." />
                            <button type="submit" class="btn btn-secondary w-full">Copy plan</button>
                        </form>
                    @endif
                </section>
            @elseif ($plan?->notes)
                <section class="card card-body"><h2 class="font-semibold text-ink-900">Notes</h2><p class="mt-1 text-sm whitespace-pre-line">{{ $plan->notes }}</p></section>
            @endif
        </div>
    </div>
</x-layouts.app>
