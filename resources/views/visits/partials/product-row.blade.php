<div data-row class="grid grid-cols-2 gap-2 rounded-md border border-slate-200 p-2 sm:grid-cols-[1fr_6rem_7rem_8rem_2.5rem] sm:border-0 sm:p-0">
    <select name="products[{{ $index }}][product_id]" class="form-input col-span-2 sm:col-span-1" aria-label="Product">
        <option value="">— Product —</option>
        @foreach ($products as $id => $label)
            <option value="{{ $id }}" @selected((string) ($row['product_id'] ?? '') === (string) $id)>{{ $label }}</option>
        @endforeach
    </select>
    <input type="number" min="0" max="9999" name="products[{{ $index }}][samples_qty]" value="{{ $row['samples_qty'] ?? '' }}" placeholder="0" class="form-input" aria-label="Samples given">
    <select name="products[{{ $index }}][interest]" class="form-input" aria-label="Interest">
        <option value="">—</option>
        @foreach ($interests as $value => $label)
            <option value="{{ $value }}" @selected(($row['interest'] ?? '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <input type="number" min="0" name="products[{{ $index }}][demand_qty]" value="{{ $row['demand_qty'] ?? '' }}" placeholder="—" class="form-input" aria-label="Expected units per month">
    <button type="button" class="btn btn-secondary px-2" data-remove-row aria-label="Remove product">✕</button>
</div>
