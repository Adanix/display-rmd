<?php

namespace Tests\Feature;

use App\Enums\SerambiBookingCategory;
use App\Enums\SerambiBookingStatus;
use App\Models\DisplaySetting;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\SerambiBooking;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SerambiBookingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'is_active' => true]);
        $this->admin = User::factory()->create(['is_active' => true, 'locale' => 'id']);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $this->admin->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);
    }

    public function test_public_no_login_booking_requires_confirmations_waits_for_takmir_approval_shows_wa_and_respects_display_from_date(): void
    {
        $nowLocal = CarbonImmutable::now('Asia/Jakarta')->setTime(10, 0);
        app(Clock::class)->freezeAt($nowLocal->utc());

        // Guest can access public booking form without logging in
        $this->get(route('serambi-booking.create'))
            ->assertOk()
            ->assertSee('Formulir Peminjaman / Booking Serambi Masjid');

        $bookingDate = $nowLocal->addDays(5)->format('Y-m-d');
        $displayFromDate = $nowLocal->addDays(3)->format('Y-m-d');

        // Missing review/fix confirmation checkboxes MUST be rejected
        $this->post(route('serambi-booking.store'), [
            'event_name' => 'Rapat Pengurus RW 06',
            'category' => SerambiBookingCategory::Rapat->value,
            'organizer_name' => 'Pengurus RW 06',
            'contact_name' => 'Bpk. Agus',
            'contact_phone' => '0812-9988-7766',
            'area_name' => 'Serambi Timur',
            'booking_date' => $bookingDate,
            'display_from_date' => $displayFromDate,
            'start_time' => '19:30',
            'end_time' => '21:00',
        ])->assertSessionHasErrors(['confirm_reviewed', 'confirm_definite']);

        // Valid public submission with both confirmations -> defaults to Pending (requires Takmir approval!)
        $response = $this->post(route('serambi-booking.store'), [
            'event_name' => 'Rapat Pengurus RW 06',
            'category' => SerambiBookingCategory::Rapat->value,
            'organizer_name' => 'Pengurus RW 06',
            'contact_name' => 'Bpk. Agus',
            'contact_phone' => '0812-9988-7766',
            'area_name' => 'Serambi Timur',
            'booking_date' => $bookingDate,
            'display_from_date' => $displayFromDate,
            'start_time' => '19:30',
            'end_time' => '21:00',
            'estimated_participants' => 35,
            'notes' => 'Bawa proyektor sendiri.',
            'confirm_reviewed' => '1',
            'confirm_definite' => '1',
        ]);

        $booking = SerambiBooking::query()->firstOrFail();
        $response->assertRedirect(route('serambi-booking.confirmation', ['bookingCode' => $booking->booking_code]));
        $this->assertSame(SerambiBookingStatus::Pending, $booking->status);
        $this->assertSame($displayFromDate, $booking->display_from_date->format('Y-m-d'));

        // Confirmation page renders publicly without login and informs pending approval
        $this->get(route('serambi-booking.confirmation', ['bookingCode' => $booking->booking_code]))
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Rapat Pengurus RW 06')
            ->assertSee('Menunggu Konfirmasi Takmir');

        // Pending booking MUST NOT appear on TV even on display_from_date!
        $snapshots = app(DisplaySnapshotService::class);
        $onDisplayDay = CarbonImmutable::parse($displayFromDate.' 08:00:00', 'Asia/Jakarta')->utc();
        $pendingDisplayDayPayload = $snapshots->currentLivePayload($this->mosque, $onDisplayDay);
        $this->assertNotContains('serambi_booking', array_column($pendingDisplayDayPayload['playlist'], 'type'));

        // Takmir approves booking
        $this->actingAs($this->admin)
            ->post(route('admin.serambi-bookings.approve', $booking))
            ->assertRedirect();
        $this->assertSame(SerambiBookingStatus::Approved, $booking->fresh()->status);

        // Today (< display_from_date): slide STILL MUST NOT appear on TV yet!
        $todayPayload = $snapshots->currentLivePayload($this->mosque, $nowLocal->utc());
        $this->assertNotContains('serambi_booking', array_column($todayPayload['playlist'], 'type'));

        // On display_from_date: approved slide AUTOMATICALLY appears on TV and keeps contact WA number visible!
        $displayDayPayload = $snapshots->currentLivePayload($this->mosque, $onDisplayDay);
        $serambiSlide = collect($displayDayPayload['playlist'])->firstWhere('type', 'serambi_booking');
        $this->assertNotNull($serambiSlide);
        $this->assertSame('Rapat Pengurus RW 06', $serambiSlide['data']['bookings'][0]['event_name']);
        $this->assertSame('Bpk. Agus', $serambiSlide['data']['bookings'][0]['contact_name']);
        $this->assertSame('0812-9988-7766', $serambiSlide['data']['bookings'][0]['contact_phone']);

        // After booking ends (bookingDate 21:05 WIB): slide automatically disappears!
        $afterEnd = CarbonImmutable::parse($bookingDate.' 21:05:00', 'Asia/Jakarta')->utc();
        $afterEndPayload = $snapshots->currentLivePayload($this->mosque, $afterEnd);
        $this->assertNotContains('serambi_booking', array_column($afterEndPayload['playlist'], 'type'));

        app(Clock::class)->freezeAt(null);
    }

    public function test_conflict_detection_admin_crud_actions_and_hide_show_visibility(): void
    {
        $nowLocal = CarbonImmutable::now('Asia/Jakarta')->setTime(9, 0);
        app(Clock::class)->freezeAt($nowLocal->utc());

        $targetDate = $nowLocal->addDay()->format('Y-m-d');

        // Opt-in auto-approve to verify auto-approve flow still works when explicitly enabled by Takmir
        $this->actingAs($this->admin)
            ->put(route('admin.serambi-bookings.settings.update'), [
                'serambi_public_booking_enabled' => '1',
                'serambi_auto_approve_public' => '1',
            ])
            ->assertRedirect();

        // 1. First public booking succeeds and auto-approves under opt-in setting
        $this->post(route('serambi-booking.store'), [
            'event_name' => 'Pertemuan RT 14',
            'category' => SerambiBookingCategory::Pertemuan->value,
            'organizer_name' => 'Pengurus RT 14',
            'contact_name' => 'Bpk. Ahmad',
            'contact_phone' => '0813-1111-2222',
            'area_name' => 'Serambi Masjid',
            'booking_date' => $targetDate,
            'display_from_date' => $nowLocal->format('Y-m-d'),
            'start_time' => '19:00',
            'end_time' => '21:00',
            'confirm_reviewed' => '1',
            'confirm_definite' => '1',
        ])->assertRedirect();

        // 2. Overlapping booking on same date & area MUST be rejected
        $this->post(route('serambi-booking.store'), [
            'event_name' => 'Rapat Bentrok',
            'category' => SerambiBookingCategory::Rapat->value,
            'organizer_name' => 'Kelompok Lain',
            'contact_name' => 'Bpk. Joko',
            'contact_phone' => '0813-3333-4444',
            'area_name' => 'Serambi Masjid',
            'booking_date' => $targetDate,
            'display_from_date' => $nowLocal->format('Y-m-d'),
            'start_time' => '20:00',
            'end_time' => '21:30',
            'confirm_reviewed' => '1',
            'confirm_definite' => '1',
        ])->assertSessionHasErrors('start_time');

        $booking = SerambiBooking::query()->firstOrFail();
        $snapshots = app(DisplaySnapshotService::class);

        // Slide currently visible on TV
        $this->assertContains('serambi_booking', array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type'));

        // 3. Admin hides slide via Slide Type toggle -> disappears from TV
        $this->actingAs($this->admin)
            ->put(route('admin.display.playlist.types.update'), [
                'single_type' => 'serambi_booking',
                'enabled' => '0',
            ])
            ->assertRedirect();
        $this->assertNotContains('serambi_booking', array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type'));

        // Re-enable slide type -> reappears
        $this->actingAs($this->admin)
            ->put(route('admin.display.playlist.types.update'), [
                'single_type' => 'serambi_booking',
                'enabled' => '1',
            ])
            ->assertRedirect();
        $this->assertContains('serambi_booking', array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type'));

        // 4. Admin hides via individual slide_key toggle
        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.toggle-slide'), [
                'slide_key' => 'serambi_booking:'.$this->mosque->id,
                'visible' => '0',
            ])
            ->assertRedirect();
        $this->assertNotContains('serambi_booking', array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type'));

        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.toggle-slide'), [
                'slide_key' => 'serambi_booking:'.$this->mosque->id,
                'visible' => '1',
            ])
            ->assertRedirect();

        // 5. Admin edits booking & toggles individual booking TV visibility
        $this->actingAs($this->admin)
            ->put(route('admin.serambi-bookings.update', $booking), [
                'event_name' => 'Pertemuan RT 14 (Revisi)',
                'category' => SerambiBookingCategory::Pertemuan->value,
                'organizer_name' => 'Pengurus RT 14',
                'contact_name' => 'Bpk. Ahmad',
                'contact_phone' => '0813-1111-9999',
                'area_name' => 'Serambi Masjid',
                'booking_date' => $targetDate,
                'display_from_date' => $nowLocal->format('Y-m-d'),
                'start_time' => '19:00',
                'end_time' => '21:00',
                'status' => SerambiBookingStatus::Approved->value,
                'show_on_tv' => '1',
            ])
            ->assertRedirect();
        $this->assertSame('Pertemuan RT 14 (Revisi)', $booking->fresh()->event_name);

        $this->actingAs($this->admin)
            ->post(route('admin.serambi-bookings.toggle-tv', $booking))
            ->assertRedirect();
        $this->assertFalse($booking->fresh()->show_on_tv);
        $this->assertNotContains('serambi_booking', array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type'));

        // 6. Admin deletes booking cleanly
        $this->actingAs($this->admin)
            ->delete(route('admin.serambi-bookings.destroy', $booking))
            ->assertRedirect();
        $this->assertDatabaseMissing('serambi_bookings', ['id' => $booking->id]);

        // 7. Admin disables auto-approve -> next public booking stays pending until approved
        $this->actingAs($this->admin)
            ->put(route('admin.serambi-bookings.settings.update'), [
                'serambi_public_booking_enabled' => '1',
                'serambi_auto_approve_public' => '0',
            ])
            ->assertRedirect();

        $setting = DisplaySetting::query()->where('mosque_id', $this->mosque->id)->firstOrFail();
        $this->assertFalse($setting->settings['serambi_auto_approve_public']);

        $this->post(route('serambi-booking.store'), [
            'event_name' => 'Pengajian Warga',
            'category' => SerambiBookingCategory::Pengajian->value,
            'organizer_name' => 'Warga RW 05',
            'contact_name' => 'Ibu Rina',
            'contact_phone' => '0815-5555-6666',
            'area_name' => 'Serambi Utara',
            'booking_date' => $targetDate,
            'display_from_date' => $nowLocal->format('Y-m-d'),
            'start_time' => '16:00',
            'end_time' => '17:30',
            'confirm_reviewed' => '1',
            'confirm_definite' => '1',
        ])->assertRedirect();

        $pending = SerambiBooking::query()->firstOrFail();
        $this->assertSame(SerambiBookingStatus::Pending, $pending->status);
        $this->assertNotContains('serambi_booking', array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type'));

        // Admin approves -> now appears on TV!
        $this->actingAs($this->admin)
            ->post(route('admin.serambi-bookings.approve', $pending))
            ->assertRedirect();
        $this->assertSame(SerambiBookingStatus::Approved, $pending->fresh()->status);
        $this->assertContains('serambi_booking', array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type'));

        app(Clock::class)->freezeAt(null);
    }
}
