<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DispatchStatus: string
{
    use HasOptions;

    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::InTransit => 'In transit',
            self::Delivered => 'Delivered',
            self::Reversed => 'Reversed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::InTransit => 'bg-amber-50 text-amber-700',
            self::Delivered => 'bg-emerald-50 text-emerald-700',
            self::Reversed => 'bg-red-50 text-red-700',
        };
    }
}
