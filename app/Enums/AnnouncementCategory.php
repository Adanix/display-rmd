<?php

namespace App\Enums;

enum AnnouncementCategory: string
{
    case General = 'general';
    case Lelayu = 'lelayu';
    case LostAndFound = 'lost_and_found';
    case Parking = 'parking';
    case PublicService = 'public_service';
    case Facility = 'facility';
    case EmergencySafety = 'emergency_safety';

    public function label(): string
    {
        return __('masjid.announcement_categories.'.$this->value);
    }

    public function defaultMaxHours(): int
    {
        return match ($this) {
            self::General, self::PublicService, self::Facility => 30 * 24,
            self::Lelayu, self::LostAndFound => 72,
            self::Parking => 4,
            self::EmergencySafety => 1,
        };
    }
}
