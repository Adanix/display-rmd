<?php

namespace App\Enums;

enum SerambiBookingStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('masjid.status.'.$this->value);
    }
}
