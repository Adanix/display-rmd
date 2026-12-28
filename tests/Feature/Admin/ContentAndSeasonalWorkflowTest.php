<?php

namespace Tests\Feature\Admin;

use App\Models\Mosque;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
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

    public function test_friday_uniqueness_and_removed_slide_modules_are_dropped(): void
    {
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

        // Removed module tables must be dropped
        foreach ([
            'events',
            'announcements',
            'education_items',
            'content_items',
            'donation_instructions',
            'qurban_cows',
            'qurban_seasons',
        ] as $droppedTable) {
            $this->assertFalse(Schema::hasTable($droppedTable), "Table {$droppedTable} should have been dropped.");
        }

        // Removed admin module URLs must return 404
        foreach ([
            '/admin/events',
            '/admin/announcements',
            '/admin/education',
            '/admin/qurban',
            '/admin/finance/donation-instructions',
            '/admin/ramadan/finance',
        ] as $removedPath) {
            $this->actingAs($this->superAdmin)->get($removedPath)->assertNotFound();
        }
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
