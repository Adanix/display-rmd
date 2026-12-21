<?php

namespace App\Enums;

enum EventCategory: string
{
    case Kajian = 'kajian';
    case TablighAkbar = 'tabligh_akbar';
    case Tpq = 'tpq';
    case Tahsin = 'tahsin';
    case Tahfidz = 'tahfidz';
    case Education = 'education';
    case Social = 'social';
    case Community = 'community';
    case Health = 'health';
    case Meeting = 'meeting';
    case Other = 'other';

    public function label(): string
    {
        return __('masjid.event_categories.'.$this->value);
    }
}
