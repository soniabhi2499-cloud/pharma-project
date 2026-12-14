@php use App\Enums\ExpenseCategory; @endphp
<x-layouts.app :title="$expense->exists ? 'Edit expense' : 'Add expense'">
    <x-page-header :title="$expense->exists ? 'Edit expense' : 'Add expense'" subtitle="Claims go for approval. You can change or withdraw a claim until it is reviewed." />
    <x-error-banner :keys="['expense']" />

    <form method="POST" enctype="multipart/form-data" action="{{ $expense->exists ? route('expenses.update', $expense) : route('expenses.store') }}"
        class="card card-body max-w-3xl space-y-4" data-expense-form data-km-rate="{{ $rate ?? '' }}">
        @csrf
        @if ($expense->exists) @method('PUT') <input type="hidden" name="lock_version" value="{{ $expense->lock_version }}"> @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="expense_date" type="date" label="Date" :value="$expense->expense_date?->toDateString()" required :max="today()->toDateString()" />
            <x-select name="category" label="Category" :options="ExpenseCategory::options()" :value="$expense->category?->value" required data-expense-category />
        </div>
        <x-input name="description" label="Description" :value="$expense->description" maxlength="255" placeholder="e.g. Field work, Indore city doctors" />
        <div class="grid gap-4 sm:grid-cols-3">
            <x-input name="from_place" label="From" :value="$expense->from_place" maxlength="120" />
            <x-input name="to_place" label="To" :value="$expense->to_place" maxlength="120" />
            <x-input name="km" type="number" step="0.1" min="0" label="Kilometres" :value="$expense->km" data-expense-km
                :hint="$rate ? 'Travel is paid at ₹'.$rate.' per km.' : null" />
        </div>
        <x-input name="amount" type="number" step="0.01" min="0" label="Amount (₹)" :value="$expense->amount" data-expense-amount
            hint="For travel with kilometres, the amount is worked out from the per-km rate when one is set in Settings." />

        <div>
            <label for="bill" class="form-label">Bill or receipt <span class="font-normal text-slate-500">(photo or PDF, up to 5 MB)</span></label>
            <input id="bill" type="file" name="bill" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*" class="form-input">
            @error('bill')<p class="form-error">{{ $message }}</p>@enderror
            @if ($expense->bill_path)
                <p class="form-hint">Attached: <a href="{{ route('expenses.bill', $expense) }}" target="_blank" class="text-brand-700 hover:underline">{{ $expense->bill_name }}</a>.
                    <label class="ml-2 inline-flex items-center gap-1"><input type="checkbox" name="remove_bill" value="1" class="rounded border-slate-300"> Remove</label></p>
            @endif
        </div>

        <div class="flex gap-2 border-t border-slate-100 pt-4">
            <button type="submit" class="btn btn-primary">{{ $expense->exists ? 'Save' : 'Submit for approval' }}</button>
            <a href="{{ $expense->exists ? route('expenses.show', $expense) : route('expenses.index') }}" class="btn btn-secondary">Back</a>
        </div>
    </form>
</x-layouts.app>
