<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kultum_schedules', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('slot', 32);
            $table->date('schedule_date');
            $table->string('speaker_name', 160);
            $table->string('topic', 200)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('published');
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'slot', 'schedule_date'], 'kultum_schedules_unique_slot_date');
            $table->index(['mosque_id', 'slot', 'status', 'schedule_date'], 'kultum_schedules_lookup_idx');
        });

        Schema::table('friday_schedules', function (Blueprint $table): void {
            $table->string('imam_name', 160)->nullable()->change();
            $table->string('khutbah_theme', 200)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kultum_schedules');

        Schema::table('friday_schedules', function (Blueprint $table): void {
            $table->string('imam_name', 160)->nullable(false)->change();
            $table->string('khutbah_theme', 200)->nullable(false)->change();
        });
    }
};
