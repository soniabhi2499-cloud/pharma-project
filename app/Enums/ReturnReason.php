<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ReturnReason: string
{
    use HasOptions;

    case Expired = 'expired';
    case NearExpiry = 'near_expiry';
    case Damaged = 'damaged';
    case WrongProduct = 'wrong_product';
    case Excess = 'excess';
    case Quality = 'quality';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Expired => 'Expired',
            self::NearExpiry => 'Near expiry',
            self::Damaged => 'Damaged / breakage',
            self::WrongProduct => 'Wrong product supplied',
            self::Excess => 'Excess / not ordered',
            self::Quality => 'Quality complaint',
            self::Other => 'Other',
        };
    }
}
