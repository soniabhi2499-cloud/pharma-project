<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\TerritoryRequest;
use App\Models\Territory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TerritoryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);

        $territories = Territory::query()
            ->status($filters['status'] ?? null)
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->withCount(['doctors', 'customers'])
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('masters.territories.index', compact('territories', 'filters'));
    }

    public function create(): View
    {
        return view('masters.territories.form', ['territory' => new Territory]);
    }

    public function store(TerritoryRequest $request): RedirectResponse
    {
        $territory = Territory::create($request->validated());

        return redirect()->route('territories.index')->with('success', "Territory {$territory->name} added.");
    }

    public function edit(Territory $territory): View
    {
        return view('masters.territories.form', compact('territory'));
    }

    public function update(TerritoryRequest $request, Territory $territory): RedirectResponse
    {
        $territory->update($request->validated());

        return redirect()->route('territories.index')->with('success', "Territory {$territory->name} updated.");
    }

    public function toggleStatus(Territory $territory): RedirectResponse
    {
        $territory->forceFill(['is_active' => ! $territory->is_active])->save();

        return back()->with('success', "Territory {$territory->name} ".($territory->is_active ? 'activated.' : 'archived.'));
    }
}
