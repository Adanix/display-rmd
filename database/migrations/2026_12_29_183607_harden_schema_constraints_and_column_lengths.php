<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tv_devices') && Schema::hasColumn('tv_devices', 'last_snapshot_version')) {
            Schema::table('tv_devices', function (Blueprint $table): void {
                $table->string('last_snapshot_version', 64)->nullable()->change();
            });
        }

        if (Schema::hasTable('finance_entries') && Schema::hasColumn('finance_entries', 'idempotency_key')) {
            Schema::table('finance_entries', function (Blueprint $table): void {
                $table->dropUnique('finance_entries_idempotency_key_unique');
                $table->unique(['mosque_id', 'idempotency_key'], 'finance_entries_mosque_idempotency_unique');
            });
        }

        if (Schema::hasTable('playlist_entries') && Schema::hasColumn('playlist_entries', 'slide_type')) {
            Schema::table('playlist_entries', function (Blueprint $table): void {
                $table->string('slide_type', 32)->default('gallery')->change();
            });
        }

        if (Schema::hasTable('ramadan_activities') && Schema::hasColumn('ramadan_activities', 'starts_at')) {
            Schema::table('ramadan_activities', function (Blueprint $table): void {
                $table->dateTime('starts_at')->change();
                $table->dateTime('ends_at')->nullable()->change();
            });
        }

        if (Schema::hasTable('display_settings')) {
            DB::table('display_settings')
                ->select(['id', 'settings'])
                ->orderBy('id')
                ->chunk(100, function ($rows): void {
                    foreach ($rows as $row) {
                        $decoded = json_decode((string) $row->settings, true);
                        if (! is_array($decoded)) {
                            continue;
                        }

                        if (($decoded['serambi_auto_approve_public'] ?? true) !== false) {
                            $decoded['serambi_auto_approve_public'] = false;

                            DB::table('display_settings')
                                ->where('id', $row->id)
                                ->update([
                                    'settings' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                                    'updated_at' => now(),
                                ]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ramadan_activities') && Schema::hasColumn('ramadan_activities', 'starts_at')) {
            Schema::table('ramadan_activities', function (Blueprint $table): void {
                $table->timestamp('starts_at')->change();
                $table->timestamp('ends_at')->nullable()->change();
            });
        }

        if (Schema::hasTable('playlist_entries') && Schema::hasColumn('playlist_entries', 'slide_type')) {
            Schema::table('playlist_entries', function (Blueprint $table): void {
                $table->string('slide_type', 32)->default('content_item')->change();
            });
        }

        if (Schema::hasTable('finance_entries') && Schema::hasColumn('finance_entries', 'idempotency_key')) {
            Schema::table('finance_entries', function (Blueprint $table): void {
                $table->dropUnique('finance_entries_mosque_idempotency_unique');
                $table->unique('idempotency_key', 'finance_entries_idempotency_key_unique');
            });
        }

        if (Schema::hasTable('tv_devices') && Schema::hasColumn('tv_devices', 'last_snapshot_version')) {
            Schema::table('tv_devices', function (Blueprint $table): void {
                $table->ulid('last_snapshot_version')->nullable()->change();
            });
        }
    }
};
