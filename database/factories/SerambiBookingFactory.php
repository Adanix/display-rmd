<?php

namespace Database\Factories;

use App\Enums\SerambiBookingCategory;
use App\Enums\SerambiBookingStatus;
use App\Models\Mosque;
use App\Models\SerambiBooking;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SerambiBooking>
 */
class SerambiBookingFactory extends Factory
{
    public function definition(): array
    {
        $tz = 'Asia/Jakarta';
        $date = CarbonImmutable::now($tz)->addDay()->startOfDay();
        $startsAt = $date->setTime(19, 30)->utc();
        $endsAt = $date->setTime(21, 0)->utc();

        return [
            'mosque_id' => Mosque::factory(),
            'booking_code' => 'SRB-'.$date->format('ymd').'-'.strtoupper(fake()->bothify('??##')),
            'event_name' => 'Rapat Koordinasi Warga',
            'category' => SerambiBookingCategory::Rapat,
            'organizer_name' => 'Pengurus RT 14',
            'contact_name' => fake()->name(),
            'contact_phone' => '0812'.fake()->numerify('########'),
            'area_name' => 'Serambi Masjid',
            'booking_date' => $date->format('Y-m-d'),
            'display_from_date' => $date->subDays(2)->format('Y-m-d'),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'estimated_participants' => 25,
            'notes' => 'Mohon izin penggunaan mikrofon dan tikar serambi.',
            'status' => SerambiBookingStatus::Approved,
            'show_on_tv' => true,
            'submitted_via' => 'public_form',
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => SerambiBookingStatus::Pending,
        ]);
    }
}
