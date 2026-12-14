<?php

namespace App\Http\Controllers\Visits;

use App\Enums\ContactType;
use App\Enums\ProductInterest;
use App\Enums\VisitOutcome;
use App\Enums\VisitPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Visits\VisitRequest;
use App\Models\BeatPlanItem;
use App\Models\Doctor;
use App\Models\Product;
use App\Models\Territory;
use App\Models\User;
use App\Models\Visit;
use App\Services\Reports\MeetingSummary;
use App\Services\Visits\VisitRecorder;
use App\Support\Contacts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VisitController extends Controller
{
    public function __construct(private VisitRecorder $recorder) {}

    /** Daily call report: visits in a date range with meeting totals. */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', Rule::enum(ContactType::class)],
            'outcome' => ['nullable', Rule::enum(VisitOutcome::class)],
            'result' => ['nullable', 'in:met,not_met'],
            'territory_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $filters['from'] ??= now()->subDays(6)->toDateString();
        $filters['to'] ??= now()->toDateString();

        $query = $this->filtered($filters);

        return view('visits.index', [
            'visits' => (clone $query)->with(['doctor', 'customer', 'user:id,name', 'planItem'])->withCount('products')
                ->orderByDesc('visited_at')->paginate(25)->withQueryString(),
            'summary' => MeetingSummary::of($query),
            'filters' => $filters,
            'types' => ContactType::options(),
            'outcomes' => VisitOutcome::options(),
            'territories' => Territory::options(),
            'users' => User::inWorkspace($request->user()->workspace_id)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request): View
    {
        $planItem = $request->filled('plan_item')
            ? BeatPlanItem::with('plan')->findOrFail($request->integer('plan_item'))
            : null;

        $contactKey = $planItem?->contactKey() ?? $request->query('contact');
        $contact = Contacts::find($contactKey);

        $visit = new Visit([
            'visited_at' => now(),
            'purpose' => VisitPurpose::Promotion,
            'outcome' => VisitOutcome::Promotion,
        ]);

        // A planned visit for an earlier day is logged on that day by default.
        if ($planItem && ! $planItem->plan->plan_date->isToday() && $planItem->plan->plan_date->isPast()) {
            $visit->visited_at = $planItem->plan->plan_date->copy()->setTime(11, 0);
        }

        $lines = $contact instanceof Doctor
            ? $contact->products()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Product $p) => ['product_id' => $p->id])->all()
            : [];

        return $this->form($visit, $contact ? Contacts::key($contact) : null, $lines, $planItem);
    }

    public function store(VisitRequest $request): RedirectResponse
    {
        $planItem = $request->filled('beat_plan_item_id')
            ? BeatPlanItem::find($request->integer('beat_plan_item_id'))
            : null;

        $visit = $this->recorder->create(
            $request->user(), $request->contactModel(), $request->visitData(), $request->productLines(), $planItem,
        );

        $message = 'Visit to '.$visit->contactName().' saved.';

        if ($request->input('after') === 'another') {
            return redirect()->route('visits.create')->with('success', $message);
        }
        if ($planItem) {
            return redirect()->route('beat-plans.show', $planItem->plan->plan_date->toDateString())->with('success', $message);
        }

        return redirect()->route('visits.show', $visit)->with('success', $message);
    }

    public function show(Visit $visit): View
    {
        $visit->load(['doctor', 'customer', 'user:id,name', 'products', 'planItem.plan', 'closedByVisit']);

        return view('visits.show', [
            'visit' => $visit,
            'interests' => ProductInterest::options(),
        ]);
    }

    public function edit(Visit $visit): View
    {
        $visit->load('products');

        $lines = $visit->products->map(fn (Product $p) => [
            'product_id' => $p->id,
            'samples_qty' => $p->pivot->samples_qty,
            'interest' => $p->pivot->interest,
            'demand_qty' => $p->pivot->demand_qty,
        ])->all();

        return $this->form($visit, $visit->contactKey(), $lines, null);
    }

    public function update(VisitRequest $request, Visit $visit): RedirectResponse
    {
        $this->recorder->update($visit, $request->contactModel(), $request->visitData(), $request->productLines());

        return redirect()->route('visits.show', $visit)->with('success', 'Visit updated.');
    }

    /** @param list<array<string, mixed>> $lines */
    private function form(Visit $visit, ?string $contactKey, array $lines, ?BeatPlanItem $planItem): View
    {
        $selectedProductIds = array_column($lines, 'product_id');

        return view('visits.form', [
            'visit' => $visit,
            'contactKey' => $contactKey,
            'contacts' => Contacts::options(array_filter([$contactKey])),
            'products' => Product::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $selectedProductIds))
                ->orderBy('name')->get(['id', 'code', 'name', 'pack_size'])
                ->mapWithKeys(fn (Product $p) => [$p->id => trim($p->name.' '.$p->pack_size).' ('.$p->code.')'])->all(),
            'lines' => $lines,
            'planItem' => $planItem,
            'purposes' => VisitPurpose::options(),
            'outcomes' => VisitOutcome::options(),
            'interests' => ProductInterest::options(),
            'doctorProducts' => $this->doctorProductMap(),
        ]);
    }

    /**
     * Active products mapped to each doctor, so the form can prefill them when a doctor is picked.
     *
     * @return array<string, list<int>> "doctor:ID" => product ids
     */
    private function doctorProductMap(): array
    {
        return DB::table('doctor_product')
            ->join('doctors', 'doctors.id', '=', 'doctor_product.doctor_id')
            ->join('products', 'products.id', '=', 'doctor_product.product_id')
            ->where('doctors.workspace_id', auth()->user()->workspace_id)
            ->where('products.is_active', true)
            ->orderBy('products.name')
            ->get(['doctor_product.doctor_id', 'doctor_product.product_id'])
            ->groupBy(fn ($row) => 'doctor:'.$row->doctor_id)
            ->map(fn ($rows) => $rows->pluck('product_id')->map(fn ($id) => (int) $id)->values()->all())
            ->all();
    }

    private function filtered(array $filters): Builder
    {
        return Visit::query()
            ->whereBetween('visited_at', [$filters['from'].' 00:00:00', $filters['to'].' 23:59:59'])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('contact_type', $type))
            ->when($filters['outcome'] ?? null, fn ($q, $outcome) => $q->where('outcome', $outcome))
            ->when($filters['result'] ?? null, fn ($q, $result) => $q->where('is_successful', $result === 'met'))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['territory_id'] ?? null, fn ($q, $id) => $q->where(fn ($q) => $q
                ->whereHas('doctor', fn ($d) => $d->where('territory_id', $id))
                ->orWhereHas('customer', fn ($c) => $c->where('territory_id', $id))))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->whereHas('doctor', fn ($d) => $d->where('name', 'like', "%{$term}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('firm_name', 'like', "%{$term}%"))));
    }
}
