<?php

namespace Database\Factories;

use App\Models\FinanceAnnualSummary;
use App\Models\Mosque;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceAnnualSummary>
 */
class FinanceAnnualSummaryFactory extends Factory
{
    protected $model = FinanceAnnualSummary::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $now = now('Asia/Jakarta');
        $year = (int) $now->format('Y');
        $month = (int) $now->format('n');
        $monthName = FinanceAnnualSummary::MONTH_NAMES[$month] ?? 'Desember';

        return [
            'mosque_id' => Mosque::factory(),
            'year' => $year,
            'month' => $month,
            'title' => "Rekap Kas {$monthName} {$year}",
            'total_income' => '50000000.00',
            'total_expense' => '20000000.00',
            'closing_balance' => '30000000.00',
            'notes' => null,
            'show_on_tv' => true,
        ];
    }
}
