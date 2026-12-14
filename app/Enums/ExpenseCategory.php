<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ExpenseCategory: string
{
    use HasOptions;

    case Travel = 'travel';
    case DailyAllowance = 'daily_allowance';
    case Food = 'food';
    case Lodging = 'lodging';
    case PhoneInternet = 'phone_internet';
    case CourierStationery = 'courier_stationery';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Travel => 'Travel (TA)',
            self::DailyAllowance => 'Daily allowance (DA)',
            self::Food => 'Food',
            self::Lodging => 'Lodging',
            self::PhoneInternet => 'Phone & internet',
            self::CourierStationery => 'Courier & stationery',
            self::Other => 'Other',
        };
    }
}
