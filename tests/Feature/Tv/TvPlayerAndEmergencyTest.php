<?php

namespace Tests\Feature\Tv;

use App\Models\DisplayOverride;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Tv\TvDeviceService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TvPlayerAndEmergencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_tv_web_pairing_player_diagnostics_and_emergency_override_flow(): void
    {
        $this->seed(RbacSeeder::class);

        $mosque = Mosque::factory()->create(['name' => 'Masjid Raya Baiturrahman']);
        $admin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $admin->roles()->attach($role->id, ['mosque_id' => $mosque->id]);

        // Unpaired TV redirected to /tv/pair
        $this->get(route('tv.player'))->assertRedirect(route('tv.pair'));
        $this->get(route('tv.pair'))->assertOk()->assertSee('Pemasangan Layar TV');

        // Pair via web form -> receives HttpOnly device cookie
        $generated = app(TvDeviceService::class)->generatePairingCode($mosque, 'TV Utama 55"', $admin);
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

        // Paired TV renders 3-column player & diagnostics cleanly without admin CSS/JS or session cookies
        $playerRes = $this->withUnencryptedCookie($cookieName, $rawToken)->get(route('tv.player'));
        $this->assertSame([], $playerRes->headers->getCookies(), 'Expected zero Set-Cookie headers on /tv/player');
        $playerRes->assertOk()
            ->assertSee('Masjid Raya Baiturrahman')
            ->assertSee('tvPlayerRoot')
            ->assertSee('tvClockHour')
            ->assertSee('tvClockMinute')
            ->assertDontSee('tvClockSecond')
            ->assertSee('tvClockTimezone')
            ->assertSee('WIB')
            ->assertDontSee('tvLeftRotator')
            ->assertDontSee('tvCashWidget')
            ->assertSee('tvCountdownCard')
            ->assertDontSee('tvNextPrayerTimePill')
            ->assertSee('tvSlideDots')
            ->assertSee('id="tvLogoSvg"', false)
            ->assertSee('tv-logo-svg', false)
            ->assertDontSee('id="tvPrayerLocation"', false)
            ->assertDontSee('id="tvWeatherWidget"', false)
            ->assertDontSee('tvArchStage')
            ->assertDontSee('tvArchImg')
            ->assertDontSee('tvMosqueContact')
            ->assertDontSee('tvCashAsOf')
            ->assertDontSee('h-dvh', false)
            ->assertDontSee('13dvh', false)
            ->assertDontSee('22.5dvh', false)
            ->assertDontSee('6dvh', false)
            ->assertDontSee('tv-prayer-card-bg-icon', false)
            ->assertDontSee('tv-prayer-bg-svg', false)
            ->assertSee(route('tv.api.version'), false)
            ->assertSee('Imsak')
            ->assertSee('Subuh')
            ->assertDontSee('data-prayer-row="syuruq"', false)
            ->assertDontSee('Syuruq')
            ->assertSee('Dhuha')
            ->assertSee('Dzuhur')
            ->assertSee('Ashar')
            ->assertSee('Maghrib')
            ->assertSee('Isya');

        // Public display (/) and paired display (/tv/player) serve identical structure & snapshot data
        $publicRes = $this->get('/');
        $publicRes->assertOk()
            ->assertSee('Masjid Raya Baiturrahman')
            ->assertSee('tvPlayerRoot')
            ->assertSee('tvClockHour')
            ->assertSee('tvClockMinute')
            ->assertDontSee('tvClockSecond')
            ->assertSee('tvClockTimezone')
            ->assertSee('WIB')
            ->assertDontSee('tvLeftRotator')
            ->assertDontSee('tvCashWidget')
            ->assertSee('tvCountdownCard')
            ->assertDontSee('tvNextPrayerTimePill')
            ->assertSee('tvSlideDots')
            ->assertSee('id="tvLogoSvg"', false)
            ->assertDontSee('id="tvPrayerLocation"', false)
            ->assertDontSee('id="tvWeatherWidget"', false)
            ->assertDontSee('tvArchStage')
            ->assertDontSee('tvArchImg')
            ->assertDontSee('tv-prayer-card-bg-icon', false);

        $pubVer = $this->getJson(route('display.version'))->assertOk()->json();
        $pairedVer = $this->withCredentials()
            ->withUnencryptedCookie($cookieName, $rawToken)
            ->getJson(route('tv.api.version'))
            ->assertOk()
            ->json();
        $this->assertSame($pubVer['snapshot_version'], $pairedVer['snapshot_version']);
        $this->assertSame($pubVer['checksum'], $pairedVer['checksum']);

        $pubSnap = $this->getJson(route('display.snapshot'))->assertOk()->json();
        $pairedSnapRes = $this->withCredentials()
            ->withUnencryptedCookie($cookieName, $rawToken)
            ->getJson(route('tv.api.snapshot'))
            ->assertOk()
            ->assertHeader('ETag');
        $pairedSnap = $pairedSnapRes->json();
        $this->assertSame($pubSnap['snapshot_version'], $pairedSnap['snapshot_version']);
        $this->assertSame($pubSnap['playlist'], $pairedSnap['playlist']);
        $this->assertSame($pubSnap['display_settings'], $pairedSnap['display_settings']);

        $this->withCredentials()
            ->withUnencryptedCookie($cookieName, $rawToken)
            ->withHeader('If-None-Match', (string) $pairedSnapRes->headers->get('ETag'))
            ->getJson(route('tv.api.snapshot'))
            ->assertStatus(304);

        $diagRes = $this->withUnencryptedCookie($cookieName, $rawToken)->get(route('tv.diagnostics'));
        $this->assertSame([], $diagRes->headers->getCookies(), 'Expected zero Set-Cookie headers on /tv/diagnostics');
        $diagRes->assertOk()
            ->assertSee('DIAGNOSTIK PERANGKAT TV')
            ->assertDontSee($rawToken);

        // Super Admin activates critical emergency override -> visible in snapshot, then ends it
        $this->actingAs($admin)
            ->post(route('admin.emergency-overrides.store'), [
                'category' => 'safety',
                'title' => 'Evakuasi Darurat',
                'body' => 'Mohon jamaah menuju titik kumpul halaman timur dengan tenang.',
                'duration_minutes' => 15,
                'reason' => 'Latihan keselamatan resmi takmir',
                'confirm_critical' => '1',
            ])
            ->assertRedirect();

        $liveWithEmergency = app(DisplaySnapshotService::class)->currentLivePayload($mosque);
        $this->assertNotNull($liveWithEmergency['emergency_override']);
        $this->assertSame('Evakuasi Darurat', $liveWithEmergency['emergency_override']['title']);

        $override = DisplayOverride::query()->firstOrFail();
        $this->actingAs($admin)
            ->delete(route('admin.emergency-overrides.destroy', $override))
            ->assertRedirect();

        $liveAfterEnd = app(DisplaySnapshotService::class)->currentLivePayload($mosque);
        $this->assertNull($liveAfterEnd['emergency_override']);
    }
}
