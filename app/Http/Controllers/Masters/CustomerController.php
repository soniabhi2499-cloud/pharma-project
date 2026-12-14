<?php

namespace App\Http\Controllers\Masters;

use App\Enums\CustomerType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\CustomerRequest;
use App\Imports\Masters\CustomerSheet;
use App\Models\Customer;
use App\Models\Territory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerController extends Controller
{
    use ExportsMasterList;

    public function index(Request $request): View
    {
        [$query, $filters] = $this->filtered($request);

        return view('masters.customers.index', [
            'customers' => $query->with('territory')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'types' => CustomerType::options(),
            'territories' => Territory::options(),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        [$query] = $this->filtered($request);

        return $this->exportList(new CustomerSheet, $query->with('territory'));
    }

    public function create(Request $request): View
    {
        $customer = new Customer([
            'type' => CustomerType::Stockist,
            'credit_days' => $request->user()->workspace->default_credit_days,
        ]);

        return $this->form($customer);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $customer = Customer::create($request->validated());

        return redirect()->route('customers.show', $customer)->with('success', "Customer {$customer->firm_name} added as {$customer->code}.");
    }

    public function show(Customer $customer): View
    {
        $customer->load(['territory', 'doctors' => fn ($q) => $q->active()->orderBy('name')]);

        return view('masters.customers.show', compact('customer'));
    }

    public function edit(Customer $customer): View
    {
        return $this->form($customer);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->validated());

        return redirect()->route('customers.show', $customer)->with('success', 'Customer updated.');
    }

    public function toggleStatus(Customer $customer): RedirectResponse
    {
        $customer->forceFill(['is_active' => ! $customer->is_active])->save();

        return back()->with('success', "{$customer->firm_name} ".($customer->is_active ? 'activated.' : 'archived.'));
    }

    private function form(Customer $customer): View
    {
        return view('masters.customers.form', [
            'customer' => $customer,
            'types' => CustomerType::options(),
            'territories' => Territory::options() + ($customer->territory ? [$customer->territory->id => $customer->territory->name] : []),
        ]);
    }

    /** @return array{0: Builder, 1: array<string, mixed>} */
    private function filtered(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(CustomerType::class)],
            'territory_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);

        $query = Customer::query()
            ->status($filters['status'] ?? null)
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('firm_name', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%")
                ->orWhere('contact_person', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('city', 'like', "%{$term}%")
                ->orWhere('gstin', 'like', "%{$term}%")))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['territory_id'] ?? null, fn ($q, $id) => $q->where('territory_id', $id))
            ->orderBy('firm_name');

        return [$query, $filters];
    }
}
