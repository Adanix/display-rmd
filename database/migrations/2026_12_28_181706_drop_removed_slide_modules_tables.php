<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('playlist_entries')) {
            DB::table('playlist_entries')
                ->whereIn('slide_type', [
                    'content_item',
                    'donation_instruction',
                    'ramadan_activities',
                    'ramadan_activity',
                    'ramadan_finance',
                    'qurban',
                ])
                ->delete();

            if (Schema::hasColumn('playlist_entries', 'content_item_id')) {
                DB::table('playlist_entries')
                    ->whereNotNull('content_item_id')
                    ->delete();

                Schema::table('playlist_entries', function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('content_item_id');
                });
            }
        }

        if (Schema::hasTable('media_asset_usages')) {
            DB::table('media_asset_usages')
                ->whereIn('usable_type', [
                    'App\\Models\\Event',
                    'App\\Models\\Announcement',
                    'App\\Models\\EducationItem',
                    'App\\Models\\DonationInstruction',
                    'App\\Models\\QurbanSeason',
                    'App\\Models\\QurbanCow',
                ])
                ->delete();
        }

        if (Schema::hasTable('ramadan_activities')) {
            DB::table('ramadan_activities')
                ->whereIn('activity_type', ['kajian_ramadan', 'itikaf', 'general_activity'])
                ->delete();
        }

        if (Schema::hasTable('display_settings')) {
            $removedTypes = [
                'event',
                'announcement',
                'lelayu',
                'education',
                'donation_instruction',
                'ramadan_activity',
                'ramadan_finance',
                'qurban',
            ];
            $removedPrefixes = [
                'content:',
                'donation:',
                'ramadan_activities:',
                'ramadan_finance:',
                'qurban:',
            ];

            $rows = DB::table('display_settings')->get(['id', 'settings']);
            foreach ($rows as $row) {
                $settings = json_decode((string) $row->settings, true);
                if (! is_array($settings)) {
                    continue;
                }

                unset($settings['qris_pin_enabled']);

                if (isset($settings['enabled_slide_types']) && is_array($settings['enabled_slide_types'])) {
                    foreach ($removedTypes as $type) {
                        unset($settings['enabled_slide_types'][$type]);
                    }
                }

                if (isset($settings['disabled_slide_keys']) && is_array($settings['disabled_slide_keys'])) {
                    $settings['disabled_slide_keys'] = array_values(array_filter(
                        $settings['disabled_slide_keys'],
                        static function (mixed $key) use ($removedPrefixes): bool {
                            $str = (string) $key;
                            foreach ($removedPrefixes as $prefix) {
                                if (str_starts_with($str, $prefix)) {
                                    return false;
                                }
                            }

                            return true;
                        },
                    ));
                }

                DB::table('display_settings')
                    ->where('id', $row->id)
                    ->update(['settings' => json_encode($settings)]);
            }
        }

        Schema::dropIfExists('events');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('education_items');
        Schema::dropIfExists('content_items');
        Schema::dropIfExists('donation_instructions');
        Schema::dropIfExists('qurban_cows');
        Schema::dropIfExists('qurban_seasons');

        if (Schema::hasTable('permissions')) {
            $removedPermIds = DB::table('permissions')
                ->whereIn('slug', ['education.manage', 'education.review', 'donation.manage', 'donation.approve'])
                ->pluck('id')
                ->all();

            if ($removedPermIds !== []) {
                if (Schema::hasTable('permission_role')) {
                    DB::table('permission_role')
                        ->whereIn('permission_id', $removedPermIds)
                        ->delete();
                }

                DB::table('permissions')
                    ->whereIn('id', $removedPermIds)
                    ->delete();
            }
        }

        if (Schema::hasTable('display_snapshots')) {
            DB::table('display_snapshots')
                ->where('is_current', true)
                ->update(['is_current' => false]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('content_items')) {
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
        }

        if (! Schema::hasTable('events')) {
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
        }

        if (! Schema::hasTable('announcements')) {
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
        }

        if (! Schema::hasTable('education_items')) {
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
        }

        if (! Schema::hasTable('donation_instructions')) {
            Schema::create('donation_instructions', function (Blueprint $table): void {
                $table->ulid('id')->primary();
                $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
                $table->foreignUlid('fund_account_id')->constrained('fund_accounts')->restrictOnDelete();
                $table->string('recipient_name', 160);
                $table->string('bank_name', 80)->nullable();
                $table->text('account_number_encrypted')->nullable();
                $table->string('account_holder', 160)->nullable();
                $table->foreignUlid('qris_media_id')->nullable()->constrained('media_assets')->restrictOnDelete();
                $table->string('purpose', 32);
                $table->string('instruction_text', 300)->nullable();
                $table->boolean('is_pinned_qris')->default(false);
                $table->string('status', 24)->default('draft');
                $table->foreignUlid('verified_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->foreignUlid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('starts_at');
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();

                $table->index(['mosque_id', 'status', 'purpose']);
            });
        }

        if (! Schema::hasTable('qurban_seasons')) {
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
        }

        if (! Schema::hasTable('qurban_cows')) {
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
        }

        if (Schema::hasTable('playlist_entries') && ! Schema::hasColumn('playlist_entries', 'content_item_id')) {
            Schema::table('playlist_entries', function (Blueprint $table): void {
                $table->foreignUlid('content_item_id')->nullable()->after('mosque_id')->constrained('content_items')->cascadeOnDelete();
            });
        }
    }
};
