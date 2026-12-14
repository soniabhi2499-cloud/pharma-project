<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Who a visit or plan item is with. Stockist and chemist are both customers. */
enum ContactType: string
{
    use HasOptions;

    case Doctor = 'doctor';
    case Stockist = 'stockist';
    case Chemist = 'chemist';

    public function label(): string
    {
        return match ($this) {
            self::Doctor => 'Doctor',
            self::Stockist => 'Stockist',
            self::Chemist => 'Chemist',
        };
    }
}
