@props(['label'])
<div>
    <dt class="text-xs font-medium tracking-wide text-slate-500 uppercase">{{ $label }}</dt>
    <dd class="mt-0.5 text-sm text-slate-900">{{ $slot->isEmpty() ? '—' : $slot }}</dd>
</div>
