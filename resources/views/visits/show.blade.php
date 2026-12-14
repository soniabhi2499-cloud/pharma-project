<x-layouts.app title="Visit">
    <x-page-header :title="$visit->contactName()" :subtitle="$visit->contactTypeEnum()->label().' · '.$visit->visited_at->format('l, d M Y, h:i A')">
        <span @class(['badge', 'bg-emerald-50 text-emerald-700' => $visit->is_successful, 'bg-red-50 text-red-700' => ! $visit->is_successful])>{{ $visit->is_successful ? 'Met' : 'Not met' }}</span>
        @can('visits.manage')
            <a href="{{ route('visits.edit', $visit) }}" class="btn btn-secondary">Edit</a>
            <a href="{{ route('visits.create', ['contact' => $visit->contactKey()]) }}" class="btn btn-secondary">Log another visit</a>
        @endcan
        @can('orders.manage')
            <a href="{{ route('orders.create', ['visit' => $visit->id]) }}" class="btn btn-primary">Book order</a>
        @endcan
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <x-detail label="Contact"><a href="{{ $visit->contactRoute() }}" class="text-brand-700 hover:underline">{{ $visit->contactName() }}</a></x-detail>
                    <x-detail label="Purpose">{{ $visit->purpose->label() }}</x-detail>
                    <x-detail label="Outcome">{{ $visit->outcome->label() }}</x-detail>
                    <x-detail label="Logged by">{{ $visit->user->name }}</x-detail>
                    <x-detail label="Plan">
                        @if ($visit->planItem)
                            <a href="{{ route('beat-plans.show', $visit->planItem->plan->plan_date->toDateString()) }}" class="text-brand-700 hover:underline">Plan of {{ $visit->planItem->plan->plan_date->format('d M Y') }}</a>
                        @else Unplanned @endif
                    </x-detail>
                    <x-detail label="Location">@if ($visit->mapsUrl())<a href="{{ $visit->mapsUrl() }}" target="_blank" rel="noopener" class="text-brand-700 hover:underline">Open map</a> <span class="text-xs text-slate-500">±{{ $visit->location_accuracy }} m</span>@endif</x-detail>
                    @if ($visit->notes)
                        <div class="sm:col-span-3"><x-detail label="Notes"><span class="whitespace-pre-line">{{ $visit->notes }}</span></x-detail></div>
                    @endif
                </dl>
            </section>

            <section class="card overflow-x-auto" aria-labelledby="products-heading">
                <h2 id="products-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Products discussed</h2>
                <table class="table">
                    <thead><tr><th>Product</th><th class="text-right">Samples</th><th>Interest</th><th class="text-right">Units / month</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($visit->products as $product)
                            <tr>
                                <td><a href="{{ route('products.show', $product) }}" class="text-brand-700 hover:underline">{{ $product->name }}</a> <span class="text-xs text-slate-500">{{ $product->code }}</span></td>
                                <td class="text-right tabular-nums">{{ $product->pivot->samples_qty ?: '—' }}</td>
                                <td>{{ $interests[$product->pivot->interest] ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ $product->pivot->demand_qty ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-slate-500">No products recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        </div>

        <div class="space-y-6">
            <section class="card card-body" aria-labelledby="follow-up-heading">
                <h2 id="follow-up-heading" class="font-semibold text-ink-900">Follow-up</h2>
                @if (! $visit->next_follow_up_date)
                    <p class="mt-1 text-sm text-slate-500">No follow-up set.</p>
                @elseif ($visit->hasOpenFollowUp())
                    <p class="mt-1 text-sm">Due <strong>{{ $visit->next_follow_up_date->format('d M Y') }}</strong>
                        @if ($visit->next_follow_up_date->isPast() && ! $visit->next_follow_up_date->isToday())<span class="badge bg-red-50 text-red-700">Overdue</span>@endif
                    </p>
                    @can('visits.manage')
                        @include('visits.partials.follow-up-actions', ['followUp' => $visit])
                    @endcan
                @else
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $visit->next_follow_up_date->format('d M Y') }} · done
                        @if ($visit->closedByVisit) by the <a href="{{ route('visits.show', $visit->closedByVisit) }}" class="text-brand-700 hover:underline">visit of {{ $visit->closedByVisit->visited_at->format('d M Y') }}</a>@endif
                    </p>
                @endif
            </section>

            <x-audit-history :subject="$visit" :limit="10" />
        </div>
    </div>
</x-layouts.app>
