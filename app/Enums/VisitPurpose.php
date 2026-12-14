<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum VisitPurpose: string
{
    use HasOptions;

    case Promotion = 'promotion';
    case Order = 'order';
    case Payment = 'payment';
    case Samples = 'samples';
    case Relationship = 'relationship';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Promotion => 'Product promotion',
            self::Order => 'Order collection',
            self::Payment => 'Payment collection',
            self::Samples => 'Sample delivery',
            self::Relationship => 'Relationship / courtesy',
            self::Other => 'Other',
        };
    }
}
