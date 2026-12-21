<?php

namespace App\Enums;

enum QurbanCowStatus: string
{
    case Pledged = 'pledged';
    case Confirmed = 'confirmed';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('masjid.status.'.$this->value);
    }
}
