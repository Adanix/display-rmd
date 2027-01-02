<?php

namespace App\Services\Display;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Events\DisplaySnapshotPublished;
use App\Models\DisplayOverride;
use App\Models\DisplaySetting;
use App\Models\DisplaySnapshot;
use App\Models\FinanceAnnualSummary;
use App\Models\FinanceEntry;
use App\Models\FinanceReport;
use App\Models\FridaySchedule;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\PrayerSchedule;
use App\Models\RunningText;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Media\MediaProcessingService;
use App\Services\Prayer\CalendarService;
use App\Services\Prayer\KhgtDailySyncService;
use App\Services\Prayer\PrayerModeResolver;
use App\Support\Clock;
use App\Support\IdrFormatter;
use App\Support\MosqueTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DisplaySnapshotService
{
    public function __construct(
        private readonly PlaylistResolver $playlistResolver,
        private readonly CalendarService $calendarService,
        private readonly PrayerModeResolver $prayerModeResolver,
        private readonly MediaProcessingService $mediaService,
        private readonly KhgtDailySyncService $khgtDailySync,
        private readonly AuditLogService $audit,
        private readonly Clock $clock,
    ) {}

    public function publish(Mosque $mosque, ?User $actor = null): DisplaySnapshot
    {
        $now = $this->clock->now();

        $snapshot = DB::transaction(function () use ($mosque, $actor, $now): DisplaySnapshot {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

            $payload = $this->assemblePayload($mosque, $now);

            $maxVersion = (int) DisplaySnapshot::query()
                ->forMosque($mosque->id)
                ->max('version');

            DisplaySnapshot::query()
                ->forMosque($mosque->id)
                ->where('is_current', true)
                ->update(['is_current' => false]);

            $nextVersion = $maxVersion + 1;
            $snapshotVersionId = "v{$nextVersion}-".substr(hash('sha256', (string) json_encode($payload)), 0, 12);
            $payload['snapshot_version'] = $snapshotVersionId;

            $checksum = hash('sha256', (string) json_encode($payload));

            return DisplaySnapshot::query()->create([
                'mosque_id' => $mosque->id,
                'version' => $nextVersion,
                'schema_version' => (int) config('masjid.schema_version', 1),
                'payload' => $payload,
                'checksum' => $checksum,
                'published_by' => $actor?->id,
                'published_at' => $now,
                'is_current' => true,
            ]);
        });

        $this->audit->record(
            action: 'display.snapshot_published',
            mosqueId: $mosque->id,
            actorUser: $actor,
            target: $snapshot,
            after: [
                'version' => $snapshot->version,
                'checksum' => $snapshot->checksum,
            ],
        );

        $broadcastDriver = (string) config('broadcasting.default', 'null');
        if (! in_array($broadcastDriver, ['null', 'log', ''], true)) {
            event(new DisplaySnapshotPublished($mosque->id, $snapshot->id, $snapshot->version, $now->toIso8601String()));
        }

        $this->cacheSnapshotMeta($mosque, $snapshot);

        if (! app()->runningInConsole() && request()->hasSession()) {
            request()->session()->flash('mdis_display_published_version', (string) ($snapshot->payload['snapshot_version'] ?? $snapshot->version));
        }

        return $snapshot;
    }

    /**
     * Lightweight metadata endpoint for near-realtime TV polling (safe for shared/cPanel hosting).
     *
     * @return array<string, mixed>
     */
    public function currentVersionMeta(Mosque $mosque, ?CarbonInterface $nowUtc = null): array
    {
        $now = $nowUtc !== null ? CarbonImmutable::instance($nowUtc)->utc() : $this->clock->now();
        $mosque->loadMissing('prayerRule');
        $this->khgtDailySync->triggerAfterResponseIfDue($mosque, $now);
        $cacheKey = $this->snapshotMetaCacheKey($mosque->id);

        /** @var array<string, mixed>|null $meta */
        $meta = Cache::get($cacheKey);

        if (! is_array($meta)) {
            $snapshot = DisplaySnapshot::query()
                ->forMosque($mosque->id)
                ->where('is_current', true)
                ->first();

            if ($snapshot === null) {
                $snapshot = $this->publish($mosque);
            }

            $meta = $this->cacheSnapshotMeta($mosque, $snapshot);
        }

        $override = DisplayOverride::query()
            ->forMosque($mosque->id)
            ->activeAt($now)
            ->orderByDesc('created_at')
            ->first();

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');

        return [
            'snapshot_version' => (string) ($meta['snapshot_version'] ?? ''),
            'version' => (int) ($meta['version'] ?? 0),
            'checksum' => (string) ($meta['checksum'] ?? ''),
            'skip_nonce' => (int) ($meta['skip_nonce'] ?? 0),
            'emergency_key' => $override !== null ? $override->id.':'.$override->updated_at?->timestamp : '',
            'local_date' => $now->setTimezone($tz)->format('Y-m-d'),
            'server_now' => $now->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function currentLivePayload(Mosque $mosque, ?CarbonInterface $nowUtc = null): array
    {
        $now = $nowUtc !== null ? CarbonImmutable::instance($nowUtc)->utc() : $this->clock->now();
        $mosque->loadMissing(['prayerRule', 'displaySetting']);
        $this->khgtDailySync->triggerAfterResponseIfDue($mosque, $now);

        $snapshot = DisplaySnapshot::query()
            ->forMosque($mosque->id)
            ->where('is_current', true)
            ->first();

        if ($snapshot === null) {
            $snapshot = $this->publish($mosque);
        }

        $payload = $snapshot->payload;
        $payload['server_now'] = $now->toIso8601String();
        $payload['snapshot_id'] = $snapshot->id;
        $payload['checksum'] = $snapshot->checksum;

        // Normalize display settings so newly added defaults apply immediately
        $payload['display_settings'] = DisplaySetting::normalizeSettings(
            is_array($payload['display_settings'] ?? null) ? $payload['display_settings'] : []
        );

        // Recompute real-time prayer state, active schedule for today, calendar, and active emergency override
        $dynamic = $this->resolveRealtimeContext($mosque, $now);
        $payload['calendar'] = $dynamic['calendar'];
        $payload['prayer_schedule'] = $dynamic['prayer_schedule'];
        $payload['prayer_state'] = $dynamic['prayer_state'];
        $payload['emergency_override'] = $dynamic['emergency_override'];

        // Ensure mosque logo SVG, arch image gallery, and prayer location label always resolve against the live request host
        $payload['mosque']['location_label'] = $this->resolveLocationLabel($mosque);
        $payload['mosque']['logo_media_id'] = null;
        $payload['mosque']['logo_url'] = asset('assets/svg/logo-masjid.svg');
        $archMediaId = $payload['mosque']['arch_image_media_id']
            ?? $payload['display_settings']['arch_image_media_id']
            ?? null;
        $payload['mosque']['arch_image_media_id'] = is_string($archMediaId) && $archMediaId !== '' ? $archMediaId : null;
        $defaultArchUrls = $this->resolveDefaultArchImageUrls();
        if ($payload['mosque']['arch_image_media_id'] === null) {
            $payload['mosque']['arch_image_urls'] = $defaultArchUrls;
            $payload['mosque']['arch_image_url'] = $defaultArchUrls[0];
        } else {
            $resolvedArchUrl = $payload['mosque']['arch_image_url'] ?? $defaultArchUrls[0];
            $payload['mosque']['arch_image_url'] = $resolvedArchUrl;
            $payload['mosque']['arch_image_urls'] = [$resolvedArchUrl];
        }

        // Ensure left-column cash widget is always fresh
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $payload['cash_widget'] = $this->buildCashWidgetPayload($mosque, $now, $tz);
        unset($payload['weather']);

        // Keep running texts in sync with intraday starts_at / ends_at windows
        $payload['running_text'] = RunningText::query()
            ->forMosque($mosque->id)
            ->activeAt($now)
            ->orderBy('position')
            ->orderByDesc('priority')
            ->get()
            ->map(fn (RunningText $rt): array => [
                'id' => $rt->id,
                'text' => $rt->text,
                'priority' => $rt->priority,
                'position' => $rt->position,
            ])
            ->all();

        // If the local calendar day has rolled over since the snapshot was generated,
        // refresh the playlist dynamically so date-gated slides activate on time
        $generatedLocalDate = isset($payload['generated_at'])
            ? CarbonImmutable::parse((string) $payload['generated_at'])->setTimezone($tz)->format('Y-m-d')
            : null;
        $todayLocalDate = $now->setTimezone($tz)->format('Y-m-d');
        if ($generatedLocalDate !== $todayLocalDate) {
            $payload['playlist'] = $this->playlistResolver->resolve($mosque, $payload['display_settings'], $now);
        }

        // Dynamically re-sign approved non-receipt media URLs (aligned to hourly bucket)
        $payload = $this->resignPayloadMediaUrls($mosque, $payload);

        // Ensure UI labels always match the active display_language
        $displayLang = (string) ($payload['display_settings']['display_language'] ?? $mosque->display_language ?? 'id');
        $payload['ui_labels'] = $this->tvLabels($displayLang);

        return $payload;
    }

    public function debugSlidesEnabled(): bool
    {
        return (bool) config('masjid.display.debug_slides', false) && ! app()->isProduction();
    }

    /**
     * Overlay developer debug data (full playlist including hidden slides) onto a live payload
     * for / and /tv/player only; never affects admin preview.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function applyDebugSlides(Mosque $mosque, array $payload, ?CarbonInterface $nowUtc = null): array
    {
        if (! $this->debugSlidesEnabled()) {
            return $payload;
        }

        $now = $nowUtc !== null ? CarbonImmutable::instance($nowUtc)->utc() : $this->clock->now();
        $displaySettings = is_array($payload['display_settings'] ?? null) ? $payload['display_settings'] : [];

        $payload['playlist'] = $this->playlistResolver->resolveForDebug($mosque, $displaySettings, $now);
        $payload = $this->resignPayloadMediaUrls($mosque, $payload);
        $payload['debug'] = [
            'enabled' => true,
        ];

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function assemblePayload(Mosque $mosque, CarbonImmutable $nowUtc): array
    {
        $mosque->load(['logo', 'displaySetting', 'prayerRule']);
        $displaySettings = DisplaySetting::normalizeSettings(
            $mosque->displaySetting?->settings ?? []
        );

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $dynamic = $this->resolveRealtimeContext($mosque, $nowUtc);
        $playlist = $this->playlistResolver->resolve($mosque, $displaySettings, $nowUtc);

        $archAsset = null;
        if (is_string($displaySettings['arch_image_media_id'] ?? null)) {
            $archAsset = MediaAsset::query()
                ->forMosque($mosque->id)
                ->whereKey($displaySettings['arch_image_media_id'])
                ->where('status', 'approved')
                ->where('kind', '!=', 'receipt')
                ->first();
        }

        $defaultArchUrls = $this->resolveDefaultArchImageUrls();
        $resolvedArchUrl = $archAsset !== null
            ? $this->mediaService->signedTvUrl($archAsset, 'tv')
            : $defaultArchUrls[0];

        $runningTexts = RunningText::query()
            ->forMosque($mosque->id)
            ->activeAt($nowUtc)
            ->orderBy('position')
            ->orderByDesc('priority')
            ->get()
            ->map(fn (RunningText $rt): array => [
                'id' => $rt->id,
                'text' => $rt->text,
                'priority' => $rt->priority,
                'position' => $rt->position,
            ])
            ->all();

        return [
            'schema_version' => (int) config('masjid.schema_version', 1),
            'snapshot_version' => 'pending',
            'generated_at' => $nowUtc->toIso8601String(),
            'server_now' => $nowUtc->toIso8601String(),
            'mosque' => [
                'name' => $mosque->name,
                'short_address' => $mosque->short_address,
                'location_label' => $this->resolveLocationLabel($mosque),
                'contact' => $mosque->show_contact_on_tv ? $mosque->contact_phone : null,
                'logo_media_id' => null,
                'logo_url' => asset('assets/svg/logo-masjid.svg'),
                'arch_image_media_id' => $archAsset?->id,
                'arch_image_url' => $resolvedArchUrl,
                'arch_image_urls' => $archAsset !== null ? [$resolvedArchUrl] : $defaultArchUrls,
            ],
            'display_settings' => $displaySettings,
            'ui_labels' => $this->tvLabels((string) ($displaySettings['display_language'] ?? 'id')),
            'calendar' => $dynamic['calendar'],
            'prayer_schedule' => $dynamic['prayer_schedule'],
            'prayer_state' => $dynamic['prayer_state'],
            'cash_widget' => $this->buildCashWidgetPayload($mosque, $nowUtc, $tz),
            'playlist' => $playlist,
            'running_text' => $runningTexts,
            'emergency_override' => $dynamic['emergency_override'],
        ];
    }

    private function resolveLocationLabel(Mosque $mosque): string
    {
        $rawLocation = trim((string) ($mosque->prayerRule?->location_name ?? ''));
        if ($rawLocation !== '') {
            // Strip plus-code suffix like " (486Q+G28)" for cleaner TV display
            $cleaned = trim((string) preg_replace('/\s*\([A-Z0-9]{4,}\+[A-Z0-9]{2,}\)\s*$/i', '', $rawLocation));

            return $cleaned !== '' ? $cleaned : $rawLocation;
        }

        return trim((string) $mosque->short_address);
    }

    /**
     * Build the persistent left-column Saldo Kas Masjid widget payload.
     * Prioritizes approved manual FinanceAnnualSummary, falling back to latest published FinanceReport.
     *
     * @return array{
     *     available: bool,
     *     source: string|null,
     *     closing_balance: string|null,
     *     as_of_date: string|null,
     *     period_label: string|null,
     *     income_formatted: string|null,
     *     expense_formatted: string|null,
     *     updated_at: string|null
     * }
     */
    private function buildCashWidgetPayload(Mosque $mosque, CarbonImmutable $nowUtc, string $tz): array
    {
        $localToday = $nowUtc->setTimezone($tz);
        $currentYear = (int) $localToday->format('Y');
        $currentMonth = (int) $localToday->format('n');

        $summaries = FinanceAnnualSummary::query()
            ->forMosque($mosque->id)
            ->where('show_on_tv', true)
            ->where(function ($q) use ($currentYear, $currentMonth): void {
                $q->where('year', '<', $currentYear)
                    ->orWhere(function ($sub) use ($currentYear, $currentMonth): void {
                        $sub->where('year', $currentYear)->where('month', '<=', $currentMonth);
                    });
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->limit(12)
            ->get();

        /** @var FinanceAnnualSummary|null $summary */
        $summary = $summaries->first(fn (FinanceAnnualSummary $s): bool => $s->year === $currentYear && $s->month === $currentMonth)
            ?? $summaries->first();

        if ($summary !== null) {
            $asOfDate = $summary->updated_at !== null
                ? $summary->updated_at->setTimezone($tz)->format('Y-m-d')
                : sprintf('%04d-%02d-01', $summary->year, max(1, min(12, $summary->month)));

            return [
                'available' => true,
                'source' => 'annual_summary',
                'closing_balance' => IdrFormatter::format((string) $summary->closing_balance),
                'as_of_date' => $asOfDate,
                'period_label' => $summary->periodLabel(),
                'income_formatted' => '+'.IdrFormatter::formatDigits((string) $summary->total_income),
                'expense_formatted' => '−'.IdrFormatter::formatDigits((string) $summary->total_expense),
                'updated_at' => $summary->updated_at?->utc()->toIso8601String(),
            ];
        }

        $report = FinanceReport::query()
            ->forMosque($mosque->id)
            ->with('fundAccount')
            ->where('status', 'published')
            ->whereNotNull('approved_at')
            ->orderByDesc('published_at')
            ->first();

        if ($report !== null && ($report->fund_account_id === null || $report->fundAccount?->show_on_tv === true)) {
            $baseQuery = FinanceEntry::query()
                ->forMosque($mosque->id)
                ->where('status', FinanceEntryStatus::Posted->value)
                ->when(
                    $report->fund_account_id !== null,
                    fn ($q) => $q->where('fund_account_id', $report->fund_account_id),
                    fn ($q) => $q->whereHas('fundAccount', fn ($acc) => $acc->where('show_on_tv', true))
                );

            $rangeStartUtc = CarbonImmutable::parse($report->period_start->format('Y-m-d'), $tz)->startOfDay()->utc();
            $reportEndLocal = CarbonImmutable::parse($report->period_end->format('Y-m-d'), $tz)->endOfDay();
            $todayEndLocal = $localToday->endOfDay();
            $rangeEndUtc = ($todayEndLocal->gt($reportEndLocal) ? $todayEndLocal : $reportEndLocal)->utc();

            $priorTotals = (clone $baseQuery)
                ->where('occurred_at', '<', $rangeStartUtc)
                ->whereIn('entry_type', [
                    FinanceEntryType::OpeningBalance->value,
                    FinanceEntryType::Income->value,
                    FinanceEntryType::Expense->value,
                ])
                ->selectRaw('entry_type, COALESCE(SUM(amount), 0) as total_amount')
                ->groupBy('entry_type')
                ->pluck('total_amount', 'entry_type');

            $openingTotal = bcsub(
                bcadd((string) ($priorTotals[FinanceEntryType::OpeningBalance->value] ?? '0.00'), (string) ($priorTotals[FinanceEntryType::Income->value] ?? '0.00'), 2),
                (string) ($priorTotals[FinanceEntryType::Expense->value] ?? '0.00'),
                2
            );

            $periodTotals = (clone $baseQuery)
                ->whereBetween('occurred_at', [$rangeStartUtc, $rangeEndUtc])
                ->whereIn('entry_type', [
                    FinanceEntryType::OpeningBalance->value,
                    FinanceEntryType::Income->value,
                    FinanceEntryType::Expense->value,
                ])
                ->selectRaw('entry_type, COALESCE(SUM(amount), 0) as total_amount')
                ->groupBy('entry_type')
                ->pluck('total_amount', 'entry_type');

            $openingTotal = bcadd($openingTotal, (string) ($periodTotals[FinanceEntryType::OpeningBalance->value] ?? '0.00'), 2);
            $incomeTotal = bcadd((string) ($periodTotals[FinanceEntryType::Income->value] ?? '0.00'), '0.00', 2);
            $expenseTotal = bcadd((string) ($periodTotals[FinanceEntryType::Expense->value] ?? '0.00'), '0.00', 2);
            $closingTotal = bcsub(bcadd($openingTotal, $incomeTotal, 2), $expenseTotal, 2);

            return [
                'available' => true,
                'source' => 'finance_report',
                'closing_balance' => IdrFormatter::format($closingTotal),
                'as_of_date' => ($report->published_at ?? $report->period_end)->setTimezone($tz)->format('Y-m-d'),
                'period_label' => $report->period_label,
                'income_formatted' => '+'.IdrFormatter::formatDigits($incomeTotal),
                'expense_formatted' => '−'.IdrFormatter::formatDigits($expenseTotal),
                'updated_at' => $report->published_at?->utc()->toIso8601String(),
            ];
        }

        return [
            'available' => false,
            'source' => null,
            'closing_balance' => null,
            'as_of_date' => null,
            'period_label' => null,
            'income_formatted' => null,
            'expense_formatted' => null,
            'updated_at' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveRealtimeContext(Mosque $mosque, CarbonImmutable $nowUtc): array
    {
        $rule = $mosque->prayerRule ?? new PrayerRule(PrayerRule::defaultAttributes());
        $tz = $rule->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $localNow = $nowUtc->setTimezone($tz);
        $todayStr = $localNow->format('Y-m-d');
        $tomorrowStr = $localNow->addDay()->format('Y-m-d');

        $todaySchedule = PrayerSchedule::query()
            ->forMosque($mosque->id)
            ->whereDate('local_date', $todayStr)
            ->currentVerified()
            ->first();

        $tomorrowSchedule = PrayerSchedule::query()
            ->forMosque($mosque->id)
            ->whereDate('local_date', $tomorrowStr)
            ->currentVerified()
            ->first();

        $fridaySchedule = $localNow->dayOfWeekIso === 5
            ? FridaySchedule::query()
                ->forMosque($mosque->id)
                ->whereDate('friday_date', $todayStr)
                ->where('status', 'published')
                ->first()
            : null;

        $jumuahWindow = $localNow->dayOfWeekIso === 5
            ? $this->prayerModeResolver->resolveJumuahWindow($rule, $todaySchedule, $fridaySchedule)
            : null;

        $suppressDzuhurToday = false;
        if ($jumuahWindow !== null && $todaySchedule?->dzuhur_at_utc !== null) {
            $suppressionStart = MosqueTimezone::localDateTimeToUtc(
                $todayStr,
                $rule->friday_suppression_start ?: '11:00',
                $tz
            );
            $suppressionEnd = MosqueTimezone::localDateTimeToUtc(
                $todayStr,
                $rule->friday_suppression_end ?: '13:30',
                $tz
            );
            $suppressDzuhurToday = $nowUtc->betweenIncluded($suppressionStart, $suppressionEnd)
                || $todaySchedule->dzuhur_at_utc->betweenIncluded($suppressionStart, $suppressionEnd);
        }

        $prayerState = $this->prayerModeResolver->resolve(
            $mosque,
            $rule,
            $todaySchedule,
            $tomorrowSchedule,
            $fridaySchedule,
            $nowUtc,
        );

        $calendar = $this->calendarService->resolveForDisplay($mosque, $nowUtc, $todaySchedule);

        $override = DisplayOverride::query()
            ->forMosque($mosque->id)
            ->activeAt($nowUtc)
            ->orderByDesc('created_at')
            ->first();

        $schedulePayload = $todaySchedule !== null
            ? [
                'local_date' => $todayStr,
                'schedule_version' => $todaySchedule->id,
                'verification_status' => $todaySchedule->verification_status,
                'times' => $todaySchedule->orderedTimesArray(),
                'utc_obligatory' => [
                    'subuh' => $todaySchedule->subuh_at_utc?->utc()->toIso8601String(),
                    'dzuhur' => $todaySchedule->dzuhur_at_utc?->utc()->toIso8601String(),
                    'ashar' => $todaySchedule->ashar_at_utc?->utc()->toIso8601String(),
                    'maghrib' => $todaySchedule->maghrib_at_utc?->utc()->toIso8601String(),
                    'isya' => $todaySchedule->isya_at_utc?->utc()->toIso8601String(),
                ],
                'rules' => [
                    'pre_adhan_minutes' => $rule->pre_adhan_minutes,
                    'adhan_fallback_minutes' => $rule->adhan_fallback_minutes,
                    'iqamah_minutes' => $rule->iqamah_minutes,
                    'dim_minutes' => $rule->dim_minutes,
                    'show_dim_clock' => $rule->show_dim_clock,
                    'enabled_audio' => $rule->enabled_audio,
                    'suppress_dzuhur_today' => $suppressDzuhurToday,
                    'jumuah' => $jumuahWindow !== null ? [
                        'khutbah_starts_at' => $jumuahWindow['khutbah_starts_at']->toIso8601String(),
                        'prayer_starts_at' => $jumuahWindow['prayer_starts_at']->toIso8601String(),
                        'dim_minutes' => $jumuahWindow['dim_minutes'],
                    ] : null,
                ],
                'mosque_id' => $mosque->id,
                'tomorrow_local_date' => $tomorrowSchedule !== null ? $tomorrowStr : null,
                'tomorrow_schedule_version' => $tomorrowSchedule?->id,
                'tomorrow_times' => $tomorrowSchedule?->orderedTimesArray(),
                'tomorrow_subuh_at_utc' => $tomorrowSchedule?->subuh_at_utc?->utc()->toIso8601String(),
            ]
            : [
                'local_date' => $todayStr,
                'schedule_version' => null,
                'verification_status' => 'unavailable',
                'reason' => __('masjid.prayers.unavailable'),
                'times' => [
                    'imsak' => null,
                    'subuh' => null,
                    'syuruq' => null,
                    'dhuha' => null,
                    'dzuhur' => null,
                    'ashar' => null,
                    'maghrib' => null,
                    'isya' => null,
                ],
                'tomorrow_local_date' => $tomorrowSchedule !== null ? $tomorrowStr : null,
                'tomorrow_schedule_version' => $tomorrowSchedule?->id,
                'tomorrow_times' => $tomorrowSchedule?->orderedTimesArray(),
                'utc_obligatory' => [],
                'rules' => [
                    'show_dim_clock' => $rule->show_dim_clock,
                ],
            ];

        return [
            'calendar' => $calendar,
            'prayer_schedule' => $schedulePayload,
            'prayer_state' => $prayerState,
            'emergency_override' => $override !== null ? [
                'id' => $override->id,
                'level' => $override->level->value,
                'category' => $override->category,
                'title' => $override->title,
                'body' => $override->body,
                'starts_at' => $override->starts_at->utc()->toIso8601String(),
                'ends_at' => $override->ends_at->utc()->toIso8601String(),
                'show_on_reconnect' => $override->show_on_reconnect,
            ] : null,
        ];
    }

    private function snapshotMetaCacheKey(string $mosqueId): string
    {
        return "mdis_snapshot_meta:{$mosqueId}";
    }

    /**
     * @return array<string, mixed>
     */
    private function cacheSnapshotMeta(Mosque $mosque, DisplaySnapshot $snapshot): array
    {
        $meta = [
            'snapshot_version' => (string) ($snapshot->payload['snapshot_version'] ?? "v{$snapshot->version}"),
            'version' => $snapshot->version,
            'checksum' => $snapshot->checksum,
            'skip_nonce' => (int) ($snapshot->payload['display_settings']['skip_nonce'] ?? 0),
            'published_at' => $snapshot->published_at?->toIso8601String(),
        ];

        Cache::put($this->snapshotMetaCacheKey($mosque->id), $meta, now()->addHours(24));

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function resignPayloadMediaUrls(Mosque $mosque, array $payload): array
    {
        $ids = [];

        $logoId = $payload['mosque']['logo_media_id'] ?? null;
        if (is_string($logoId) && $logoId !== '') {
            $ids[] = $logoId;
        }

        $archId = $payload['mosque']['arch_image_media_id'] ?? null;
        if (is_string($archId) && $archId !== '') {
            $ids[] = $archId;
        }

        foreach ($payload['playlist'] ?? [] as $slide) {
            foreach (['media_id', 'poster_media_id'] as $field) {
                $id = $slide['data'][$field] ?? null;
                if (is_string($id) && $id !== '') {
                    $ids[] = $id;
                }
            }
        }

        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return $payload;
        }

        $assets = MediaAsset::query()
            ->forMosque($mosque->id)
            ->whereIn('id', $ids)
            ->where('status', 'approved')
            ->where('kind', '!=', 'receipt')
            ->get()
            ->keyBy('id');

        $signUrl = function (?string $id) use ($assets): ?string {
            if (! is_string($id) || ! $assets->has($id)) {
                return null;
            }

            /** @var MediaAsset $asset */
            $asset = $assets->get($id);

            return $this->mediaService->signedTvUrl($asset, 'tv');
        };

        if (is_string($logoId) && $logoId !== '') {
            $payload['mosque']['logo_url'] = $signUrl($logoId);
        }

        if (is_string($archId) && $archId !== '') {
            $signedArchUrl = $signUrl($archId);
            if ($signedArchUrl !== null) {
                $payload['mosque']['arch_image_url'] = $signedArchUrl;
                $payload['mosque']['arch_image_urls'] = [$signedArchUrl];
            } else {
                $defaultArchUrls = $this->resolveDefaultArchImageUrls();
                $payload['mosque']['arch_image_url'] = $defaultArchUrls[0];
                $payload['mosque']['arch_image_urls'] = $defaultArchUrls;
            }
        }

        $cleanPlaylist = [];
        foreach ($payload['playlist'] ?? [] as $slide) {
            $data = $slide['data'] ?? [];
            if (is_string($data['media_id'] ?? null) && $data['media_id'] !== '') {
                $signedMediaUrl = $signUrl($data['media_id']);
                if ($signedMediaUrl === null && ($slide['type'] ?? '') === 'gallery') {
                    continue;
                }
                $slide['data']['media_url'] = $signedMediaUrl;
            }
            if (is_string($data['poster_media_id'] ?? null) && $data['poster_media_id'] !== '') {
                $slide['data']['poster_url'] = $signUrl($data['poster_media_id']);
            }
            $cleanPlaylist[] = $slide;
        }
        $payload['playlist'] = $cleanPlaylist;

        return $payload;
    }

    /**
     * Discover all public mosque arch images under public/assets/image/ so the
     * TV arch strip can pan and cycle through them automatically.
     *
     * @return non-empty-list<string>
     */
    private function resolveDefaultArchImageUrls(): array
    {
        $dir = public_path('assets/image');
        $filenames = [];

        if (is_dir($dir)) {
            $entries = scandir($dir);
            if (is_array($entries)) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                        continue;
                    }
                    $fullPath = $dir.DIRECTORY_SEPARATOR.$entry;
                    if (! is_file($fullPath)) {
                        continue;
                    }
                    $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                    if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        continue;
                    }
                    $filenames[] = $entry;
                }
            }
        }

        if ($filenames === []) {
            return [asset('assets/image/masjid-lama.jpg')];
        }

        usort($filenames, static function (string $a, string $b): int {
            $aPrimary = strcasecmp($a, 'masjid-lama.jpg') === 0;
            $bPrimary = strcasecmp($b, 'masjid-lama.jpg') === 0;
            if ($aPrimary !== $bPrimary) {
                return $aPrimary ? -1 : 1;
            }

            return strcasecmp($a, $b);
        });

        return array_values(array_map(
            static fn (string $file): string => asset('assets/image/'.$file),
            $filenames,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function tvLabels(string $locale): array
    {
        $safeLocale = in_array($locale, ['id', 'en'], true) ? $locale : 'id';

        return [
            'locale' => $safeLocale,
            'slide_types' => trans('masjid.slide_types', [], $safeLocale),
            'prayers' => trans('masjid.prayers', [], $safeLocale),
            'tv' => trans('masjid.tv', [], $safeLocale),
        ];
    }
}
