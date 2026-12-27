<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_annual_summaries', function (Blueprint $table): void {
            $table->unsignedTinyInteger('month')->default(12)->after('year');
            $table->unique(['mosque_id', 'year', 'month'], 'fin_summaries_mosque_year_month_unique');
            $table->index(['mosque_id', 'show_on_tv', 'year', 'month'], 'fin_summaries_tv_lookup_idx');
        });

        Schema::table('finance_annual_summaries', function (Blueprint $table): void {
            $table->dropUnique('finance_annual_summaries_mosque_id_year_unique');
            $table->dropIndex('finance_annual_summaries_mosque_id_show_on_tv_year_index');
        });
    }

    public function down(): void
    {
        Schema::table('finance_annual_summaries', function (Blueprint $table): void {
            $table->unique(['mosque_id', 'year'], 'finance_annual_summaries_mosque_id_year_unique');
            $table->index(['mosque_id', 'show_on_tv', 'year'], 'finance_annual_summaries_mosque_id_show_on_tv_year_index');
        });

        Schema::table('finance_annual_summaries', function (Blueprint $table): void {
            $table->dropUnique('fin_summaries_mosque_year_month_unique');
            $table->dropIndex('fin_summaries_tv_lookup_idx');
            $table->dropColumn('month');
        });
    }
};
