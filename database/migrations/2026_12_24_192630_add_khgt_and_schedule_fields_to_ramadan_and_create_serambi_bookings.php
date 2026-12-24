<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ramadan_seasons', function (Blueprint $table): void {
            $table->unsignedTinyInteger('duration_days')->default(30)->after('eid_fitri_date');
            $table->string('calendar_source', 20)->default('manual')->after('duration_days');
            $table->timestamp('khgt_synced_at')->nullable()->after('calendar_source');
            $table->json('khgt_metadata')->nullable()->after('khgt_synced_at');
            $table->unsignedTinyInteger('pre_ramadan_display_days')->default(7)->after('khgt_metadata');
            $table->boolean('force_show_now')->default(false)->after('pre_ramadan_display_days');
            $table->boolean('tarawih_use_prayer_schedule')->default(true)->after('force_show_now');
            $table->unsignedSmallInteger('tarawih_after_isya_minutes')->default(90)->after('tarawih_use_prayer_schedule');
            $table->string('tarawih_switch_time', 5)->default('21:00')->after('tarawih_after_isya_minutes');
            $table->string('kuliah_subuh_switch_time', 5)->default('06:15')->after('tarawih_switch_time');
            $table->string('buka_bersama_switch_time', 5)->default('18:30')->after('kuliah_subuh_switch_time');
        });

        Schema::table('ramadan_activities', function (Blueprint $table): void {
            $table->unsignedTinyInteger('ramadan_day')->nullable()->after('activity_type');
            $table->string('mc_name', 160)->nullable()->after('speaker_name');
            $table->string('topic', 200)->nullable()->after('mc_name');

            $table->index(['ramadan_season_id', 'activity_type', 'ramadan_day'], 'ramadan_activities_season_type_day_idx');
        });

        Schema::create('serambi_bookings', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('booking_code', 24)->unique();
            $table->string('event_name', 160);
            $table->string('category', 32)->default('rapat');
            $table->string('organizer_name', 160);
            $table->string('contact_name', 120);
            $table->string('contact_phone', 32);
            $table->string('area_name', 120)->default('Serambi Masjid');
            $table->date('booking_date');
            $table->date('display_from_date');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('estimated_participants')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('approved');
            $table->boolean('show_on_tv')->default(true);
            $table->string('submitted_via', 20)->default('public_form');
            $table->string('submitted_ip', 45)->nullable();
            $table->foreignUlid('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['mosque_id', 'status', 'show_on_tv', 'display_from_date', 'ends_at'], 'serambi_bookings_tv_lookup_idx');
            $table->index(['mosque_id', 'booking_date', 'area_name', 'status'], 'serambi_bookings_conflict_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serambi_bookings');

        Schema::table('ramadan_activities', function (Blueprint $table): void {
            $table->dropIndex('ramadan_activities_season_type_day_idx');
            $table->dropColumn(['ramadan_day', 'mc_name', 'topic']);
        });

        Schema::table('ramadan_seasons', function (Blueprint $table): void {
            $table->dropColumn([
                'duration_days',
                'calendar_source',
                'khgt_synced_at',
                'khgt_metadata',
                'pre_ramadan_display_days',
                'force_show_now',
                'tarawih_use_prayer_schedule',
                'tarawih_after_isya_minutes',
                'tarawih_switch_time',
                'kuliah_subuh_switch_time',
                'buka_bersama_switch_time',
            ]);
        });
    }
};
