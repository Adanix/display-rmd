<?php

namespace App\Services\Display;

use App\Enums\KultumSlot;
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
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SlideCatalogService
{
    /** @var array<string, string> */
    private const KEY_PREFIX_TO_ENTRY_TYPE = [
        'content' => 'content_item',
        'friday' => 'friday_schedule',
        'finance_report' => 'finance_report',
        'finance_balance' => 'finance_balance',
        'kultum' => 'kultum_schedule',
        'donation' => 'donation_instruction',
        'ramadan_tarawih' => 'ramadan_tarawih',
        'ramadan_kuliah_subuh' => 'ramadan_kuliah_subuh',
        'ramadan_buka_bersama' => 'ramadan_buka_bersama',
        'ramadan_activities' => 'ramadan_activities',
        'ramadan_finance' => 'ramadan_finance',
        'serambi_booking' => 'serambi_booking',
        'qurban' => 'qurban',
        'phbi' => 'phbi',
        'gallery' => 'gallery',
    ];

    /** @var array<string, string> */
    private const ENTRY_TYPE_TO_KEY_PREFIX = [
        'content_item' => 'content',
        'friday_schedule' => 'friday',
        'finance_report' => 'finance_report',
        'finance_balance' => 'finance_balance',
        'kultum_schedule' => 'kultum',
        'kultum_malam_ahad' => 'kultum',
        'kultum_jumat_pagi' => 'kultum',
        'donation_instruction' => 'donation',
        'ramadan_tarawih' => 'ramadan_tarawih',
        'ramadan_kuliah_subuh' => 'ramadan_kuliah_subuh',
        'ramadan_buka_bersama' => 'ramadan_buka_bersama',
        'ramadan_activities' => 'ramadan_activities',
        'ramadan_activity' => 'ramadan_activities',
        'ramadan_finance' => 'ramadan_finance',
        'serambi_booking' => 'serambi_booking',
        'qurban' => 'qurban',
        'phbi' => 'phbi',
        'phbi_countdown' => 'phbi',
        'gallery' => 'gallery',
    ];

    public function canonicalKeyForEntry(PlaylistEntry $entry): ?string
    {
        if ($entry->content_item_id !== null) {
            return 'content:'.$entry->content_item_id;
        }

        if ($entry->reference_id === null) {
            return null;
        }

        $prefix = self::ENTRY_TYPE_TO_KEY_PREFIX[$entry->slide_type] ?? null;
        $refId = trim((string) $entry->reference_id);

        return $prefix !== null && $refId !== '' ? "{$prefix}:{$refId}" : null;
    }

    /**
     * @return array{prefix: string, entry_slide_type: string, content_item_id: ?string, reference_id: ?string, raw_id: string}|null
     */
    public function parseSlideKey(string $slideKey): ?array
    {
        $parts = explode(':', trim($slideKey), 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$prefix, $rawId] = $parts;
        if ($rawId === '' || ! isset(self::KEY_PREFIX_TO_ENTRY_TYPE[$prefix])) {
            return null;
        }

        $entrySlideType = self::KEY_PREFIX_TO_ENTRY_TYPE[$prefix];

        return [
            'prefix' => $prefix,
            'entry_slide_type' => $entrySlideType,
            'content_item_id' => $entrySlideType === 'content_item' ? $rawId : null,
            'reference_id' => $entrySlideType === 'content_item' ? null : $rawId,
            'raw_id' => $rawId,
        ];
    }

    public function slideBelongsToMosque(Mosque $mosque, string $slideKey): bool
    {
        $parsed = $this->parseSlideKey($slideKey);
        if ($parsed === null) {
            return false;
        }

        $id = $parsed['raw_id'];

        return match ($parsed['prefix']) {
            'content' => ContentItem::query()->forMosque($mosque->id)->whereKey($id)->exists(),
            'friday' => FridaySchedule::query()->forMosque($mosque->id)->whereKey($id)->exists(),
            'finance_report' => FinanceReport::query()->forMosque($mosque->id)->whereKey($id)->exists(),
            'finance_balance' => $id === $mosque->id,
            'kultum' => KultumSlot::tryFrom($id) !== null,
            'donation' => DonationInstruction::query()->forMosque($mosque->id)->whereKey($id)->exists(),
            'ramadan_tarawih', 'ramadan_kuliah_subuh', 'ramadan_buka_bersama', 'ramadan_activities', 'ramadan_finance' => RamadanSeason::query()->forMosque($mosque->id)->whereKey($id)->exists(),
            'serambi_booking' => $id === $mosque->id,
            'qurban' => QurbanSeason::query()->forMosque($mosque->id)->whereKey($id)->exists(),
            'phbi' => PhbiEvent::query()->forMosque($mosque->id)->whereKey($id)->exists(),
            'gallery' => MediaAsset::query()->forMosque($mosque->id)->whereKey($id)->exists(),
            default => false,
        };
    }

    public function findEntryBySlideKey(Mosque $mosque, string $slideKey): ?PlaylistEntry
    {
        $parsed = $this->parseSlideKey($slideKey);
        if ($parsed === null) {
            return null;
        }

        if ($parsed['entry_slide_type'] === 'content_item') {
            return PlaylistEntry::query()
                ->forMosque($mosque->id)
                ->where('content_item_id', $parsed['content_item_id'])
                ->first();
        }

        return PlaylistEntry::query()
            ->forMosque($mosque->id)
            ->where('reference_id', $parsed['reference_id'])
            ->whereIn('slide_type', $this->compatibleEntryTypes($parsed['entry_slide_type']))
            ->first();
    }

    public function upsertEntryForSlide(
        Mosque $mosque,
        string $slideKey,
        User $actor,
        ?int $durationSeconds = null,
        ?bool $enabled = null,
        ?string $label = null,
    ): PlaylistEntry {
        $parsed = $this->parseSlideKey($slideKey);
        if ($parsed === null) {
            throw new \InvalidArgumentException('Kunci slide tidak valid.');
        }

        $existing = $this->findEntryBySlideKey($mosque, $slideKey);
        $defaultDuration = (int) (DisplaySetting::normalizeSettings($mosque->displaySetting?->settings ?? [])['default_slide_duration_seconds'] ?? 25);

        if ($existing !== null) {
            $updates = ['updated_by' => $actor->id];
            if ($durationSeconds !== null) {
                $updates['duration_seconds'] = max(15, min(90, $durationSeconds));
            }
            if ($enabled !== null) {
                $updates['enabled'] = $enabled;
            }
            if ($label !== null && $label !== '') {
                $updates['label'] = Str::limit($label, 160, '');
            }
            $existing->update($updates);

            return $existing;
        }

        $nextPos = ((int) PlaylistEntry::query()->forMosque($mosque->id)->max('position')) + 1;

        return PlaylistEntry::query()->create([
            'mosque_id' => $mosque->id,
            'content_item_id' => $parsed['content_item_id'],
            'slide_type' => $parsed['entry_slide_type'],
            'reference_id' => $parsed['reference_id'],
            'label' => Str::limit($label ?: $slideKey, 160, ''),
            'position' => $nextPos,
            'duration_seconds' => max(15, min(90, $durationSeconds ?? $defaultDuration)),
            'enabled' => $enabled ?? true,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    /**
     * @param  list<string>  $orderedSlideKeys
     * @param  array<string, int>  $durations
     * @param  array<string, bool>  $enabledMap
     * @param  array<string, string>  $labels
     */
    public function syncPlaylistOrder(
        Mosque $mosque,
        array $orderedSlideKeys,
        User $actor,
        array $durations = [],
        array $enabledMap = [],
        array $labels = [],
    ): void {
        $uniqueKeys = array_values(array_unique($orderedSlideKeys));

        DB::transaction(function () use ($mosque, $uniqueKeys, $actor, $durations, $enabledMap, $labels): void {
            $existingEntries = PlaylistEntry::query()
                ->forMosque($mosque->id)
                ->lockForUpdate()
                ->get();

            $byKey = [];
            foreach ($existingEntries as $entry) {
                $key = $this->canonicalKeyForEntry($entry);
                if ($key !== null && ! isset($byKey[$key])) {
                    $byKey[$key] = $entry;
                }
            }

            $baseTemp = max(10000, ((int) $existingEntries->max('position')) + 1000);
            foreach ($existingEntries as $idx => $entry) {
                $entry->update(['position' => $baseTemp + $idx]);
            }

            $defaultDuration = (int) (DisplaySetting::normalizeSettings($mosque->displaySetting?->settings ?? [])['default_slide_duration_seconds'] ?? 25);
            $position = 1;

            foreach ($uniqueKeys as $slideKey) {
                $parsed = $this->parseSlideKey($slideKey);
                if ($parsed === null) {
                    continue;
                }

                $entry = $byKey[$slideKey] ?? null;
                $duration = max(15, min(90, $durations[$slideKey] ?? $entry?->duration_seconds ?? $defaultDuration));
                $enabled = $enabledMap[$slideKey] ?? $entry?->enabled ?? true;
                $label = Str::limit($labels[$slideKey] ?? $entry?->label ?? $slideKey, 160, '');

                if ($entry !== null) {
                    $entry->update([
                        'position' => $position,
                        'duration_seconds' => $duration,
                        'enabled' => $enabled,
                        'label' => $label,
                        'updated_by' => $actor->id,
                    ]);
                    unset($byKey[$slideKey]);
                } else {
                    PlaylistEntry::query()->create([
                        'mosque_id' => $mosque->id,
                        'content_item_id' => $parsed['content_item_id'],
                        'slide_type' => $parsed['entry_slide_type'],
                        'reference_id' => $parsed['reference_id'],
                        'label' => $label,
                        'position' => $position,
                        'duration_seconds' => $duration,
                        'enabled' => $enabled,
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                    ]);
                }

                $position++;
            }

            // Preserve any unrendered historical entries at the end without violating unique position
            foreach ($byKey as $leftover) {
                $leftover->update([
                    'position' => $position,
                    'updated_by' => $actor->id,
                ]);
                $position++;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $displaySettings
     * @return array{
     *     types: list<array<string, mixed>>,
     *     slides: list<array<string, mixed>>,
     *     summary: array{total: int, active: int, hidden: int}
     * }
     */
    public function buildCatalog(Mosque $mosque, array $displaySettings, CarbonInterface $nowUtc, PlaylistResolver $resolver): array
    {
        $normalized = DisplaySetting::normalizeSettings($displaySettings);
        $enabledTypes = $normalized['enabled_slide_types'];
        $disabledKeys = $normalized['disabled_slide_keys'];
        $defaultDuration = (int) ($normalized['default_slide_duration_seconds'] ?? 25);

        $entries = PlaylistEntry::query()
            ->forMosque($mosque->id)
            ->orderBy('position')
            ->get();

        $entryByKey = [];
        foreach ($entries as $entry) {
            $key = $this->canonicalKeyForEntry($entry);
            if ($key !== null && ! isset($entryByKey[$key])) {
                $entryByKey[$key] = $entry;
                if (! $entry->enabled) {
                    $disabledKeys[] = $key;
                }
            }
        }
        $disabledKeys = array_values(array_unique($disabledKeys));

        $rawSlides = $resolver->discoverSlides($mosque, $normalized, $nowUtc);
        $editUrls = $this->resolveEditUrls($mosque, $rawSlides);

        $catalogSlides = [];
        $typeStats = [];
        foreach (DisplaySetting::SLIDE_TYPES as $type) {
            $typeStats[$type] = ['total' => 0, 'active' => 0, 'hidden' => 0];
        }

        $displayIndex = 1;
        $activeCount = 0;
        $hiddenCount = 0;

        foreach ($rawSlides as $slide) {
            $slideKey = (string) ($slide['slide_key'] ?? '');
            $slideType = (string) ($slide['type'] ?? 'announcement');
            if ($slideKey === '') {
                continue;
            }

            /** @var PlaylistEntry|null $entry */
            $entry = $entryByKey[$slideKey] ?? null;
            $typeEnabled = (bool) ($enabledTypes[$slideType] ?? true);
            $slideEnabled = ! in_array($slideKey, $disabledKeys, true);
            $isActiveOnTv = $typeEnabled && $slideEnabled;

            if (! isset($typeStats[$slideType])) {
                $typeStats[$slideType] = ['total' => 0, 'active' => 0, 'hidden' => 0];
            }
            $typeStats[$slideType]['total']++;

            if ($isActiveOnTv) {
                $typeStats[$slideType]['active']++;
                $activeCount++;
            } else {
                $typeStats[$slideType]['hidden']++;
                $hiddenCount++;
            }

            $catalogSlides[] = [
                'slide_key' => $slideKey,
                'type' => $slideType,
                'type_label' => __('masjid.slide_types.'.$slideType),
                'title' => (string) ($slide['title'] ?? ''),
                'subtitle' => $this->buildSlideSubtitle($slide),
                'severity' => $slide['severity'] ?? null,
                'position' => $displayIndex,
                'custom_position' => $entry?->position,
                'duration_seconds' => (int) ($entry?->duration_seconds ?? $slide['duration_seconds'] ?? $defaultDuration),
                'type_enabled' => $typeEnabled,
                'slide_enabled' => $slideEnabled,
                'is_active_on_tv' => $isActiveOnTv,
                'has_custom_entry' => $entry !== null,
                'entry_id' => $entry?->id,
                'edit_url' => $editUrls[$slideKey] ?? null,
            ];

            $displayIndex++;
        }

        $typesList = [];
        foreach (DisplaySetting::SLIDE_TYPES as $type) {
            $typesList[] = [
                'type' => $type,
                'label' => __('masjid.slide_types.'.$type),
                'description' => __('masjid.slide_type_descriptions.'.$type),
                'enabled' => (bool) ($enabledTypes[$type] ?? true),
                'total_count' => $typeStats[$type]['total'],
                'active_count' => $typeStats[$type]['active'],
                'hidden_count' => $typeStats[$type]['hidden'],
            ];
        }

        return [
            'types' => $typesList,
            'slides' => $catalogSlides,
            'summary' => [
                'total' => count($catalogSlides),
                'active' => $activeCount,
                'hidden' => $hiddenCount,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function compatibleEntryTypes(string $entrySlideType): array
    {
        return match ($entrySlideType) {
            'kultum_schedule' => ['kultum_schedule', 'kultum_malam_ahad', 'kultum_jumat_pagi'],
            'ramadan_activities' => ['ramadan_activities', 'ramadan_activity'],
            'phbi' => ['phbi', 'phbi_countdown'],
            default => [$entrySlideType],
        };
    }

    /**
     * @param  array<string, mixed>  $slide
     */
    private function buildSlideSubtitle(array $slide): string
    {
        $d = is_array($slide['data'] ?? null) ? $slide['data'] : [];

        return match ($slide['type'] ?? '') {
            'event' => trim(implode(' · ', array_filter([$d['starts_at_local'] ?? null, $d['speaker_name'] ?? null, $d['venue'] ?? null]))),
            'announcement', 'lelayu' => Str::limit(strip_tags((string) ($d['body'] ?? '')), 90),
            'education' => trim(implode(' — ', array_filter([$d['source_name'] ?? null, $d['reference'] ?? null]))),
            'friday_schedule' => trim(implode(' · ', array_filter([$d['friday_date'] ?? null, isset($d['khatib_name']) ? 'Imam & Khatib: '.$d['khatib_name'] : null, isset($d['muadzin_name']) ? 'Muadzin: '.$d['muadzin_name'] : null]))),
            'finance_summary' => trim(implode(' · ', array_filter([$d['period_label'] ?? null, '5 transaksi terbaru']))),
            'finance_balance' => trim(implode(' · ', array_filter([
                $d['primary']['period_label'] ?? null,
                isset($d['primary']['formatted_closing_balance']) ? 'Saldo Akhir: '.$d['primary']['formatted_closing_balance'] : null,
            ]))),
            'kultum_malam_ahad', 'kultum_jumat_pagi' => count($d['schedules'] ?? []).' jadwal penceramah · '.($d['time_label'] ?? ''),
            'donation_instruction' => trim(implode(' · ', array_filter([$d['recipient_name'] ?? null, $d['bank_name'] ?? 'QRIS']))),
            'ramadan_tarawih' => count($d['entries'] ?? []).' malam tersisa · Ramadhan '.($d['hijri_year'] ?? '').' H ('.($d['duration_days'] ?? 30).' hari)',
            'ramadan_kuliah_subuh' => count($d['entries'] ?? []).' hari tersisa · Penceramah & MC Subuh',
            'ramadan_buka_bersama' => count($d['entries'] ?? []).' Jumat tersisa · Buka Bersama & MC',
            'ramadan_activity' => count($d['activities'] ?? []).' jadwal kegiatan',
            'ramadan_finance' => count($d['categories'] ?? []).' kategori penerimaan',
            'serambi_booking' => count($d['bookings'] ?? []).' jadwal pemakaian serambi aktif/mendatang',
            'qurban' => ($d['received_cows'] ?? 0).' sapi diterima',
            'phbi_countdown' => trim(implode(' · ', array_filter([$d['event_date'] ?? null, $d['hijri_reference'] ?? null]))),
            'gallery' => __('masjid.media_kinds.'.($d['kind'] ?? 'image')),
            default => '',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $slides
     * @return array<string, string>
     */
    private function resolveEditUrls(Mosque $mosque, array $slides): array
    {
        $contentIds = [];
        foreach ($slides as $slide) {
            $parsed = $this->parseSlideKey((string) ($slide['slide_key'] ?? ''));
            if ($parsed !== null && $parsed['prefix'] === 'content') {
                $contentIds[] = $parsed['raw_id'];
            }
        }

        $contentMap = [];
        if ($contentIds !== []) {
            $items = ContentItem::query()
                ->forMosque($mosque->id)
                ->whereIn('id', array_values(array_unique($contentIds)))
                ->with(['event:id,content_item_id', 'announcement:id,content_item_id', 'educationItem:id,content_item_id'])
                ->get();

            foreach ($items as $item) {
                if ($item->event !== null) {
                    $contentMap['content:'.$item->id] = route('admin.events.edit', $item->event);
                } elseif ($item->announcement !== null) {
                    $contentMap['content:'.$item->id] = route('admin.announcements.edit', $item->announcement);
                } elseif ($item->educationItem !== null) {
                    $contentMap['content:'.$item->id] = route('admin.education.edit', $item->educationItem);
                }
            }
        }

        foreach ($slides as $slide) {
            $key = (string) ($slide['slide_key'] ?? '');
            if (isset($contentMap[$key])) {
                continue;
            }
            $parsed = $this->parseSlideKey($key);
            if ($parsed === null) {
                continue;
            }

            $contentMap[$key] = match ($parsed['prefix']) {
                'friday' => route('admin.friday-schedules.edit', $parsed['raw_id']),
                'finance_report' => route('admin.finance.reports.index'),
                'finance_balance' => route('admin.finance.annual-summaries.index'),
                'kultum' => route('admin.kultum-schedules.index', ['slot' => $parsed['raw_id']]),
                'donation' => route('admin.finance.donation-instructions.index'),
                'ramadan_tarawih' => route('admin.ramadan.index', ['tab' => 'tarawih']),
                'ramadan_kuliah_subuh' => route('admin.ramadan.index', ['tab' => 'kuliah_subuh']),
                'ramadan_buka_bersama' => route('admin.ramadan.index', ['tab' => 'buka_bersama']),
                'ramadan_activities' => route('admin.ramadan.index', ['tab' => 'lainnya']),
                'ramadan_finance' => route('admin.ramadan.finance'),
                'serambi_booking' => route('admin.serambi-bookings.index'),
                'qurban' => route('admin.qurban.index'),
                'phbi' => route('admin.phbi-events.index'),
                'gallery' => route('admin.media.index'),
                default => '',
            };
        }

        return array_filter($contentMap, static fn (string $url): bool => $url !== '');
    }
}
