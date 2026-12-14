<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Invoices and returns are either in force or cancelled (kept on record with a reason). */
enum DocumentStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Cancelled => 'Cancelled',
        };
    }
}
