<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TaskStatus: string
{
    use HasOptions;

    case Open = 'open';
    case Snoozed = 'snoozed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Snoozed => 'Snoozed',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isPending(): bool
    {
        return in_array($this, [self::Open, self::Snoozed], true);
    }

    /** @return list<string> */
    public static function pendingValues(): array
    {
        return [self::Open->value, self::Snoozed->value];
    }
}
