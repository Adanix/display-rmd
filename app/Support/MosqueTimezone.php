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

    public static function toMosqueTime(CarbonInterface $utcInstant, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::instance($utcInstant)->setTimezone(self::validate($timezone));
    }

    public static function localDateTimeToUtc(string $localDate, string $timeHm, string $timezone): CarbonImmutable
    {
        $normalizedTime = strlen($timeHm) === 5 ? $timeHm.':00' : $timeHm;

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$localDate} {$normalizedTime}", self::validate($timezone))
            ->utc();
    }
}
