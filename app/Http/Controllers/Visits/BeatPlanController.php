<?php

namespace App\Http\Controllers\Visits;

use App\Enums\PlanItemStatus;
use App\Http\Controllers\Controller;
use App\Models\BeatPlan;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Territory;
use App\Models\User;
use App\Models\Visit;
use App\Services\Visits\BeatPlanService;
use App\Support\Contacts;
use App\Support\Permissions;
use App\Support\WorkspaceRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class BeatPlanController extends Controller
{
    public function __construct(private BeatPlanService $plans) {}

    /** Week view: planned vs actual for each day. */
    public function index(Request $request): View
    {
        $request->validate(['week' => ['nullable', 'date'], 'user_id' => ['nullable', 'integer']]);
        $user = $this->planOwner($request);
        $start = Carbon::parse($request->input('week', today()))->startOfWeek();
        $end = $start->copy()->endOfWeek();

        $plans = BeatPlan::query()
            ->where('user_id', $user->id)
            ->whereBetween('plan_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->with(['territory', 'items'])
            ->get()
            ->keyBy(fn (BeatPlan $plan) => $plan->plan_date->toDateString());

        $unplanned = Visit::query()
            ->where('user_id', $user->id)
            ->whereBetween('visited_at', [$start->toDateString().' 00:00:00', $end->toDateString().' 23:59:59'])
            ->whereDoesntHave('planItem')
            ->get(['visited_at'])
            ->countBy(fn (Visit $v) => $v->visited_at->toDateString());

        $days = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->toDateString();
            $plan = $plans->get($key);
            $days[] = [
                'date' => $day->copy(),
                'plan' => $plan,
                'counts' => $this->counts($plan),
                'unplanned' => $unplanned->get($key, 0),
            ];
        }

        return view('beat-plans.index', [
            'days' => $days,
            'start' => $start,
            'owner' => $user,
            'users' => $this->userOptions($request),
        ]);
    }

    /** Day view: the plan in visiting order, contacts to add, and visits made outside the plan. */
    public function show(Request $request, string $date): View
    {
        $request->validate(['user_id' => ['nullable', 'integer'], 'add_territory' => ['nullable', 'integer']]);
        $day = $this->parseDate($date);
        $user = $this->planOwner($request);

        $plan = BeatPlan::query()
            ->where('user_id', $user->id)
            ->whereDate('plan_date', $day)
            ->with(['territory', 'items.doctor.territory', 'items.customer.territory', 'items.visit'])
            ->first();

        $unplannedVisits = Visit::query()
            ->where('user_id', $user->id)
            ->whereDate('visited_at', $day)
            ->whereDoesntHave('planItem')
            ->with(['doctor', 'customer'])
            ->orderBy('visited_at')
            ->get();

        $addTerritory = $request->has('add_territory') ? $request->integer('add_territory') : $plan?->territory_id;

        return view('beat-plans.show', [
            'day' => $day,
            'plan' => $plan,
            'owner' => $user,
            'canEdit' => $this->canEditFor($request, $user),
            'counts' => $this->counts($plan) + ['unplanned' => $unplannedVisits->count()],
            'unplannedVisits' => $unplannedVisits,
            'territories' => Territory::options(),
            'addTerritory' => $addTerritory ?: null,
            'candidates' => $this->candidates($day, $addTerritory ?: null, $plan),
            'users' => $this->userOptions($request),
        ]);
    }

    public function update(Request $request, string $date): RedirectResponse
    {
        $day = $this->parseDate($date);
        $user = $this->planOwner($request);
        abort_unless($this->canEditFor($request, $user), 403);

        $data = $request->validate([
            'territory_id' => ['nullable', 'integer', WorkspaceRules::exists('territories')],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->plans->planFor($user, $day->toDateString())->update($data);

        return redirect()->to($this->dayUrl($day, $user, $request))->with('success', 'Plan details saved.');
    }

    public function addItems(Request $request, string $date): RedirectResponse
    {
        $day = $this->parseDate($date);
        $user = $this->planOwner($request);
        abort_unless($this->canEditFor($request, $user), 403);

        $data = $request->validate([
            'contacts' => ['required', 'array', 'min:1', 'max:100'],
            'contacts.*' => ['string'],
        ], ['contacts.required' => 'Tick at least one contact to add.']);

        $contacts = array_values(array_filter(array_map([Contacts::class, 'find'], $data['contacts'])));
        $added = $this->plans->addContacts($this->plans->planFor($user, $day->toDateString()), $contacts);

        return redirect()->to($this->dayUrl($day, $user, $request))
            ->with('success', $added === 1 ? '1 contact added to the plan.' : "{$added} contacts added to the plan.");
    }

    public function copy(Request $request, string $date): RedirectResponse
    {
        $day = $this->parseDate($date);
        $user = $this->planOwner($request);
        abort_unless($this->canEditFor($request, $user), 403);

        $data = $request->validate([
            'target_date' => ['required', 'date', 'after_or_equal:today', 'not_in:'.$day->toDateString()],
        ], ['target_date.not_in' => 'Choose a different day to copy to.']);

        $plan = BeatPlan::where('user_id', $user->id)->whereDate('plan_date', $day)->firstOrFail();
        $target = Carbon::parse($data['target_date']);
        $added = $this->plans->copy($plan, $target->toDateString());

        return redirect()->to($this->dayUrl($target, $user, $request))
            ->with('success', "Plan copied from {$day->format('d M')}: {$added} contacts added.");
    }

    /** "Add to plan" from a contact profile. */
    public function quickAdd(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact' => ['required', 'string'],
            'date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $contact = Contacts::find($data['contact']);
        abort_unless($contact && $contact->is_active, 404);

        $day = Carbon::parse($data['date']);
        $added = $this->plans->addContacts($this->plans->planFor($request->user(), $day->toDateString()), [$contact]);

        return back()->with($added ? 'success' : 'status', $added
            ? Contacts::name($contact).' added to your plan for '.$day->format('d M Y').'.'
            : Contacts::name($contact).' is already in your plan for '.$day->format('d M Y').'.');
    }

    /** @return array<string, int> */
    private function counts(?BeatPlan $plan): array
    {
        $statuses = $plan ? $plan->items->countBy(fn ($item) => $item->status->value) : collect();
        $counts = ['planned_total' => $plan ? $plan->items->count() : 0];
        foreach (PlanItemStatus::cases() as $status) {
            $counts[$status->value] = $statuses->get($status->value, 0);
        }

        return $counts;
    }

    /**
     * Contacts that can be added to the day's plan, doctors due for a visit first.
     *
     * @return list<array{key: string, name: string, detail: string, type: string, due: bool}>
     */
    private function candidates(Carbon $day, ?int $territoryId, ?BeatPlan $plan): array
    {
        $planned = $plan
            ? $plan->items->where('status', PlanItemStatus::Planned)->map->contactKey()->all()
            : [];

        $doctors = Doctor::active()
            ->when($territoryId, fn ($q) => $q->where('territory_id', $territoryId))
            ->orderBy('name')->get(['id', 'name', 'speciality', 'clinic_name', 'city', 'next_visit_date']);
        $customers = Customer::active()
            ->when($territoryId, fn ($q) => $q->where('territory_id', $territoryId))
            ->orderBy('firm_name')->get(['id', 'type', 'firm_name', 'city']);

        $list = [];
        foreach ($doctors as $d) {
            $list[] = [
                'key' => 'doctor:'.$d->id,
                'name' => $d->name,
                'detail' => collect([$d->speciality, $d->clinic_name, $d->city])->filter()->implode(' · '),
                'type' => 'Doctor',
                'due' => $d->next_visit_date !== null && $d->next_visit_date->lte($day),
            ];
        }
        foreach ($customers as $c) {
            $list[] = [
                'key' => 'customer:'.$c->id,
                'name' => $c->firm_name,
                'detail' => (string) $c->city,
                'type' => $c->type->label(),
                'due' => false,
            ];
        }

        $list = array_values(array_filter($list, fn ($c) => ! in_array($c['key'], $planned, true)));
        usort($list, fn ($a, $b) => [$b['due'], $a['type'] !== 'Doctor', $a['name']] <=> [$a['due'], $b['type'] !== 'Doctor', $b['name']]);

        return $list;
    }

    private function parseDate(string $date): Carbon
    {
        try {
            return Carbon::createFromFormat('!Y-m-d', $date);
        } catch (\Throwable) {
            abort(404);
        }
    }

    /** The user whose plans are shown: yourself, or a colleague in your workspace. */
    private function planOwner(Request $request): User
    {
        $me = $request->user();
        if (! $request->filled('user_id') || $request->integer('user_id') === $me->id) {
            return $me;
        }

        return User::inWorkspace($me->workspace_id)->findOrFail($request->integer('user_id'));
    }

    /** You can change your own plans; admins can also change their colleagues'. */
    private function canEditFor(Request $request, User $owner): bool
    {
        $me = $request->user();

        return $me->can(Permissions::VISITS_MANAGE) && ($me->is($owner) || $me->can(Permissions::USERS_MANAGE));
    }

    /** @return array<int, string> */
    private function userOptions(Request $request): array
    {
        return User::inWorkspace($request->user()->workspace_id)->where('is_active', true)
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    private function dayUrl(Carbon $day, User $owner, Request $request): string
    {
        return route('beat-plans.show', array_filter([
            'date' => $day->toDateString(),
            'user_id' => $owner->is($request->user()) ? null : $owner->id,
        ]));
    }
}
