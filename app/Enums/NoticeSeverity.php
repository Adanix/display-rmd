<?php

namespace App\Enums;

enum NoticeSeverity: string
{
    case Standard = 'standard';
    case Urgent = 'urgent';
    case Critical = 'critical';

    public function label(): string
    {
        return __('masjid.severity.'.$this->value);
    }
}
