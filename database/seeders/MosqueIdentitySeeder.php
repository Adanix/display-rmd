<?php

namespace Database\Seeders;

use App\Models\Mosque;
use App\Models\PrayerRule;
use Illuminate\Database\Seeder;

/**
 * Canonical mosque identity for a fresh/CI environment.
 *
 * Source: production-ish local MySQL row for slug `masjid-ad-dawah-pepe-tegal`.
 * Update this class when mosque identity changes in the admin panel; then run
 * `php artisan db:seed --force`. Idempotent: updates by slug, never inserts a
 * duplicate, and never touches finance/ledger data.
 */
class MosqueIdentitySeeder extends Seeder
{
    public function run(): void
    {
        $data = $this->identity();

        $mosque = Mosque::query()->firstOrCreate(
            ['slug' => $data['slug']],
            [
                'name' => $data['name'],
                'short_address' => $data['short_address'],
                'full_address' => $data['full_address'],
                'contact_phone' => $data['contact_phone'],
                'show_contact_on_tv' => $data['show_contact_on_tv'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'timezone' => $data['timezone'],
                'default_language' => $data['default_language'],
                'display_language' => $data['display_language'],
                'calendar_policy' => $data['calendar_policy'],
                'is_active' => $data['is_active'],
            ]
        );

        PrayerRule::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            array_merge(PrayerRule::defaultAttributes(), [
                'timezone' => $mosque->timezone,
                'latitude' => $mosque->latitude ?? config('masjid.khgt.default_latitude'),
                'longitude' => $mosque->longitude ?? config('masjid.khgt.default_longitude'),
                'hijri_rollover_policy' => 'after_maghrib',
            ])
        );

        $this->command?->info("Mosque identity ready: {$mosque->name} ({$mosque->id})");
    }

    /**
     * @return array<string, mixed>
     */
    private function identity(): array
    {
        return [
            'slug' => 'masjid-ad-dawah-pepe-tegal',
            'name' => "Masjid Ad-Da'wah Pepe Tegal",
            'short_address' => 'Pepe Tegal, Bogoran, Trirenggo, Bantul, DIY',
            'full_address' => 'Pepe Tegal, Bogoran, Kalurahan Trirenggo, Kapanewon Bantul, Kabupaten Bantul, Daerah Istimewa Yogyakarta 55714',
            'contact_phone' => '(0274) 374-812',
            'show_contact_on_tv' => true,
            'latitude' => -7.8887136,
            'longitude' => 110.3375875,
            'timezone' => 'Asia/Jakarta',
            'default_language' => 'id',
            'display_language' => 'id',
            'calendar_policy' => 'khgt',
            'is_active' => true,
        ];
    }
}
