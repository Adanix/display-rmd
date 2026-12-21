<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('type', 32);
            $table->string('title', 160);
            $table->text('body')->nullable();
            $table->char('language', 2)->default('id');
            $table->string('status', 20)->default('draft');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('unpublish_at')->nullable();
            $table->smallInteger('priority')->default(0);
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['mosque_id', 'status', 'starts_at', 'ends_at', 'priority'], 'content_items_eligibility_idx');
            $table->index(['mosque_id', 'type', 'status']);
        });

        Schema::create('events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('content_item_id')->constrained('content_items')->cascadeOnDelete();
            $table->string('slug', 180);
            $table->string('category', 32);
            $table->string('speaker_name', 160)->nullable();
            $table->string('theme', 200)->nullable();
            $table->string('book_title', 200)->nullable();
            $table->string('audience', 20)->default('umum');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('venue', 160)->nullable();
            $table->foreignUlid('poster_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'slug']);
            $table->index(['mosque_id', 'starts_at', 'category']);
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('content_item_id')->constrained('content_items')->cascadeOnDelete();
            $table->string('category', 24);
            $table->string('severity', 16)->default('standard');
            $table->boolean('show_on_reconnect')->default(false);
            $table->text('extension_reason')->nullable();
            $table->foreignUlid('poster_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->boolean('public_contact_confirmed')->default(false);
            $table->string('public_contact_info', 160)->nullable();
            $table->timestamps();

            $table->index(['mosque_id', 'category', 'severity']);
        });

        Schema::create('education_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('content_item_id')->constrained('content_items')->cascadeOnDelete();
            $table->string('education_type', 24);
            $table->text('arabic_text')->nullable();
            $table->text('translation');
            $table->string('source_name', 160);
            $table->string('reference', 80);
            $table->string('grade', 100)->nullable();
            $table->string('context_note', 500)->nullable();
            $table->foreignUlid('poster_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->foreignUlid('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['mosque_id', 'education_type', 'reviewed_at']);
        });

        Schema::create('display_settings', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->unique()->constrained('mosques')->restrictOnDelete();
            $table->json('settings');
            $table->unsignedBigInteger('version')->default(1);
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('running_texts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('text', 180);
            $table->smallInteger('priority')->default(0);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['mosque_id', 'enabled', 'position']);
        });

        Schema::create('playlist_entries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('content_item_id')->nullable()->constrained('content_items')->cascadeOnDelete();
            $table->string('slide_type', 32)->default('content_item');
            $table->ulid('reference_id')->nullable();
            $table->string('label', 160)->nullable();
            $table->unsignedInteger('position');
            $table->unsignedSmallInteger('duration_seconds')->default(25);
            $table->boolean('enabled')->default(true);
            $table->timestamp('active_from')->nullable();
            $table->timestamp('active_until')->nullable();
            $table->json('schedule_rule')->nullable();
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'position']);
            $table->index(['mosque_id', 'enabled', 'position']);
        });

        Schema::create('display_snapshots', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->unsignedBigInteger('version');
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->longText('payload');
            $table->char('checksum', 64);
            $table->foreignUlid('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at');
            $table->boolean('is_current')->default(false);
            $table->timestamps();

            $table->unique(['mosque_id', 'version']);
            $table->index(['mosque_id', 'is_current']);
        });

        Schema::create('display_overrides', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('level', 16);
            $table->string('category', 40)->default('safety');
            $table->string('title', 160);
            $table->text('body');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('show_on_reconnect')->default(true);
            $table->string('status', 20)->default('active');
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('confirmed_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->text('reason');
            $table->timestamps();

            $table->index(['mosque_id', 'status', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_overrides');
        Schema::dropIfExists('display_snapshots');
        Schema::dropIfExists('playlist_entries');
        Schema::dropIfExists('running_texts');
        Schema::dropIfExists('display_settings');
        Schema::dropIfExists('education_items');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('events');
        Schema::dropIfExists('content_items');
    }
};
