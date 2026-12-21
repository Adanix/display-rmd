<?php

namespace Database\Factories;

use App\Models\Mosque;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Mosque>
 */
class MosqueFactory extends Factory
{
    protected $model = Mosque::class;

    public function definition(): array
    {
        $name = 'Masjid '.fake()->unique()->city();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'short_address' => fake()->streetAddress(),
            'timezone' => 'Asia/Jakarta',
            'default_language' => 'id',
            'display_language' => 'id',
            'latitude' => -7.7956000,
            'longitude' => 110.3695000,
            'calendar_policy' => 'khgt',
            'is_active' => true,
        ];
    }
}
