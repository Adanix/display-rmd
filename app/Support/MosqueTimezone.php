<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use InvalidArgumentException;

class MosqueTimezone
{
    public static function validate(string $timezone): string
    {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException("Invalid IANA timezone: {$timezone}");
        }

        return $timezone;
    }

    public static function abbreviation(string $timezone): string
    {
        return match ($timezone) {
            'Asia/Jakarta', 'Asia/Pontianak' => 'WIB',
            'Asia/Makassar', 'Asia/Ujung_Pandang' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => CarbonImmutable::now(self::validate($timezone))->format('T'),
        };
    }

    public static function toMosqueTime(CarbonInterface $utcInstant, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::instance($utcInstant)->setTimezone(self::validate($timezone));
    }

    public static function localDateTimeToUtc(string $localDate, string $timeHm, string $timezone): CarbonImmutable
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $localDate, $dateMatch) !== 1) {
            throw new InvalidArgumentException("Invalid local date format: {$localDate}");
        }

        if (! checkdate((int) $dateMatch[2], (int) $dateMatch[3], (int) $dateMatch[1])) {
            throw new InvalidArgumentException("Invalid calendar date: {$localDate}");
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $timeHm) !== 1) {
            throw new InvalidArgumentException("Invalid local time format: {$timeHm}");
        }

        $normalizedTime = strlen($timeHm) === 5 ? $timeHm.':00' : $timeHm;
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', "{$localDate} {$normalizedTime}", self::validate($timezone));

        if ($parsed === false || $parsed->format('Y-m-d') !== $localDate) {
            throw new InvalidArgumentException("Unable to parse local datetime: {$localDate} {$normalizedTime}");
        }

        return $parsed->utc();
    }
}
