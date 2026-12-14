@php use App\Support\Money; use App\Enums\CreditNoteStatus; @endphp
<x-layouts.app :title="'Credit note '.$note->credit_note_number">
    <x-page-header :title="'Credit note '.$note->credit_note_number" :subtitle="$note->customer->firm_name.' · '.$note->credit_date->format('d M Y')">
        <span class="badge {{ $note->status->badgeClasses() }}">{{ $note->status->label() }}</span>
        @can('credit_notes.confirm')
            @if ($note->status === CreditNoteStatus::Pending)
                <form method="POST" action="{{ route('credit-notes.confirm', $note) }}" data-confirm="Confirm this credit note? It will reduce the invoice balance by {{ Money::inr($note->amount) }}.">
                    @csrf
                    <input type="hidden" name="lock_version" value="{{ $note->lock_version }}">
                    <button type="submit" class="btn btn-primary">Confirm credit</button>
                </form>
            @endif
        @endcan
    </x-page-header>

    <x-error-banner :keys="['credit_note']" />

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card card-body lg:col-span-2">
            <dl class="grid gap-4 sm:grid-cols-3">
                <x-detail label="Amount"><span class="text-lg font-semibold">{{ Money::inr($note->amount) }}</span></x-detail>
                <x-detail label="Invoice"><a href="{{ route('invoices.show', $note->invoice) }}" class="text-brand-700 hover:underline">{{ $note->invoice->invoice_number }}</a> <span class="text-xs text-slate-500">balance {{ Money::inr($note->invoice->balance) }}</span></x-detail>
                <x-detail label="Return">@if ($note->salesReturn)<a href="{{ route('returns.show', $note->salesReturn) }}" class="text-brand-700 hover:underline">{{ $note->salesReturn->return_number }}</a>@endif</x-detail>
                <x-detail label="Customer"><a href="{{ route('customers.show', $note->customer) }}" class="text-brand-700 hover:underline">{{ $note->customer->firm_name }}</a></x-detail>
                <x-detail label="Reason">{{ $note->reason }}</x-detail>
                <x-detail label="Recorded by">{{ $note->user->name }}</x-detail>
                @if ($note->confirmed_at)<x-detail label="Confirmed">{{ $note->confirmed_at->format('d M Y, h:i A') }} · {{ $note->confirmer?->name }}</x-detail>@endif
                @if ($note->cancelled_at)<div class="sm:col-span-3"><x-detail label="Cancelled">{{ $note->cancelled_at->format('d M Y, h:i A') }} — {{ $note->cancel_reason }}</x-detail></div>@endif
            </dl>
            @if ($note->status === CreditNoteStatus::Pending)
                <p class="mt-4 text-sm text-amber-700">Awaiting confirmation: the invoice balance is not reduced yet.@cannot('credit_notes.confirm') An admin or back-office user confirms credit notes.@endcannot</p>
            @endif
        </section>

        @can('fulfilment.manage')
            @if ($note->status !== CreditNoteStatus::Cancelled)
                <form method="POST" action="{{ route('credit-notes.cancel', $note) }}" class="card card-body h-fit space-y-3" data-confirm="Cancel this credit note?">
                    @csrf
                    <h2 class="font-semibold text-ink-900">Cancel credit note</h2>
                    <p class="text-xs text-slate-500">{{ $note->status === CreditNoteStatus::Confirmed ? 'The invoice balance goes back up by this amount.' : 'It has not changed any balance yet.' }}</p>
                    <input type="hidden" name="lock_version" value="{{ $note->lock_version }}">
                    <x-input name="reason" label="Reason" required maxlength="255" />
                    <button type="submit" class="btn btn-secondary w-full text-red-700">Cancel credit note</button>
                </form>
            @endif
        @endcan
    </div>
</x-layouts.app>
