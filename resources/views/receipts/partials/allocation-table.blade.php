{{-- Inputs allocations[invoice id] for the customer's open invoices, oldest due first. --}}
@php use App\Support\Money; @endphp
<div class="overflow-x-auto">
    <table class="table">
        <thead><tr><th>Invoice</th><th>Due</th><th class="text-right">Total</th><th class="text-right">Balance</th><th class="w-40">Allocate ₹</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($invoices as $invoice)
                @php($error = $errors->first("allocations.{$invoice->id}"))
                <tr>
                    <td class="whitespace-nowrap">
                        <a href="{{ route('invoices.show', $invoice) }}" target="_blank" class="font-medium text-brand-700 hover:underline">{{ $invoice->invoice_number }}</a>
                        @if ($invoice->is_opening)<span class="badge bg-slate-100 text-slate-600">Opening</span>@endif
                        <div class="text-xs text-slate-500">{{ $invoice->invoice_date->format('d M Y') }}</div>
                        @if ($error)<p class="form-error">{{ $error }}</p>@endif
                    </td>
                    <td class="whitespace-nowrap text-sm">{{ $invoice->due_date->format('d M Y') }}@if ($invoice->overdueDays())<div class="text-xs text-red-700">{{ $invoice->overdueDays() }} days overdue</div>@endif</td>
                    <td class="text-right tabular-nums">{{ Money::inr($invoice->total) }}</td>
                    <td class="text-right font-medium tabular-nums">{{ Money::inr($invoice->balance) }}</td>
                    <td><input type="number" step="0.01" min="0" max="{{ $invoice->balance }}" name="allocations[{{ $invoice->id }}]" value="{{ old("allocations.{$invoice->id}") }}"
                        data-allocation data-balance="{{ $invoice->balance }}" class="form-input py-1 text-right @if ($error) form-input-error @endif" aria-label="Amount to allocate to invoice {{ $invoice->invoice_number }}"></td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-sm text-slate-500">No unpaid invoices. The whole amount will be kept as an advance.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3 text-sm">
    <div class="flex gap-2">
        @if ($invoices->isNotEmpty())
            <button type="button" class="btn btn-secondary btn-sm" data-auto-allocate>Allocate oldest first</button>
            <button type="button" class="btn btn-secondary btn-sm" data-clear-allocations>Clear</button>
        @endif
    </div>
    <p>Allocated <strong class="tabular-nums" data-allocated>₹0.00</strong> · Left as advance <strong class="tabular-nums" data-left>₹0.00</strong></p>
</div>
@error('allocations') <p class="form-error px-5 pb-3">{{ $message }}</p> @enderror
