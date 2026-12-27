<?php

namespace App\Enums;

enum ContentType: string
{
    case Event = 'event';
    case FridaySchedule = 'friday_schedule';
    case FinanceSummary = 'finance_summary';
    case FinanceBalance = 'finance_balance';
    case Fundraising = 'fundraising';
    case DonationInstruction = 'donation_instruction';
    case Education = 'education';
    case PhbiCountdown = 'phbi_countdown';
    case Gallery = 'gallery';
    case Announcement = 'announcement';
    case PublicService = 'public_service';
    case Lelayu = 'lelayu';
    case RamadanActivity = 'ramadan_activity';
    case RamadanFinance = 'ramadan_finance';
    case Qurban = 'qurban';

    public function label(): string
    {
        return __('masjid.slide_types.'.$this->value);
    }
}
