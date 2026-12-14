<x-layouts.app title="Import from Excel">
    <x-page-header title="Import from Excel" subtitle="Load your existing lists in bulk. Import products and stockists before doctors, so doctors can refer to them." />

    <div class="grid gap-4 md:grid-cols-3">
        @foreach ($sheets as $sheet)
            <a href="{{ route('import.show', $sheet->key()) }}" class="card card-body block transition hover:border-brand-500">
                <p class="text-xs font-semibold text-slate-400">STEP {{ $loop->iteration }}</p>
                <h2 class="mt-1 font-semibold text-ink-900">{{ $sheet->label() }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ count($sheet->columns()) }} columns · upload .xlsx or .csv</p>
            </a>
        @endforeach
    </div>
</x-layouts.app>
