<?php

namespace App\Http\Controllers\Masters;

use App\Enums\CustomerType;
use App\Enums\DoctorCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\DoctorRequest;
use App\Imports\Masters\DoctorSheet;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Product;
use App\Models\Territory;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DoctorController extends Controller
{
    use ExportsMasterList;

    public function index(Request $request): View
    {
        [$query, $filters] = $this->filtered($request);

        return view('masters.doctors.index', [
            'doctors' => $query->with('territory')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'categories' => DoctorCategory::options(),
            'territories' => Territory::options(),
            'specialities' => $this->specialities(),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        [$query] = $this->filtered($request);

        return $this->exportList(new DoctorSheet, $query->with(['territory', 'preferredStockist', 'products']));
    }

    public function create(): View
    {
        return $this->form(new Doctor);
    }

    public function store(DoctorRequest $request): RedirectResponse
    {
        $doctor = DB::transaction(function () use ($request) {
            $doctor = Doctor::create(Arr::except($request->validated(), 'product_ids'));
            $this->syncProducts($doctor, $request->validated('product_ids') ?? []);

            return $doctor;
        });

        return redirect()->route('doctors.show', $doctor)->with('success', "{$doctor->name} added as {$doctor->code}.");
    }

    public function show(Doctor $doctor): View
    {
        $doctor->load(['territory', 'preferredStockist', 'products' => fn ($q) => $q->orderBy('name')]);

        return view('masters.doctors.show', compact('doctor'));
    }

    public function edit(Doctor $doctor): View
    {
        return $this->form($doctor->load(['products', 'territory', 'preferredStockist']));
    }

    public function update(DoctorRequest $request, Doctor $doctor): RedirectResponse
    {
        DB::transaction(function () use ($request, $doctor) {
            $data = Arr::except($request->validated(), 'product_ids');
            $data['visiting_days'] ??= null; // all boxes unticked clears the days
            $doctor->update($data);
            $this->syncProducts($doctor, $request->validated('product_ids') ?? []);
        });

        return redirect()->route('doctors.show', $doctor)->with('success', 'Doctor updated.');
    }

    public function toggleStatus(Doctor $doctor): RedirectResponse
    {
        $doctor->forceFill(['is_active' => ! $doctor->is_active])->save();

        return back()->with('success', "{$doctor->name} ".($doctor->is_active ? 'activated.' : 'archived.'));
    }

    /** Syncs promoted products and audits the change, since pivot rows have no model events. */
    private function syncProducts(Doctor $doctor, array $productIds): void
    {
        $changes = $doctor->products()->sync($productIds);

        if ($changes['attached'] || $changes['detached']) {
            $names = fn (array $ids) => Product::whereIn('id', $ids)->orderBy('name')->pluck('name')->all();
            Audit::record('products_mapped', $doctor,
                ['removed' => $names($changes['detached'])],
                ['added' => $names($changes['attached'])]);
        }
    }

    private function form(Doctor $doctor): View
    {
        $selected = $doctor->exists ? $doctor->products->pluck('id')->all() : [];

        return view('masters.doctors.form', [
            'doctor' => $doctor,
            'categories' => DoctorCategory::options(),
            'territories' => Territory::options() + ($doctor->territory ? [$doctor->territory->id => $doctor->territory->name] : []),
            'stockists' => Customer::query()
                ->where('type', CustomerType::Stockist)
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $doctor->preferred_stockist_id))
                ->orderBy('firm_name')->get()
                ->mapWithKeys(fn (Customer $c) => [$c->id => $c->displayName()])->all(),
            'products' => Product::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $selected))
                ->orderBy('name')->get(),
            'selectedProducts' => $selected,
            'specialities' => $this->specialities(),
        ]);
    }

    /** @return list<string> */
    private function specialities(): array
    {
        $used = Doctor::query()->whereNotNull('speciality')->distinct()->pluck('speciality')->all();
        $all = array_unique(array_merge(Doctor::SPECIALITIES, $used));
        sort($all);

        return $all;
    }

    /** @return array{0: Builder, 1: array<string, mixed>} */
    private function filtered(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'speciality' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(DoctorCategory::class)],
            'territory_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);

        $query = Doctor::query()
            ->status($filters['status'] ?? null)
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%")
                ->orWhere('clinic_name', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('city', 'like', "%{$term}%")))
            ->when($filters['speciality'] ?? null, fn ($q, $s) => $q->where('speciality', $s))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['territory_id'] ?? null, fn ($q, $id) => $q->where('territory_id', $id))
            ->orderBy('name');

        return [$query, $filters];
    }
}
