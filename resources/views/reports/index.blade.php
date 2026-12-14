<x-layouts.app title="Reports">
    <x-page-header title="Reports" subtitle="Every report has period and other filters, totals, Excel export and a print view you can save as PDF." />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($reports as $key => $report)
            <a href="{{ route('reports.show', array_merge(['report' => $key], $period->params())) }}" class="card card-body block transition hover:border-brand-500">
                <p class="font-semibold text-ink-900">{{ $report->title() }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $report->description() }}</p>
            </a>
        @endforeach
        @can('payments.view')
            <a href="{{ route('ageing.index') }}" class="card card-body block transition hover:border-brand-500">
                <p class="font-semibold text-ink-900">Outstanding &amp; ageing</p>
                <p class="mt-1 text-sm text-slate-500">Customer-wise dues as of any date in 1–30 / 31–60 / 61–90 / 90+ day bands, with customer ledgers.</p>
            </a>
        @endcan
    </div>
</x-layouts.app>
