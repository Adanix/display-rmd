<?php

namespace App\Enums;

enum KultumSlot: string
{
    case MalamAhad = 'malam_ahad';
    case JumatPagi = 'jumat_pagi';

    public function label(): string
    {
        return match ($this) {
            self::MalamAhad => __('masjid.kultum_slots.malam_ahad'),
            self::JumatPagi => __('masjid.kultum_slots.jumat_pagi'),
        };
    }

    public function shortTimeLabel(): string
    {
        return match ($this) {
            self::MalamAhad => __('masjid.kultum_slot_times.malam_ahad'),
            self::JumatPagi => __('masjid.kultum_slot_times.jumat_pagi'),
        };
    }

    public function slideType(): string
    {
        return match ($this) {
            self::MalamAhad => 'kultum_malam_ahad',
            self::JumatPagi => 'kultum_jumat_pagi',
        };
    }

    public function slideKey(): string
    {
        return 'kultum:'.$this->value;
    }
}
