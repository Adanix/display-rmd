<?php

namespace Database\Factories;

use App\Models\FundAccount;
use App\Models\Mosque;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FundAccount>
 */
class FundAccountFactory extends Factory
{
    protected $model = FundAccount::class;

    public function definition(): array
    {
        return [
            'mosque_id' => Mosque::factory(),
            'code' => strtoupper(fake()->unique()->bothify('KAS-###')),
            'name' => 'Kas '.fake()->words(2, true),
            'category' => 'operational',
            'is_active' => true,
            'show_on_tv' => true,
        ];
    }
}
