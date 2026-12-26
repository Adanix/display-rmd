<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('friday_schedules', function (Blueprint $table): void {
            $table->string('muadzin_name', 160)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('friday_schedules')->whereNull('muadzin_name')->update(['muadzin_name' => '']);

        Schema::table('friday_schedules', function (Blueprint $table): void {
            $table->string('muadzin_name', 160)->nullable(false)->change();
        });
    }
};
