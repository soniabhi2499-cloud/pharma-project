@props(['active'])
@if ($active)
    <span class="badge bg-emerald-50 text-emerald-700">Active</span>
@else
    <span class="badge bg-slate-100 text-slate-600">Archived</span>
@endif
