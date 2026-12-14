@props(['contact'])
@php
    $visits = $contact->visits()->with('user:id,name')->withCount('products')->latest('visited_at')->limit(10)->get();
    $key = \App\Support\Contacts::key($contact);
    $openFollowUp = $contact->visits()->openFollowUps()->orderBy('next_follow_up_date')->first();
    $filterParam = $contact instanceof \App\Models\Doctor ? $contact->name : $contact->firm_name;
@endphp
<section class="card" aria-labelledby="visits-heading">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
        <h2 id="visits-heading" class="font-semibold text-ink-900">Visits</h2>
        @can('visits.manage')
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('visits.create', ['contact' => $key]) }}" class="btn btn-primary btn-sm">Log visit</a>
                <form method="POST" action="{{ route('beat-plans.quick-add') }}" class="flex items-center gap-1">
                    @csrf
                    <input type="hidden" name="contact" value="{{ $key }}">
                    <input type="date" name="date" value="{{ today()->format('Y-m-d') }}" min="{{ today()->format('Y-m-d') }}" required class="form-input w-auto py-1 text-xs" aria-label="Plan date">
                    <button type="submit" class="btn btn-secondary btn-sm">Add to plan</button>
                </form>
            </div>
        @endcan
    </div>
    @if ($openFollowUp)
        <p class="border-b border-slate-100 bg-amber-50 px-5 py-2 text-sm text-amber-800">
            Follow-up due {{ $openFollowUp->next_follow_up_date->format('d M Y') }}
            (<a href="{{ route('visits.show', $openFollowUp) }}" class="underline">from visit of {{ $openFollowUp->visited_at->format('d M') }}</a>)
        </p>
    @endif
    <ul class="divide-y divide-slate-100">
        @forelse ($visits as $visit)
            <li class="px-5 py-2.5 text-sm">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <a href="{{ route('visits.show', $visit) }}" class="font-medium text-brand-700 hover:underline">{{ $visit->visited_at->format('d M Y, h:i A') }}</a>
                    <span @class(['badge', 'bg-emerald-50 text-emerald-700' => $visit->is_successful, 'bg-red-50 text-red-700' => ! $visit->is_successful])>{{ $visit->outcome->label() }}</span>
                </div>
                <p class="text-xs text-slate-500">{{ $visit->purpose->label() }} · {{ $visit->products_count }} products · {{ $visit->user->name }}@if ($visit->notes) · {{ \Illuminate\Support\Str::limit($visit->notes, 70) }}@endif</p>
            </li>
        @empty
            <li class="px-5 py-6 text-center text-sm text-slate-500">No visits yet.</li>
        @endforelse
    </ul>
    @if ($visits->count() === 10)
        <a href="{{ route('visits.index', ['q' => $filterParam, 'from' => now()->subYear()->toDateString()]) }}" class="block border-t border-slate-100 px-5 py-2 text-center text-sm text-brand-700 hover:bg-slate-50">All visits</a>
    @endif
</section>
