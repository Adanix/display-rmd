<?php

namespace Tests\Feature\Admin;

use App\Models\FridaySchedule;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use Carbon\CarbonImmutable;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FridayScheduleRulesTest extends TestCase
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
            'name' => "Masjid Ad-Da'wah Pepe Tegal",
            'timezone' => 'Asia/Jakarta',
        ]);

        $this->admin = User::factory()->create(['is_active' => true, 'locale' => 'id']);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $this->admin->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);
    }

    private function upcomingFriday(): CarbonImmutable
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();

        return $today->dayOfWeekIso === CarbonImmutable::FRIDAY
            ? $today
            : $today->next(CarbonImmutable::FRIDAY);
    }

    public function test_create_form_lists_only_fridays_disables_taken_dates_and_selects_next_free_friday(): void
    {
        $firstFriday = $this->upcomingFriday();
        $secondFriday = $firstFriday->addWeek();

        $existing = FridaySchedule::query()->create([
            'mosque_id' => $this->mosque->id,
            'friday_date' => $firstFriday->format('Y-m-d'),
            'imam_name' => 'Ust. Terisi',
            'khatib_name' => 'Ust. Terisi',
            'muadzin_name' => 'Bpk. Adzan',
            'status' => 'published',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $html = $this->actingAs($this->admin)
            ->get(route('admin.friday-schedules.create'))
            ->assertOk()
            ->assertSee('Sudah terisi (Ust. Terisi)')
            ->assertSee(route('admin.friday-schedules.edit', $existing), false)
            ->assertSee('Nama Muadzin (Opsional)')
            ->assertDontSee('name="notes"', false)
            ->getContent();

        $this->assertIsString($html);
        preg_match('/<select[^>]*id="field_friday_date"[^>]*>(.*?)<\/select>/s', $html, $selectMatch);
        $this->assertNotEmpty($selectMatch[1] ?? '');

        preg_match_all('/<option[^>]*value="(\d{4}-\d{2}-\d{2})"[^>]*>/s', $selectMatch[1], $optionMatches);
        $dates = $optionMatches[1];
        $this->assertCount(52, $dates);

        foreach ($dates as $dateStr) {
            $dt = CarbonImmutable::createFromFormat('!Y-m-d', $dateStr, 'Asia/Jakarta');
            $this->assertNotFalse($dt);
            $this->assertSame(CarbonImmutable::FRIDAY, $dt->dayOfWeekIso, "Option {$dateStr} must be a Friday.");
        }

        // First Friday is disabled and second Friday is selected automatically
        $this->assertMatchesRegularExpression(
            '/<option[^>]*value="'.$firstFriday->format('Y-m-d').'"[^>]*disabled/s',
            $selectMatch[1],
        );
        $this->assertMatchesRegularExpression(
            '/<option[^>]*value="'.$secondFriday->format('Y-m-d').'"[^>]*selected/s',
            $selectMatch[1],
        );
    }

    public function test_store_and_update_reject_non_friday_dates_and_duplicate_fridays(): void
    {
        $friday = $this->upcomingFriday();
        $saturday = $friday->addDay();

        // Store non-Friday rejected
        $this->actingAs($this->admin)
            ->post(route('admin.friday-schedules.store'), [
                'friday_date' => $saturday->format('Y-m-d'),
                'khatib_name' => 'Ust. Salah Hari',
                'status' => 'published',
            ])
            ->assertSessionHasErrors('friday_date');

        // Store valid Friday succeeds
        $this->actingAs($this->admin)
            ->post(route('admin.friday-schedules.store'), [
                'friday_date' => $friday->format('Y-m-d'),
                'khatib_name' => 'Ust. Pertama',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.friday-schedules.index'));

        $created = FridaySchedule::query()->whereDate('friday_date', $friday->format('Y-m-d'))->firstOrFail();

        // Duplicate Friday rejected with guidance to edit existing schedule
        $this->actingAs($this->admin)
            ->post(route('admin.friday-schedules.store'), [
                'friday_date' => $friday->format('Y-m-d'),
                'khatib_name' => 'Ust. Duplikat',
                'status' => 'published',
            ])
            ->assertSessionHasErrors([
                'friday_date' => 'Jadwal Sholat Jumat untuk tanggal tersebut sudah terisi. Silakan ubah pada jadwal yang sudah dibuat.',
            ]);

        // Update to non-Friday rejected
        $this->actingAs($this->admin)
            ->put(route('admin.friday-schedules.update', $created), [
                'friday_date' => $saturday->format('Y-m-d'),
                'khatib_name' => 'Ust. Pertama',
                'status' => 'published',
            ])
            ->assertSessionHasErrors('friday_date');
    }

    public function test_muadzin_is_optional_and_null_in_tv_snapshot_and_admin_list(): void
    {
        $friday = $this->upcomingFriday();

        $this->actingAs($this->admin)
            ->post(route('admin.friday-schedules.store'), [
                'friday_date' => $friday->format('Y-m-d'),
                'khatib_name' => 'Ust. Tanpa Muadzin',
                'muadzin_name' => '   ',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.friday-schedules.index'));

        $schedule = FridaySchedule::query()->firstOrFail();
        $this->assertNull($schedule->muadzin_name);

        $this->actingAs($this->admin)
            ->get(route('admin.friday-schedules.index'))
            ->assertOk()
            ->assertSee('Ust. Tanpa Muadzin')
            ->assertSee('Menyesuaikan jamaah');

        app(DisplaySnapshotService::class)->publish($this->mosque, $this->admin);

        $snapshot = $this->getJson(route('display.snapshot'))->assertOk()->json();
        $fridaySlide = collect($snapshot['playlist'])->firstWhere('type', 'friday_schedule');
        $this->assertNotNull($fridaySlide);
        $this->assertSame('Ust. Tanpa Muadzin', $fridaySlide['data']['khatib_name']);
        $this->assertNull($fridaySlide['data']['muadzin_name']);

        // Updating to add muadzin works, and clearing back to empty stores null again
        $this->actingAs($this->admin)
            ->put(route('admin.friday-schedules.update', $schedule), [
                'friday_date' => $friday->format('Y-m-d'),
                'khatib_name' => 'Ust. Dengan Muadzin',
                'muadzin_name' => 'Sdr. Bilal',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.friday-schedules.index'));

        $this->assertSame('Sdr. Bilal', $schedule->fresh()->muadzin_name);

        $this->actingAs($this->admin)
            ->put(route('admin.friday-schedules.update', $schedule), [
                'friday_date' => $friday->format('Y-m-d'),
                'khatib_name' => 'Ust. Kosong Lagi',
                'muadzin_name' => '',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.friday-schedules.index'));

        $this->assertNull($schedule->fresh()->muadzin_name);
    }
}
