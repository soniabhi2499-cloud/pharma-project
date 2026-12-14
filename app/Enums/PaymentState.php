<?php

namespace App\Enums;

/** Where an active invoice stands against its due date. Derived, never stored. */
enum PaymentState: string
{
    case Settled = 'settled';
    case NotDue = 'not_due';
    case Overdue = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::Settled => 'Settled',
            self::NotDue => 'Not yet due',
            self::Overdue => 'Overdue',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Settled => 'bg-emerald-50 text-emerald-700',
            self::NotDue => 'bg-sky-50 text-sky-700',
            self::Overdue => 'bg-red-50 text-red-700',
        };
    }
}
