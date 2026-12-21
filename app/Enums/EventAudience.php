<?php

namespace App\Enums;

enum EventAudience: string
{
    case Umum = 'umum';
    case Muslimah = 'muslimah';
    case Pemuda = 'pemuda';
    case Anak = 'anak';
    case Pengurus = 'pengurus';
    case Khusus = 'khusus';
    case All = 'all';

    public function label(): string
    {
        return __('masjid.event_audiences.'.$this->value);
    }
}
