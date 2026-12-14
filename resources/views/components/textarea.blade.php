@props(['name', 'label' => null, 'value' => null, 'rows' => 3, 'hint' => null])
@php
    $id = $attributes->get('id', $name);
    $error = $errors->first($name);
@endphp
<div>
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}</label>
    @endif
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}"
        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->except('id')->class(['form-input', 'form-input-error' => $error]) }}>{{ old($name, $value) }}</textarea>
    @if ($error)
        <p id="{{ $id }}-error" class="form-error">{{ $error }}</p>
    @elseif ($hint)
        <p class="form-hint">{{ $hint }}</p>
    @endif
</div>
