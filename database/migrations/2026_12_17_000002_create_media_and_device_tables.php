<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('title', 160);
            $table->string('kind', 24)->default('image');
            $table->string('storage_disk', 40)->default('local');
            $table->string('object_key', 512);
            $table->string('derivative_tv_key', 512)->nullable();
            $table->string('derivative_thumb_key', 512)->nullable();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->char('checksum', 64);
            $table->string('crop_mode', 20)->default('contain');
            $table->string('status', 20)->default('processing');
            $table->boolean('show_in_gallery')->default(false);
            $table->foreignUlid('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['mosque_id', 'status']);
            $table->index(['mosque_id', 'kind', 'show_in_gallery']);
        });

        Schema::create('media_asset_usages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('media_asset_id')->constrained('media_assets')->restrictOnDelete();
            $table->string('usable_type', 120);
            $table->ulid('usable_id');
            $table->string('field_name', 60)->default('media');
            $table->timestamps();

            $table->unique(['media_asset_id', 'usable_type', 'usable_id', 'field_name'], 'media_usage_unique');
            $table->index(['usable_type', 'usable_id']);
        });

        Schema::create('tv_devices', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('location_label', 120)->nullable();
            $table->char('token_hash', 64)->unique();
            $table->string('status', 20)->default('pairing_pending');
            $table->string('app_version', 40)->nullable();
            $table->string('browser_class', 120)->nullable();
            $table->string('resolution', 32)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->ulid('last_snapshot_version')->nullable();
            $table->string('last_prayer_state', 32)->nullable();
            $table->integer('clock_offset_ms')->nullable();
            $table->boolean('audio_unlocked')->default(false);
            $table->json('cache_metrics')->nullable();
            $table->string('last_error_code', 80)->nullable();
            $table->string('last_error_message', 240)->nullable();
            $table->timestamp('paired_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['mosque_id', 'status', 'last_seen_at']);
        });

        Schema::create('tv_pairing_codes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('device_name', 120)->nullable();
            $table->char('code_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['mosque_id', 'expires_at', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tv_pairing_codes');
        Schema::dropIfExists('tv_devices');
        Schema::dropIfExists('media_asset_usages');
        Schema::dropIfExists('media_assets');
    }
};
