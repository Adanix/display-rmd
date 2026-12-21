<?php

namespace App\Services\Display;

use App\Enums\ContentStatus;
use App\Enums\NoticeSeverity;
use App\Models\ContentItem;
use App\Models\DisplaySetting;
use App\Models\DonationInstruction;
use App\Models\FinanceReport;
use App\Models\FridaySchedule;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PhbiEvent;
use App\Models\PlaylistEntry;
use App\Models\QurbanSeason;
use App\Models\RamadanSeason;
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
        $disabledKeys = $normalized['disabled_slide_keys'];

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
        $disabledKeysLookup = array_fill_keys(array_unique($disabledKeys), true);

        $candidates = $this->discoverSlides($mosque, $normalized, $nowUtc);
        $activeSlides = [];

        foreach ($candidates as $slide) {
            $slideKey = (string) ($slide['slide_key'] ?? '');
            $slideType = (string) ($slide['type'] ?? '');

            if ($slideKey === '' || isset($disabledKeysLookup[$slideKey])) {
                continue;
            }

            if (! (bool) ($enabledTypes[$slideType] ?? true)) {
                continue;
            }

            $activeSlides[] = $slide;
        }

        return $activeSlides;
    }

    /**
     * Discover ALL eligible slides across all 9 sources in effective order (ignoring visibility toggles),
     * so both PlaylistResolver and the Admin Slide Settings UI share one single source of truth.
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

        // 1. Explicit ordered playlist entries (supports ALL 9 source types)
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

        // 2. Content Items (Events, Announcements, Lelayu, Education)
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

        // 3. Friday Schedule (current/next upcoming published Friday)
        $fridayLimit = ($displaySettings['friday_show_next_week'] ?? false) ? 2 : 1;
        $fridays = FridaySchedule::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereDate('friday_date', '>=', $localToday->format('Y-m-d'))
            ->with('poster')
            ->orderBy('friday_date')
            ->limit($fridayLimit)
            ->get();

        foreach ($fridays as $friday) {
            $key = 'friday:'.$friday->id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $slides[] = $this->buildFridaySlide($friday, $defaultDuration, $tz);
        }

        // 4. Latest Published Finance Report (approved aggregate ONLY)
        $latestReport = FinanceReport::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereNotNull('approved_at')
            ->orderByDesc('published_at')
            ->first();

        if ($latestReport !== null && ! isset($seenKeys['finance_report:'.$latestReport->id])) {
            $slides[] = $this->buildFinanceReportSlide($latestReport, $defaultDuration);
            $seenKeys['finance_report:'.$latestReport->id] = true;
        }

        // 5. Approved Donation Instructions (verified + approved ONLY)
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

        // 6. Active Ramadan Season (Activities + 4 Finance Categories)
        $ramadanSeason = RamadanSeason::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereDate('starts_on', '<=', $localToday->format('Y-m-d'))
            ->whereDate('ends_on', '>=', $localToday->format('Y-m-d'))
            ->first();

        if ($ramadanSeason !== null) {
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

        // 7. Active Qurban Season (Counts derived strictly from cow records, never private participant names)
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

        // 8. PHBI Countdowns (whole local days, never negative)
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

        // 9. Approved Gallery Media
        $galleryItems = MediaAsset::query()
            ->forMosque($mosque->id)
            ->where('status', 'approved')
            ->where('show_in_gallery', true)
            ->whereIn('kind', ['image', 'video'])
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        foreach ($galleryItems as $media) {
            $key = 'gallery:'.$media->id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $slides[] = $this->buildGallerySlide($media, $defaultDuration);
            $seenKeys[$key] = true;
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

            return $friday !== null ? $this->buildFridaySlide($friday, $duration, $tz) : null;
        }

        if ($entry->slide_type === 'finance_report') {
            $report = FinanceReport::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'published')
                ->whereNotNull('approved_at')
                ->first();

            return $report !== null ? $this->buildFinanceReportSlide($report, $duration) : null;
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

        if (in_array($entry->slide_type, ['ramadan_activities', 'ramadan_activity'], true)) {
            $season = RamadanSeason::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'published')
                ->whereDate('starts_on', '<=', $localToday->format('Y-m-d'))
                ->whereDate('ends_on', '>=', $localToday->format('Y-m-d'))
                ->first();

            return $season !== null ? $this->buildRamadanActivitySlide($season, $duration, $localToday, $tz) : null;
        }

        if ($entry->slide_type === 'ramadan_finance') {
            $season = RamadanSeason::query()
                ->forMosque($mosque->id)
                ->where('id', $entry->reference_id)
                ->where('status', 'published')
                ->whereDate('starts_on', '<=', $localToday->format('Y-m-d'))
                ->whereDate('ends_on', '>=', $localToday->format('Y-m-d'))
                ->first();

            return $season !== null ? $this->buildRamadanFinanceSlide($mosque, $season, $duration) : null;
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
     * @return array<string, mixed>
     */
    private function buildFridaySlide(FridaySchedule $friday, int $duration, string $tz): array
    {
        return [
            'id' => 'friday-'.$friday->id,
            'slide_key' => 'friday:'.$friday->id,
            'type' => 'friday_schedule',
            'title' => 'Jadwal Petugas Sholat Jumat',
            'duration_seconds' => $duration,
            'data' => [
                'friday_date' => $friday->friday_date->format('Y-m-d'),
                'imam_name' => $friday->imam_name,
                'khatib_name' => $friday->khatib_name,
                'muadzin_name' => $friday->muadzin_name,
                'bilal_name' => $friday->bilal_name,
                'khutbah_theme' => $friday->khutbah_theme,
                'notes' => $friday->notes,
                'khutbah_time' => $friday->khutbah_starts_at?->setTimezone($tz)->format('H:i'),
                'prayer_time' => $friday->prayer_starts_at?->setTimezone($tz)->format('H:i'),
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
    private function buildFinanceReportSlide(FinanceReport $report, int $duration): array
    {
        $publicAccounts = collect($report->snapshot['accounts'] ?? [])
            ->filter(fn (array $acc): bool => (bool) ($acc['show_on_tv'] ?? false))
            ->values()
            ->all();

        return [
            'id' => 'finance-'.$report->id,
            'slide_key' => 'finance_report:'.$report->id,
            'type' => 'finance_summary',
            'title' => 'Laporan Transparansi Keuangan Masjid',
            'duration_seconds' => $duration,
            'data' => [
                'period_label' => $report->period_label,
                'period_start' => $report->period_start->format('Y-m-d'),
                'period_end' => $report->period_end->format('Y-m-d'),
                'published_at' => $report->published_at?->utc()->toIso8601String(),
                'opening_balance' => IdrFormatter::format((string) $report->opening_balance),
                'total_income' => IdrFormatter::format((string) $report->total_income),
                'total_expense' => IdrFormatter::format((string) $report->total_expense),
                'closing_balance' => IdrFormatter::format((string) $report->closing_balance),
                'accounts' => $publicAccounts,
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

    /**
     * @return array<string, mixed>|null
     */
    private function buildRamadanActivitySlide(RamadanSeason $season, int $duration, CarbonImmutable $localToday, string $tz): ?array
    {
        $activities = $season->activities()
            ->where('status', 'published')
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
                'crop_mode' => $media->crop_mode ?: 'cover',
                'checksum' => $media->checksum,
            ],
        ];
    }
}
