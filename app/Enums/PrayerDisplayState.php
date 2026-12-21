<?php

namespace App\Enums;

enum PrayerDisplayState: string
{
    case Normal = 'NORMAL';
    case PreAdhan = 'PRE_ADHAN';
    case Adhan = 'ADHAN';
    case Iqamah = 'IQAMAH';
    case SalahDim = 'SALAH_DIM';
    case JumuahKhutbah = 'JUMUAH_KHUTBAH';
    case JumuahDim = 'JUMUAH_DIM';

    public function label(): string
    {
        return __('masjid.prayer_states.'.$this->value);
    }

    public function isProtectedWorshipMode(): bool
    {
        return in_array($this, [
            self::Adhan,
            self::Iqamah,
            self::SalahDim,
            self::JumuahKhutbah,
            self::JumuahDim,
        ], true);
    }
}
