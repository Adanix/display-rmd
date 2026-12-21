<?php

namespace Tests\Feature\Tv;

use App\Enums\DeviceStatus;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\TvDevice;
use App\Models\User;
use App\Services\Tv\TvDeviceService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TvDeviceAndSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create(['name' => 'Masjid Agung Al-Falah']);
        $this->superAdmin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $this->superAdmin->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);
    }

    public function test_pairing_code_is_single_use_token_is_hashed_and_revocation_blocks_api(): void
    {
        $service = app(TvDeviceService::class);
        $generated = $service->generatePairingCode($this->mosque, 'TV Ruang Utama', $this->superAdmin);

        // Code is exactly 8 digits and stored hashed
        $this->assertMatchesRegularExpression('/^\d{8}$/', $generated['code']);
        $this->assertNotSame($generated['code'], $generated['record']->code_hash);

        // Pair via Device API
        $pairRes = $this->postJson('/api/v1/tv/pair', [
            'pairing_code' => $generated['code'],
            'resolution' => '1920x1080',
        ]);
        $pairRes->assertCreated();
        $rawToken = (string) $pairRes->json('device_token');
        $deviceId = (string) $pairRes->json('device_id');

        $this->assertSame(64, strlen($rawToken));

        $device = TvDevice::query()->findOrFail($deviceId);
        $this->assertNotSame($rawToken, $device->token_hash);
        $this->assertSame(hash('sha256', $rawToken), $device->token_hash);

        // Reusing the same pairing code fails
        $this->postJson('/api/v1/tv/pair', ['pairing_code' => $generated['code']])
            ->assertStatus(422);

        // Authenticated TV bootstrap & snapshot work with exact canonical contract & headers
        $this->withToken($rawToken)
            ->getJson('/api/v1/tv/bootstrap')
            ->assertOk()
            ->assertJsonStructure(['server_now', 'schema_version', 'device' => ['id', 'name', 'status'], 'active_snapshot']);

        $snapRes = $this->withToken($rawToken)->getJson('/api/v1/tv/snapshot');
        $snapRes->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('ETag')
            ->assertJsonPath('schema_version', 1)
            ->assertJsonPath('mosque.name', 'Masjid Agung Al-Falah')
            ->assertJsonStructure([
                'schema_version',
                'snapshot_version',
                'generated_at',
                'server_now',
                'mosque',
                'display_settings',
                'calendar',
                'prayer_schedule' => ['local_date', 'verification_status', 'times'],
                'prayer_state' => ['state', 'next_prayer_at'],
                'playlist',
                'running_text',
                'emergency_override',
            ]);

        // TV token cannot access Admin dashboard
        $this->withToken($rawToken)
            ->get('/admin')
            ->assertRedirect(route('login'));

        // Heartbeat updates status & telemetry
        $this->withToken($rawToken)
            ->postJson('/api/v1/tv/heartbeat', [
                'app_version' => '1.0.0',
                'clock_offset_ms' => 120,
                'audio_unlocked' => true,
            ])
            ->assertOk()
            ->assertJsonPath('device_status', DeviceStatus::Online->value);

        // Revoke device -> immediate 401 on next API call
        $service->revokeDevice($device, $this->superAdmin);

        $this->withToken($rawToken)
            ->getJson('/api/v1/tv/snapshot')
            ->assertStatus(401);
    }

    public function test_expired_pairing_code_is_rejected(): void
    {
        $service = app(TvDeviceService::class);
        $generated = $service->generatePairingCode($this->mosque, 'TV Serambi', $this->superAdmin);
        $generated['record']->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/v1/tv/pair', ['pairing_code' => $generated['code']])
            ->assertStatus(422);
    }
}
