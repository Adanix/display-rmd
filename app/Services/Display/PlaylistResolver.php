<?php

namespace App\Services\Display;

use App\Enums\ContentStatus;
use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Enums\KultumSlot;
use App\Enums\NoticeSeverity;
use App\Enums\RamadanActivityType;
use App\Models\ContentItem;
use App\Models\DisplaySetting;
use App\Models\DonationInstruction;
use App\Models\FinanceAnnualSummary;
use App\Models\FinanceEntry;
use App\Models\FinanceReport;
use App\Models\FridaySchedule;
use App\Models\KultumSchedule;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PhbiEvent;
use App\Models\PlaylistEntry;
use App\Models\PrayerSchedule;
use App\Models\QurbanSeason;
use App\Models\RamadanSeason;
use App\Models\SerambiBooking;
use App\Services\Finance\FinanceReportService;
use App\Services\Media\MediaProcessingService;
use App\Support\IdrFormatter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class PlaylistResolver
{
    public function __construct(
        private readonly MediaProcessingService $mediaService,
        private readonly FinanceReportService $financeReportService,
        private readonly SlideCatalogService $catalogService,
    ) {}

    /**
     * Resolve ONLY slides that are enabled (both slide type and individual slide) for TV playback.
     *
     * @param  array<string, mixed>  $displaySettings
     * @return list<array<string, mixed>>
     */
    public function resolve(Mosque $mosque, array $displaySettings, CarbonInterface $nowUtc): array
    {
        $normalized = DisplaySetting::normalizeSettings($displaySettings);
        $enabledTypes = $normalized['enabled_slide_types'];
        $disabledKeysLookup = $this->disabledSlideKeysLookup($mosque, $normalized);

        $candidates = $this->discoverSlides($mosque, $normalized, $nowUtc);
        $activeSlides = [];

        foreach ($candidates as $slide) {
            if (! $this->isSlideVisible($slide, $enabledTypes, $disabledKeysLookup)) {
                continue;
            }

            $activeSlides[] = $slide;
        }

        return $activeSlides;
    }

    /**
     * Resolve ALL discoverable slides for developer debug mode, flagging the ones hidden by visibility toggles.
     *
     * @param  array<string, mixed>  $displaySettings
     * @return list<array<string, mixed>>
     */
    public function resolveForDebug(Mosque $mosque, array $displaySettings, CarbonInterface $nowUtc): array
    {
        $normalized = DisplaySetting::normalizeSettings($displaySettings);
        $enabledTypes = $normalized['enabled_slide_types'];
        $disabledKeysLookup = $this->disabledSlideKeysLookup($mosque, $normalized);

        return array_values(array_map(
            fn (array $slide): array => $slide + [
                'debug_hidden' => ! $this->isSlideVisible($slide, $enabledTypes, $disabledKeysLookup),
            ],
            $this->discoverSlides($mosque, $normalized, $nowUtc),
        ));
    }

    /**
     * @param  array<string, mixed>  $normalizedSettings
     * @return array<string, bool>
     */
    private function disabledSlideKeysLookup(Mosque $mosque, array $normalizedSettings): array
    {
        $disabledKeys = $normalizedSettings['disabled_slide_keys'];

        $entries = PlaylistEntry::query()
            ->forMosque($mosque->id)
            ->where('enabled', false)
            ->get();

        foreach ($entries as $entry) {
            $key = $this->catalogService->canonicalKeyForEntry($entry);
            if ($key !== null) {
                $disabledKeys[] = $key;
            }
        }

        return array_fill_keys(array_unique($disabledKeys), true);
    }

    /**
     * @param  array<string, mixed>  $slide
     * @param  array<string, bool>  $enabledTypes
     * @param  array<string, bool>  $disabledKeysLookup
     */
    private function isSlideVisible(array $slide, array $enabledTypes, array $disabledKeysLookup): bool
    {
        $slideKey = (string) ($slide['slide_key'] ?? '');
        $slideType = (string) ($slide['type'] ?? '');

        if ($slideKey === '' || isset($disabledKeysLookup[$slideKey])) {
            return false;
        }

        return (bool) ($enabledTypes[$slideType] ?? true);
    }

    /**
     * Discover ALL eligible slides in effective display order (ignoring visibility toggles),
     * so both PlaylistResolver and the Admin Slide Settings UI share one single source of truth.
     *
     * Default core order (1–7):
     * 1. Jadwal Petugas Sholat Jumat (friday_schedule)
     * 2. Rekap Saldo Tahunan (finance_balance)
     * 3. Laporan Keuangan Masjid — Tabel Pemasukan & Pengeluaran 5 Terbaru (finance_summary)
     * 4. Jadwal Kultum Malam Ahad Ba'da Maghrib (kultum_malam_ahad)
     * 5. Jadwal Kultum Jumat Pagi Ba'da Subuh (kultum_jumat_pagi)
     * 6. Menuju Hari Besar Islam / PHBI (phbi_countdown)
     * 7. Poster 16:9 & Galeri (gallery)
     * Followed by optional supplementary slide types.
     *
     * @param  array<string, mixed>  $displaySettings
     * @return list<array<string, mixed>>
     */
    public function discoverSlides(Mosque $mosque, array $displaySettings, CarbonInterface $nowUtc): array
    {
        $now = CarbonImmutable::instance($nowUtc)->utc();
        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $localToday = $now->setTimezone($tz)->startOfDay();
        $defaultDuration = (int) ($displaySettings['default_slide_duration_seconds'] ?? 25);

        $slides = [];
        $seenKeys = [];

        // 0. Explicit custom-ordered playlist entries
        $entries = PlaylistEntry::query()
            ->forMosque($mosque->id)
            ->where(function ($q) use ($now): void {
                $q->whereNull('active_from')->orWhere('active_from', '<=', $now);
            })
            ->where(function ($q) use ($now): void {
                $q->whereNull('active_until')->orWhere('active_until', '>', $now);
            })
            ->with(['contentItem.event.poster', 'contentItem.announcement.poster', 'contentItem.educationItem.poster'])
            ->orderBy('position')
            ->get();

        foreach ($entries as $entry) {
            $slide = $this->resolvePlaylistEntry($mosque, $entry, $now, $localToday, $tz);
            if ($slide !== null && ! isset($seenKeys[$slide['slide_key']])) {
                $slides[] = $slide;
                $seenKeys[$slide['slide_key']] = true;
            }
        }

        // 1. Slide #1 — Jadwal Petugas Sholat Jumat
        $allUpcomingFridays = FridaySchedule::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereDate('friday_date', '>=', $localToday->format('Y-m-d'))
            ->with('poster')
            ->orderBy('friday_date')
            ->limit(4)
            ->get();

        $fridayLimit = ($displaySettings['friday_show_next_week'] ?? false) ? 2 : 1;
        foreach ($allUpcomingFridays->take($fridayLimit) as $friday) {
            $key = 'friday:'.$friday->id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $upcomingPayload = $allUpcomingFridays
                ->map(fn (FridaySchedule $f): array => [
                    'friday_date' => $f->friday_date->format('Y-m-d'),
                    'khatib_name' => $f->khatib_name,
                    'muadzin_name' => $f->muadzin_name,
                ])
                ->values()
                ->all();
            $slides[] = $this->buildFridaySlide($friday, $defaultDuration, $tz, $upcomingPayload);
        }

        // 2a. Slide #2a — Rekap Saldo Tahunan (sebelum Laporan Keuangan Masjid, input manual Bendahara)
        $balanceKey = 'finance_balance:'.$mosque->id;
        if (! isset($seenKeys[$balanceKey])) {
            $balanceSlide = $this->buildFinanceBalanceSlide($mosque, $defaultDuration, $localToday);
            if ($balanceSlide !== null) {
                $slides[] = $balanceSlide;
                $seenKeys[$balanceKey] = true;
            }
        }

        // 2b. Slide #2b — Laporan Keuangan Masjid (Tabel Pemasukan & Pengeluaran 5 transaksi terbaru)
        $latestReport = FinanceReport::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereNotNull('approved_at')
            ->orderByDesc('published_at')
            ->first();

        if ($latestReport !== null && ! isset($seenKeys['finance_report:'.$latestReport->id])) {
            $slides[] = $this->buildFinanceReportSlide($mosque, $latestReport, $defaultDuration, $tz);
            $seenKeys['finance_report:'.$latestReport->id] = true;
        }

        // 3. Slide #3 — Jadwal Kultum Malam Ahad Ba'da Maghrib
        $malamAhadKey = KultumSlot::MalamAhad->slideKey();
        if (! isset($seenKeys[$malamAhadKey])) {
            $malamAhadSlide = $this->buildKultumSlide($mosque, KultumSlot::MalamAhad, $defaultDuration, $localToday);
            if ($malamAhadSlide !== null) {
                $slides[] = $malamAhadSlide;
                $seenKeys[$malamAhadKey] = true;
            }
        }

        // 4. Slide #4 — Jadwal Kultum Jumat Pagi Ba'da Subuh
        $jumatPagiKey = KultumSlot::JumatPagi->slideKey();
        if (! isset($seenKeys[$jumatPagiKey])) {
            $jumatPagiSlide = $this->buildKultumSlide($mosque, KultumSlot::JumatPagi, $defaultDuration, $localToday);
            if ($jumatPagiSlide !== null) {
                $slides[] = $jumatPagiSlide;
                $seenKeys[$jumatPagiKey] = true;
            }
        }

        // 5. Slide #5 — Menuju Hari Besar Islam (PHBI)
        $phbiEvents = PhbiEvent::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->where('countdown_enabled', true)
            ->whereDate('event_date', '>=', $localToday->format('Y-m-d'))
            ->orderBy('event_date')
            ->limit(3)
            ->get();

        foreach ($phbiEvents as $phbi) {
            $key = 'phbi:'.$phbi->id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $phbiSlide = $this->buildPhbiSlide($phbi, $defaultDuration, $localToday, $tz);
            if ($phbiSlide !== null) {
                $slides[] = $phbiSlide;
                $seenKeys[$key] = true;
            }
        }

        // 6. Slide #6 — Poster 16:9 & Galeri Media
        $galleryItems = MediaAsset::query()
            ->forMosque($mosque->id)
            ->where('status', 'approved')
            ->where('show_in_gallery', true)
            ->whereIn('kind', ['image', 'video'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        foreach ($galleryItems as $media) {
            $key = 'gallery:'.$media->id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $slides[] = $this->buildGallerySlide($media, $defaultDuration);
            $seenKeys[$key] = true;
        }

        // 7. Supplementary Content Items (Events, Announcements, Lelayu, Education)
        $contentItems = ContentItem::query()
            ->forMosque($mosque->id)
            ->eligibleAt($now)
            ->with(['event.poster', 'announcement.poster', 'educationItem.poster'])
            ->orderByDesc('priority')
            ->orderBy('created_at')
            ->get();

        $urgentSlides = [];
        foreach ($contentItems as $item) {
            $slide = $this->buildContentItemSlide($item, $defaultDuration, $now, $tz);
            if ($slide === null || isset($seenKeys[$slide['slide_key']])) {
                continue;
            }
            $seenKeys[$slide['slide_key']] = true;

            if (($slide['severity'] ?? null) === NoticeSeverity::Urgent->value) {
                $urgentSlides[] = $slide;
            } else {
                $slides[] = $slide;
            }
        }

        if ($urgentSlides !== []) {
            $slides = array_merge($urgentSlides, $slides);
        }

        // 8. Approved Donation Instructions
        $donations = DonationInstruction::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereNotNull('verified_at')
            ->whereNotNull('approved_at')
            ->where('starts_at', '<=', $now)
            ->where(function ($q) use ($now): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->with(['qrisMedia', 'fundAccount'])
            ->get();

        foreach ($donations as $donation) {
            $key = 'donation:'.$donation->id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $slides[] = $this->buildDonationSlide($donation, $defaultDuration);
        }

        // 9. Active Ramadan Season (published and within H-N pre-Ramadan window .. ends_on, or force_show_now)
        $ramadanSeason = $this->findActiveRamadanSeason($mosque, $localToday);

        if ($ramadanSeason !== null) {
            $tarawihKey = 'ramadan_tarawih:'.$ramadanSeason->id;
            if (! isset($seenKeys[$tarawihKey])) {
                $tarawihSlide = $this->buildRamadanTarawihSlide($mosque, $ramadanSeason, $defaultDuration, $now, $tz);
                if ($tarawihSlide !== null) {
                    $slides[] = $tarawihSlide;
                    $seenKeys[$tarawihKey] = true;
                }
            }

            $subuhKey = 'ramadan_kuliah_subuh:'.$ramadanSeason->id;
            if (! isset($seenKeys[$subuhKey])) {
                $subuhSlide = $this->buildRamadanKuliahSubuhSlide($ramadanSeason, $defaultDuration, $now, $tz);
                if ($subuhSlide !== null) {
                    $slides[] = $subuhSlide;
                    $seenKeys[$subuhKey] = true;
                }
            }

            $bukaKey = 'ramadan_buka_bersama:'.$ramadanSeason->id;
            if (! isset($seenKeys[$bukaKey])) {
                $bukaSlide = $this->buildRamadanBukaBersamaSlide($ramadanSeason, $defaultDuration, $now, $tz);
                if ($bukaSlide !== null) {
                    $slides[] = $bukaSlide;
                    $seenKeys[$bukaKey] = true;
                }
            }

            $actKey = 'ramadan_activities:'.$ramadanSeason->id;
            if (! isset($seenKeys[$actKey])) {
                $actSlide = $this->buildRamadanActivitySlide($ramadanSeason, $defaultDuration, $localToday, $tz);
                if ($actSlide !== null) {
                    $slides[] = $actSlide;
                    $seenKeys[$actKey] = true;
                }
            }

            $finKey = 'ramadan_finance:'.$ramadanSeason->id;
            if (! isset($seenKeys[$finKey])) {
                $finSlide = $this->buildRamadanFinanceSlide($mosque, $ramadanSeason, $defaultDuration);
                if ($finSlide !== null) {
                    $slides[] = $finSlide;
                    $seenKeys[$finKey] = true;
                }
            }
        }

        // 10. Informasi Booking Serambi Masjid (only shown when active/upcoming bookings are due to display)
        $serambiKey = 'serambi_booking:'.$mosque->id;
        if (! isset($seenKeys[$serambiKey])) {
            $serambiSlide = $this->buildSerambiBookingSlide($mosque, $defaultDuration, $now, $localToday, $tz);
            if ($serambiSlide !== null) {
                $slides[] = $serambiSlide;
                $seenKeys[$serambiKey] = true;
            }
        }

        // 11. Active Qurban Season
        $qurbanSeason = QurbanSeason::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->where(function ($q) use ($now): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->orderByDesc('hijri_year')
            ->first();

        if ($qurbanSeason !== null && ! isset($seenKeys['qurban:'.$qurbanSeason->id])) {
            $qurbanSlide = $this->buildQurbanSlide($qurbanSeason, $defaultDuration, $localToday, $tz);
            if ($qurbanSlide !== null) {
                $slides[] = $qurbanSlide;
                $seenKeys['qurban:'.$qurbanSeason->id] = true;
            }
        }

        return $slides;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolvePlaylistEntry(
        Mosque $mosque,
        PlaylistEntry $entry,
        CarbonImmutable $now,
        CarbonImmutable $localToday,
        string $tz,
    ): ?array {
        $duration = max(15, min(90, $entry->duration_seconds));

        if ($entry->contentItem !== null) {
            if (! $entry->contentItem->isEligibleAt($now)) {
                return null;
            }

            return $this->buildContentItemSlide($entry->contentItem, $duration, $now, $tz);
        }

        if ($entry->reference_id === null) {
            return null;
        }

        if ($entry->slide_type === 'friday_schedule') {
            $friday = FridaySchedule::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'published')
                ->whereDate('friday_date', '>=', $localToday->format('Y-m-d'))
                ->with('poster')
                ->first();

            if ($friday === null) {
                return null;
            }

            $upcomingPayload = FridaySchedule::query()
                ->forMosque($mosque->id)
                ->where('status', 'published')
                ->whereDate('friday_date', '>=', $localToday->format('Y-m-d'))
                ->orderBy('friday_date')
                ->limit(4)
                ->get()
                ->map(fn (FridaySchedule $f): array => [
                    'friday_date' => $f->friday_date->format('Y-m-d'),
                    'khatib_name' => $f->khatib_name,
                    'muadzin_name' => $f->muadzin_name,
                ])
                ->values()
                ->all();

            return $this->buildFridaySlide($friday, $duration, $tz, $upcomingPayload);
        }

        if ($entry->slide_type === 'finance_report') {
            $report = FinanceReport::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'published')
                ->whereNotNull('approved_at')
                ->first();

            return $report !== null ? $this->buildFinanceReportSlide($mosque, $report, $duration, $tz) : null;
        }

        if ($entry->slide_type === 'finance_balance') {
            return (string) $entry->reference_id === $mosque->id
                ? $this->buildFinanceBalanceSlide($mosque, $duration, $localToday)
                : null;
        }

        if (in_array($entry->slide_type, ['kultum_schedule', 'kultum_malam_ahad', 'kultum_jumat_pagi'], true)) {
            $slot = KultumSlot::tryFrom(trim((string) $entry->reference_id));

            return $slot !== null ? $this->buildKultumSlide($mosque, $slot, $duration, $localToday) : null;
        }

        if ($entry->slide_type === 'donation_instruction') {
            $donation = DonationInstruction::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'published')
                ->whereNotNull('verified_at')
                ->whereNotNull('approved_at')
                ->where('starts_at', '<=', $now)
                ->where(function ($q) use ($now): void {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                })
                ->with(['qrisMedia', 'fundAccount'])
                ->first();

            return $donation !== null ? $this->buildDonationSlide($donation, $duration) : null;
        }

        if ($entry->slide_type === 'ramadan_tarawih') {
            $season = $this->findEligibleRamadanSeasonById($mosque, (string) $entry->reference_id, $localToday);

            return $season !== null ? $this->buildRamadanTarawihSlide($mosque, $season, $duration, $now, $tz) : null;
        }

        if ($entry->slide_type === 'ramadan_kuliah_subuh') {
            $season = $this->findEligibleRamadanSeasonById($mosque, (string) $entry->reference_id, $localToday);

            return $season !== null ? $this->buildRamadanKuliahSubuhSlide($season, $duration, $now, $tz) : null;
        }

        if ($entry->slide_type === 'ramadan_buka_bersama') {
            $season = $this->findEligibleRamadanSeasonById($mosque, (string) $entry->reference_id, $localToday);

            return $season !== null ? $this->buildRamadanBukaBersamaSlide($season, $duration, $now, $tz) : null;
        }

        if (in_array($entry->slide_type, ['ramadan_activities', 'ramadan_activity'], true)) {
            $season = $this->findEligibleRamadanSeasonById($mosque, (string) $entry->reference_id, $localToday);

            return $season !== null ? $this->buildRamadanActivitySlide($season, $duration, $localToday, $tz) : null;
        }

        if ($entry->slide_type === 'ramadan_finance') {
            $season = $this->findEligibleRamadanSeasonById($mosque, (string) $entry->reference_id, $localToday);

            return $season !== null ? $this->buildRamadanFinanceSlide($mosque, $season, $duration) : null;
        }

        if ($entry->slide_type === 'serambi_booking') {
            return (string) $entry->reference_id === $mosque->id
                ? $this->buildSerambiBookingSlide($mosque, $duration, $now, $localToday, $tz)
                : null;
        }

        if ($entry->slide_type === 'qurban') {
            $season = QurbanSeason::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'published')
                ->where(function ($q) use ($now): void {
                    $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
                })
                ->where(function ($q) use ($now): void {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                })
                ->first();

            return $season !== null ? $this->buildQurbanSlide($season, $duration, $localToday, $tz) : null;
        }

        if (in_array($entry->slide_type, ['phbi', 'phbi_countdown'], true)) {
            $phbi = PhbiEvent::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'published')
                ->where('countdown_enabled', true)
                ->whereDate('event_date', '>=', $localToday->format('Y-m-d'))
                ->first();

            return $phbi !== null ? $this->buildPhbiSlide($phbi, $duration, $localToday, $tz) : null;
        }

        if ($entry->slide_type === 'gallery') {
            $media = MediaAsset::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'approved')
                ->where('show_in_gallery', true)
                ->whereIn('kind', ['image', 'video'])
                ->first();

            return $media !== null ? $this->buildGallerySlide($media, $duration) : null;
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildContentItemSlide(ContentItem $item, int $duration, CarbonImmutable $now, string $tz): ?array
    {
        if ($item->status !== ContentStatus::Published) {
            return null;
        }

        if ($item->event !== null) {
            if ($item->event->ends_at->lte($now)) {
                return null;
            }

            return [
                'id' => $item->id,
                'slide_key' => 'content:'.$item->id,
                'type' => 'event',
                'title' => $item->title,
                'duration_seconds' => $duration,
                'data' => [
                    'category' => $item->event->category->value,
                    'speaker_name' => $item->event->speaker_name,
                    'theme' => $item->event->theme,
                    'book_title' => $item->event->book_title,
                    'audience' => $item->event->audience->value,
                    'starts_at_local' => $item->event->starts_at->setTimezone($tz)->translatedFormat('d M Y, H:i'),
                    'ends_at_local' => $item->event->ends_at->setTimezone($tz)->format('H:i'),
                    'venue' => $item->event->venue,
                    'description' => $item->body,
                    'poster_media_id' => $item->event->poster?->isApproved() ? $item->event->poster->id : null,
                    'poster_url' => $item->event->poster?->isApproved()
                        ? $this->mediaService->signedTvUrl($item->event->poster, 'tv')
                        : null,
                    'crop_mode' => $item->event->poster?->crop_mode ?? 'contain',
                ],
            ];
        }

        if ($item->announcement !== null) {
            return [
                'id' => $item->id,
                'slide_key' => 'content:'.$item->id,
                'type' => $item->announcement->category->value === 'lelayu' ? 'lelayu' : 'announcement',
                'title' => $item->title,
                'severity' => $item->announcement->severity->value,
                'duration_seconds' => $duration,
                'data' => [
                    'category' => $item->announcement->category->value,
                    'severity' => $item->announcement->severity->value,
                    'body' => $item->body,
                    'public_contact' => $item->announcement->public_contact_confirmed ? $item->announcement->public_contact_info : null,
                    'poster_media_id' => $item->announcement->poster?->isApproved() ? $item->announcement->poster->id : null,
                    'poster_url' => $item->announcement->poster?->isApproved()
                        ? $this->mediaService->signedTvUrl($item->announcement->poster, 'tv')
                        : null,
                ],
            ];
        }

        if ($item->educationItem !== null) {
            if (! $item->educationItem->isReviewed()) {
                return null;
            }

            return [
                'id' => $item->id,
                'slide_key' => 'content:'.$item->id,
                'type' => 'education',
                'title' => $item->title,
                'duration_seconds' => $duration,
                'data' => [
                    'education_type' => $item->educationItem->education_type->value,
                    'arabic_text' => $item->educationItem->arabic_text,
                    'translation' => $item->educationItem->translation,
                    'source_name' => $item->educationItem->source_name,
                    'reference' => $item->educationItem->reference,
                    'grade' => $item->educationItem->grade,
                    'context_note' => $item->educationItem->context_note,
                ],
            ];
        }

        return null;
    }

    /**
     * @param  list<array{friday_date: string, khatib_name: string, muadzin_name: ?string}>  $upcoming
     * @return array<string, mixed>
     */
    private function buildFridaySlide(FridaySchedule $friday, int $duration, string $tz, array $upcoming = []): array
    {
        return [
            'id' => 'friday-'.$friday->id,
            'slide_key' => 'friday:'.$friday->id,
            'type' => 'friday_schedule',
            'title' => 'Jadwal Petugas Sholat Jumat',
            'duration_seconds' => $duration,
            'data' => [
                'friday_date' => $friday->friday_date->format('Y-m-d'),
                'imam_name' => $friday->imam_name ?: $friday->khatib_name,
                'khatib_name' => $friday->khatib_name,
                'muadzin_name' => $friday->muadzin_name,
                'notes' => $friday->notes,
                'upcoming' => $upcoming,
                'poster_media_id' => $friday->poster?->isApproved() ? $friday->poster->id : null,
                'poster_url' => $friday->poster?->isApproved()
                    ? $this->mediaService->signedTvUrl($friday->poster, 'tv')
                    : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFinanceReportSlide(Mosque $mosque, FinanceReport $report, int $duration, string $tz): array
    {
        $publicAccounts = collect($report->snapshot['accounts'] ?? [])
            ->filter(fn (array $acc): bool => (bool) ($acc['show_on_tv'] ?? false))
            ->values()
            ->all();

        $baseQuery = FinanceEntry::query()
            ->forMosque($mosque->id)
            ->where('status', FinanceEntryStatus::Posted->value)
            ->when($report->fund_account_id !== null, fn ($q) => $q->where('fund_account_id', $report->fund_account_id));

        $latestIncomeRows = (clone $baseQuery)
            ->where('entry_type', FinanceEntryType::Income->value)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['occurred_at', 'description', 'amount']);

        $latestExpenseRows = (clone $baseQuery)
            ->where('entry_type', FinanceEntryType::Expense->value)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['occurred_at', 'description', 'amount']);

        // Compute live period totals (strictly from posted entries; never exposes private counterparty_label)
        $rangeStartUtc = CarbonImmutable::parse($report->period_start->format('Y-m-d'), $tz)->startOfDay()->utc();
        $todayLocal = CarbonImmutable::now($tz)->endOfDay();
        $reportEndLocal = CarbonImmutable::parse($report->period_end->format('Y-m-d'), $tz)->endOfDay();
        $rangeEndUtc = ($todayLocal->gt($reportEndLocal) ? $todayLocal : $reportEndLocal)->utc();

        $openingTotal = '0.00';
        $priorRows = (clone $baseQuery)
            ->where('occurred_at', '<', $rangeStartUtc)
            ->whereIn('entry_type', [
                FinanceEntryType::OpeningBalance->value,
                FinanceEntryType::Income->value,
                FinanceEntryType::Expense->value,
            ])
            ->get(['entry_type', 'amount']);

        foreach ($priorRows as $row) {
            if ($row->entry_type === FinanceEntryType::Expense) {
                $openingTotal = bcsub($openingTotal, (string) $row->amount, 2);
            } else {
                $openingTotal = bcadd($openingTotal, (string) $row->amount, 2);
            }
        }

        $incomeTotal = '0.00';
        $expenseTotal = '0.00';
        $periodRows = (clone $baseQuery)
            ->whereBetween('occurred_at', [$rangeStartUtc, $rangeEndUtc])
            ->whereIn('entry_type', [
                FinanceEntryType::OpeningBalance->value,
                FinanceEntryType::Income->value,
                FinanceEntryType::Expense->value,
            ])
            ->get(['entry_type', 'amount']);

        foreach ($periodRows as $row) {
            if ($row->entry_type === FinanceEntryType::OpeningBalance) {
                $openingTotal = bcadd($openingTotal, (string) $row->amount, 2);
            } elseif ($row->entry_type === FinanceEntryType::Income) {
                $incomeTotal = bcadd($incomeTotal, (string) $row->amount, 2);
            } elseif ($row->entry_type === FinanceEntryType::Expense) {
                $expenseTotal = bcadd($expenseTotal, (string) $row->amount, 2);
            }
        }

        $closingTotal = bcsub(bcadd($openingTotal, $incomeTotal, 2), $expenseTotal, 2);

        $mapEntry = static fn (FinanceEntry $e): array => [
            'date' => $e->occurred_at->setTimezone($tz)->format('Y-m-d'),
            'description' => $e->description,
            'amount' => (string) $e->amount,
            'formatted_amount' => IdrFormatter::format((string) $e->amount),
        ];

        return [
            'id' => 'finance-'.$report->id,
            'slide_key' => 'finance_report:'.$report->id,
            'type' => 'finance_summary',
            'title' => 'Laporan Keuangan Masjid',
            'duration_seconds' => $duration,
            'data' => [
                'period_label' => $report->period_label,
                'period_start' => $report->period_start->format('Y-m-d'),
                'period_end' => $report->period_end->format('Y-m-d'),
                'published_at' => $report->published_at?->utc()->toIso8601String(),
                'opening_balance' => IdrFormatter::format($openingTotal),
                'total_income' => IdrFormatter::format($incomeTotal),
                'total_expense' => IdrFormatter::format($expenseTotal),
                'closing_balance' => IdrFormatter::format($closingTotal),
                'income_entries' => $latestIncomeRows->map($mapEntry)->values()->all(),
                'expense_entries' => $latestExpenseRows->map($mapEntry)->values()->all(),
                'accounts' => $publicAccounts,
            ],
        ];
    }

    /**
     * Build standalone Rekap Saldo slide showing monthly Total Pemasukan & Total Pengeluaran
     * plus perpetual Saldo Akhir (manual input by treasurer, no previous-year comparison).
     *
     * @return array<string, mixed>|null
     */
    private function buildFinanceBalanceSlide(Mosque $mosque, int $duration, CarbonImmutable $localToday): ?array
    {
        $summaries = FinanceAnnualSummary::query()
            ->forMosque($mosque->id)
            ->where('show_on_tv', true)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        if ($summaries->isEmpty()) {
            return null;
        }

        $currentYear = (int) $localToday->format('Y');
        $currentMonth = (int) $localToday->format('n');

        /** @var FinanceAnnualSummary|null $primary */
        $primary = $summaries->first(fn (FinanceAnnualSummary $s): bool => $s->year === $currentYear && $s->month === $currentMonth)
            ?? $summaries->first();

        if ($primary === null) {
            return null;
        }

        $isPrimaryCurrentMonth = $primary->year === $currentYear && $primary->month === $currentMonth;

        return [
            'id' => 'finance-balance-'.$mosque->id,
            'slide_key' => 'finance_balance:'.$mosque->id,
            'type' => 'finance_balance',
            'title' => 'Rekap Saldo',
            'duration_seconds' => $duration,
            'data' => [
                'current_year' => $currentYear,
                'current_month' => $currentMonth,
                'primary' => [
                    'year' => $primary->year,
                    'month' => $primary->month,
                    'month_name' => $primary->monthName(),
                    'period_label' => $primary->periodLabel(),
                    'label' => $primary->displayLabel(),
                    'is_current_month' => $isPrimaryCurrentMonth,
                    'total_income' => (string) $primary->total_income,
                    'total_expense' => (string) $primary->total_expense,
                    'closing_balance' => (string) $primary->closing_balance,
                    'formatted_income' => IdrFormatter::format((string) $primary->total_income),
                    'formatted_expense' => IdrFormatter::format((string) $primary->total_expense),
                    'formatted_closing_balance' => IdrFormatter::format((string) $primary->closing_balance),
                    'notes' => $primary->notes,
                    'updated_at' => $primary->updated_at?->utc()->toIso8601String(),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildKultumSlide(Mosque $mosque, KultumSlot $slot, int $duration, CarbonImmutable $localToday): ?array
    {
        $rows = KultumSchedule::query()
            ->forMosque($mosque->id)
            ->forSlot($slot)
            ->where('status', 'published')
            ->whereDate('schedule_date', '>=', $localToday->format('Y-m-d'))
            ->orderBy('schedule_date')
            ->limit(6)
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $title = $slot === KultumSlot::MalamAhad
            ? "Jadwal Kultum Malam Ahad (Ba'da Maghrib)"
            : "Jadwal Kultum Jumat Pagi (Ba'da Subuh)";

        return [
            'id' => 'kultum-'.$slot->value,
            'slide_key' => $slot->slideKey(),
            'type' => $slot->slideType(),
            'title' => $title,
            'duration_seconds' => $duration,
            'data' => [
                'slot' => $slot->value,
                'time_label' => $slot->shortTimeLabel(),
                'schedules' => $rows->map(fn (KultumSchedule $item): array => [
                    'date' => $item->schedule_date->format('Y-m-d'),
                    'speaker_name' => $item->speaker_name,
                    'topic' => $item->topic,
                    'notes' => $item->notes,
                ])->values()->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDonationSlide(DonationInstruction $donation, int $duration): array
    {
        return [
            'id' => 'donation-'.$donation->id,
            'slide_key' => 'donation:'.$donation->id,
            'type' => 'donation_instruction',
            'title' => 'Informasi Infak & Donasi Masjid',
            'duration_seconds' => $duration,
            'data' => [
                'recipient_name' => $donation->recipient_name,
                'purpose' => $donation->purpose,
                'fund_account_name' => $donation->fundAccount?->name,
                'bank_name' => $donation->bank_name,
                'account_number' => $donation->account_number_encrypted,
                'account_holder' => $donation->account_holder,
                'instruction_text' => $donation->instruction_text ?: 'Pindai QRIS atau transfer melalui rekening resmi masjid.',
                'qris_media_id' => $donation->qrisMedia?->isApproved() ? $donation->qrisMedia->id : null,
                'qris_url' => $donation->qrisMedia?->isApproved()
                    ? $this->mediaService->signedTvUrl($donation->qrisMedia, 'tv')
                    : null,
            ],
        ];
    }

    private function findActiveRamadanSeason(Mosque $mosque, CarbonImmutable $localToday): ?RamadanSeason
    {
        $candidates = RamadanSeason::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereDate('ends_on', '>=', $localToday->format('Y-m-d'))
            ->orderBy('starts_on')
            ->get();

        foreach ($candidates as $season) {
            if ($season->isVisibleOnTvAt($localToday)) {
                return $season;
            }
        }

        return null;
    }

    private function findEligibleRamadanSeasonById(Mosque $mosque, string $seasonId, CarbonImmutable $localToday): ?RamadanSeason
    {
        $season = RamadanSeason::query()
            ->forMosque($mosque->id)
            ->where('id', $seasonId)
            ->where('status', 'published')
            ->first();

        return $season !== null && $season->isVisibleOnTvAt($localToday) ? $season : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildRamadanTarawihSlide(
        Mosque $mosque,
        RamadanSeason $season,
        int $duration,
        CarbonImmutable $nowUtc,
        string $tz,
    ): ?array {
        $rows = $season->activities()
            ->where('activity_type', RamadanActivityType::Tarawih->value)
            ->where('status', 'published')
            ->whereNotNull('speaker_name')
            ->where('speaker_name', '!=', '')
            ->orderBy('ramadan_day')
            ->orderBy('date')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $dates = $rows->map(fn ($r): string => $r->date->format('Y-m-d'))->unique()->values()->all();
        $prayerByDate = PrayerSchedule::query()
            ->forMosque($mosque->id)
            ->whereIn('local_date', $dates)
            ->currentVerified()
            ->get()
            ->keyBy(fn (PrayerSchedule $ps): string => $ps->local_date->format('Y-m-d'));

        $afterIsyaMin = max(30, min(180, (int) ($season->tarawih_after_isya_minutes ?: 90)));
        $fallbackSwitchHhmm = preg_match('/^\d{2}:\d{2}$/', (string) $season->tarawih_switch_time) === 1
            ? (string) $season->tarawih_switch_time
            : '21:00';

        $entries = [];
        foreach ($rows as $idx => $row) {
            $dateStr = $row->date->format('Y-m-d');
            /** @var PrayerSchedule|null $ps */
            $ps = $prayerByDate->get($dateStr);

            if ($season->tarawih_use_prayer_schedule && $ps?->isya_at_utc !== null) {
                $switchAtUtc = CarbonImmutable::instance($ps->isya_at_utc)->utc()->addMinutes($afterIsyaMin);
                $timeLabel = "Ba'da Isya ({$ps->isya_time})";
            } else {
                $switchAtUtc = CarbonImmutable::parse("{$dateStr} {$fallbackSwitchHhmm}:00", $tz)->utc();
                $timeLabel = "Ba'da Isya";
            }

            if ($switchAtUtc->lte($nowUtc)) {
                continue;
            }

            $entries[] = [
                'ramadan_day' => $row->ramadan_day ?? ($idx + 1),
                'date' => $dateStr,
                'speaker_name' => $row->speaker_name,
                'topic' => $row->topic,
                'notes' => $row->notes,
                'time_label' => $timeLabel,
                'switch_at_utc' => $switchAtUtc->toIso8601String(),
                'switch_time_local' => $switchAtUtc->setTimezone($tz)->format('H:i'),
            ];
        }

        if ($entries === []) {
            return null;
        }

        return [
            'id' => 'ramadan-tarawih-'.$season->id,
            'slide_key' => 'ramadan_tarawih:'.$season->id,
            'type' => 'ramadan_tarawih',
            'title' => "Jadwal Penceramah Tarawih Ramadhan {$season->hijri_year} H",
            'duration_seconds' => $duration,
            'data' => [
                'hijri_year' => $season->hijri_year,
                'duration_days' => $season->effectiveDurationDays(),
                'calendar_source' => $season->calendar_source ?: 'manual',
                'entries' => $entries,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildRamadanKuliahSubuhSlide(
        RamadanSeason $season,
        int $duration,
        CarbonImmutable $nowUtc,
        string $tz,
    ): ?array {
        $rows = $season->activities()
            ->where('activity_type', RamadanActivityType::KuliahSubuh->value)
            ->where('status', 'published')
            ->whereNotNull('speaker_name')
            ->where('speaker_name', '!=', '')
            ->orderBy('ramadan_day')
            ->orderBy('date')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $switchHhmm = preg_match('/^\d{2}:\d{2}$/', (string) $season->kuliah_subuh_switch_time) === 1
            ? (string) $season->kuliah_subuh_switch_time
            : '06:15';

        $entries = [];
        foreach ($rows as $idx => $row) {
            $dateStr = $row->date->format('Y-m-d');
            $switchAtUtc = CarbonImmutable::parse("{$dateStr} {$switchHhmm}:00", $tz)->utc();

            if ($switchAtUtc->lte($nowUtc)) {
                continue;
            }

            $entries[] = [
                'ramadan_day' => $row->ramadan_day ?? ($idx + 1),
                'date' => $dateStr,
                'speaker_name' => $row->speaker_name,
                'mc_name' => $row->mc_name,
                'topic' => $row->topic,
                'notes' => $row->notes,
                'time_label' => "Ba'da Subuh",
                'switch_at_utc' => $switchAtUtc->toIso8601String(),
                'switch_time_local' => $switchHhmm,
            ];
        }

        if ($entries === []) {
            return null;
        }

        return [
            'id' => 'ramadan-subuh-'.$season->id,
            'slide_key' => 'ramadan_kuliah_subuh:'.$season->id,
            'type' => 'ramadan_kuliah_subuh',
            'title' => "Jadwal Kuliah Subuh Ramadhan {$season->hijri_year} H",
            'duration_seconds' => $duration,
            'data' => [
                'hijri_year' => $season->hijri_year,
                'duration_days' => $season->effectiveDurationDays(),
                'calendar_source' => $season->calendar_source ?: 'manual',
                'entries' => $entries,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildRamadanBukaBersamaSlide(
        RamadanSeason $season,
        int $duration,
        CarbonImmutable $nowUtc,
        string $tz,
    ): ?array {
        $rows = $season->activities()
            ->where('activity_type', RamadanActivityType::FridayIftarGathering->value)
            ->where('status', 'published')
            ->orderBy('date')
            ->orderBy('ramadan_day')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $switchHhmm = preg_match('/^\d{2}:\d{2}$/', (string) $season->buka_bersama_switch_time) === 1
            ? (string) $season->buka_bersama_switch_time
            : '18:30';

        $entries = [];
        foreach ($rows as $idx => $row) {
            $dateStr = $row->date->format('Y-m-d');
            $switchAtUtc = CarbonImmutable::parse("{$dateStr} {$switchHhmm}:00", $tz)->utc();

            if ($switchAtUtc->lte($nowUtc)) {
                continue;
            }

            $entries[] = [
                'friday_index' => $idx + 1,
                'ramadan_day' => $row->ramadan_day,
                'date' => $dateStr,
                'title' => $row->title,
                'speaker_name' => $row->speaker_name,
                'mc_name' => $row->mc_name,
                'start_time' => $row->starts_at->setTimezone($tz)->format('H:i'),
                'venue' => $row->venue,
                'notes' => $row->notes,
                'switch_at_utc' => $switchAtUtc->toIso8601String(),
                'switch_time_local' => $switchHhmm,
            ];
        }

        if ($entries === []) {
            return null;
        }

        return [
            'id' => 'ramadan-buka-'.$season->id,
            'slide_key' => 'ramadan_buka_bersama:'.$season->id,
            'type' => 'ramadan_buka_bersama',
            'title' => "Buka Bersama Jumat Sore Ramadhan {$season->hijri_year} H",
            'duration_seconds' => $duration,
            'data' => [
                'hijri_year' => $season->hijri_year,
                'duration_days' => $season->effectiveDurationDays(),
                'entries' => $entries,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildSerambiBookingSlide(
        Mosque $mosque,
        int $duration,
        CarbonImmutable $nowUtc,
        CarbonImmutable $localToday,
        string $tz,
    ): ?array {
        $bookings = SerambiBooking::query()
            ->forMosque($mosque->id)
            ->eligibleForTvAt($nowUtc, $localToday->format('Y-m-d'))
            ->orderBy('starts_at')
            ->limit(8)
            ->get();

        if ($bookings->isEmpty()) {
            return null;
        }

        return [
            'id' => 'serambi-booking-'.$mosque->id,
            'slide_key' => 'serambi_booking:'.$mosque->id,
            'type' => 'serambi_booking',
            'title' => 'Informasi Penggunaan Serambi Masjid',
            'duration_seconds' => $duration,
            'data' => [
                'bookings' => $bookings->map(fn (SerambiBooking $b): array => [
                    'id' => $b->id,
                    'booking_code' => $b->booking_code,
                    'event_name' => $b->event_name,
                    'category' => $b->category->value,
                    'category_label' => $b->category->label(),
                    'organizer_name' => $b->organizer_name,
                    'contact_name' => $b->contact_name,
                    'contact_phone' => $b->contact_phone,
                    'area_name' => $b->area_name,
                    'booking_date' => $b->booking_date->format('Y-m-d'),
                    'display_from_date' => $b->display_from_date->format('Y-m-d'),
                    'start_time' => $b->starts_at->setTimezone($tz)->format('H:i'),
                    'end_time' => $b->ends_at->setTimezone($tz)->format('H:i'),
                    'starts_at_utc' => $b->starts_at->utc()->toIso8601String(),
                    'ends_at_utc' => $b->ends_at->utc()->toIso8601String(),
                    'estimated_participants' => $b->estimated_participants,
                    'notes' => $b->notes,
                ])->values()->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildRamadanActivitySlide(RamadanSeason $season, int $duration, CarbonImmutable $localToday, string $tz): ?array
    {
        $activities = $season->activities()
            ->where('status', 'published')
            ->whereIn('activity_type', [
                RamadanActivityType::KajianRamadan->value,
                RamadanActivityType::Itikaf->value,
                RamadanActivityType::GeneralActivity->value,
            ])
            ->whereDate('date', '>=', $localToday->format('Y-m-d'))
            ->orderBy('date')
            ->orderBy('starts_at')
            ->limit(6)
            ->get();

        if ($activities->isEmpty()) {
            return null;
        }

        return [
            'id' => 'ramadan-act-'.$season->id,
            'slide_key' => 'ramadan_activities:'.$season->id,
            'type' => 'ramadan_activity',
            'title' => "Program Ramadhan {$season->hijri_year} H",
            'duration_seconds' => $duration,
            'data' => [
                'hijri_year' => $season->hijri_year,
                'activities' => $activities->map(fn ($act): array => [
                    'type' => $act->activity_type->value,
                    'title' => $act->title,
                    'speaker_name' => $act->speaker_name,
                    'date' => $act->date->format('Y-m-d'),
                    'time' => $act->starts_at->setTimezone($tz)->format('H:i'),
                    'venue' => $act->venue,
                ])->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildRamadanFinanceSlide(Mosque $mosque, RamadanSeason $season, int $duration): ?array
    {
        $ramadanTotals = $this->financeReportService->ramadanFinanceSummary($mosque);
        $approvedRamadanTotals = array_values(array_filter(
            $ramadanTotals,
            fn (array $row): bool => $row['approved_report_id'] !== null
        ));

        if ($approvedRamadanTotals === []) {
            return null;
        }

        return [
            'id' => 'ramadan-fin-'.$season->id,
            'slide_key' => 'ramadan_finance:'.$season->id,
            'type' => 'ramadan_finance',
            'title' => "Laporan Penerimaan Ramadhan {$season->hijri_year} H",
            'duration_seconds' => $duration,
            'data' => [
                'hijri_year' => $season->hijri_year,
                'categories' => $approvedRamadanTotals,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildQurbanSlide(QurbanSeason $season, int $duration, CarbonImmutable $localToday, string $tz): ?array
    {
        $eidDate = CarbonImmutable::parse($season->eid_adha_date->format('Y-m-d'), $tz)->startOfDay();
        $daysLeft = (int) $localToday->diffInDays($eidDate, false);

        if ($daysLeft < -3) {
            return null;
        }

        $counts = $season->cowCounts();

        return [
            'id' => 'qurban-'.$season->id,
            'slide_key' => 'qurban:'.$season->id,
            'type' => 'qurban',
            'title' => "Informasi Qurban {$season->hijri_year} H",
            'duration_seconds' => $duration,
            'data' => [
                'hijri_year' => $season->hijri_year,
                'eid_adha_date' => $season->eid_adha_date->format('Y-m-d'),
                'days_until_eid' => $season->countdown_enabled && $daysLeft >= 0 ? $daysLeft : null,
                'received_cows' => $counts['received'],
                'confirmed_cows' => $season->show_confirmed_count ? $counts['confirmed'] : null,
                'pledged_cows' => $season->show_confirmed_count ? $counts['pledged'] : null,
                'target_cows' => $season->target_cows,
                'slaughter_starts_at' => $season->slaughter_starts_at?->setTimezone($tz)->translatedFormat('d M Y, H:i'),
                'distribution_starts_at' => $season->distribution_starts_at?->setTimezone($tz)->translatedFormat('d M Y, H:i'),
                'venue' => $season->venue,
                'distribution_venue' => $season->distribution_venue,
                'distribution_info' => $season->distribution_info,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildPhbiSlide(PhbiEvent $phbi, int $duration, CarbonImmutable $localToday, string $tz): ?array
    {
        $eventDay = CarbonImmutable::parse($phbi->event_date->format('Y-m-d'), $tz)->startOfDay();
        $daysLeft = (int) $localToday->diffInDays($eventDay, false);
        if ($daysLeft < 0) {
            return null;
        }

        return [
            'id' => 'phbi-'.$phbi->id,
            'slide_key' => 'phbi:'.$phbi->id,
            'type' => 'phbi_countdown',
            'title' => $phbi->name,
            'duration_seconds' => $duration,
            'data' => [
                'event_date' => $phbi->event_date->format('Y-m-d'),
                'hijri_reference' => $phbi->hijri_reference,
                'days_remaining' => $daysLeft,
                'is_today' => $daysLeft === 0,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGallerySlide(MediaAsset $media, int $duration): array
    {
        return [
            'id' => 'gallery-'.$media->id,
            'slide_key' => 'gallery:'.$media->id,
            'type' => 'gallery',
            'title' => $media->title,
            'duration_seconds' => $media->kind === 'video' ? min(60, max(15, (int) ($media->duration_seconds ?? $duration))) : $duration,
            'data' => [
                'kind' => $media->kind,
                'media_id' => $media->id,
                'media_url' => $this->mediaService->signedTvUrl($media, 'tv'),
                'crop_mode' => $media->crop_mode ?: 'contain',
                'width' => $media->width,
                'height' => $media->height,
                'checksum' => $media->checksum,
            ],
        ];
    }
}
