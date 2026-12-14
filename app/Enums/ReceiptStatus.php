<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ReceiptStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Reversed => 'Reversed',
        };
    }
}
