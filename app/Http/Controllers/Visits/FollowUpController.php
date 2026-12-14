<?php

namespace App\Http\Controllers\Visits;

use App\Enums\ContactType;
use App\Http\Controllers\Controller;
use App\Models\Visit;
use App\Services\Visits\VisitRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FollowUpController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'when' => ['nullable', 'in:due,week,all'],
            'type' => ['nullable', Rule::enum(ContactType::class)],
        ]);
        $when = $filters['when'] ?? 'week';

        $followUps = Visit::query()
            ->openFollowUps()
            ->with(['doctor', 'customer', 'user:id,name'])
            ->when($when === 'due', fn ($q) => $q->whereDate('next_follow_up_date', '<=', today()))
            ->when($when === 'week', fn ($q) => $q->whereDate('next_follow_up_date', '<=', today()->addDays(7)))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('contact_type', $type))
            ->orderBy('next_follow_up_date')
            ->paginate(30)
            ->withQueryString();

        return view('visits.follow-ups', [
            'followUps' => $followUps,
            'filters' => $filters + ['when' => $when],
            'types' => ContactType::options(),
        ]);
    }

    public function update(Request $request, Visit $visit, VisitRecorder $recorder): RedirectResponse
    {
        abort_unless($visit->hasOpenFollowUp(), 404);

        $data = $request->validate([
            'action' => ['required', 'in:done,reschedule'],
            'date' => ['required_if:action,reschedule', 'nullable', 'date', 'after_or_equal:today'],
        ]);

        if ($data['action'] === 'done') {
            $recorder->closeFollowUp($visit);

            return back()->with('success', 'Follow-up with '.$visit->contactName().' marked done.');
        }

        $recorder->changeFollowUpDate($visit, $data['date']);

        return back()->with('success', 'Follow-up with '.$visit->contactName().' moved to '.now()->parse($data['date'])->format('d M Y').'.');
    }
}
