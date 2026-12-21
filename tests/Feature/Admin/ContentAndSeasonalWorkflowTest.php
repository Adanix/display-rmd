<?php

namespace Tests\Feature\Admin;

use App\Enums\QurbanCowStatus;
use App\Models\EducationItem;
use App\Models\Mosque;
use App\Models\QurbanSeason;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentAndSeasonalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta']);
        $this->superAdmin = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $this->superAdmin->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);
    }

    public function test_event_validation_xss_sanitization_and_friday_uniqueness(): void
    {
        // Event ending before start must be rejected
        $this->actingAs($this->superAdmin)
            ->post(route('admin.events.store'), [
                'title' => 'Kajian Subuh',
                'category' => 'kajian',
                'audience' => 'umum',
                'starts_at' => '2026-12-20 06:00',
                'ends_at' => '2026-12-20 05:00',
                'status' => 'published',
            ])
            ->assertSessionHasErrors('ends_at');

        // Valid event sanitizes XSS script payloads in description
        $this->actingAs($this->superAdmin)
            ->post(route('admin.events.store'), [
                'title' => 'Kajian Tafsir',
                'category' => 'kajian',
                'audience' => 'umum',
                'speaker_name' => 'Ust. Fulan',
                'starts_at' => '2026-12-25 18:30',
                'ends_at' => '2026-12-25 20:00',
                'description' => '<p>Pembahasan <strong>Tafsir</strong><script>alert(1)</script></p>',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.events.index'));

        $this->assertDatabaseHas('content_items', [
            'title' => 'Kajian Tafsir',
            'body' => '<p>Pembahasan <strong>Tafsir</strong></p>',
        ]);

        // Friday schedule unique per date per mosque
        $this->actingAs($this->superAdmin)
            ->post(route('admin.friday-schedules.store'), [
                'friday_date' => '2026-12-18',
                'imam_name' => 'Ust. Ahmad',
                'khatib_name' => 'Ust. Ahmad',
                'muadzin_name' => 'Bpk. Hasan',
                'khutbah_theme' => 'Menjaga Amanah',
                'khutbah_time' => '11:45',
                'prayer_time' => '12:15',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.friday-schedules.index'));

        $this->actingAs($this->superAdmin)
            ->post(route('admin.friday-schedules.store'), [
                'friday_date' => '2026-12-18',
                'imam_name' => 'Ust. Lain',
                'khatib_name' => 'Ust. Lain',
                'muadzin_name' => 'Bpk. Lain',
                'khutbah_theme' => 'Duplikat',
                'status' => 'draft',
            ])
            ->assertSessionHasErrors('friday_date');
    }

    public function test_education_requires_review_before_appearing_on_tv_and_qurban_hides_private_names(): void
    {
        // Create Quran verse draft -> MUST NOT appear in snapshot before reviewer approval
        $this->actingAs($this->superAdmin)
            ->post(route('admin.education.store'), [
                'title' => 'Keutamaan Sholat Berjamaah',
                'education_type' => 'quran_verse',
                'arabic_text' => 'وَأَقِيمُوا الصَّلَاةَ وَآتُوا الزَّكَاةَ',
                'translation' => 'Dan laksanakanlah shalat, tunaikanlah zakat.',
                'source_name' => 'Al-Qur\'an Terjemahan Kemenag',
                'reference' => 'QS. Al-Baqarah: 43',
            ])
            ->assertRedirect(route('admin.education.index'));

        $edu = EducationItem::query()->firstOrFail();
        $snap1 = app(DisplaySnapshotService::class)->publish($this->mosque, $this->superAdmin);
        $this->assertCount(0, collect($snap1->payload['playlist'])->where('type', 'education'));

        // Approve as reviewer -> NOW appears in TV snapshot
        $this->actingAs($this->superAdmin)
            ->post(route('admin.education.review', $edu))
            ->assertRedirect();

        $snap2 = app(DisplaySnapshotService::class)->publish($this->mosque, $this->superAdmin);
        $this->assertCount(1, collect($snap2->payload['playlist'])->where('type', 'education'));

        // Qurban season + cow with private participant label -> count accurate, private name NEVER leaked!
        $this->actingAs($this->superAdmin)
            ->post(route('admin.qurban.seasons.store'), [
                'hijri_year' => 1448,
                'eid_adha_date' => '2027-05-17',
                'target_cows' => 10,
                'countdown_enabled' => true,
                'status' => 'published',
            ])
            ->assertRedirect();

        $season = QurbanSeason::query()->firstOrFail();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.qurban.cows.store', $season), [
                'public_reference' => 'SAPI-01',
                'status' => QurbanCowStatus::Received->value,
                'received_at' => '2026-12-17 09:00',
                'participant_private_label' => 'Keluarga Rahasia Pribadi',
                'public_name_consent' => false,
            ])
            ->assertRedirect();

        $snap3 = app(DisplaySnapshotService::class)->publish($this->mosque, $this->superAdmin);
        $qurbanSlide = collect($snap3->payload['playlist'])->firstWhere('type', 'qurban');
        $this->assertNotNull($qurbanSlide);
        $this->assertSame(1, $qurbanSlide['data']['received_cows']);
        $this->assertStringNotContainsString('Keluarga Rahasia Pribadi', (string) json_encode($snap3->payload));
    }

    public function test_unsafe_svg_or_executable_upload_is_rejected_and_valid_png_is_processed(): void
    {
        Storage::fake('local');

        $badSvg = UploadedFile::fake()->createWithContent('evil.svg', '<svg><script>alert(1)</script></svg>');
        $this->actingAs($this->superAdmin)
            ->post(route('admin.media.store'), [
                'title' => 'Evil SVG',
                'kind' => 'logo',
                'crop_mode' => 'contain',
                'file' => $badSvg,
            ])
            ->assertSessionHasErrors('file');

        $goodPng = UploadedFile::fake()->image('poster.png', 800, 600);
        $this->actingAs($this->superAdmin)
            ->post(route('admin.media.store'), [
                'title' => 'Poster Kajian Resmi',
                'kind' => 'image',
                'crop_mode' => 'contain',
                'file' => $goodPng,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('media_assets', [
            'mosque_id' => $this->mosque->id,
            'title' => 'Poster Kajian Resmi',
            'status' => 'approved',
        ]);
    }
}
