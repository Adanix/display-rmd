<?php

namespace Tests\Feature\Tv;

use App\Models\DisplaySetting;
use App\Models\FridaySchedule;
use App\Models\Mosque;
use App\Models\PhbiEvent;
use App\Models\PlaylistEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Tv\TvDeviceService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TvDebugSlidesModeTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create([
            'is_active' => true,
            'name' => 'Masjid Ad Da\'wah',
            'timezone' => 'Asia/Jakarta',
        ]);

        $this->admin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $this->admin->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);
    }

    /**
     * @return array{visibleKey: string, hiddenByKey: string, hiddenByType: string, hiddenByEntry: string}
     */
    private function seedVisibleAndHiddenSlides(): array
    {
        $now = now()->utc();

        $visibleFriday = FridaySchedule::query()->create([
            'mosque_id' => $this->mosque->id,
            'friday_date' => $now->copy()->addDays(2)->format('Y-m-d'),
            'imam_name' => 'Ust. Ahmad',
            'khatib_name' => 'Ust. Ahmad',
            'muadzin_name' => 'Bpk. Budi',
            'status' => 'published',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $hiddenByKeyPhbi = PhbiEvent::query()->create([
            'mosque_id' => $this->mosque->id,
            'name' => 'Isra Miraj 1448 H',
            'slug' => 'isra-miraj-1448',
            'event_date' => $now->copy()->addDays(12)->format('Y-m-d'),
            'source' => 'khgt',
            'countdown_enabled' => true,
            'status' => 'published',
            'updated_by' => $this->admin->id,
        ]);

        $hiddenByEntryPhbi = PhbiEvent::query()->create([
            'mosque_id' => $this->mosque->id,
            'name' => 'Nuzulul Quran 1448 H',
            'slug' => 'nuzulul-quran-1448',
            'event_date' => $now->copy()->addDays(20)->format('Y-m-d'),
            'source' => 'khgt',
            'countdown_enabled' => true,
            'status' => 'published',
            'updated_by' => $this->admin->id,
        ]);

        PlaylistEntry::query()->create([
            'mosque_id' => $this->mosque->id,
            'slide_type' => 'phbi',
            'reference_id' => $hiddenByEntryPhbi->id,
            'position' => 1,
            'duration_seconds' => 25,
            'enabled' => false,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $hiddenByTypePhbi = PhbiEvent::query()->create([
            'mosque_id' => $this->mosque->id,
            'name' => 'Maulid Nabi 1448 H',
            'slug' => 'maulid-nabi-1448',
            'event_date' => $now->copy()->addDays(28)->format('Y-m-d'),
            'source' => 'khgt',
            'countdown_enabled' => true,
            'status' => 'published',
            'updated_by' => $this->admin->id,
        ]);

        $hiddenByKey = 'phbi:'.$hiddenByKeyPhbi->id;
        $hiddenByEntry = 'phbi:'.$hiddenByEntryPhbi->id;
        $hiddenByType = 'phbi:'.$hiddenByTypePhbi->id;
        $visibleKey = 'friday:'.$visibleFriday->id;

        DisplaySetting::query()->updateOrCreate(
            ['mosque_id' => $this->mosque->id],
            [
                'settings' => DisplaySetting::normalizeSettings([
                    'disabled_slide_keys' => [$hiddenByKey],
                    'enabled_slide_types' => array_merge(
                        DisplaySetting::defaultSlideTypes(),
                        ['phbi_countdown' => true],
                    ),
                ]),
                'updated_by' => $this->admin->id,
            ],
        );

        app(DisplaySnapshotService::class)->publish($this->mosque, $this->admin);

        return [
            'visibleKey' => $visibleKey,
            'hiddenByKey' => $hiddenByKey,
            'hiddenByType' => $hiddenByType,
            'hiddenByEntry' => $hiddenByEntry,
        ];
    }

    public function test_debug_mode_includes_hidden_slides_flagged_on_public_snapshot(): void
    {
        $keys = $this->seedVisibleAndHiddenSlides();

        // Also turn off the phbi_countdown type to test type-level suppression too
        $setting = DisplaySetting::query()->where('mosque_id', $this->mosque->id)->firstOrFail();
        $settings = $setting->settings;
        $settings['enabled_slide_types']['phbi_countdown'] = false;
        $setting->update(['settings' => DisplaySetting::normalizeSettings($settings)]);
        app(DisplaySnapshotService::class)->publish($this->mosque, $this->admin);

        config(['masjid.display.debug_slides' => true]);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-debug-slides="1"', false)
            ->assertSee('tvDebugToggle', false)
            ->assertSee('tvDebugPanel', false)
            ->assertSee('tvDebugHiddenBadge', false)
            ->assertDontSee('tv-kiosk-cursor-hidden', false);

        $snapshot = $this->getJson(route('display.snapshot'))
            ->assertOk()
            ->assertJsonPath('debug.enabled', true)
            ->json();

        $slidesByKey = collect($snapshot['playlist'])->keyBy('slide_key');

        $this->assertTrue($slidesByKey->has($keys['visibleKey']));
        $this->assertFalse($slidesByKey->get($keys['visibleKey'])['debug_hidden']);

        $this->assertTrue($slidesByKey->has($keys['hiddenByKey']));
        $this->assertTrue($slidesByKey->get($keys['hiddenByKey'])['debug_hidden']);

        $this->assertTrue($slidesByKey->has($keys['hiddenByEntry']));
        $this->assertTrue($slidesByKey->get($keys['hiddenByEntry'])['debug_hidden']);

        $this->assertTrue($slidesByKey->has($keys['hiddenByType']));
        $this->assertTrue($slidesByKey->get($keys['hiddenByType'])['debug_hidden']);
    }

    public function test_debug_mode_disabled_by_default_keeps_hidden_slides_out(): void
    {
        $keys = $this->seedVisibleAndHiddenSlides();

        config(['masjid.display.debug_slides' => false]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-debug-slides="1"', false)
            ->assertDontSee('tvDebugToggle', false)
            ->assertDontSee('tvDebugPanel', false)
            ->assertDontSee('tvDebugHiddenBadge', false);

        $snapshot = $this->getJson(route('display.snapshot'))
            ->assertOk()
            ->json();

        $this->assertArrayNotHasKey('debug', $snapshot);

        $slideKeys = collect($snapshot['playlist'])->pluck('slide_key')->all();
        $this->assertContains($keys['visibleKey'], $slideKeys);
        $this->assertNotContains($keys['hiddenByKey'], $slideKeys);
        $this->assertNotContains($keys['hiddenByEntry'], $slideKeys);
    }

    public function test_debug_mode_is_ignored_in_production_environment(): void
    {
        $keys = $this->seedVisibleAndHiddenSlides();
        config(['masjid.display.debug_slides' => true]);

        $originalEnv = app()['env'];
        app()['env'] = 'production';

        try {
            $this->get('/')
                ->assertOk()
                ->assertDontSee('data-debug-slides="1"', false)
                ->assertDontSee('tvDebugPanel', false);

            $snapshot = $this->getJson(route('display.snapshot'))
                ->assertOk()
                ->json();

            $this->assertArrayNotHasKey('debug', $snapshot);
            $slideKeys = collect($snapshot['playlist'])->pluck('slide_key')->all();
            $this->assertNotContains($keys['hiddenByKey'], $slideKeys);
            $this->assertNotContains($keys['hiddenByEntry'], $slideKeys);
        } finally {
            app()['env'] = $originalEnv;
        }
    }

    public function test_debug_mode_applies_to_paired_player_but_not_admin_preview(): void
    {
        $keys = $this->seedVisibleAndHiddenSlides();

        // Pair a TV device
        $generated = app(TvDeviceService::class)->generatePairingCode($this->mosque, 'TV Serambi', $this->admin);
        $pairRes = $this->post(route('tv.pair.store'), [
            'pairing_code' => $generated['code'],
            'resolution' => '1920x1080',
        ]);
        $pairRes->assertRedirect(route('tv.player'));

        $cookieName = (string) config('masjid.security.tv_cookie_name', 'mdis_tv_device_token');
        $rawToken = (string) collect($pairRes->headers->getCookies())
            ->firstWhere(fn ($c) => $c->getName() === $cookieName)
            ?->getValue();

        $this->assertNotSame('', $rawToken);

        // Capture ETag with debug disabled first
        config(['masjid.display.debug_slides' => false]);
        $normalRes = $this->withCredentials()
            ->withUnencryptedCookie($cookieName, $rawToken)
            ->getJson(route('tv.api.snapshot'))
            ->assertOk();
        $normalEtag = (string) $normalRes->headers->get('ETag');

        // Enable debug mode -> paired player and paired snapshot receive debug payload & distinct ETag
        config(['masjid.display.debug_slides' => true]);

        $this->withUnencryptedCookie($cookieName, $rawToken)
            ->get(route('tv.player'))
            ->assertOk()
            ->assertSee('data-debug-slides="1"', false)
            ->assertSee('tvDebugPanel', false)
            ->assertDontSee('tv-kiosk-cursor-hidden', false);

        $debugRes = $this->withCredentials()
            ->withUnencryptedCookie($cookieName, $rawToken)
            ->withHeader('If-None-Match', $normalEtag)
            ->getJson(route('tv.api.snapshot'))
            ->assertOk()
            ->assertJsonPath('debug.enabled', true);

        $this->assertNotSame($normalEtag, (string) $debugRes->headers->get('ETag'));

        $pairedSlidesByKey = collect($debugRes->json('playlist'))->keyBy('slide_key');
        $this->assertTrue($pairedSlidesByKey->has($keys['hiddenByKey']));
        $this->assertTrue($pairedSlidesByKey->get($keys['hiddenByKey'])['debug_hidden']);

        // Admin preview frame MUST NOT enter debug mode or expose hidden slides
        $previewHtml = $this->actingAs($this->admin)
            ->get(route('admin.display.preview.frame'))
            ->assertOk()
            ->assertSee('data-mode="preview"', false)
            ->assertDontSee('data-debug-slides="1"', false)
            ->assertDontSee('tvDebugPanel', false)
            ->getContent();

        $this->assertIsString($previewHtml);
        $this->assertMatchesRegularExpression(
            '/<script id="tvInitialSnapshot" type="application\/json">(.*?)<\/script>/s',
            $previewHtml,
        );
        preg_match('/<script id="tvInitialSnapshot" type="application\/json">(.*?)<\/script>/s', $previewHtml, $matches);
        /** @var array<string, mixed> $previewSnapshot */
        $previewSnapshot = json_decode((string) ($matches[1] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayNotHasKey('debug', $previewSnapshot);
        $previewSlideKeys = collect($previewSnapshot['playlist'] ?? [])->pluck('slide_key')->all();
        $this->assertContains($keys['visibleKey'], $previewSlideKeys);
        $this->assertNotContains($keys['hiddenByKey'], $previewSlideKeys);
        $this->assertNotContains($keys['hiddenByEntry'], $previewSlideKeys);
    }
}
