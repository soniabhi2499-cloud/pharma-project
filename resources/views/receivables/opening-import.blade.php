<x-layouts.app title="Import opening dues">
    <x-page-header title="Import opening dues">
        <a href="{{ route('opening-dues.create') }}" class="btn btn-secondary">Enter one by one</a>
    </x-page-header>

    @if ($importErrors = session('importErrors'))
        <div class="card mb-6 border-red-200" role="alert">
            <h2 class="border-b border-red-100 bg-red-50 px-5 py-3 font-semibold text-red-800">Problems found ({{ count($importErrors) }})</h2>
            <ul class="max-h-80 list-disc space-y-1 overflow-y-auto py-3 pr-5 pl-10 text-sm text-red-700">
                @foreach ($importErrors as $message)<li>{{ $message }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card card-body space-y-4">
            <h2 class="font-semibold text-ink-900">1. Get the template</h2>
            <p class="text-sm text-slate-600">One row per unpaid bill. Customers are matched by their code.</p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('opening-dues.template') }}" class="btn btn-secondary"><x-icon name="download" class="h-4 w-4" /> Template</a>
                <a href="{{ route('customers.export') }}" class="btn btn-secondary"><x-icon name="download" class="h-4 w-4" /> Customer codes</a>
            </div>
            <h2 class="border-t border-slate-100 pt-4 font-semibold text-ink-900">2. Upload</h2>
            <form method="POST" action="{{ route('opening-dues.import.store') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <x-input name="file" type="file" label="Excel or CSV file" accept=".xlsx,.xls,.csv" required hint="Up to 5 MB and 2,000 rows." />
                <button type="submit" class="btn btn-primary w-full"><x-icon name="upload" class="h-4 w-4" /> Import opening dues</button>
            </form>
            <ul class="list-disc space-y-1 border-t border-slate-100 pt-4 pl-5 text-xs text-slate-600">
                <li>Every row is checked first. If any row has a problem, nothing is imported.</li>
                <li>A bill number that is already recorded is refused, so the same file cannot be imported twice.</li>
            </ul>
        </section>
        <section class="card overflow-x-auto lg:col-span-2">
            <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Columns</h2>
            <table class="table">
                <thead><tr><th>Column</th><th>Notes</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($columns as $column => $help)
                        <tr>
                            <td class="font-mono text-xs whitespace-nowrap text-slate-900">{{ $column }}@if (in_array($column, $required, true))<span class="text-red-500"> *</span>@endif</td>
                            <td class="text-slate-600">{{ $help }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>
</x-layouts.app>
