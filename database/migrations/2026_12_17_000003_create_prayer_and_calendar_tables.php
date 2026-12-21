<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prayer_rules', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->unique()->constrained('mosques')->restrictOnDelete();
            $table->string('source', 30)->default('khgt');
            $table->string('location_name', 160)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->string('calculation_method', 60)->default('khgt_muhammadiyah');
            $table->string('hijri_rollover_policy', 24)->default('civil_midnight');
            $table->json('correction_minutes')->nullable();
            $table->json('pre_adhan_minutes');
            $table->unsignedTinyInteger('adhan_fallback_minutes')->default(4);
            $table->json('iqamah_minutes');
            $table->json('dim_minutes');
            $table->smallInteger('imsak_offset_minutes')->default(10);
            $table->smallInteger('dhuha_offset_minutes')->default(20);
            $table->boolean('derive_imsak_fallback')->default(true);
            $table->boolean('derive_dhuha_fallback')->default(true);
            $table->json('enabled_audio')->nullable();
            $table->string('friday_suppression_start', 5)->default('11:00');
            $table->string('friday_suppression_end', 5)->default('13:30');
            $table->boolean('show_dim_clock')->default(false);
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('prayer_schedules', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->date('local_date');
            $table->string('timezone', 64);
            $table->string('source', 30);
            $table->unsignedInteger('source_version')->default(1);
            $table->string('source_reference', 120)->nullable();
            $table->string('imsak_time', 8)->nullable();
            $table->string('subuh_time', 8)->nullable();
            $table->string('syuruq_time', 8)->nullable();
            $table->string('dhuha_time', 8)->nullable();
            $table->string('dzuhur_time', 8)->nullable();
            $table->string('ashar_time', 8)->nullable();
            $table->string('maghrib_time', 8)->nullable();
            $table->string('isya_time', 8)->nullable();
            $table->timestamp('subuh_at_utc')->nullable();
            $table->timestamp('dzuhur_at_utc')->nullable();
            $table->timestamp('ashar_at_utc')->nullable();
            $table->timestamp('maghrib_at_utc')->nullable();
            $table->timestamp('isya_at_utc')->nullable();
            $table->json('derived_fields')->nullable();
            $table->string('verification_status', 24)->default('pending');
            $table->json('raw_payload')->nullable();
            $table->char('checksum', 64);
            $table->timestamp('fetched_at');
            $table->timestamp('verified_at')->nullable();
            $table->foreignUlid('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('is_manual_override')->default(false);
            $table->boolean('is_current')->default(true);
            $table->text('override_reason')->nullable();
            $table->foreignUlid('overridden_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'local_date', 'source_version'], 'prayer_schedules_version_unique');
            $table->index(['mosque_id', 'local_date', 'is_current', 'verification_status'], 'prayer_schedules_lookup_idx');
        });

        Schema::create('calendar_days', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->date('gregorian_date');
            $table->string('hijri_date', 60);
            $table->unsignedTinyInteger('hijri_day')->nullable();
            $table->string('hijri_month_name', 40)->nullable();
            $table->unsignedSmallInteger('hijri_year');
            $table->unsignedTinyInteger('hijri_month');
            $table->string('source', 30)->default('khgt');
            $table->json('source_payload')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['mosque_id', 'gregorian_date', 'source']);
        });

        Schema::create('friday_schedules', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->date('friday_date');
            $table->string('imam_name', 160);
            $table->string('khatib_name', 160);
            $table->string('muadzin_name', 160);
            $table->string('bilal_name', 160)->nullable();
            $table->string('khutbah_theme', 200);
            $table->string('notes', 500)->nullable();
            $table->timestamp('khutbah_starts_at')->nullable();
            $table->timestamp('prayer_starts_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignUlid('poster_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'friday_date']);
            $table->index(['mosque_id', 'status', 'friday_date']);
        });

        Schema::create('phbi_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('slug', 180);
            $table->date('event_date');
            $table->string('hijri_reference', 80)->nullable();
            $table->string('source', 30)->default('khgt');
            $table->text('override_reason')->nullable();
            $table->boolean('countdown_enabled')->default(true);
            $table->string('status', 20)->default('published');
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'slug']);
            $table->index(['mosque_id', 'status', 'event_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phbi_events');
        Schema::dropIfExists('friday_schedules');
        Schema::dropIfExists('calendar_days');
        Schema::dropIfExists('prayer_schedules');
        Schema::dropIfExists('prayer_rules');
    }
};
