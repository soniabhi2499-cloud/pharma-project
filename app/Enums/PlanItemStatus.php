<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PlanItemStatus: string
{
    use HasOptions;

    case Planned = 'planned';
    case Completed = 'completed';
    case Missed = 'missed';
    case Rescheduled = 'rescheduled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Tailwind classes for the status badge. */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Planned => 'bg-sky-50 text-sky-700',
            self::Completed => 'bg-emerald-50 text-emerald-700',
            self::Missed => 'bg-red-50 text-red-700',
            self::Rescheduled => 'bg-amber-50 text-amber-700',
        };
    }
}
