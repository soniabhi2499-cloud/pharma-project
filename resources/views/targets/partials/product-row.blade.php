@php($error = fn ($field) => $errors->first("products.{$index}.{$field}"))
<div data-row class="grid grid-cols-[minmax(0,1fr)_7rem_9rem_2.5rem] items-start gap-2">
    <div>
        <select name="products[{{ $index }}][product_id]" class="form-input @if ($error('product_id')) form-input-error @endif" aria-label="Product">
            <option value="">— Product —</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" @selected((string) ($row['product_id'] ?? '') === (string) $product->id)>{{ $product->name }}{{ $product->pack_size ? ' '.$product->pack_size : '' }} ({{ $product->code }})</option>
            @endforeach
        </select>
        @if ($error('product_id'))<p class="form-error">{{ $error('product_id') }}</p>@endif
    </div>
    <div>
        <input type="number" min="1" name="products[{{ $index }}][qty]" value="{{ $row['qty'] ?? '' }}" placeholder="Units" class="form-input @if ($error('qty')) form-input-error @endif" aria-label="Target units">
        @if ($error('qty'))<p class="form-error">{{ $error('qty') }}</p>@endif
    </div>
    <input type="number" min="0" step="0.01" name="products[{{ $index }}][value]" value="{{ $row['value'] ?? '' }}" placeholder="Value ₹" class="form-input" aria-label="Target value">
    <button type="button" class="btn btn-secondary px-2" data-remove-row aria-label="Remove product">✕</button>
</div>
