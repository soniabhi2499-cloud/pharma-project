<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum VisitOutcome: string
{
    use HasOptions;

    case Promotion = 'promotion';
    case Interest = 'interest';
    case OrderEnquiry = 'order_enquiry';
    case OrderBooked = 'order_booked';
    case PaymentFollowUp = 'payment_follow_up';
    case NotAvailable = 'not_available';

    public function label(): string
    {
        return match ($this) {
            self::Promotion => 'Promotion done',
            self::Interest => 'Interest shown',
            self::OrderEnquiry => 'Order enquiry',
            self::OrderBooked => 'Order booked',
            self::PaymentFollowUp => 'Payment follow-up',
            self::NotAvailable => 'Not available',
        };
    }

    /** A meeting happened. "Not available" is an unsuccessful attempt. */
    public function isSuccessful(): bool
    {
        return $this !== self::NotAvailable;
    }
}
