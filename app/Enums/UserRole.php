<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Executive = 'executive';
    case BackOffice = 'back_office';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Executive => 'Sales Executive',
            self::BackOffice => 'Back Office',
        };
    }

    /** @return array<string, string> value => label, for select inputs */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
