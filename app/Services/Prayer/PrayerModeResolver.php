<?php

namespace App\Services\Prayer;

use App\Enums\PrayerDisplayState;
use App\Models\FridaySchedule;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\PrayerSchedule;
use App\Support\MosqueTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class PrayerModeResolver
{
    /** @var list<string> */
    private const OBLIGATORY_PRAYERS = ['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'];

    /**
     * Resolve the effective Friday Jumuah window (using explicit timestamps or falling back to Dzuhur).
     *
     * @return array{khutbah_starts_at: CarbonImmutable, prayer_starts_at: CarbonImmutable, dim_minutes: int}|null
     */
    public function resolveJumuahWindow(
        PrayerRule $rule,
        ?PrayerSchedule $todaySchedule,
        ?FridaySchedule $fridaySchedule,
    ): ?array {
        if ($fridaySchedule === null || $fridaySchedule->status !== 'published') {
            return null;
        }

        $jumuahDimMin = max(5, min(60, (int) ($rule->dim_minutes['jumuah'] ?? 15)));

        if ($fridaySchedule->khutbah_starts_at !== null && $fridaySchedule->prayer_starts_at !== null) {
            return [
                'khutbah_starts_at' => CarbonImmutable::instance($fridaySchedule->khutbah_starts_at)->utc(),
                'prayer_starts_at' => CarbonImmutable::instance($fridaySchedule->prayer_starts_at)->utc(),
                'dim_minutes' => $jumuahDimMin,
            ];
        }

        if ($todaySchedule !== null && $todaySchedule->verification_status === 'verified' && $todaySchedule->dzuhur_at_utc !== null) {
            $khutbahStart = CarbonImmutable::instance($todaySchedule->dzuhur_at_utc)->utc();
            $khutbahDuration = max(10, min(60, (int) config('masjid.prayer.default_jumuah_khutbah_minutes', 25)));

            return [
                'khutbah_starts_at' => $khutbahStart,
                'prayer_starts_at' => $khutbahStart->addMinutes($khutbahDuration),
                'dim_minutes' => $jumuahDimMin,
            ];
        }

        return null;
    }

    /**
     * @return array{
     *     state: string,
     *     state_started_at: ?string,
     *     state_ends_at: ?string,
     *     active_prayer: ?string,
     *     next_prayer: ?string,
     *     next_prayer_at: ?string,
     *     state_event_key: ?string
     * }
     */
    public function resolve(
        Mosque $mosque,
        PrayerRule $rule,
        ?PrayerSchedule $todaySchedule,
        ?PrayerSchedule $tomorrowSchedule,
        ?FridaySchedule $fridaySchedule,
        CarbonInterface $nowUtc,
    ): array {
        $now = CarbonImmutable::instance($nowUtc)->utc();
        $timezone = MosqueTimezone::validate($rule->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta'));
        $localNow = $now->setTimezone($timezone);
        $localDate = $localNow->format('Y-m-d');

        $isFriday = $localNow->dayOfWeekIso === 5;
        $suppressDzuhur = false;
        $jumuahWindow = $isFriday ? $this->resolveJumuahWindow($rule, $todaySchedule, $fridaySchedule) : null;

        if ($isFriday && $fridaySchedule !== null && $fridaySchedule->status === 'published' && $jumuahWindow !== null) {
            $suppressionStart = MosqueTimezone::localDateTimeToUtc(
                $localDate,
                $rule->friday_suppression_start ?: '11:00',
                $timezone
            );
            $suppressionEnd = MosqueTimezone::localDateTimeToUtc(
                $localDate,
                $rule->friday_suppression_end ?: '13:30',
                $timezone
            );

            $suppressDzuhur = $now->betweenIncluded($suppressionStart, $suppressionEnd)
                || ($todaySchedule?->dzuhur_at_utc !== null && $todaySchedule->dzuhur_at_utc->betweenIncluded($suppressionStart, $suppressionEnd));

            $khutbahStart = $jumuahWindow['khutbah_starts_at'];
            $prayerStart = $jumuahWindow['prayer_starts_at'];
            $jumuahDimEnd = $prayerStart->addMinutes($jumuahWindow['dim_minutes']);

            if ($now->gte($khutbahStart) && $now->lt($prayerStart)) {
                $nextAfterJumuah = $this->findNextObligatoryPrayer($todaySchedule, $tomorrowSchedule, $now, true);

                return [
                    'state' => PrayerDisplayState::JumuahKhutbah->value,
                    'state_started_at' => $khutbahStart->toIso8601String(),
                    'state_ends_at' => $prayerStart->toIso8601String(),
                    'active_prayer' => 'jumuah',
                    'next_prayer' => $nextAfterJumuah['name'],
                    'next_prayer_at' => $nextAfterJumuah['at']?->toIso8601String(),
                    'state_event_key' => "{$mosque->id}:{$localDate}:jumuah:JUMUAH_KHUTBAH",
                ];
            }

            if ($now->gte($prayerStart) && $now->lt($jumuahDimEnd)) {
                $nextAfterJumuah = $this->findNextObligatoryPrayer($todaySchedule, $tomorrowSchedule, $now, true);

                return [
                    'state' => PrayerDisplayState::JumuahDim->value,
                    'state_started_at' => $prayerStart->toIso8601String(),
                    'state_ends_at' => $jumuahDimEnd->toIso8601String(),
                    'active_prayer' => 'jumuah',
                    'next_prayer' => $nextAfterJumuah['name'],
                    'next_prayer_at' => $nextAfterJumuah['at']?->toIso8601String(),
                    'state_event_key' => "{$mosque->id}:{$localDate}:jumuah:JUMUAH_DIM",
                ];
            }
        }

        if ($todaySchedule !== null && $todaySchedule->verification_status === 'verified') {
            $adhanFallbackMinutes = max(2, min(8, (int) ($rule->adhan_fallback_minutes ?: 4)));

            foreach (self::OBLIGATORY_PRAYERS as $prayer) {
                if ($prayer === 'dzuhur' && $suppressDzuhur) {
                    continue;
                }

                $utcAttr = "{$prayer}_at_utc";
                $prayerAtRaw = $todaySchedule->{$utcAttr};

                if ($prayerAtRaw === null) {
                    continue;
                }

                $prayerAt = CarbonImmutable::instance($prayerAtRaw)->utc();
                $preMin = max(0, min(30, (int) ($rule->pre_adhan_minutes[$prayer] ?? 10)));
                $defaultIqamah = $prayer === 'isya' ? 0 : 10;
                $iqamahMin = max(0, min(45, (int) ($rule->iqamah_minutes[$prayer] ?? $defaultIqamah)));
                $dimMin = max(5, min(45, (int) ($rule->dim_minutes[$prayer] ?? 12)));

                $preStart = $prayerAt->subMinutes($preMin);
                $adhanEnd = $prayerAt->addMinutes($adhanFallbackMinutes);
                $iqamahEnd = $adhanEnd->addMinutes($iqamahMin);
                $dimEnd = $iqamahEnd->addMinutes($dimMin);

                if ($preMin > 0 && $now->gte($preStart) && $now->lt($prayerAt)) {
                    return [
                        'state' => PrayerDisplayState::PreAdhan->value,
                        'state_started_at' => $preStart->toIso8601String(),
                        'state_ends_at' => $prayerAt->toIso8601String(),
                        'active_prayer' => $prayer,
                        'next_prayer' => $prayer,
                        'next_prayer_at' => $prayerAt->toIso8601String(),
                        'state_event_key' => "{$mosque->id}:{$localDate}:{$prayer}:PRE_ADHAN",
                    ];
                }

                if ($now->gte($prayerAt) && $now->lt($adhanEnd)) {
                    $nextPrayer = $this->findNextObligatoryPrayer($todaySchedule, $tomorrowSchedule, $now, $suppressDzuhur, $jumuahWindow);

                    return [
                        'state' => PrayerDisplayState::Adhan->value,
                        'state_started_at' => $prayerAt->toIso8601String(),
                        'state_ends_at' => $adhanEnd->toIso8601String(),
                        'active_prayer' => $prayer,
                        'next_prayer' => $nextPrayer['name'],
                        'next_prayer_at' => $nextPrayer['at']?->toIso8601String(),
                        'state_event_key' => "{$mosque->id}:{$localDate}:{$prayer}:ADHAN",
                    ];
                }

                if ($iqamahMin > 0 && $now->gte($adhanEnd) && $now->lt($iqamahEnd)) {
                    $nextPrayer = $this->findNextObligatoryPrayer($todaySchedule, $tomorrowSchedule, $now, $suppressDzuhur, $jumuahWindow);

                    return [
                        'state' => PrayerDisplayState::Iqamah->value,
                        'state_started_at' => $adhanEnd->toIso8601String(),
                        'state_ends_at' => $iqamahEnd->toIso8601String(),
                        'active_prayer' => $prayer,
                        'next_prayer' => $nextPrayer['name'],
                        'next_prayer_at' => $nextPrayer['at']?->toIso8601String(),
                        'state_event_key' => "{$mosque->id}:{$localDate}:{$prayer}:IQAMAH",
                    ];
                }

                if ($now->gte($iqamahEnd) && $now->lt($dimEnd)) {
                    $nextPrayer = $this->findNextObligatoryPrayer($todaySchedule, $tomorrowSchedule, $now, $suppressDzuhur, $jumuahWindow);

                    return [
                        'state' => PrayerDisplayState::SalahDim->value,
                        'state_started_at' => $iqamahEnd->toIso8601String(),
                        'state_ends_at' => $dimEnd->toIso8601String(),
                        'active_prayer' => $prayer,
                        'next_prayer' => $nextPrayer['name'],
                        'next_prayer_at' => $nextPrayer['at']?->toIso8601String(),
                        'state_event_key' => "{$mosque->id}:{$localDate}:{$prayer}:SALAH_DIM",
                    ];
                }
            }
        }

        $nextPrayer = $this->findNextObligatoryPrayer($todaySchedule, $tomorrowSchedule, $now, $suppressDzuhur, $jumuahWindow);

        return [
            'state' => PrayerDisplayState::Normal->value,
            'state_started_at' => null,
            'state_ends_at' => null,
            'active_prayer' => null,
            'next_prayer' => $nextPrayer['name'],
            'next_prayer_at' => $nextPrayer['at']?->toIso8601String(),
            'state_event_key' => null,
        ];
    }

    /**
     * @param  array{khutbah_starts_at: CarbonImmutable, prayer_starts_at: CarbonImmutable, dim_minutes: int}|null  $jumuahWindow
     * @return array{name: ?string, at: ?CarbonImmutable}
     */
    public function findNextObligatoryPrayer(
        ?PrayerSchedule $todaySchedule,
        ?PrayerSchedule $tomorrowSchedule,
        CarbonImmutable $nowUtc,
        bool $skipDzuhur = false,
        ?array $jumuahWindow = null,
    ): array {
        $candidates = [];

        if ($todaySchedule !== null && $todaySchedule->verification_status === 'verified') {
            foreach (self::OBLIGATORY_PRAYERS as $prayer) {
                if ($prayer === 'dzuhur' && $skipDzuhur) {
                    continue;
                }

                $attr = "{$prayer}_at_utc";
                $instant = $todaySchedule->{$attr};

                if ($instant !== null) {
                    $utc = CarbonImmutable::instance($instant)->utc();
                    if ($utc->gt($nowUtc)) {
                        $candidates[] = ['name' => $prayer, 'at' => $utc];
                    }
                }
            }
        }

        if ($skipDzuhur && $jumuahWindow !== null && $jumuahWindow['khutbah_starts_at']->gt($nowUtc)) {
            $candidates[] = ['name' => 'jumuah', 'at' => $jumuahWindow['khutbah_starts_at']];
        }

        if ($candidates !== []) {
            usort($candidates, static fn (array $a, array $b): int => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());

            return $candidates[0];
        }

        if ($tomorrowSchedule !== null && $tomorrowSchedule->verification_status === 'verified' && $tomorrowSchedule->subuh_at_utc !== null) {
            $tomorrowSubuh = CarbonImmutable::instance($tomorrowSchedule->subuh_at_utc)->utc();
            if ($tomorrowSubuh->gt($nowUtc)) {
                return [
                    'name' => 'subuh',
                    'at' => $tomorrowSubuh,
                ];
            }
        }

        return ['name' => null, 'at' => null];
    }
}
