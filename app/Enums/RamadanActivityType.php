<?php

namespace App\Enums;

enum RamadanActivityType: string
{
    case Tarawih = 'tarawih';
    case KuliahSubuh = 'kuliah_subuh';
    case FridayIftarGathering = 'friday_iftar_gathering';
    case KajianRamadan = 'kajian_ramadan';
    case Itikaf = 'itikaf';
    case GeneralActivity = 'general_activity';

    public function label(): string
    {
        return __('masjid.ramadan_activity_types.'.$this->value);
    }
}
