<?php

namespace App\Http\Controllers\Visits;

use App\Enums\PlanItemStatus;
use App\Http\Controllers\Controller;
use App\Models\BeatPlanItem;
use App\Services\Visits\BeatPlanService;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BeatPlanItemController extends Controller
{
    public function __construct(private BeatPlanService $plans) {}

    public function move(Request $request, BeatPlanItem $item): RedirectResponse
    {
        $this->authorizeItem($request, $item);
        $data = $request->validate(['direction' => ['required', 'in:up,down']]);

        $this->plans->move($item, $data['direction']);

        return back();
    }

    public function missed(Request $request, BeatPlanItem $item): RedirectResponse
    {
        $this->authorizeItem($request, $item, PlanItemStatus::Planned);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->plans->markMissed($item, $data['reason'] ?? null);

        return back()->with('success', $item->contactName().' marked missed.');
    }

    public function reschedule(Request $request, BeatPlanItem $item): RedirectResponse
    {
        $this->authorizeItem($request, $item, PlanItemStatus::Planned);
        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today', 'not_in:'.$item->plan->plan_date->toDateString()],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['date.not_in' => 'Choose a different day.']);

        $this->plans->reschedule($item, $data['date'], $data['reason'] ?? null);

        return back()->with('success', $item->contactName().' moved to '.now()->parse($data['date'])->format('d M Y').'.');
    }

    public function destroy(Request $request, BeatPlanItem $item): RedirectResponse
    {
        $this->authorizeItem($request, $item, PlanItemStatus::Planned);
        abort_if($item->visit_id !== null, 422);

        $item->delete();

        return back()->with('success', $item->contactName().' removed from the plan.');
    }

    /** Only the plan's owner (or an admin) may change it; some actions need the item to be still planned. */
    private function authorizeItem(Request $request, BeatPlanItem $item, ?PlanItemStatus $requiredStatus = null): void
    {
        $item->loadMissing(['plan', 'doctor', 'customer']);
        $me = $request->user();

        abort_unless($item->plan->user_id === $me->id || $me->can(Permissions::USERS_MANAGE), 403);

        if ($requiredStatus && $item->status !== $requiredStatus) {
            abort(back()->with('error', 'This visit is already '.$item->status->label().'.'));
        }
    }
}
