<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TaskType: string
{
    use HasOptions;

    case VisitDue = 'visit_due';
    case DispatchFollowUp = 'dispatch_followup';
    case CollectionFollowUp = 'collection_followup';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::VisitDue => 'Visit due',
            self::DispatchFollowUp => 'Dispatch follow-up',
            self::CollectionFollowUp => 'Collection follow-up',
            self::Custom => 'Custom reminder',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::VisitDue => 'bg-sky-50 text-sky-700',
            self::DispatchFollowUp => 'bg-indigo-50 text-indigo-700',
            self::CollectionFollowUp => 'bg-amber-50 text-amber-700',
            self::Custom => 'bg-slate-100 text-slate-700',
        };
    }
}
