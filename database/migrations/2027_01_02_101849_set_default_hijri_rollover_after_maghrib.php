<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prayer_rules') && Schema::hasColumn('prayer_rules', 'hijri_rollover_policy')) {
            Schema::table('prayer_rules', function (Blueprint $table): void {
                $table->string('hijri_rollover_policy', 24)->default('after_maghrib')->change();
            });

            DB::table('prayer_rules')
                ->where('hijri_rollover_policy', 'civil_midnight')
                ->update([
                    'hijri_rollover_policy' => 'after_maghrib',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prayer_rules') && Schema::hasColumn('prayer_rules', 'hijri_rollover_policy')) {
            Schema::table('prayer_rules', function (Blueprint $table): void {
                $table->string('hijri_rollover_policy', 24)->default('civil_midnight')->change();
            });
        }
    }
};
