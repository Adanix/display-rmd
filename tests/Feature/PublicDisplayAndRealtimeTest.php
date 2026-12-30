<?php

namespace Tests\Feature;

use App\Enums\NoticeSeverity;
use App\Models\DisplayOverride;
use App\Models\DisplaySetting;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\RunningText;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Media\MediaProcessingService;
use Database\Seeders\DummyTestingDataSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

class PublicDisplayAndRealtimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        Storage::fake('local');
    }

    public function test_login_route_remains_accessible_and_unchanged(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
    }

    public function test_public_version_and_snapshot_endpoints_detect_changes_and_support_etag(): void
    {
        $mosque = Mosque::factory()->create(['is_active' => true, 'name' => 'Masjid Al-Ikhlas']);
        $snapshotService = app(DisplaySnapshotService::class);
        $snapshotService->publish($mosque);

        $ver1 = $this->getJson('/display/version')
            ->assertOk()
            ->assertJsonStructure(['snapshot_version', 'checksum', 'emergency_key', 'local_date', 'server_now'])
            ->json();

        $snapRes = $this->getJson('/display/snapshot')
            ->assertOk()
            ->assertHeader('ETag');

        $etag = $snapRes->headers->get('ETag');
        $this->withHeader('If-None-Match', (string) $etag)
            ->getJson('/display/snapshot')
            ->assertStatus(304);

        $actor = User::factory()->create();

        RunningText::query()->create([
            'mosque_id' => $mosque->id,
            'text' => 'Pembaruan informasi realtime untuk jamaah.',
            'priority' => 10,
            'position' => 1,
            'enabled' => true,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $snapshotService->publish($mosque);

        $ver2 = $this->getJson('/display/version')->assertOk()->json();
        $this->assertNotSame($ver1['snapshot_version'], $ver2['snapshot_version']);
        $this->assertNotSame($ver1['checksum'], $ver2['checksum']);

        $override = DisplayOverride::query()->create([
            'mosque_id' => $mosque->id,
            'level' => NoticeSeverity::Critical,
            'category' => 'safety',
            'title' => 'Evakuasi Darurat',
            'body' => 'Mohon keluar melalui pintu darurat timur.',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addMinutes(15),
            'reason' => 'Simulasi pengujian keselamatan.',
            'created_by' => $actor->id,
            'confirmed_by' => $actor->id,
        ]);

        $ver3 = $this->getJson('/display/version')->assertOk()->json();
        $this->assertStringStartsWith($override->id.':', $ver3['emergency_key']);
    }

    public function test_dummy_seeder_refuses_to_run_in_production(): void
    {
        $originalEnv = app()['env'];
        app()['env'] = 'production';

        try {
            $this->expectException(RuntimeException::class);
            app(DummyTestingDataSeeder::class)->run();
        } finally {
            app()['env'] = $originalEnv;
        }
    }

    public function test_dummy_seeder_populates_relevant_data_and_resigns_expired_media_urls(): void
    {
        $this->seed(DummyTestingDataSeeder::class);

        $mosque = Mosque::query()->where('slug', 'masjid-ad-dawah-pepe-tegal')->firstOrFail();
        $this->assertSame("Masjid Ad-Da'wah Pepe Tegal", $mosque->name);
        $this->assertDatabaseHas('users', ['email' => 'admin@masjid-alikhlas.test']);

        $payload = $this->getJson('/display/snapshot')
            ->assertOk()
            ->assertJsonPath('mosque.name', $mosque->name)
            ->assertJsonPath('cash_widget.available', true)
            ->assertJsonPath('cash_widget.closing_balance', 'Rp 96.750.000')
            ->assertJsonPath('cash_widget.income_formatted', '+22.200.000')
            ->assertJsonPath('cash_widget.expense_formatted', '−6.880.000')
            ->json();

        // All playlist slides must strictly belong to the 11 active slide types (and no pinned_qris)
        $this->assertArrayNotHasKey('pinned_qris', $payload);
        $slideTypes = array_column($payload['playlist'] ?? [], 'type');
        $this->assertNotEmpty($slideTypes);
        foreach ($slideTypes as $type) {
            $this->assertContains($type, DisplaySetting::SLIDE_TYPES, "Unexpected removed slide type {$type}");
        }
        foreach (['event', 'announcement', 'lelayu', 'education', 'donation_instruction', 'ramadan_activity', 'ramadan_finance', 'qurban'] as $removedType) {
            $this->assertNotContains($removedType, $slideTypes);
        }

        $gallerySlides = array_values(array_filter(
            $payload['playlist'] ?? [],
            static fn (array $slide): bool => ($slide['type'] ?? '') === 'gallery',
        ));
        $this->assertGreaterThanOrEqual(3, count($gallerySlides));

        $portraitPoster = MediaAsset::query()
            ->forMosque($mosque->id)
            ->where('title', 'Poster 3:4 — Kajian Ahad Pagi Rutin')
            ->firstOrFail();
        $this->assertNotNull($portraitPoster->width);
        $this->assertNotNull($portraitPoster->height);
        $this->assertEqualsWithDelta(0.75, $portraitPoster->width / max(1, $portraitPoster->height), 0.02);

        $this->assertNull($payload['mosque']['logo_media_id'] ?? null);
        $this->assertSame(asset('assets/svg/logo-masjid.svg'), $payload['mosque']['logo_url'] ?? null);

        $initialPosterUrl = $gallerySlides[0]['data']['media_url'] ?? null;
        $this->assertNotNull($initialPosterUrl);

        // Travel past the 120-minute signed URL TTL; dynamic re-signing keeps TV media working
        $this->travel(180)->minutes();

        $refreshed = $this->getJson('/display/snapshot')->assertOk()->json();
        $refreshedGallerySlides = array_values(array_filter(
            $refreshed['playlist'] ?? [],
            static fn (array $slide): bool => ($slide['type'] ?? '') === 'gallery',
        ));
        $refreshedPosterUrl = $refreshedGallerySlides[0]['data']['media_url'] ?? null;
        $this->assertNotNull($refreshedPosterUrl);
        $this->assertNotSame($initialPosterUrl, $refreshedPosterUrl);

        $relativeUrl = (string) parse_url($refreshedPosterUrl, PHP_URL_PATH).'?'.(string) parse_url($refreshedPosterUrl, PHP_URL_QUERY);
        $this->get($relativeUrl)->assertOk();
    }

    public function test_public_display_renders_new_theme_prayer_elements_and_admin_theme_settings(): void
    {
        $mosque = Mosque::factory()->create(['is_active' => true, 'name' => 'Masjid An-Nur', 'timezone' => 'Asia/Jakarta']);
        $admin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $admin->roles()->attach($role->id, ['mosque_id' => $mosque->id]);

        app(DisplaySnapshotService::class)->publish($mosque, $admin);

        // Default theme (sky), 3-column soft-gradient layout (Identity | Informasi Masjid | Jadwal Shalat), 7 prayer rows with Dhuha + iqamah (omitted for Isya), SVG logo, clock seconds, cash/quote/dots widgets
        $tvHtml = $this->get('/')
            ->assertOk()
            ->assertSee('data-theme="sky"', false)
            ->assertSee('data-time-mode="', false)
            ->assertSee('tv-clock-colon', false)
            ->assertSee('tv-clock-seconds', false)
            ->assertSee('id="tvClockTimezone"', false)
            ->assertSee('tv-clock-tz', false)
            ->assertSee('>WIB</span>', false)
            ->assertSee('tv-logo-wrap', false)
            ->assertSee('id="tvLogoSvg"', false)
            ->assertSee('tv-logo-svg', false)
            ->assertDontSee('id="tvPrayerLocation"', false)
            ->assertDontSee('id="tvMosqueContact"', false)
            ->assertDontSee('id="tvArchStage"', false)
            ->assertDontSee('id="tvArchImg"', false)
            ->assertDontSee('id="tvLeftRotator"', false)
            ->assertDontSee('id="tvCashWidget"', false)
            ->assertSee('id="tvCountdownCard"', false)
            ->assertDontSee('id="tvNextPrayerTimePill"', false)
            ->assertDontSee('id="tvLeftRotatorDots"', false)
            ->assertDontSee('id="tvCashAsOf"', false)
            ->assertDontSee('id="tvWeatherWidget"', false)
            ->assertSee('Dhuha')
            ->assertDontSee('data-prayer-row="syuruq"', false)
            ->assertDontSee('Syuruq')
            ->assertSee('id="tvSlideDots"', false)
            ->assertSee('tv-hijri-pill', false)
            ->assertDontSee('id="tvAdabList"', false)
            ->assertDontSee('tv-adab-icon', false)
            ->assertSee('id="tvQuoteStage"', false)
            ->assertSee('id="tvQuoteDots"', false)
            ->assertSee('Info terkini')
            ->assertDontSee('tv-prayer-card-bg-icon', false)
            ->assertDontSee('h-dvh', false)
            ->assertDontSee('13dvh', false)
            ->assertDontSee('22.5dvh', false)
            ->assertDontSee('6dvh', false)
            ->assertSee('tv-prayer-tone-subuh', false)
            ->assertSee('tv-prayer-tone-dhuha', false)
            ->assertDontSee('tv-prayer-tone-syuruq', false)
            ->assertSee('tv-prayer-tone-maghrib', false)
            ->assertSee('tv-ticker-badge', false)
            ->assertSee('data-prayer-status="ashar"', false)
            ->assertDontSee('data-prayer-iqamah=', false)
            ->assertDontSee('tv-prayer-row-iqamah', false)
            ->assertDontSee('✓ SELESAI')
            ->assertDontSee('✓ DONE')
            ->getContent();

        $posIdentity = strpos((string) $tvHtml, 'tv-col-identity');
        $posCountdown = strpos((string) $tvHtml, 'id="tvCountdownCard"');
        $posMain = strpos((string) $tvHtml, 'id="tvMain"');
        $posPrayer = strpos((string) $tvHtml, 'tv-col-prayer');
        $this->assertNotFalse($posIdentity);
        $this->assertNotFalse($posCountdown);
        $this->assertNotFalse($posMain);
        $this->assertNotFalse($posPrayer);
        $this->assertLessThan($posCountdown, $posIdentity);
        $this->assertLessThan($posMain, $posCountdown);
        $this->assertLessThan($posPrayer, $posMain);

        $snap = $this->getJson('/display/snapshot')
            ->assertOk()
            ->assertJsonPath('display_settings.theme', 'sky')
            ->assertJsonPath('display_settings.auto_night_mode', true)
            ->assertJsonPath('ui_labels.tv.towards', 'Menuju')
            ->assertJsonPath('ui_labels.tv.hours_short', 'jam')
            ->assertJsonPath('ui_labels.tv.minutes_short', 'menit')
            ->assertJsonPath('ui_labels.tv.remaining_suffix', 'lagi')
            ->assertJsonPath('ui_labels.tv.iqamah_label', 'Iqamah')
            ->assertJsonPath('ui_labels.tv.passed_badge', 'Selesai')
            ->assertJsonPath('ui_labels.tv.info_panel_title', 'Informasi masjid')
            ->assertJsonPath('ui_labels.tv.ticker_badge', 'Info terkini')
            ->json();

        $this->assertStringNotContainsString('✓', (string) ($snap['ui_labels']['tv']['passed_badge'] ?? ''));

        // Admin updates theme to 'paper', disables auto_night_mode, and sets custom rotating quotes
        $this->actingAs($admin)
            ->put(route('admin.display.settings.update'), [
                'default_slide_duration_seconds' => 25,
                'ticker_speed_px_per_sec' => 55,
                'ticker_pause_seconds' => 2,
                'ticker_static_interval_seconds' => 12,
                'ticker_separator' => '•',
                'ticker_font_scale' => 'normal',
                'theme' => 'paper',
                'auto_night_mode' => '0',
                'display_language' => 'id',
                'show_ticker' => '1',
                'quote_rotation_seconds' => 12,
                'left_quotes' => [
                    ['text' => 'Dirikanlah shalat untuk mengingat-Ku.', 'source' => 'QS. Thaha: 14'],
                    ['text' => 'Kebersihan adalah sebagian dari iman.', 'source' => 'HR. Muslim'],
                ],
            ])
            ->assertRedirect();

        $setting = DisplaySetting::query()->where('mosque_id', $mosque->id)->firstOrFail();
        $this->assertSame('paper', $setting->settings['theme']);
        $this->assertFalse($setting->settings['auto_night_mode']);
        $this->assertSame(12, $setting->settings['quote_rotation_seconds']);
        $this->assertCount(2, $setting->settings['left_quotes']);

        $this->getJson('/display/snapshot')
            ->assertOk()
            ->assertJsonPath('display_settings.theme', 'paper')
            ->assertJsonPath('display_settings.auto_night_mode', false)
            ->assertJsonPath('display_settings.quote_rotation_seconds', 12)
            ->assertJsonPath('display_settings.left_quotes.1.source', 'HR. Muslim');

        $this->get('/')
            ->assertOk()
            ->assertSee('data-theme="paper"', false)
            ->assertSee('data-time-mode="day"', false);

        // Admin display settings & preview pages render cleanly with theme options
        $this->actingAs($admin)
            ->get(route('admin.display.settings.edit'))
            ->assertOk()
            ->assertSee('Tema Warna Layar TV')
            ->assertSee('Mode siang/malam otomatis');

        $this->actingAs($admin)
            ->get(route('admin.display.preview'))
            ->assertOk()
            ->assertSee('Pratinjau Tema:');

        // Invalid theme value is rejected by validation
        $this->actingAs($admin)
            ->put(route('admin.display.settings.update'), [
                'default_slide_duration_seconds' => 25,
                'ticker_speed_px_per_sec' => 55,
                'ticker_pause_seconds' => 2,
                'ticker_static_interval_seconds' => 12,
                'theme' => 'neon-ai-purple',
                'display_language' => 'id',
            ])
            ->assertSessionHasErrors('theme');
    }

    public function test_apply_theme_endpoint_updates_main_display_and_preview_frame_renders_real_player(): void
    {
        $mosque = Mosque::factory()->create(['is_active' => true, 'name' => 'Masjid Al-Falah', 'timezone' => 'Asia/Jakarta']);
        $admin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $admin->roles()->attach($role->id, ['mosque_id' => $mosque->id]);

        app(DisplaySnapshotService::class)->publish($mosque, $admin);

        // Apply theme + forced night mode directly via instant endpoint
        $this->actingAs($admin)
            ->post(route('admin.display.apply-theme'), [
                'theme' => 'nusantara',
                'time_mode' => 'night',
            ])
            ->assertRedirect();

        $setting = DisplaySetting::query()->where('mosque_id', $mosque->id)->firstOrFail();
        $this->assertSame('nusantara', $setting->settings['theme']);
        $this->assertSame('night', $setting->settings['time_mode']);
        $this->assertFalse($setting->settings['auto_night_mode']);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-theme="nusantara"', false)
            ->assertSee('data-time-mode="night"', false);

        // Switch to walnut + forced day mode -> reflects immediately on /
        $this->actingAs($admin)
            ->post(route('admin.display.apply-theme'), [
                'theme' => 'walnut',
                'time_mode' => 'day',
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('data-theme="walnut"', false)
            ->assertSee('data-time-mode="day"', false);

        // Real TV engine preview frame renders cleanly in isolated preview mode
        $this->actingAs($admin)
            ->get(route('admin.display.preview.frame', ['theme' => 'paper', 'time_mode' => 'day']))
            ->assertOk()
            ->assertSee('data-mode="preview"', false)
            ->assertSee('data-theme="paper"', false)
            ->assertSee('data-time-mode="day"', false)
            ->assertDontSee('tv-kiosk-cursor-hidden', false);

        // Admin dashboard and display pages use Tailwind confirm dialog instead of browser confirm()
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('globalConfirmDialog', false)
            ->assertSee('Status &amp; Kendali Cepat Layar TV', false)
            ->assertSee('Kelola Data &amp; Konten Layar TV', false);

        $this->actingAs($admin)
            ->get(route('admin.display.playlist.index'))
            ->assertOk()
            ->assertSee('data-confirm-message=', false)
            ->assertDontSee('onsubmit="return confirm(', false);
    }

    public function test_public_display_omits_weather_and_location_and_formats_two_line_mosque_name(): void
    {
        $mosque = Mosque::factory()->create([
            'is_active' => true,
            'name' => "Masjid Ad-Da'wah Pepe Tegal",
            'short_address' => 'Pepe Tegal, Trirenggo, Bantul',
            'timezone' => 'Asia/Jakarta',
        ]);
        $admin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $admin->roles()->attach($role->id, ['mosque_id' => $mosque->id]);

        app(DisplaySnapshotService::class)->publish($mosque, $admin);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-mode="public"', false)
            ->assertSee('id="tvLogoSvg"', false)
            ->assertSee('tv-logo-svg', false)
            ->assertSee('class="tv-mosque-name font-extrabold tv-mosque-name-compact"', false)
            ->assertSee('Masjid Ad-Da&#039;wah<br>Pepe Tegal', false)
            ->assertSee('id="tvClockTimezone" class="tv-clock-tz">WIB</span>', false)
            ->assertDontSee('id="tvPrayerLocation"', false)
            ->assertDontSee('id="tvWeatherWidget"', false)
            ->assertDontSee('id="tvMosqueContact"', false)
            ->assertDontSee('id="tvArchStage"', false)
            ->assertDontSee('id="tvArchTrack"', false)
            ->assertDontSee('id="tvArchImg"', false)
            ->assertDontSee('id="tvArchDots"', false);

        $defaultSnap = $this->getJson('/display/snapshot')->assertOk()->json();
        $this->assertSame(asset('assets/svg/logo-masjid.svg'), $defaultSnap['mosque']['logo_url']);
        $this->assertNull($defaultSnap['mosque']['logo_media_id']);
        $this->assertArrayNotHasKey('weather', $defaultSnap);

        $this->actingAs($admin)
            ->get(route('admin.display.preview.frame'))
            ->assertOk()
            ->assertSee('data-mode="preview"', false)
            ->assertSee('id="tvLogoSvg"', false)
            ->assertDontSee('id="tvWeatherWidget"', false)
            ->assertDontSee('id="tvPrayerLocation"', false)
            ->assertDontSee('id="tvArchStage"', false);
    }

    public function test_public_display_and_signed_media_are_stateless_and_do_not_overwrite_admin_session(): void
    {
        $mosque = Mosque::factory()->create(['is_active' => true, 'name' => 'Masjid An-Nur']);
        $admin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $admin->roles()->attach($role->id, ['mosque_id' => $mosque->id]);

        app(DisplaySnapshotService::class)->publish($mosque, $admin);

        Storage::disk('local')->put("mosques/{$mosque->id}/media/poster/tv.jpg", 'fake-poster-bytes');
        Storage::disk('local')->put("mosques/{$mosque->id}/media/receipt/orig.jpg", 'fake-receipt-bytes');

        $poster = MediaAsset::query()->create([
            'mosque_id' => $mosque->id,
            'title' => 'Poster Kajian',
            'kind' => 'poster',
            'storage_disk' => 'local',
            'object_key' => "mosques/{$mosque->id}/media/poster/tv.jpg",
            'derivative_tv_key' => "mosques/{$mosque->id}/media/poster/tv.jpg",
            'derivative_thumb_key' => "mosques/{$mosque->id}/media/poster/tv.jpg",
            'mime_type' => 'image/jpeg',
            'size_bytes' => 17,
            'checksum' => hash('sha256', 'fake-poster-bytes'),
            'status' => 'approved',
            'uploaded_by' => $admin->id,
            'approved_by' => $admin->id,
        ]);

        $receipt = MediaAsset::query()->create([
            'mosque_id' => $mosque->id,
            'title' => 'Kwitansi Privat',
            'kind' => 'receipt',
            'storage_disk' => 'local',
            'object_key' => "mosques/{$mosque->id}/media/receipt/orig.jpg",
            'derivative_tv_key' => "mosques/{$mosque->id}/media/receipt/orig.jpg",
            'derivative_thumb_key' => "mosques/{$mosque->id}/media/receipt/orig.jpg",
            'mime_type' => 'image/jpeg',
            'size_bytes' => 18,
            'checksum' => hash('sha256', 'fake-receipt-bytes'),
            'status' => 'approved',
            'uploaded_by' => $admin->id,
            'approved_by' => $admin->id,
        ]);

        $signedPosterUrl = app(MediaProcessingService::class)->signedTvUrl($poster, 'tv');
        $signedPosterPath = (string) parse_url($signedPosterUrl, PHP_URL_PATH).'?'.(string) parse_url($signedPosterUrl, PHP_URL_QUERY);
        $this->assertSame('/display/media/'.$poster->id.'/tv', parse_url($signedPosterUrl, PHP_URL_PATH));

        // 1. Public display & signed media endpoints MUST NOT emit any Set-Cookie headers
        foreach (['/', '/display/version', '/display/snapshot', $signedPosterPath] as $uri) {
            $res = $this->get($uri);
            $res->assertOk();
            $this->assertSame([], $res->headers->getCookies(), "Expected zero Set-Cookie headers on {$uri}");
        }

        // 2. Unsigned access to stateless display media route is denied
        $this->get(route('display.media.show', ['media' => $poster->id, 'variant' => 'tv']))->assertForbidden();

        // 3. Receipt media is ALWAYS denied on stateless display media route even if signed and authenticated
        $signedReceiptUrl = URL::temporarySignedRoute('display.media.show', now()->addMinutes(5), [
            'media' => $receipt->id,
            'variant' => 'tv',
        ]);
        $signedReceiptPath = (string) parse_url($signedReceiptUrl, PHP_URL_PATH).'?'.(string) parse_url($signedReceiptUrl, PHP_URL_QUERY);
        $this->actingAs($admin)->get($signedReceiptPath)->assertForbidden();

        // 4. Legacy /tv/media route remains accessible for authenticated admin thumbnails & receipts
        $this->actingAs($admin)
            ->get(route('tv.media.show', ['media' => $poster->id, 'variant' => 'thumb']))
            ->assertOk();
        $this->actingAs($admin)
            ->get(route('tv.media.show', ['media' => $receipt->id, 'variant' => 'original']))
            ->assertOk();
    }

    public function test_background_tv_polling_with_stale_guest_cookie_does_not_overwrite_admin_session(): void
    {
        $mosque = Mosque::factory()->create(['is_active' => true, 'name' => 'Masjid An-Nur']);
        $admin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $admin->roles()->attach($role->id, ['mosque_id' => $mosque->id]);

        app(DisplaySnapshotService::class)->publish($mosque, $admin);

        Storage::disk('local')->put("mosques/{$mosque->id}/media/poster/tv.jpg", 'fake-poster-bytes');
        $poster = MediaAsset::query()->create([
            'mosque_id' => $mosque->id,
            'title' => 'Poster Kajian',
            'kind' => 'poster',
            'storage_disk' => 'local',
            'object_key' => "mosques/{$mosque->id}/media/poster/tv.jpg",
            'derivative_tv_key' => "mosques/{$mosque->id}/media/poster/tv.jpg",
            'derivative_thumb_key' => "mosques/{$mosque->id}/media/poster/tv.jpg",
            'mime_type' => 'image/jpeg',
            'size_bytes' => 17,
            'checksum' => hash('sha256', 'fake-poster-bytes'),
            'status' => 'approved',
            'uploaded_by' => $admin->id,
            'approved_by' => $admin->id,
        ]);

        $signedPosterUrl = app(MediaProcessingService::class)->signedTvUrl($poster, 'tv');
        $signedPosterPath = (string) parse_url($signedPosterUrl, PHP_URL_PATH).'?'.(string) parse_url($signedPosterUrl, PHP_URL_QUERY);

        $sessionCookieName = (string) config('session.cookie');
        $loginPage = $this->get(route('login'))->assertOk();
        $guestCookie = collect($loginPage->headers->getCookies())
            ->firstWhere(fn ($c) => $c->getName() === $sessionCookieName);
        $this->assertNotNull($guestCookie);

        $loginRes = $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'MasjidSecure#2026',
        ])->assertRedirect(route('admin.dashboard'));

        $authCookie = collect($loginRes->headers->getCookies())
            ->firstWhere(fn ($c) => $c->getName() === $sessionCookieName);
        $this->assertNotNull($authCookie);
        $this->assertNotSame($guestCookie->getValue(), $authCookie->getValue());

        // Background TV polling carrying the stale pre-login guest cookie emits zero Set-Cookie headers
        foreach (['/display/version', '/display/snapshot', $signedPosterPath] as $pollUri) {
            $pollRes = $this->withUnencryptedCookie($sessionCookieName, (string) $guestCookie->getValue())->get($pollUri);
            $pollRes->assertOk();
            $this->assertSame([], $pollRes->headers->getCookies(), "Background poll {$pollUri} must not set cookies");
        }

        // Subsequent admin menu navigation using the authenticated session cookie remains authenticated
        $this->withUnencryptedCookie($sessionCookieName, (string) $authCookie->getValue())
            ->get(route('admin.display.playlist.index'))
            ->assertOk();
    }

    public function test_compiled_tv_assets_and_markup_preserve_smart_tv_compatibility_and_logo_containment(): void
    {
        $mosque = Mosque::factory()->create(['is_active' => true, 'name' => 'Masjid Ad-Da\'wah Pepe Tegal']);
        app(DisplaySnapshotService::class)->publish($mosque);

        $this->get('/')
            ->assertOk()
            ->assertSee('id="tvLogoWrap"', false)
            ->assertSee('id="tvLogoSvg"', false)
            ->assertSee('tv-logo-svg', false)
            ->assertSee('tv-brand-text', false)
            ->assertDontSee('id="tvArchStage"', false)
            ->assertDontSee('h-dvh', false)
            ->assertDontSee('grid-rows-[13dvh', false)
            ->assertDontSee('h-[6dvh]', false);

        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        /** @var array<string, array{file: string}> $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('resources/css/tv.css', $manifest);
        $this->assertArrayHasKey('resources/js/tv-player.js', $manifest);

        $tvCssPath = public_path('build/'.$manifest['resources/css/tv.css']['file']);
        $this->assertFileExists($tvCssPath);
        $tvCss = (string) file_get_contents($tvCssPath);

        // Smart TV browsers (Chromium < 108, Tizen, webOS, Android TV WebView) break on @layer, dvh, svh, and MQ level 4 ranges
        $this->assertStringNotContainsString('@layer', $tvCss);
        $this->assertDoesNotMatchRegularExpression('/\d+(?:\.\d+)?dvh\b/', $tvCss);
        $this->assertDoesNotMatchRegularExpression('/\d+(?:\.\d+)?svh\b/', $tvCss);
        $this->assertStringNotContainsString('width<=', $tvCss);
        $this->assertStringNotContainsString('width>=', $tvCss);
        $this->assertStringContainsString('.tv-logo-wrap{', $tvCss);
        $this->assertStringContainsString('.tv-logo-svg{', $tvCss);
        $this->assertStringContainsString('.tv-poster-frame-3x4{', $tvCss);
        $this->assertStringContainsString('.tv-slide-layer{', $tvCss);
        $this->assertStringContainsString('tv-fx-glide-left-in', $tvCss);
        $this->assertStringContainsString('tv-fx-depth-zoom-in', $tvCss);
        $this->assertStringContainsString('tv-fx-curtain-rise-in', $tvCss);
        $this->assertStringContainsString('tv-fx-soft-flip-in', $tvCss);
        $this->assertStringContainsString('tv-fx-iris-expand-in', $tvCss);
        $this->assertStringContainsString('tv-fx-split-veil-in', $tvCss);
        $this->assertStringContainsString('tv-poster-kenburns', $tvCss);
        $this->assertStringNotContainsString('.tv-col-arch{', $tvCss);
        $this->assertStringNotContainsString('tv-arch-pan-sweep', $tvCss);
        $this->assertStringNotContainsString('tv-arch-slide-in-right', $tvCss);
        $this->assertStringContainsString('tv-dot-progress', $tvCss);
        $this->assertStringContainsString('tv-quote-enter', $tvCss);
        $this->assertStringContainsString('height:100vh', $tvCss);
        $this->assertStringContainsString('590fr', $tvCss);
        $this->assertStringContainsString('670fr', $tvCss);
        $this->assertStringContainsString('540fr', $tvCss);
        $this->assertStringNotContainsString('822fr', $tvCss);
        $this->assertStringNotContainsString('136fr', $tvCss);
        $this->assertStringContainsString('.tv-clock-tz{', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-clock\{[^}]*font-size:calc\(112 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-clock-seconds\{[^}]*font-size:calc\(52 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-clock-tz\{[^}]*font-size:calc\(54 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-countdown-label\{[^}]*font-size:calc\(44 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertStringContainsString('.tv-countdown-prayer-name{', $tvCss);
        $this->assertStringContainsString('.tv-countdown-divider{', $tvCss);
        $this->assertStringNotContainsString('.tv-countdown-time-pill{', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-countdown-num\{[^}]*font-size:calc\(74 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertDoesNotMatchRegularExpression('/\.tv-countdown-num\{[^}]*border-radius:/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-countdown-part\{[^}]*gap:calc\(14 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-countdown-digits\{[^}]*gap:calc\(30 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-countdown-unit\{[^}]*font-size:calc\(48 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-countdown-unit\{[^}]*font-weight:600/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-prayer-heading\{[^}]*font-size:calc\(52 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-prayer-row-name\{[^}]*font-size:calc\(62 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-prayer-row-time\{[^}]*font-size:calc\(80 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-prayer-row-next \.tv-prayer-row-name[^{]*\{[^}]*font-size:calc\(64 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-prayer-row-next \.tv-prayer-row-time[^{]*\{[^}]*font-size:calc\(80 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertStringNotContainsString('.tv-prayer-row-sub{', $tvCss);
        $this->assertStringNotContainsString('.tv-left-rotator-panel{', $tvCss);
        $this->assertStringNotContainsString('.tv-cash-card{', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-info-header-title\{[^}]*font-size:calc\(48 \* var\(--tv-px\)\)/', $tvCss);
        $this->assertMatchesRegularExpression('/\.tv-mosque-name\{[^}]*overflow:visible/', $tvCss);
        $this->assertDoesNotMatchRegularExpression('/\.tv-mosque-name\{[^}]*-webkit-line-clamp/', $tvCss);
        $this->assertStringContainsString('.tv-prayer-header:after', $tvCss);

        $tvJsPath = public_path('build/'.$manifest['resources/js/tv-player.js']['file']);
        $this->assertFileExists($tvJsPath);
        $tvJs = (string) file_get_contents($tvJsPath);
        $this->assertStringContainsString('tvClockTimezone', $tvJs);
        $this->assertStringContainsString('tv-clock-tz-wide', $tvJs);
        $this->assertStringNotContainsString('tvNextPrayerTimePill', $tvJs);
        $this->assertStringNotContainsString('tvLeftRotator', $tvJs);
        $this->assertStringNotContainsString('tvCashWidget', $tvJs);
        $this->assertStringNotContainsString('.tv-cash-asof{', $tvCss);
        $this->assertStringNotContainsString('.tv-adab-card{', $tvCss);
        $this->assertStringNotContainsString('.tv-weather-bar{', $tvCss);
        $this->assertStringNotContainsString('.tv-prayer-location{', $tvCss);
    }

    public function test_pre_adhan_audio_is_configured_for_ten_seconds_before_adhan(): void
    {
        $mosque = Mosque::factory()->create(['is_active' => true, 'name' => 'Masjid An-Nur', 'timezone' => 'Asia/Jakarta']);
        $admin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $admin->roles()->attach($role->id, ['mosque_id' => $mosque->id]);

        app(DisplaySnapshotService::class)->publish($mosque, $admin);

        $this->actingAs($admin)
            ->get(route('admin.prayer.settings.edit'))
            ->assertOk()
            ->assertSee('10 detik sebelum Adzan')
            ->assertDontSee('30 detik');

        $this->get('/')
            ->assertOk()
            ->assertSee('10 detik sebelum Adzan')
            ->assertDontSee('30 detik')
            ->assertDontSee('30 dtk');

        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        /** @var array<string, array{file: string}> $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $tvJsPath = public_path('build/'.$manifest['resources/js/tv-player.js']['file']);
        $this->assertFileExists($tvJsPath);
        $tvJs = (string) file_get_contents($tvJsPath);

        $this->assertStringContainsString('PRE_ADHAN_10S', $tvJs);
        $this->assertStringContainsString('Tes Bunyi Pra-Adzan (10 dtk)', $tvJs);
        $this->assertStringNotContainsString('Tes Bunyi Adzan (30 dtk)', $tvJs);
    }
}
