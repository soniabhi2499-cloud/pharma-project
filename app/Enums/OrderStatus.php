<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum OrderStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Confirmed = 'confirmed';
    case PartiallyDispatched = 'partially_dispatched';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Confirmed => 'Confirmed',
            self::PartiallyDispatched => 'Partially dispatched',
            self::Dispatched => 'Dispatched',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-slate-100 text-slate-700',
            self::Confirmed => 'bg-sky-50 text-sky-700',
            self::PartiallyDispatched => 'bg-amber-50 text-amber-700',
            self::Dispatched => 'bg-indigo-50 text-indigo-700',
            self::Delivered => 'bg-emerald-50 text-emerald-700',
            self::Cancelled => 'bg-red-50 text-red-700',
        };
    }

    /** Confirmed orders that still have quantity to dispatch or cancel. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Confirmed, self::PartiallyDispatched], true);
    }

    /** Statuses that count as booked business (everything except drafts). */
    public static function booked(): array
    {
        return [self::Confirmed, self::PartiallyDispatched, self::Dispatched, self::Delivered, self::Cancelled];
    }
}
