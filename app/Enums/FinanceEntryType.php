<?php

namespace App\Enums;

enum FinanceEntryType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case OpeningBalance = 'opening_balance';
    case Reversal = 'reversal';

    public function label(): string
    {
        return __('masjid.finance_entry_types.'.$this->value);
    }
}
