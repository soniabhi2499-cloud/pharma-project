@php($error = fn ($field) => $errors->first("lines.{$index}.{$field}"))
<div data-row class="rounded-md border border-slate-200 p-2 lg:border-0 lg:p-0">
    <div class="grid grid-cols-2 gap-2 lg:grid-cols-[minmax(0,1fr)_5.5rem_5rem_7rem_5rem_3.5rem_7.5rem_2.5rem] lg:items-start">
        <div class="col-span-2 lg:col-span-1">
            @if (! empty($row['order_line_id']))<input type="hidden" name="lines[{{ $index }}][order_line_id]" value="{{ $row['order_line_id'] }}">@endif
            <select name="lines[{{ $index }}][product_id]" class="form-input @if ($error('product_id')) form-input-error @endif" aria-label="Product">
                <option value="">— Product —</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((string) ($row['product_id'] ?? '') === (string) $product->id)>{{ $product->name }}{{ $product->pack_size ? ' '.$product->pack_size : '' }} ({{ $product->code }})</option>
                @endforeach
            </select>
            @if (! empty($row['note']))<p class="form-hint text-brand-700">{{ $row['note'] }}</p>@endif
            <p class="form-hint" data-line-hint></p>
            @if ($error('product_id'))<p class="form-error">{{ $error('product_id') }}</p>@endif
        </div>
        <label class="text-xs text-slate-500 lg:text-[0]">Qty
            <input type="number" min="1" name="lines[{{ $index }}][qty]" value="{{ $row['qty'] ?? '' }}" class="form-input text-sm @if ($error('qty')) form-input-error @endif" aria-label="Quantity">
        </label>
        <label class="text-xs text-slate-500 lg:text-[0]">Free
            <input type="number" min="0" name="lines[{{ $index }}][free_qty]" value="{{ $row['free_qty'] ?? '' }}" placeholder="0" class="form-input text-sm" aria-label="Free quantity">
        </label>
        <label class="text-xs text-slate-500 lg:text-[0]">Rate ₹
            <input type="number" min="0" step="0.01" name="lines[{{ $index }}][rate]" value="{{ $row['rate'] ?? '' }}" @if (isset($row['rate']) && $row['rate'] !== '') data-manual="1" @endif class="form-input text-sm @if ($error('rate')) form-input-error @endif" aria-label="Rate">
        </label>
        <label class="text-xs text-slate-500 lg:text-[0]">Disc %
            <input type="number" min="0" max="100" step="0.01" name="lines[{{ $index }}][discount_percent]" value="{{ $row['discount_percent'] ?? '' }}" placeholder="0" class="form-input text-sm" aria-label="Discount percent">
        </label>
        <span class="self-center text-sm text-slate-500" data-line-gst>—</span>
        <span class="self-center text-right text-sm font-medium tabular-nums" data-line-total>—</span>
        <button type="button" class="btn btn-secondary px-2" data-remove-row aria-label="Remove line">✕</button>
    </div>
    @foreach (['qty', 'rate', 'free_qty', 'discount_percent'] as $field)
        @if ($error($field))<p class="form-error">{{ $error($field) }}</p>@endif
    @endforeach
</div>
