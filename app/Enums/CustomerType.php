<?php

namespace App\Enums;

enum CustomerType: string
{
    case Stockist = 'stockist';
    case Chemist = 'chemist';

    public function label(): string
    {
        return match ($this) {
            self::Stockist => 'Stockist',
            self::Chemist => 'Chemist',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_combine(
            array_map(fn (self $c) => $c->value, self::cases()),
            array_map(fn (self $c) => $c->label(), self::cases()),
        );
    }
}
