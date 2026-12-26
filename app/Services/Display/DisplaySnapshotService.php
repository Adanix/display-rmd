<?php

namespace App\Services\Display;

use App\Events\DisplaySnapshotPublished;
use App\Models\DisplayOverride;
use App\Models\DisplaySetting;
use App\Models\DisplaySnapshot;
use App\Models\DonationInstruction;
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
use App\Services\Prayer\PrayerModeResolver;
use App\Support\Clock;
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
        private readonly AuditLogService $audit,
        private readonly Clock $clock,
    ) {}

    public function publish(Mosque $mosque, ?User $actor = null): DisplaySnapshot
    {
        $now = $this->clock->now();
        $payload = $this->assemblePayload($mosque, $now);

        $snapshot = DB::transaction(function () use ($mosque, $payload, $actor, $now): DisplaySnapshot {
            $maxVersion = (int) DisplaySnapshot::query()
                ->forMosque($mosque->id)
                ->lockForUpdate()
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

        event(new DisplaySnapshotPublished($mosque->id, $snapshot->id, $snapshot->version));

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

        // Recompute real-time prayer state, active schedule for today, calendar, and active emergency override
        $dynamic = $this->resolveRealtimeContext($mosque, $now);
        $payload['calendar'] = $dynamic['calendar'];
        $payload['prayer_schedule'] = $dynamic['prayer_schedule'];
        $payload['prayer_state'] = $dynamic['prayer_state'];
        $payload['emergency_override'] = $dynamic['emergency_override'];

        // Dynamically re-sign approved non-receipt media URLs so they never expire after 120 minutes
        $payload = $this->resignPayloadMediaUrls($mosque, $payload);

        // Normalize display settings so newly added defaults (e.g. theme, auto_night_mode) apply immediately
        $payload['display_settings'] = DisplaySetting::normalizeSettings(
            is_array($payload['display_settings'] ?? null) ? $payload['display_settings'] : []
        );

        // If the local calendar day has rolled over since the snapshot was generated,
        // refresh the playlist dynamically so date-gated slides (Serambi display_from_date & Ramadan H-7) activate on time
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $generatedLocalDate = isset($payload['generated_at'])
            ? CarbonImmutable::parse((string) $payload['generated_at'])->setTimezone($tz)->format('Y-m-d')
            : null;
        $todayLocalDate = $now->setTimezone($tz)->format('Y-m-d');
        if ($generatedLocalDate !== $todayLocalDate) {
            $payload['playlist'] = $this->playlistResolver->resolve($mosque, $payload['display_settings'], $now);
        }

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

        $dynamic = $this->resolveRealtimeContext($mosque, $nowUtc);
        $playlist = $this->playlistResolver->resolve($mosque, $displaySettings, $nowUtc);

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

        $pinnedQris = null;
        if ((bool) ($displaySettings['qris_pin_enabled'] ?? false)) {
            $pinnedDonation = DonationInstruction::query()
                ->forMosque($mosque->id)
                ->where('status', 'published')
                ->where('is_pinned_qris', true)
                ->whereNotNull('verified_at')
                ->whereNotNull('approved_at')
                ->where('starts_at', '<=', $nowUtc)
                ->where(function ($q) use ($nowUtc): void {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', $nowUtc);
                })
                ->with('qrisMedia')
                ->first();

            if ($pinnedDonation !== null && $pinnedDonation->qrisMedia?->isApproved()) {
                $pinnedQris = [
                    'recipient_name' => $pinnedDonation->recipient_name,
                    'purpose' => $pinnedDonation->purpose,
                    'qris_media_id' => $pinnedDonation->qrisMedia->id,
                    'qris_url' => $this->mediaService->signedTvUrl($pinnedDonation->qrisMedia, 'tv'),
                ];
            }
        }

        return [
            'schema_version' => (int) config('masjid.schema_version', 1),
            'snapshot_version' => 'pending',
            'generated_at' => $nowUtc->toIso8601String(),
            'server_now' => $nowUtc->toIso8601String(),
            'mosque' => [
                'name' => $mosque->name,
                'short_address' => $mosque->short_address,
                'contact' => $mosque->show_contact_on_tv ? $mosque->contact_phone : null,
                'logo_media_id' => $mosque->logo?->isApproved() ? $mosque->logo->id : null,
                'logo_url' => $mosque->logo?->isApproved()
                    ? $this->mediaService->signedTvUrl($mosque->logo, 'tv')
                    : null,
            ],
            'display_settings' => $displaySettings,
            'ui_labels' => $this->tvLabels((string) ($displaySettings['display_language'] ?? 'id')),
            'calendar' => $dynamic['calendar'],
            'prayer_schedule' => $dynamic['prayer_schedule'],
            'prayer_state' => $dynamic['prayer_state'],
            'playlist' => $playlist,
            'running_text' => $runningTexts,
            'pinned_qris' => $pinnedQris,
            'emergency_override' => $dynamic['emergency_override'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveRealtimeContext(Mosque $mosque, CarbonImmutable $nowUtc): array
    {
        $rule = $mosque->prayerRule ?? new PrayerRule(PrayerRule::defaultAttributes());
        $tz = $rule->timezone ?: $mosque->timezone;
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
                ],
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

        $pinnedQrisId = $payload['pinned_qris']['qris_media_id'] ?? null;
        if (is_string($pinnedQrisId) && $pinnedQrisId !== '') {
            $ids[] = $pinnedQrisId;
        }

        foreach ($payload['playlist'] ?? [] as $slide) {
            foreach (['media_id', 'poster_media_id', 'qris_media_id'] as $field) {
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

        if (is_string($pinnedQrisId) && $pinnedQrisId !== '') {
            $payload['pinned_qris']['qris_url'] = $signUrl($pinnedQrisId);
        }

        foreach ($payload['playlist'] ?? [] as $idx => $slide) {
            $data = $slide['data'] ?? [];
            if (is_string($data['media_id'] ?? null) && $data['media_id'] !== '') {
                $payload['playlist'][$idx]['data']['media_url'] = $signUrl($data['media_id']);
            }
            if (is_string($data['poster_media_id'] ?? null) && $data['poster_media_id'] !== '') {
                $payload['playlist'][$idx]['data']['poster_url'] = $signUrl($data['poster_media_id']);
            }
            if (is_string($data['qris_media_id'] ?? null) && $data['qris_media_id'] !== '') {
                $payload['playlist'][$idx]['data']['qris_url'] = $signUrl($data['qris_media_id']);
            }
        }

        return $payload;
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
