<?php

namespace Tests\Feature;

use App\Enums\NoticeSeverity;
use App\Models\DisplayOverride;
use App\Models\Mosque;
use App\Models\RunningText;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use Database\Seeders\DummyTestingDataSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

        $mosque = Mosque::query()->where('slug', 'masjid-al-ikhlas-karangkajen')->firstOrFail();
        $this->assertDatabaseHas('users', ['email' => 'admin@masjid-alikhlas.test']);

        $payload = $this->getJson('/display/snapshot')
            ->assertOk()
            ->assertJsonPath('mosque.name', $mosque->name)
            ->json();

        // Private Qurban participant labels must NEVER leak to TV snapshot
        $encoded = (string) json_encode($payload);
        $this->assertStringNotContainsString('(Data Privat)', $encoded);

        $initialLogoUrl = $payload['mosque']['logo_url'] ?? null;
        $this->assertNotNull($initialLogoUrl);

        // Travel past the 120-minute signed URL TTL; dynamic re-signing keeps TV media working
        $this->travel(180)->minutes();

        $refreshed = $this->getJson('/display/snapshot')->assertOk()->json();
        $refreshedLogoUrl = $refreshed['mosque']['logo_url'] ?? null;
        $this->assertNotNull($refreshedLogoUrl);
        $this->assertNotSame($initialLogoUrl, $refreshedLogoUrl);

        $relativeUrl = (string) parse_url($refreshedLogoUrl, PHP_URL_PATH).'?'.(string) parse_url($refreshedLogoUrl, PHP_URL_QUERY);
        $this->get($relativeUrl)->assertOk();
    }
}
