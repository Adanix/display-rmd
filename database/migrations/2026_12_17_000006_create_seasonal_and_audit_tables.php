<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ramadan_seasons', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->unsignedSmallInteger('hijri_year');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('eid_fitri_date')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->unique(['mosque_id', 'hijri_year']);
            $table->index(['mosque_id', 'status']);
        });

        Schema::create('ramadan_activities', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('ramadan_season_id')->constrained('ramadan_seasons')->cascadeOnDelete();
            $table->string('activity_type', 32);
            $table->string('title', 160);
            $table->string('speaker_name', 160)->nullable();
            $table->date('date');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('venue', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignUlid('poster_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->timestamps();

            $table->index(['ramadan_season_id', 'date', 'status']);
            $table->index(['mosque_id', 'activity_type', 'date']);
        });

        Schema::create('qurban_seasons', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->unsignedSmallInteger('hijri_year');
            $table->date('eid_adha_date');
            $table->boolean('countdown_enabled')->default(true);
            $table->boolean('show_confirmed_count')->default(false);
            $table->unsignedSmallInteger('target_cows')->nullable();
            $table->timestamp('slaughter_starts_at')->nullable();
            $table->timestamp('distribution_starts_at')->nullable();
            $table->string('venue', 160)->nullable();
            $table->string('distribution_venue', 160)->nullable();
            $table->text('distribution_info')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->text('date_override_reason')->nullable();
            $table->foreignUlid('overridden_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'hijri_year']);
            $table->index(['mosque_id', 'status']);
        });

        Schema::create('qurban_cows', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('qurban_season_id')->constrained('qurban_seasons')->cascadeOnDelete();
            $table->string('public_reference', 40);
            $table->string('status', 20)->default('pledged');
            $table->timestamp('received_at')->nullable();
            $table->string('participant_private_label', 160)->nullable();
            $table->boolean('public_name_consent')->default(false);
            $table->foreignUlid('attachment_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->text('status_change_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['qurban_season_id', 'public_reference']);
            $table->index(['mosque_id', 'qurban_season_id', 'status']);
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->nullable()->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('actor_device_id')->nullable()->constrained('tv_devices')->restrictOnDelete();
            $table->string('action', 100);
            $table->string('target_type', 100)->nullable();
            $table->ulid('target_id')->nullable();
            $table->string('correlation_id', 64)->nullable();
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['mosque_id', 'created_at']);
            $table->index(['actor_user_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('integration_sync_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('provider', 32);
            $table->string('operation', 80);
            $table->string('status', 20);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->json('redacted_metadata')->nullable();
            $table->timestamps();

            $table->index(['mosque_id', 'provider', 'status', 'started_at'], 'integration_sync_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_sync_logs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('qurban_cows');
        Schema::dropIfExists('qurban_seasons');
        Schema::dropIfExists('ramadan_activities');
        Schema::dropIfExists('ramadan_seasons');
    }
};
