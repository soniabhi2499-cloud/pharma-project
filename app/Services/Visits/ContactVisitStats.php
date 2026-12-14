<?php

namespace App\Services\Visits;

use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Visit;

/**
 * Keeps last_visit_at / next_visit_date on doctors and customers in step with their visits.
 * Last visit counts completed meetings only, not unsuccessful attempts.
 */
class ContactVisitStats
{
    public function refresh(Doctor|Customer $contact): void
    {
        $lastVisit = Visit::query()->forContact($contact)->where('is_successful', true)->max('visited_at');

        $contact->last_visit_at = $lastVisit;

        if ($contact instanceof Doctor) {
            $contact->next_visit_date = $this->nextVisitDate($contact, $lastVisit);
        }

        // saveQuietly: these derived fields are not user edits and stay out of the audit trail.
        $contact->saveQuietly();
    }

    /** The earliest open follow-up, otherwise last visit + the interval implied by visits per month. */
    private function nextVisitDate(Doctor $doctor, ?string $lastVisit): ?string
    {
        $followUp = Visit::query()->forContact($doctor)->openFollowUps()->min('next_follow_up_date');
        if ($followUp !== null) {
            return substr($followUp, 0, 10);
        }

        if ($lastVisit !== null && $doctor->visit_frequency) {
            $interval = max(1, intdiv(30, $doctor->visit_frequency));

            return now()->parse($lastVisit)->addDays($interval)->toDateString();
        }

        return null;
    }
}
