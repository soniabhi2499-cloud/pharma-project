@php use App\Support\Money; $me = auth()->user(); @endphp
<x-layouts.app title="Expense">
    <x-page-header :title="$expense->category->label().' · '.Money::inr($expense->amount)" :subtitle="$expense->user?->name.' · '.$expense->expense_date->format('l, d M Y')">
        <span class="badge {{ $expense->status->badgeClasses() }}">{{ $expense->status->label() }}</span>
        @if ($expense->isPending() && $expense->user_id === $me->id)
            <a href="{{ route('expenses.edit', $expense) }}" class="btn btn-secondary">Edit</a>
            <form method="POST" action="{{ route('expenses.destroy', $expense) }}" data-confirm="Withdraw this expense claim?">@csrf @method('DELETE')
                <input type="hidden" name="lock_version" value="{{ $expense->lock_version }}">
                <button type="submit" class="btn btn-secondary text-red-700">Withdraw</button>
            </form>
        @endif
    </x-page-header>
    <x-error-banner :keys="['expense']" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card card-body lg:col-span-2">
            <dl class="grid gap-4 sm:grid-cols-2">
                <x-detail label="Description">{{ $expense->description ?: '—' }}</x-detail>
                <x-detail label="Route">{{ $expense->route() ?: '—' }}</x-detail>
                <x-detail label="Kilometres">{{ $expense->km ? rtrim(rtrim($expense->km, '0'), '.').' km'.($expense->km_rate ? ' × ₹'.$expense->km_rate : '') : '—' }}</x-detail>
                <x-detail label="Claimed">{{ Money::inr($expense->amount) }}</x-detail>
                <x-detail label="Bill">@if ($expense->bill_path)<a href="{{ route('expenses.bill', $expense) }}" target="_blank" class="text-brand-700 hover:underline">{{ $expense->bill_name }}</a>@else No bill attached @endif</x-detail>
                <x-detail label="Submitted">{{ $expense->created_at->format('d M Y, h:i A') }}</x-detail>
                @unless ($expense->isPending())
                    <x-detail label="{{ $expense->status->label() }} by">{{ $expense->reviewer?->name }} · {{ $expense->reviewed_at?->format('d M Y, h:i A') }}</x-detail>
                    <x-detail label="Approved amount">{{ $expense->approved_amount !== null ? Money::inr($expense->approved_amount) : '—' }}</x-detail>
                    @if ($expense->review_note)<x-detail label="Note">{{ $expense->review_note }}</x-detail>@endif
                @endunless
            </dl>
        </div>

        @if ($expense->isPending() && $me->can('expenses.approve') && $expense->user_id !== $me->id)
            <div class="space-y-4">
                <form method="POST" action="{{ route('expenses.approve', $expense) }}" class="card card-body space-y-3">
                    @csrf <input type="hidden" name="lock_version" value="{{ $expense->lock_version }}">
                    <h2 class="font-semibold text-ink-900">Approve</h2>
                    <x-input name="approved_amount" type="number" step="0.01" min="0" :max="$expense->amount" label="Amount to approve (₹)" :value="$expense->amount" />
                    <x-input name="review_note" label="Note" placeholder="Needed if approving less" maxlength="255" />
                    <button type="submit" class="btn btn-primary w-full">Approve</button>
                </form>
                <form method="POST" action="{{ route('expenses.reject', $expense) }}" class="card card-body space-y-3" data-confirm="Reject this expense?">
                    @csrf <input type="hidden" name="lock_version" value="{{ $expense->lock_version }}">
                    <h2 class="font-semibold text-ink-900">Reject</h2>
                    <x-input name="review_note" id="reject_note" label="Reason" required maxlength="255" />
                    <button type="submit" class="btn btn-secondary w-full text-red-700">Reject</button>
                </form>
            </div>
        @endif
    </div>

    <div class="mt-6"><x-audit-history :subject="$expense" :limit="10" /></div>
</x-layouts.app>
