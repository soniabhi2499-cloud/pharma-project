<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PaymentMode: string
{
    use HasOptions;

    case Cash = 'cash';
    case Upi = 'upi';
    case BankTransfer = 'bank_transfer';
    case Cheque = 'cheque';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Upi => 'UPI',
            self::BankTransfer => 'Bank transfer (NEFT/RTGS/IMPS)',
            self::Cheque => 'Cheque',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::BankTransfer => 'Bank transfer',
            default => $this->label(),
        };
    }

    /** Cheque and bank transfers always carry a cheque no. or UTR. */
    public function needsReference(): bool
    {
        return in_array($this, [self::Cheque, self::BankTransfer], true);
    }
}
