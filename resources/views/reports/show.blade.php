@php
    $tones = ['bad' => 'text-red-700', 'warn' => 'text-amber-700'];
    $numeric = ['int', 'money', 'pct'];
@endphp
<x-layouts.app :title="$report->title()">
    <div class="print:hidden">
        <x-page-header :title="$report->title()" :subtitle="$report->description()">
            <a href="{{ route('reports.index', $period->params()) }}" class="btn btn-secondary">All reports</a>
            <a href="{{ route('reports.export', array_merge(['report' => $key], request()->query())) }}" class="btn btn-secondary"><x-icon name="download" class="h-4 w-4" /> Excel</a>
            <button type="button" class="btn btn-primary" data-print><x-icon name="printer" class="h-4 w-4" /> Print / Save as PDF</button>
        </x-page-header>
    </div>

    <div class="mb-4 hidden print:block">
        <h1 class="text-lg font-semibold">{{ $report->title() }}</h1>
        <p class="text-sm">{{ auth()->user()->workspace->name }} · {{ $period->label() }}
            @foreach ($report->filters() as $f)
                @if (isset($filters[$f['name']]) && isset($f['options'][$filters[$f['name']]])) · {{ $f['label'] }}: {{ $f['options'][$filters[$f['name']]] }} @endif
            @endforeach
            · printed {{ now()->format('d M Y, h:i A') }}</p>
    </div>

    <x-period-filter :period="$period" :action="route('reports.show', $key)">
        @foreach ($report->filters() as $f)
            <div class="min-w-40">
                <x-select :name="$f['name']" :label="$f['label']" :options="$f['options']" :value="$filters[$f['name']] ?? ''" :placeholder="$f['placeholder'] ?? null" />
            </div>
        @endforeach
    </x-period-filter>

    <div @class(['stagger mb-6 grid grid-cols-2 gap-3 sm:gap-4 print:grid-cols-4 print:gap-2', 'lg:grid-cols-5' => count($result['summary']) >= 5, 'lg:grid-cols-4' => count($result['summary']) < 5])>
        @foreach ($result['summary'] as $item)
            <div class="card p-3.5 sm:p-5 print:border print:p-2 print:shadow-none">
                <p class="text-xs font-medium text-slate-500 sm:text-sm">{{ $item['label'] }}</p>
                <p class="mt-1 truncate text-lg font-extrabold tracking-tight tabular-nums sm:text-2xl print:text-base {{ $tones[$item['tone'] ?? ''] ?? 'text-ink-900' }}">{{ $item['value'] }}</p>
                @if (! empty($item['hint']))<p class="mt-1 line-clamp-2 text-xs text-slate-500">{{ $item['hint'] }}</p>@endif
            </div>
        @endforeach
    </div>

    @foreach ($result['tables'] as $table)
        <section class="mb-6 break-inside-auto">
            <h2 class="mb-1 font-semibold text-ink-900">{{ $table['title'] }} <span class="text-sm font-normal text-slate-500">({{ count($table['rows']) }})</span></h2>
            @if (! empty($table['note']))<p class="mb-2 text-xs text-slate-500">{{ $table['note'] }}</p>@endif
            <div class="card overflow-x-auto print:overflow-visible print:border-0 print:shadow-none">
                <table class="table print:text-xs">
                    <thead>
                        <tr>
                            @foreach ($table['columns'] as [$label, $type])
                                <th @class(['text-right' => in_array($type, $numeric, true)])>{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($table['rows'] as $row)
                            <tr class="break-inside-avoid">
                                @foreach ($row as $i => $cell)
                                    @php($type = $table['columns'][$i][1] ?? 'text')
                                    <td @class(['tabular-nums text-right whitespace-nowrap' => in_array($type, $numeric, true)])>@include('reports.partials.cell', ['cell' => $cell, 'type' => $type])</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($table['columns']) }}" class="py-8 text-center text-slate-500">{{ $table['empty'] ?? 'Nothing to show.' }}</td></tr>
                        @endforelse
                    </tbody>
                    @if (! empty($table['totals']) && count($table['rows']))
                        <tfoot class="border-t-2 border-slate-300 bg-slate-50 font-semibold">
                            <tr>
                                @foreach ($table['totals'] as $i => $cell)
                                    @php($type = $table['columns'][$i][1] ?? 'text')
                                    <td @class(['tabular-nums text-right whitespace-nowrap' => in_array($type, $numeric, true)])>@include('reports.partials.cell', ['cell' => $cell, 'type' => $i === 0 ? 'text' : $type])</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </section>
    @endforeach
</x-layouts.app>
