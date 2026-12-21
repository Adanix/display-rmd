<?php

namespace App\Enums;

enum FinanceEntryStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Reversed = 'reversed';

    public function label(): string
    {
        return __('masjid.status.'.$this->value);
    }
}
