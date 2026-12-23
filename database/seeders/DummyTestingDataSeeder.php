<?php

namespace Database\Seeders;

use App\Enums\AnnouncementCategory;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\EducationType;
use App\Enums\EventAudience;
use App\Enums\EventCategory;
use App\Enums\FinanceEntryType;
use App\Enums\KultumSlot;
use App\Enums\NoticeSeverity;
use App\Enums\QurbanCowStatus;
use App\Models\Announcement;
use App\Models\CalendarDay;
use App\Models\ContentItem;
use App\Models\DisplaySetting;
use App\Models\DonationInstruction;
use App\Models\EducationItem;
use App\Models\Event;
use App\Models\FinanceEntry;
use App\Models\FinanceReport;
use App\Models\FridaySchedule;
use App\Models\FundAccount;
use App\Models\KultumSchedule;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PhbiEvent;
use App\Models\PrayerRule;
use App\Models\PrayerSchedule;
use App\Models\QurbanCow;
use App\Models\QurbanSeason;
use App\Models\RamadanSeason;
use App\Models\Role;
use App\Models\RunningText;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceLedgerService;
use App\Services\Finance\FinanceReportService;
use App\Services\Media\MediaProcessingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DummyTestingDataSeeder extends Seeder
{
    public function __construct(
        private readonly MediaProcessingService $mediaService,
        private readonly FinanceLedgerService $ledgerService,
        private readonly FinanceReportService $reportService,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DummyTestingDataSeeder dilarang dijalankan di environment production.');
        }

        $this->call(RbacSeeder::class);

        $tz = 'Asia/Jakarta';
        $nowUtc = CarbonImmutable::now('UTC');
        $todayLocal = $nowUtc->setTimezone($tz)->startOfDay();

        // 1. Mosque Profile
        $mosque = Mosque::query()->updateOrCreate(
            ['slug' => 'masjid-al-ikhlas-karangkajen'],
            [
                'name' => 'Masjid Al-Ikhlas Karangkajen',
                'short_address' => 'Jl. Karangkajen MG III No. 47, Mergangsan, Yogyakarta',
                'full_address' => 'Jl. Karangkajen MG III No. 47, Brontokusuman, Mergangsan, Kota Yogyakarta, DIY 55153',
                'contact_phone' => '(0274) 374-812',
                'show_contact_on_tv' => true,
                'latitude' => (float) config('masjid.khgt.default_latitude', -7.88871),
                'longitude' => (float) config('masjid.khgt.default_longitude', 110.33758),
                'timezone' => $tz,
                'default_language' => 'id',
                'display_language' => 'id',
                'is_active' => true,
            ]
        );

        // 2. Display Settings & Prayer Rules (Core 6 slides enabled by default)
        $displaySettings = DisplaySetting::defaultSettings();
        $displaySettings['show_ticker'] = true;
        $displaySettings['qris_pin_enabled'] = false;
        $displaySettings['friday_show_next_week'] = false;
        $displaySettings['default_slide_duration_seconds'] = 20;
        $displaySettings['ticker_speed_px_per_sec'] = 55;
        $displaySettings['ticker_pause_seconds'] = 2;
        $displaySettings['ticker_separator'] = '•';
        $displaySettings['ticker_font_scale'] = 'normal';
        $displaySettings['hide_cursor_kiosk'] = true;
        foreach (DisplaySetting::SLIDE_TYPES as $type) {
            $displaySettings['enabled_slide_types'][$type] = in_array($type, DisplaySetting::CORE_SLIDE_TYPES, true);
        }

        DisplaySetting::query()->updateOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => $displaySettings]
        );

        PrayerRule::query()->updateOrCreate(
            ['mosque_id' => $mosque->id],
            array_merge(PrayerRule::defaultAttributes(), [
                'timezone' => $tz,
                'source' => 'khgt',
                'location_name' => config('masjid.khgt.default_location_name'),
                'latitude' => $mosque->latitude,
                'longitude' => $mosque->longitude,
            ])
        );

        // 3. Testing Accounts (non-production, password >= 12 chars)
        $users = $this->seedTestingUsers($mosque);
        $superAdmin = $users['super_admin'];
        $takmir = $users['admin_takmir'];
        $treasurer = $users['treasurer'];
        $editor = $users['content_editor'];

        // 4. Default Fund Accounts (with development target)
        app(DefaultFundAccountSeeder::class)->seedForMosque($mosque, $superAdmin->id);

        FundAccount::query()
            ->forMosque($mosque->id)
            ->where('code', 'KAS-PEMB')
            ->update([
                'target_amount' => '250000000.00',
                'show_on_tv' => true,
            ]);

        // 5. Relevant Bespoke Media Assets (logo, mosque photos, non-scannable test QRIS)
        $assets = $this->seedMediaAssets($mosque, $superAdmin);
        if ($assets['logo'] !== null) {
            $mosque->update(['logo_media_id' => $assets['logo']->id]);
        }

        // 6. Prayer Schedules (30 days starting today) & Hijri Calendar
        $this->seedPrayerSchedulesAndCalendar($mosque, $todayLocal, $tz, $superAdmin);

        // 7. Friday Schedules (4 upcoming Fridays) & Kultum Schedules (Malam Ahad & Jumat Pagi)
        $this->seedFridaySchedules($mosque, $todayLocal, $tz, $assets['jumat'], $takmir);
        $this->seedKultumSchedules($mosque, $todayLocal, $takmir);

        // 8. Events (4 published + 1 draft), Announcements (3 published), Education (4 reviewed), Running Texts (4)
        $this->seedEvents($mosque, $todayLocal, $tz, $assets, $editor, $takmir);
        $this->seedAnnouncements($mosque, $nowUtc, $assets, $editor, $takmir);
        $this->seedEducationItems($mosque, $takmir);
        $this->seedRunningTexts($mosque, $nowUtc, $takmir);

        // 9. Finance Ledger Entries, Published Monthly Report & Approved Donation Instruction
        $this->seedFinanceAndDonations($mosque, $todayLocal, $tz, $treasurer, $superAdmin, $assets['qris']);

        // 10. Seasonal Programs: PHBI, Qurban 1448 H (published), Ramadan 1448 H (draft)
        $this->seedSeasonalPrograms($mosque, $todayLocal, $tz, $takmir);

        // 11. Publish Initial Snapshot so `/` immediately renders full display
        $this->snapshotService->publish($mosque, $superAdmin);
    }

    /**
     * @return array<string, User>
     */
    private function seedTestingUsers(Mosque $mosque): array
    {
        $definitions = [
            'super_admin' => [
                'name' => 'H. Ahmad Fauzi (Super Admin)',
                'email' => 'admin@masjid-alikhlas.test',
                'password' => 'MasjidTesting#2026',
            ],
            'admin_takmir' => [
                'name' => 'Budi Santoso (Takmir)',
                'email' => 'takmir@masjid-alikhlas.test',
                'password' => 'TakmirTesting#2026',
            ],
            'treasurer' => [
                'name' => 'H. Hendra Gunawan (Bendahara)',
                'email' => 'bendahara@masjid-alikhlas.test',
                'password' => 'BendaharaTest#2026',
            ],
            'content_editor' => [
                'name' => 'Siti Aminah (Editor Konten)',
                'email' => 'editor@masjid-alikhlas.test',
                'password' => 'EditorTesting#2026',
            ],
        ];

        $result = [];

        foreach ($definitions as $roleKey => $data) {
            $user = User::query()->updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make($data['password']),
                    'email_verified_at' => now(),
                    'is_active' => true,
                    'locale' => 'id',
                ]
            );

            $role = Role::query()->where('slug', $roleKey)->firstOrFail();

            $user->roles()->syncWithoutDetaching([
                $role->id => ['mosque_id' => $mosque->id],
            ]);

            $result[$roleKey] = $user;
        }

        return $result;
    }

    /**
     * @return array<string, MediaAsset|null>
     */
    private function seedMediaAssets(Mosque $mosque, User $actor): array
    {
        $assetDir = database_path('seeders/assets');

        $specs = [
            'logo' => [
                'file' => 'logo-masjid-alikhlas.png',
                'title' => 'Logo Masjid Al-Ikhlas Karangkajen',
                'kind' => 'logo',
                'crop' => 'contain',
                'gallery' => false,
            ],
            'jumat' => [
                'file' => 'poster-jumat-berkah.jpg',
                'title' => 'Poster 16:9 — Agenda Jumat Berkah & Kajian',
                'kind' => 'image',
                'crop' => 'contain',
                'gallery' => true,
            ],
            'muslimah' => [
                'file' => 'poster-kajian-muslimah.jpg',
                'title' => 'Poster 16:9 — Kajian Muslimah Pekanan',
                'kind' => 'image',
                'crop' => 'contain',
                'gallery' => false,
            ],
            'hall' => [
                'file' => 'galeri-ruang-sholat-utama.jpg',
                'title' => 'Poster 16:9 — Ruang Sholat Utama Masjid',
                'kind' => 'image',
                'crop' => 'contain',
                'gallery' => true,
            ],
            'serambi' => [
                'file' => 'galeri-serambi-masjid.jpg',
                'title' => 'Poster 16:9 — Serambi & Area Wudhu Masjid',
                'kind' => 'image',
                'crop' => 'contain',
                'gallery' => false,
            ],
            'qris' => [
                'file' => 'qris-contoh-testing.png',
                'title' => 'Contoh QRIS Infak (Data Testing Non-Aktif)',
                'kind' => 'qris',
                'crop' => 'contain',
                'gallery' => false,
            ],
        ];

        $loaded = [];

        foreach ($specs as $key => $spec) {
            $existing = MediaAsset::query()
                ->forMosque($mosque->id)
                ->where('title', $spec['title'])
                ->first();

            if ($existing !== null) {
                $loaded[$key] = $existing;

                continue;
            }

            $fullPath = $assetDir.DIRECTORY_SEPARATOR.$spec['file'];
            if (! is_file($fullPath)) {
                $loaded[$key] = null;

                continue;
            }

            $mime = pathinfo($fullPath, PATHINFO_EXTENSION) === 'png' ? 'image/png' : 'image/jpeg';
            $uploaded = new UploadedFile($fullPath, $spec['file'], $mime, null, true);

            $loaded[$key] = $this->mediaService->upload(
                mosque: $mosque,
                file: $uploaded,
                title: $spec['title'],
                kind: $spec['kind'],
                actor: $actor,
                cropMode: $spec['crop'],
                showInGallery: $spec['gallery'],
            );
        }

        return $loaded;
    }

    private function seedPrayerSchedulesAndCalendar(
        Mosque $mosque,
        CarbonImmutable $todayLocal,
        string $tz,
        User $verifier
    ): void {
        // Baseline Yogyakarta KHGT schedule times (aligned with real API fixture)
        $baseTimes = [
            'imsak' => '03:53',
            'subuh' => '04:03',
            'syuruq' => '05:16',
            'dhuha' => '05:43',
            'dzuhur' => '11:37',
            'ashar' => '15:05',
            'maghrib' => '17:56',
            'isya' => '19:11',
        ];

        for ($dayOffset = 0; $dayOffset < 30; $dayOffset++) {
            $localDay = $todayLocal->addDays($dayOffset);
            $dateStr = $localDay->format('Y-m-d');
            $shift = (int) floor($dayOffset / 7);

            $times = [];
            foreach ($baseTimes as $name => $hhmm) {
                $dt = CarbonImmutable::parse("{$dateStr} {$hhmm}:00", $tz)->addMinutes($shift);
                $times[$name] = $dt->format('H:i');
            }

            $utc = fn (string $hhmm): CarbonImmutable => CarbonImmutable::parse("{$dateStr} {$hhmm}:00", $tz)->utc();

            PrayerSchedule::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'local_date' => $dateStr,
                    'source_version' => 1,
                ],
                [
                    'timezone' => $tz,
                    'source' => 'khgt',
                    'source_reference' => 'KHGT-YOG-DUMMY-SEED',
                    'imsak_time' => $times['imsak'],
                    'subuh_time' => $times['subuh'],
                    'syuruq_time' => $times['syuruq'],
                    'dhuha_time' => $times['dhuha'],
                    'dzuhur_time' => $times['dzuhur'],
                    'ashar_time' => $times['ashar'],
                    'maghrib_time' => $times['maghrib'],
                    'isya_time' => $times['isya'],
                    'subuh_at_utc' => $utc($times['subuh']),
                    'dzuhur_at_utc' => $utc($times['dzuhur']),
                    'ashar_at_utc' => $utc($times['ashar']),
                    'maghrib_at_utc' => $utc($times['maghrib']),
                    'isya_at_utc' => $utc($times['isya']),
                    'derived_fields' => ['imsak_offset' => -10, 'dhuha_offset' => 27],
                    'verification_status' => 'verified',
                    'raw_payload' => ['source' => 'dummy_testing_fixture', 'tanggal' => $dateStr, 'jadwal' => $times],
                    'checksum' => hash('sha256', $mosque->id.'|'.$dateStr.'|'.json_encode($times)),
                    'fetched_at' => now()->utc(),
                    'verified_at' => now()->utc(),
                    'verified_by' => $verifier->id,
                    'is_manual_override' => false,
                    'is_current' => true,
                ]
            );

            $hijriDay = (($dayOffset + 9) % 29) + 1;
            $hijriMonth = ($dayOffset + 9) >= 30 ? 7 : 6;
            $hijriMonthName = $hijriMonth === 6 ? 'Jumadil Akhir' : 'Rajab';

            CalendarDay::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'gregorian_date' => $dateStr,
                ],
                [
                    'hijri_date' => sprintf('%d %s 1448 H', $hijriDay, $hijriMonthName),
                    'hijri_day' => $hijriDay,
                    'hijri_month' => $hijriMonth,
                    'hijri_month_name' => $hijriMonthName,
                    'hijri_year' => 1448,
                    'source' => 'khgt',
                    'source_payload' => ['source' => 'dummy_testing_fixture'],
                    'verified_at' => now()->utc(),
                ]
            );
        }
    }

    private function seedFridaySchedules(
        Mosque $mosque,
        CarbonImmutable $todayLocal,
        string $tz,
        ?MediaAsset $poster,
        User $actor
    ): void {
        $thisFriday = $todayLocal->dayOfWeekIso === 5 ? $todayLocal : $todayLocal->next(CarbonImmutable::FRIDAY);

        $rows = [
            [
                'date' => $thisFriday,
                'khatib_name' => 'Ust. Dr. H. Salman Al-Farisi, M.Ag.',
                'muadzin_name' => 'Sdr. Farhan Hakim',
                'notes' => 'Shaf depan diutamakan bagi jamaah yang hadir lebih awal.',
            ],
            [
                'date' => $thisFriday->addWeeks(1),
                'khatib_name' => 'Ust. H. Taufiqurrahman, M.Si.',
                'muadzin_name' => 'Sdr. Dimas Nugroho',
                'notes' => null,
            ],
            [
                'date' => $thisFriday->addWeeks(2),
                'khatib_name' => 'Ust. Muhammad Ridwan, Lc.',
                'muadzin_name' => 'Sdr. Arif Hidayat',
                'notes' => null,
            ],
            [
                'date' => $thisFriday->addWeeks(3),
                'khatib_name' => 'Ust. H. Ahmad Munir, S.Ag.',
                'muadzin_name' => 'Sdr. Rizky Pratama',
                'notes' => null,
            ],
        ];

        foreach ($rows as $row) {
            $dateStr = $row['date']->format('Y-m-d');
            FridaySchedule::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'friday_date' => $dateStr,
                ],
                [
                    'imam_name' => $row['khatib_name'],
                    'khatib_name' => $row['khatib_name'],
                    'muadzin_name' => $row['muadzin_name'],
                    'bilal_name' => null,
                    'khutbah_theme' => null,
                    'notes' => $row['notes'],
                    'khutbah_starts_at' => null,
                    'prayer_starts_at' => null,
                    'status' => 'published',
                    'poster_media_id' => $poster?->id,
                    'published_at' => now()->utc(),
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]
            );
        }
    }

    private function seedKultumSchedules(Mosque $mosque, CarbonImmutable $todayLocal, User $actor): void
    {
        $nextSaturday = $todayLocal->dayOfWeekIso === 6 ? $todayLocal : $todayLocal->next(CarbonImmutable::SATURDAY);
        $nextFriday = $todayLocal->dayOfWeekIso === 5 ? $todayLocal : $todayLocal->next(CarbonImmutable::FRIDAY);

        $malamAhadSpeakers = [
            ['speaker' => 'Ust. H. Ahmad Zaki, Lc., M.A.', 'topic' => 'Adab Bertetangga dalam Islam'],
            ['speaker' => 'Ust. Dr. H. Salman Al-Farisi, M.Ag.', 'topic' => 'Tadabbur Surat Al-Mulk'],
            ['speaker' => 'Ust. Muhammad Ridwan, Lc.', 'topic' => 'Keutamaan Sholat Berjamaah di Masjid'],
            ['speaker' => 'Ust. H. Bambang Supriyanto, S.Pd.I.', 'topic' => 'Menjaga Lisan dan Hati di Era Digital'],
            ['speaker' => 'Ust. H. Taufiqurrahman, M.Si.', 'topic' => 'Kiat Mendidik Keluarga Sakinah'],
        ];

        foreach ($malamAhadSpeakers as $idx => $row) {
            KultumSchedule::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'slot' => KultumSlot::MalamAhad->value,
                    'schedule_date' => $nextSaturday->addWeeks($idx)->format('Y-m-d'),
                ],
                [
                    'speaker_name' => $row['speaker'],
                    'topic' => $row['topic'],
                    'status' => 'published',
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]
            );
        }

        $jumatPagiSpeakers = [
            ['speaker' => 'Ust. Abdullah Syukri, S.Pd.I.', 'topic' => 'Keberkahan Waktu Pagi & Dzikir Subuh'],
            ['speaker' => 'Ust. H. Suryadi, M.Pd.I.', 'topic' => 'Fiqih Sedekah & Infak Produktif'],
            ['speaker' => 'Ust. Fajar Ramadhan, Lc.', 'topic' => 'Tafsir Ayat-Ayat Kesabaran'],
            ['speaker' => 'Ust. H. Muhsin Al-Hafidz', 'topic' => 'Memakmurkan Masjid & Silaturahmi Jamaah'],
            ['speaker' => 'Ust. Drs. H. Rahmat Hidayat', 'topic' => 'Persiapan Hati Menyambut Bulan Ramadhan'],
        ];

        foreach ($jumatPagiSpeakers as $idx => $row) {
            KultumSchedule::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'slot' => KultumSlot::JumatPagi->value,
                    'schedule_date' => $nextFriday->addWeeks($idx)->format('Y-m-d'),
                ],
                [
                    'speaker_name' => $row['speaker'],
                    'topic' => $row['topic'],
                    'status' => 'published',
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]
            );
        }
    }

    /**
     * @param  array<string, MediaAsset|null>  $assets
     */
    private function seedEvents(
        Mosque $mosque,
        CarbonImmutable $todayLocal,
        string $tz,
        array $assets,
        User $editor,
        User $publisher
    ): void {
        $items = [
            [
                'title' => 'Kajian Ahad Pagi: Tafsir Surat Al-Hujurat',
                'body' => 'Kajian rutin pekanan membahas adab bermasyarakat, larangan berprasangka buruk, dan menjaga ukhuwah islamiyah. Tersedia sarapan pagi sederhana untuk jamaah.',
                'category' => EventCategory::Kajian,
                'audience' => EventAudience::Umum,
                'speaker_name' => 'Ust. Dr. H. Salman Al-Farisi, M.Ag.',
                'theme' => 'Membangun Akhlak Sosial dalam Keluarga dan Tetangga',
                'book_title' => 'Tafsir Al-Misbah (Juz 26)',
                'start' => $todayLocal->addDays(2)->setTime(6, 0),
                'end' => $todayLocal->addDays(2)->setTime(7, 30),
                'venue' => 'Ruang Sholat Utama Masjid Al-Ikhlas',
                'poster' => $assets['hall'],
                'status' => ContentStatus::Published,
            ],
            [
                'title' => 'Kajian Muslimah: Menata Hati di Tengah Kesibukan Rumah Tangga',
                'body' => 'Kajian khusus ibu-ibu dan remaja putri membahas manajemen waktu ibadah, ketenangan batin, serta teladan sahabiyah dalam mendidik generasi shalih.',
                'category' => EventCategory::Kajian,
                'audience' => EventAudience::Muslimah,
                'speaker_name' => 'Ustadzah Hj. Fatimah Az-Zahra, M.Pd.',
                'theme' => 'Ketenangan Hati dan Pendidikan Anak Berbasis Teladan',
                'book_title' => 'Fiqih Tarbiyah Islamiyah',
                'start' => $todayLocal->addDays(4)->setTime(9, 0),
                'end' => $todayLocal->addDays(4)->setTime(11, 0),
                'venue' => 'Serambi Timur Masjid Al-Ikhlas',
                'poster' => $assets['muslimah'],
                'status' => ContentStatus::Published,
            ],
            [
                'title' => 'Tahsin Al-Qur\'an Ba\'da Maghrib',
                'body' => 'Kelas perbaikan bacaan Al-Qur\'an meliputi makharijul huruf, sifatul huruf, dan hukum tajwid dasar. Terbuka bagi pemula maupun lanjutan.',
                'category' => EventCategory::Tahsin,
                'audience' => EventAudience::Umum,
                'speaker_name' => 'Ust. Muhammad Ridwan, Lc.',
                'theme' => 'Memperbaiki Makhraj dan Tajwid Juz 30',
                'book_title' => 'Panduan Praktis Ilmu Tajwid',
                'start' => $todayLocal->addDays(1)->setTime(18, 20),
                'end' => $todayLocal->addDays(1)->setTime(19, 5),
                'venue' => 'Ruang Sholat Utama (Area Tengah)',
                'poster' => $assets['serambi'],
                'status' => ContentStatus::Published,
            ],
            [
                'title' => 'Kerja Bakti & Bakti Sosial Lingkungan Karangkajen',
                'body' => 'Kegiatan bersih-bersih serambi, tempat wudhu, dan saluran air sekitar masjid dilanjutkan pembagian paket sembako untuk warga lansia sekitar.',
                'category' => EventCategory::Social,
                'audience' => EventAudience::Umum,
                'speaker_name' => 'Sie Sosial & Pemuda Takmir',
                'theme' => 'Masjid Bersih, Nyaman, dan Bermanfaat bagi Warga',
                'book_title' => null,
                'start' => $todayLocal->addDays(6)->setTime(7, 0),
                'end' => $todayLocal->addDays(6)->setTime(10, 0),
                'venue' => 'Halaman & Serambi Masjid Al-Ikhlas',
                'poster' => $assets['jumat'],
                'status' => ContentStatus::Published,
            ],
            [
                'title' => 'Rapat Koordinasi Panitia Ramadhan 1448 H (Draft)',
                'body' => 'Draft agenda koordinasi penyusunan jadwal kajian Ramadhan dan kesiapan fasilitas ibadah. Belum dipublikasikan ke layar TV.',
                'category' => EventCategory::Meeting,
                'audience' => EventAudience::Pengurus,
                'speaker_name' => 'Ketua Takmir Masjid',
                'theme' => 'Persiapan Sarana & Program Ramadhan',
                'book_title' => null,
                'start' => $todayLocal->addDays(10)->setTime(20, 0),
                'end' => $todayLocal->addDays(10)->setTime(21, 30),
                'venue' => 'Ruang Rapat Takmir Lantai 2',
                'poster' => null,
                'status' => ContentStatus::Draft,
            ],
        ];

        foreach ($items as $item) {
            $slug = Str::slug($item['title']);

            $contentItem = ContentItem::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'type' => ContentType::Event->value,
                    'title' => $item['title'],
                ],
                [
                    'body' => $item['body'],
                    'language' => 'id',
                    'status' => $item['status'],
                    'starts_at' => $item['start']->subDays(14)->utc(),
                    'ends_at' => $item['end']->utc(),
                    'priority' => $item['status'] === ContentStatus::Published ? 20 : 1,
                    'created_by' => $editor->id,
                    'published_by' => $item['status'] === ContentStatus::Published ? $publisher->id : null,
                    'published_at' => $item['status'] === ContentStatus::Published ? now()->utc() : null,
                ]
            );

            Event::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'content_item_id' => $contentItem->id,
                ],
                [
                    'slug' => $slug,
                    'category' => $item['category'],
                    'speaker_name' => $item['speaker_name'],
                    'theme' => $item['theme'],
                    'book_title' => $item['book_title'],
                    'audience' => $item['audience'],
                    'starts_at' => $item['start']->utc(),
                    'ends_at' => $item['end']->utc(),
                    'venue' => $item['venue'],
                    'poster_media_id' => $item['poster']?->id,
                ]
            );
        }
    }

    /**
     * @param  array<string, MediaAsset|null>  $assets
     */
    private function seedAnnouncements(
        Mosque $mosque,
        CarbonImmutable $nowUtc,
        array $assets,
        User $editor,
        User $publisher
    ): void {
        $items = [
            [
                'title' => 'Penataan Area Parkir Sepeda Motor & Mobil',
                'body' => 'Mohon jamaah memarkir kendaraan secara rapi mengikuti arah panah petugas agar akses jalan warga tetap lancar dan tidak menghalangi pintu keluar darurat.',
                'category' => AnnouncementCategory::Parking,
                'severity' => NoticeSeverity::Standard,
                'hours' => 72,
                'contact_confirmed' => false,
                'contact_info' => null,
                'poster' => $assets['serambi'],
            ],
            [
                'title' => 'Layanan Ambulance & Pemulasaraan Jenazah Masjid',
                'body' => 'Masjid Al-Ikhlas Karangkajen menyediakan layanan mobil ambulance gratis dan tim pemulasaraan jenazah bagi jamaah serta warga sekitar 24 jam.',
                'category' => AnnouncementCategory::PublicService,
                'severity' => NoticeSeverity::Standard,
                'hours' => 720,
                'contact_confirmed' => true,
                'contact_info' => 'Sekretariat Takmir: (0274) 374-812',
                'poster' => null,
            ],
            [
                'title' => 'Barang Tertinggal di Area Tempat Wudhu',
                'body' => 'Ditemukan satu buah jam tangan analog warna perak dan kacamata baca di area wudhu putra. Pemilik dapat mengambil di sekretariat takmir setelah sholat berjamaah.',
                'category' => AnnouncementCategory::LostAndFound,
                'severity' => NoticeSeverity::Standard,
                'hours' => 168,
                'contact_confirmed' => true,
                'contact_info' => 'Konfirmasi Petugas Piket Takmir',
                'poster' => null,
            ],
        ];

        foreach ($items as $item) {
            $contentItem = ContentItem::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'type' => ContentType::Announcement->value,
                    'title' => $item['title'],
                ],
                [
                    'body' => $item['body'],
                    'language' => 'id',
                    'status' => ContentStatus::Published,
                    'starts_at' => $nowUtc->subHour(),
                    'ends_at' => $nowUtc->addHours($item['hours']),
                    'priority' => 15,
                    'created_by' => $editor->id,
                    'published_by' => $publisher->id,
                    'published_at' => $nowUtc,
                ]
            );

            Announcement::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'content_item_id' => $contentItem->id,
                ],
                [
                    'category' => $item['category'],
                    'severity' => $item['severity'],
                    'show_on_reconnect' => false,
                    'poster_media_id' => $item['poster']?->id,
                    'public_contact_confirmed' => $item['contact_confirmed'],
                    'public_contact_info' => $item['contact_info'],
                ]
            );
        }
    }

    private function seedEducationItems(Mosque $mosque, User $reviewer): void
    {
        $items = [
            [
                'title' => 'Memakmurkan Masjid dengan Iman',
                'type' => EducationType::QuranVerse,
                'arabic' => 'إِنَّمَا يَعْمُرُ مَسَاجِدَ اللَّهِ مَنْ آمَنَ بِاللَّهِ وَالْيَوْمِ الْآخِرِ وَأَقَامَ الصَّلَاةَ وَآتَى الزَّكَاةَ وَلَمْ يَخْشَ إِلَّا اللَّهَ',
                'translation' => 'Sesungguhnya yang memakmurkan masjid-masjid Allah hanyalah orang-orang yang beriman kepada Allah dan hari akhir, serta tetap mendirikan sholat, menunaikan zakat, dan tidak takut (kepada siapa pun) selain kepada Allah.',
                'source_name' => 'Al-Qur\'an Al-Karim',
                'reference' => 'QS. At-Taubah: 18',
                'grade' => null,
                'context_note' => 'Mari kita jaga sholat berjamaah dan kebermanfaatan masjid untuk umat.',
            ],
            [
                'title' => 'Kewajiban Sholat dan Zakat',
                'type' => EducationType::QuranVerse,
                'arabic' => 'وَأَقِيمُوا الصَّلَاةَ وَآتُوا الزَّكَاةَ وَارْكَعُوا مَعَ الرَّاكِعِينَ',
                'translation' => 'Dan dirikanlah sholat, tunaikanlah zakat, dan rukuklah beserta orang-orang yang rukuk.',
                'source_name' => 'Al-Qur\'an Al-Karim',
                'reference' => 'QS. Al-Baqarah: 43',
                'grade' => null,
                'context_note' => 'Seruan menegakkan sholat secara berjamaah dan kepedulian sosial.',
            ],
            [
                'title' => 'Keutamaan Menuntut Ilmu',
                'type' => EducationType::Hadith,
                'arabic' => 'مَنْ سَلَكَ طَرِيقًا يَلْتَمِسُ فِيهِ عِلْمًا سَهَّلَ اللَّهُ لَهُ بِهِ طَرِيقًا إِلَى الْجَنَّةِ',
                'translation' => 'Barang siapa menempuh jalan untuk mencari ilmu, niscaya Allah akan memudahkan baginya jalan menuju surga.',
                'source_name' => 'Shahih Muslim',
                'reference' => 'HR. Muslim No. 2699',
                'grade' => 'Shahih',
                'context_note' => 'Hadirilah kajian rutin di masjid sebagai bekal ilmu dan amal.',
            ],
            [
                'title' => 'Keutamaan Sholat Berjamaah',
                'type' => EducationType::Hadith,
                'arabic' => 'صَلَاةُ الْجَمَاعَةِ تَفْضُلُ صَلَاةَ الْفَذِّ بِسَبْعٍ وَعِشْرِينَ دَرَجَةً',
                'translation' => 'Sholat berjamaah lebih utama dua puluh tujuh derajat dibandingkan sholat sendirian.',
                'source_name' => 'Shahih Al-Bukhari',
                'reference' => 'HR. Bukhari No. 645',
                'grade' => 'Shahih',
                'context_note' => 'Mohon luruskan dan rapatkan shaf saat sholat berjamaah dimulai.',
            ],
        ];

        foreach ($items as $item) {
            $contentItem = ContentItem::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'type' => ContentType::Education->value,
                    'title' => $item['title'],
                ],
                [
                    'body' => $item['translation'],
                    'language' => 'id',
                    'status' => ContentStatus::Published,
                    'priority' => 10,
                    'created_by' => $reviewer->id,
                    'published_by' => $reviewer->id,
                    'published_at' => now()->utc(),
                ]
            );

            EducationItem::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'content_item_id' => $contentItem->id,
                ],
                [
                    'education_type' => $item['type'],
                    'arabic_text' => $item['arabic'],
                    'translation' => $item['translation'],
                    'source_name' => $item['source_name'],
                    'reference' => $item['reference'],
                    'grade' => $item['grade'],
                    'context_note' => $item['context_note'],
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => now()->utc(),
                ]
            );
        }
    }

    private function seedRunningTexts(Mosque $mosque, CarbonImmutable $nowUtc, User $actor): void
    {
        $texts = [
            'Mohon luruskan dan rapatkan shaf sholat serta nonaktifkan atau senyapkan nada dering ponsel selama berada di ruang sholat.',
            'Kajian Ahad Pagi bersama Ust. Dr. H. Salman Al-Farisi dimulai pukul 06.00 WIB di Ruang Sholat Utama.',
            'Laporan transparansi keuangan kas masjid diperbarui secara berkala setelah verifikasi bendahara dan takmir.',
            'Jagalah kebersihan area tempat wudhu, rak sandal, dan serambi masjid. Buanglah sampah pada tempat yang tersedia.',
        ];

        foreach ($texts as $idx => $text) {
            RunningText::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'text' => $text,
                ],
                [
                    'priority' => 10 - $idx,
                    'position' => $idx + 1,
                    'enabled' => true,
                    'starts_at' => $nowUtc->subDay(),
                    'ends_at' => null,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]
            );
        }
    }

    private function seedFinanceAndDonations(
        Mosque $mosque,
        CarbonImmutable $todayLocal,
        string $tz,
        User $treasurer,
        User $superAdmin,
        ?MediaAsset $qrisAsset
    ): void {
        $ops = FundAccount::query()->forMosque($mosque->id)->where('code', 'KAS-OPS')->firstOrFail();
        $pemb = FundAccount::query()->forMosque($mosque->id)->where('code', 'KAS-PEMB')->firstOrFail();
        $sos = FundAccount::query()->forMosque($mosque->id)->where('code', 'KAS-SOS')->firstOrFail();
        $jumat = FundAccount::query()->forMosque($mosque->id)->where('code', 'INFAK-JUMAT')->firstOrFail();

        $periodStart = $todayLocal->startOfMonth();
        $periodEnd = $todayLocal->endOfMonth();

        $entries = [
            ['key' => 'seed-ops-open', 'acc' => $ops, 'type' => FinanceEntryType::OpeningBalance, 'amount' => '18500000.00', 'days_ago' => 20, 'desc' => 'Saldo awal Kas Operasional periode berjalan', 'post' => true],
            ['key' => 'seed-pemb-open', 'acc' => $pemb, 'type' => FinanceEntryType::OpeningBalance, 'amount' => '32400000.00', 'days_ago' => 20, 'desc' => 'Saldo awal Kas Pembangunan Masjid', 'post' => true],
            ['key' => 'seed-sos-open', 'acc' => $sos, 'type' => FinanceEntryType::OpeningBalance, 'amount' => '9750000.00', 'days_ago' => 20, 'desc' => 'Saldo awal Kas Sosial & Santunan', 'post' => true],
            // 7 posted Income entries (TV displays top 5 latest + total all)
            ['key' => 'seed-in-1', 'acc' => $jumat, 'type' => FinanceEntryType::Income, 'amount' => '3250000.00', 'days_ago' => 18, 'desc' => 'Kotak infak Sholat Jumat pekan ke-1', 'post' => true],
            ['key' => 'seed-in-2', 'acc' => $ops, 'type' => FinanceEntryType::Income, 'amount' => '1450000.00', 'days_ago' => 14, 'desc' => 'Infak kajian rutin malam Ahad', 'post' => true],
            ['key' => 'seed-in-3', 'acc' => $jumat, 'type' => FinanceEntryType::Income, 'amount' => '3850000.00', 'days_ago' => 11, 'desc' => 'Kotak infak Sholat Jumat pekan ke-2', 'post' => true],
            ['key' => 'seed-in-4', 'acc' => $sos, 'type' => FinanceEntryType::Income, 'amount' => '2100000.00', 'days_ago' => 8, 'desc' => 'Donasi santunan yatim & dhuafa warga', 'post' => true],
            ['key' => 'seed-in-5', 'acc' => $jumat, 'type' => FinanceEntryType::Income, 'amount' => '4200000.00', 'days_ago' => 5, 'desc' => 'Kotak infak Sholat Jumat pekan ke-3', 'post' => true],
            ['key' => 'seed-in-6', 'acc' => $pemb, 'type' => FinanceEntryType::Income, 'amount' => '5500000.00', 'days_ago' => 3, 'desc' => 'Infak perbaikan kanopi & serambi masjid', 'post' => true],
            ['key' => 'seed-in-7', 'acc' => $ops, 'type' => FinanceEntryType::Income, 'amount' => '1850000.00', 'days_ago' => 1, 'desc' => 'Infak harian kotak teras & QRIS masjid', 'post' => true],
            // 7 posted Expense entries (TV displays top 5 latest + total all)
            ['key' => 'seed-exp-1', 'acc' => $ops, 'type' => FinanceEntryType::Expense, 'amount' => '1350000.00', 'days_ago' => 17, 'desc' => 'Tagihan listrik PLN & air PDAM masjid', 'post' => true],
            ['key' => 'seed-exp-2', 'acc' => $ops, 'type' => FinanceEntryType::Expense, 'amount' => '450000.00', 'days_ago' => 13, 'desc' => 'Pembelian perlengkapan kebersihan wudhu', 'post' => true],
            ['key' => 'seed-exp-3', 'acc' => $ops, 'type' => FinanceEntryType::Expense, 'amount' => '750000.00', 'days_ago' => 10, 'desc' => 'Konsumsi pengajian & kultum rutin', 'post' => true],
            ['key' => 'seed-exp-4', 'acc' => $ops, 'type' => FinanceEntryType::Expense, 'amount' => '600000.00', 'days_ago' => 7, 'desc' => 'Bisyarah khatib & penceramah pekanan', 'post' => true],
            ['key' => 'seed-exp-5', 'acc' => $pemb, 'type' => FinanceEntryType::Expense, 'amount' => '1850000.00', 'days_ago' => 4, 'desc' => 'Perawatan sound system & mikrofon mimbar', 'post' => true],
            ['key' => 'seed-exp-6', 'acc' => $sos, 'type' => FinanceEntryType::Expense, 'amount' => '1500000.00', 'days_ago' => 2, 'desc' => 'Penyaluran santunan warga lansia & dhuafa', 'post' => true],
            ['key' => 'seed-exp-7', 'acc' => $ops, 'type' => FinanceEntryType::Expense, 'amount' => '380000.00', 'days_ago' => 1, 'desc' => 'Pembelian air mineral & gelas tamu kajian', 'post' => true],
            // 1 unposted Draft entry (must NEVER show on TV)
            ['key' => 'seed-ops-draft1', 'acc' => $ops, 'type' => FinanceEntryType::Expense, 'amount' => '650000.00', 'days_ago' => 0, 'desc' => 'Draft pembelian karpet sajadah serambi', 'post' => false],
        ];

        foreach ($entries as $item) {
            $occurredLocal = $todayLocal->subDays($item['days_ago']);
            if ($occurredLocal->lt($periodStart)) {
                $occurredLocal = $periodStart->addHours(9);
            }

            $exists = FinanceEntry::query()
                ->forMosque($mosque->id)
                ->where('idempotency_key', $item['key'])
                ->first();

            if ($exists !== null) {
                continue;
            }

            $draft = $this->ledgerService->createDraft($mosque, [
                'fund_account_id' => $item['acc']->id,
                'entry_type' => $item['type'],
                'amount' => $item['amount'],
                'occurred_at' => $occurredLocal->setTimezone($tz)->format('Y-m-d H:i:s'),
                'description' => $item['desc'],
                'reference' => strtoupper($item['key']),
                'idempotency_key' => $item['key'],
            ], $treasurer);

            if ($item['post']) {
                $this->ledgerService->postDraft($draft, $treasurer);
            }
        }

        $periodLabel = 'Laporan Kas '.now($tz)->translatedFormat('F Y');
        $existingReport = FinanceReport::query()
            ->forMosque($mosque->id)
            ->where('period_label', $periodLabel)
            ->first();

        if ($existingReport === null) {
            $report = $this->reportService->generateReport(
                mosque: $mosque,
                account: null,
                periodType: 'monthly',
                periodLabel: $periodLabel,
                periodStart: $periodStart,
                periodEnd: $periodEnd,
                actor: $treasurer,
            );

            $this->reportService->approveAndPublish($report, $superAdmin);
        }

        DonationInstruction::query()->updateOrCreate(
            [
                'mosque_id' => $mosque->id,
                'recipient_name' => 'Yayasan Takmir Masjid Al-Ikhlas Karangkajen',
                'purpose' => 'development',
            ],
            [
                'fund_account_id' => $pemb->id,
                'bank_name' => 'Bank Syariah Indonesia (BSI) — DATA TESTING',
                'account_number_encrypted' => '7000000000',
                'account_holder' => 'Yayasan Takmir Masjid Al-Ikhlas',
                'qris_media_id' => $qrisAsset?->id,
                'instruction_text' => 'Data pengujian: QRIS di samping bersifat contoh non-aktif dan tidak dapat digunakan untuk transaksi pembayaran sungguhan.',
                'is_pinned_qris' => true,
                'status' => 'published',
                'verified_by' => $treasurer->id,
                'verified_at' => now()->utc(),
                'approved_by' => $superAdmin->id,
                'approved_at' => now()->utc(),
                'starts_at' => now()->utc()->subDay(),
                'ends_at' => null,
            ]
        );
    }

    private function seedSeasonalPrograms(
        Mosque $mosque,
        CarbonImmutable $todayLocal,
        string $tz,
        User $actor
    ): void {
        $phbiItems = [
            [
                'slug' => 'awal-ramadhan-1448h',
                'name' => 'Menuju Awal Ramadhan 1448 H',
                'date' => '2027-02-08',
                'hijri' => '1 Ramadhan 1448 H',
            ],
            [
                'slug' => 'idul-fitri-1448h',
                'name' => 'Hari Raya Idul Fitri 1448 H',
                'date' => '2027-03-10',
                'hijri' => '1 Syawal 1448 H',
            ],
            [
                'slug' => 'idul-adha-1448h',
                'name' => 'Hari Raya Idul Adha 1448 H',
                'date' => '2027-05-16',
                'hijri' => '10 Dzulhijjah 1448 H',
            ],
        ];

        foreach ($phbiItems as $phbi) {
            PhbiEvent::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'slug' => $phbi['slug'],
                ],
                [
                    'name' => $phbi['name'],
                    'event_date' => $phbi['date'],
                    'hijri_reference' => $phbi['hijri'],
                    'source' => 'khgt',
                    'countdown_enabled' => true,
                    'status' => 'published',
                    'updated_by' => $actor->id,
                ]
            );
        }

        // Qurban 1448 H (Published — private participant labels stay strictly off TV)
        $qurban = QurbanSeason::query()->updateOrCreate(
            [
                'mosque_id' => $mosque->id,
                'hijri_year' => 1448,
            ],
            [
                'eid_adha_date' => '2027-05-16',
                'countdown_enabled' => true,
                'show_confirmed_count' => true,
                'target_cows' => 8,
                'slaughter_starts_at' => CarbonImmutable::parse('2027-05-16 07:30:00', $tz)->utc(),
                'distribution_starts_at' => CarbonImmutable::parse('2027-05-16 13:00:00', $tz)->utc(),
                'venue' => 'Halaman Barat Masjid Al-Ikhlas',
                'distribution_venue' => 'Serambi Timur & Pos RT 14–18',
                'distribution_info' => 'Pengambilan kupon daging qurban sesuai jadwal masing-masing wilayah RT.',
                'starts_at' => $todayLocal->subDay()->utc(),
                'ends_at' => CarbonImmutable::parse('2027-05-20 23:59:59', $tz)->utc(),
                'status' => 'published',
            ]
        );

        $cows = [
            ['ref' => 'SAPI-01', 'status' => QurbanCowStatus::Received, 'label' => 'Kelompok Jamaah RT 14 (Data Privat)'],
            ['ref' => 'SAPI-02', 'status' => QurbanCowStatus::Received, 'label' => 'Kelompok Jamaah RT 15 (Data Privat)'],
            ['ref' => 'SAPI-03', 'status' => QurbanCowStatus::Received, 'label' => 'Kelompok Ibu-Ibu Pengajian (Data Privat)'],
            ['ref' => 'SAPI-04', 'status' => QurbanCowStatus::Confirmed, 'label' => 'Kelompok Pemuda Masjid (Data Privat)'],
            ['ref' => 'SAPI-05', 'status' => QurbanCowStatus::Confirmed, 'label' => 'Kelompok Keluarga Besar H. Hasan (Data Privat)'],
            ['ref' => 'SAPI-06', 'status' => QurbanCowStatus::Pledged, 'label' => 'Kelompok Warga RW 06 (Data Privat)'],
        ];

        foreach ($cows as $cow) {
            QurbanCow::query()->updateOrCreate(
                [
                    'mosque_id' => $mosque->id,
                    'qurban_season_id' => $qurban->id,
                    'public_reference' => $cow['ref'],
                ],
                [
                    'status' => $cow['status'],
                    'received_at' => $cow['status'] === QurbanCowStatus::Received ? now()->utc() : null,
                    'participant_private_label' => $cow['label'],
                    'public_name_consent' => false,
                ]
            );
        }

        // Ramadan 1448 H (Draft — prepared for future activation)
        RamadanSeason::query()->updateOrCreate(
            [
                'mosque_id' => $mosque->id,
                'hijri_year' => 1448,
            ],
            [
                'starts_on' => '2027-02-08',
                'ends_on' => '2027-03-09',
                'eid_fitri_date' => '2027-03-10',
                'status' => 'draft',
            ]
        );
    }
}
