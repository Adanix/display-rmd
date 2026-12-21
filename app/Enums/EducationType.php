<?php

namespace App\Enums;

enum EducationType: string
{
    case QuranVerse = 'quran_verse';
    case Hadith = 'hadith';
    case MosqueEtiquette = 'mosque_etiquette';

    public function label(): string
    {
        return __('masjid.education_types.'.$this->value);
    }
}
