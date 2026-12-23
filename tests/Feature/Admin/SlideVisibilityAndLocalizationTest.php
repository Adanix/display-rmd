<?php

namespace Tests\Feature\Admin;

use App\Enums\AnnouncementCategory;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\EventAudience;
use App\Enums\EventCategory;
use App\Enums\NoticeSeverity;
use App\Models\Announcement;
use App\Models\ContentItem;
use App\Models\DisplaySetting;
use App\Models\Event;
use App\Models\FridaySchedule;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PhbiEvent;
use App\Models\PlaylistEntry;
use App\Models\QurbanSeason;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlideVisibilityAndLocalizationTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create([
            'timezone' => 'Asia/Jakarta',
            'default_language' => 'id',
            'display_language' => 'id',
        ]);

        $this->admin = User::factory()->create(['is_active' => true, 'locale' => 'id']);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $this->admin->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);
    }

    public function test_individual_slide_hide_and_type_toggle_suppress_all_slide_sources(): void
    {
        $now = now()->utc();

        // 1. Event slide
        $eventItem = ContentItem::query()->create([
            'mosque_id' => $this->mosque->id,
            'type' => ContentType::Event,
            'title' => 'Kajian Malam Jumat',
            'body' => 'Pembahasan tafsir.',
            'status' => ContentStatus::Published,
            'starts_at' => $now->copy()->subHour(),
            'ends_at' => $now->copy()->addDays(2),
            'created_by' => $this->admin->id,
            'published_by' => $this->admin->id,
            'published_at' => $now,
        ]);
        Event::query()->create([
            'mosque_id' => $this->mosque->id,
            'content_item_id' => $eventItem->id,
            'slug' => 'kajian-malam-jumat',
            'category' => EventCategory::Kajian,
            'audience' => EventAudience::Umum,
            'starts_at' => $now->copy()->addDay(),
            'ends_at' => $now->copy()->addDay()->addHours(2),
        ]);

        // 2. Urgent Announcement slide
        $urgentItem = ContentItem::query()->create([
            'mosque_id' => $this->mosque->id,
            'type' => ContentType::Announcement,
            'title' => 'Pengumuman Mendesak Parkir',
            'body' => 'Mohon pindahkan kendaraan.',
            'status' => ContentStatus::Published,
            'starts_at' => $now->copy()->subMinute(),
            'ends_at' => $now->copy()->addHours(4),
            'priority' => 80,
            'created_by' => $this->admin->id,
            'published_by' => $this->admin->id,
            'published_at' => $now,
        ]);
        Announcement::query()->create([
            'mosque_id' => $this->mosque->id,
            'content_item_id' => $urgentItem->id,
            'category' => AnnouncementCategory::Parking,
            'severity' => NoticeSeverity::Urgent,
        ]);

        // 3. Friday schedule slide
        $friday = FridaySchedule::query()->create([
            'mosque_id' => $this->mosque->id,
            'friday_date' => $now->copy()->addDays(3)->format('Y-m-d'),
            'imam_name' => 'Ust. Ahmad',
            'khatib_name' => 'Ust. Hasan',
            'muadzin_name' => 'Bpk. Budi',
            'khutbah_theme' => 'Menjaga Amanah',
            'status' => 'published',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        // 4. Qurban slide
        $qurban = QurbanSeason::query()->create([
            'mosque_id' => $this->mosque->id,
            'hijri_year' => 1448,
            'eid_adha_date' => $now->copy()->addDays(30)->format('Y-m-d'),
            'countdown_enabled' => true,
            'status' => 'published',
        ]);

        // 5. PHBI slide
        $phbi = PhbiEvent::query()->create([
            'mosque_id' => $this->mosque->id,
            'name' => 'Isra Miraj 1448 H',
            'slug' => 'isra-miraj-1448',
            'event_date' => $now->copy()->addDays(10)->format('Y-m-d'),
            'source' => 'khgt',
            'countdown_enabled' => true,
            'status' => 'published',
            'updated_by' => $this->admin->id,
        ]);

        // 6. Gallery slide
        $gallery = MediaAsset::query()->create([
            'mosque_id' => $this->mosque->id,
            'kind' => 'image',
            'title' => 'Foto Halaman Masjid',
            'storage_disk' => 'local',
            'object_key' => 'private/sample.png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
            'checksum' => hash('sha256', 'sample-gallery'),
            'crop_mode' => 'cover',
            'show_in_gallery' => true,
            'status' => 'approved',
            'uploaded_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
        ]);

        $snapshots = app(DisplaySnapshotService::class);
        $initial = $snapshots->publish($this->mosque, $this->admin)->payload['playlist'];
        $this->assertCount(6, $initial);

        // Hide urgent announcement individually -> MUST NOT reappear via auto-append
        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.toggle-slide'), [
                'slide_key' => 'content:'.$urgentItem->id,
                'visible' => '0',
            ])
            ->assertRedirect();

        $afterUrgentHidden = collect($snapshots->currentLivePayload($this->mosque)['playlist'])->pluck('slide_key')->all();
        $this->assertNotContains('content:'.$urgentItem->id, $afterUrgentHidden);
        $this->assertCount(5, $afterUrgentHidden);

        // Hide Qurban slide individually (non-content_item source)
        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.toggle-slide'), [
                'slide_key' => 'qurban:'.$qurban->id,
                'visible' => '0',
            ])
            ->assertRedirect();

        $afterQurbanHidden = collect($snapshots->currentLivePayload($this->mosque)['playlist'])->pluck('slide_key')->all();
        $this->assertNotContains('qurban:'.$qurban->id, $afterQurbanHidden);

        // Disable an entire slide type (gallery)
        $this->actingAs($this->admin)
            ->put(route('admin.display.playlist.types.update'), [
                'single_type' => 'gallery',
                'enabled' => '0',
            ])
            ->assertRedirect();

        $afterGalleryOff = collect($snapshots->currentLivePayload($this->mosque)['playlist'])->pluck('slide_key')->all();
        $this->assertNotContains('gallery:'.$gallery->id, $afterGalleryOff);

        // Saving display settings MUST preserve slide visibility settings
        $this->actingAs($this->admin)
            ->put(route('admin.display.settings.update'), [
                'default_slide_duration_seconds' => 30,
                'ticker_speed_px_per_sec' => 26,
                'ticker_pause_seconds' => 2,
                'ticker_static_interval_seconds' => 12,
                'display_language' => 'id',
                'show_ticker' => '1',
            ])
            ->assertRedirect();

        $afterSettings = collect($snapshots->currentLivePayload($this->mosque)['playlist'])->pluck('slide_key')->all();
        $this->assertNotContains('content:'.$urgentItem->id, $afterSettings);
        $this->assertNotContains('qurban:'.$qurban->id, $afterSettings);
        $this->assertNotContains('gallery:'.$gallery->id, $afterSettings);

        // Direct PlaylistEntry with enabled = false MUST suppress auto-append too
        PlaylistEntry::query()->create([
            'mosque_id' => $this->mosque->id,
            'slide_type' => 'friday_schedule',
            'reference_id' => $friday->id,
            'label' => 'Jadwal Jumat',
            'position' => 1,
            'duration_seconds' => 25,
            'enabled' => false,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $afterDisabledEntry = collect($snapshots->publish($this->mosque, $this->admin)->payload['playlist'])->pluck('slide_key')->all();
        $this->assertNotContains('friday:'.$friday->id, $afterDisabledEntry);

        // Custom duration & reorder across all slide types work without unique-position conflict
        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.duration.update'), [
                'slide_key' => 'phbi:'.$phbi->id,
                'duration_seconds' => 45,
                'label' => $phbi->name,
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.reorder'), [
                'slide_key' => 'phbi:'.$phbi->id,
                'direction' => 'up',
            ])
            ->assertRedirect();

        $phbiSlide = collect($snapshots->currentLivePayload($this->mosque)['playlist'])->firstWhere('slide_key', 'phbi:'.$phbi->id);
        $this->assertNotNull($phbiSlide);
        $this->assertSame(45, $phbiSlide['duration_seconds']);

        // Bulk disable all -> 0 slides; Bulk enable all -> all 6 slides back
        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.bulk-visibility'), ['action' => 'disable_all'])
            ->assertRedirect();
        $this->assertCount(0, $snapshots->currentLivePayload($this->mosque)['playlist']);

        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.bulk-visibility'), ['action' => 'enable_all'])
            ->assertRedirect();
        $this->assertCount(6, $snapshots->currentLivePayload($this->mosque)['playlist']);
    }

    public function test_display_language_syncs_from_mosque_profile_and_system_settings(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.mosque-profile.update'), [
                'name' => $this->mosque->name,
                'short_address' => 'Jl. Test',
                'timezone' => 'Asia/Jakarta',
                'default_language' => 'id',
                'display_language' => 'en',
            ])
            ->assertRedirect();

        $setting = DisplaySetting::query()->where('mosque_id', $this->mosque->id)->firstOrFail();
        $this->assertSame('en', $setting->settings['display_language']);

        $this->actingAs($this->admin)
            ->put(route('admin.settings.update'), [
                'timezone' => 'Asia/Jakarta',
                'default_language' => 'id',
                'display_language' => 'id',
                'calendar_policy' => 'khgt',
            ])
            ->assertRedirect();

        $this->assertSame('id', $setting->fresh()->settings['display_language']);
    }

    public function test_indonesian_ui_and_validation_messages_have_no_english_leaks(): void
    {
        // Guest with English Accept-Language still sees Indonesian default from active mosque
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->post(route('login.store'), [
                'email' => $this->admin->email,
                'password' => 'salah-sekali',
            ])
            ->assertSessionHasErrors([
                'email' => 'Email atau kata sandi tidak sesuai dengan catatan kami.',
            ]);

        // Indonesian validation message
        $this->actingAs($this->admin)
            ->post(route('admin.events.store'), [])
            ->assertSessionHasErrors('title');
        $errors = session('errors')->get('title');
        $this->assertStringContainsString('wajib diisi', $errors[0]);

        // Dashboard & display pages render Indonesian labels for prayer state and connection status
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Terhubung')
            ->assertSee('Terputus')
            ->assertDontSee('>NORMAL<', false);

        $this->actingAs($this->admin)
            ->get(route('admin.display.playlist.index'))
            ->assertOk()
            ->assertSee('Pengaturan per Jenis Slide')
            ->assertSee('Daftar Semua Slide Layar TV')
            ->assertSee('Kegiatan &amp; Kajian', false)
            ->assertSee('Poster 16:9 &amp; Galeri', false);

        // Snapshot includes localized Indonesian ui_labels for TV player
        $payload = app(DisplaySnapshotService::class)->currentLivePayload($this->mosque);
        $this->assertSame('id', $payload['ui_labels']['locale']);
        $this->assertSame('Jadwal Sholat Jumat', $payload['ui_labels']['slide_types']['friday_schedule']);
        $this->assertSame('Laporan Keuangan', $payload['ui_labels']['slide_types']['finance_summary']);
        $this->assertSame('Sholat Berikutnya', $payload['ui_labels']['tv']['next_prayer']);
    }
}
