<?php

namespace Database\Seeders;

use App\Models\FundAccount;
use App\Models\Mosque;
use Illuminate\Database\Seeder;

class DefaultFundAccountSeeder extends Seeder
{
    public function seedForMosque(Mosque $mosque, ?string $createdBy = null): void
    {
        $categories = [
            ['code' => 'KAS-OPS', 'name' => 'Kas Operasional / Takmir', 'category' => 'operational', 'show_on_tv' => true],
            ['code' => 'KAS-PEMB', 'name' => 'Kas Pembangunan / Renovasi', 'category' => 'development', 'show_on_tv' => true],
            ['code' => 'KAS-SOS', 'name' => 'Kas Sosial / Santunan', 'category' => 'social', 'show_on_tv' => true],
            ['code' => 'ZISWAF', 'name' => 'ZISWAF', 'category' => 'ziswaf', 'show_on_tv' => true],
            ['code' => 'RAM-BUKA', 'name' => 'Infak Buka Bersama Ramadhan', 'category' => 'ramadan_iftar', 'show_on_tv' => true],
            ['code' => 'RAM-TARAWIH', 'name' => 'Infak Tarawih Ramadhan', 'category' => 'ramadan_tarawih', 'show_on_tv' => true],
            ['code' => 'INFAK-JUMAT', 'name' => 'Infak Jumat', 'category' => 'friday_infak', 'show_on_tv' => true],
            ['code' => 'ZAKAT-FITRAH', 'name' => 'Zakat Fitrah', 'category' => 'zakat_fitrah', 'show_on_tv' => true],
        ];

        foreach ($categories as $item) {
            FundAccount::query()->firstOrCreate(
                ['mosque_id' => $mosque->id, 'code' => $item['code']],
                [
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'is_active' => true,
                    'show_on_tv' => $item['show_on_tv'],
                    'created_by' => $createdBy,
                ]
            );
        }
    }

    public function run(): void
    {
        $mosque = Mosque::query()->where('is_active', true)->first();

        if ($mosque !== null) {
            $this->seedForMosque($mosque);
        }
    }
}
