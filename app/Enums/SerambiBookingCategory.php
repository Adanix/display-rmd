<?php

namespace App\Enums;

enum SerambiBookingCategory: string
{
    case Rapat = 'rapat';
    case Pertemuan = 'pertemuan';
    case Pengajian = 'pengajian';
    case Pelatihan = 'pelatihan';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return __('masjid.serambi_booking_categories.'.$this->value);
    }
}
