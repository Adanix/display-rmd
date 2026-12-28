<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('display_settings')) {
            return;
        }

        $rows = DB::table('display_settings')->select(['id', 'settings'])->get();

        foreach ($rows as $row) {
            $decoded = is_string($row->settings) ? json_decode($row->settings, true) : null;
            if (! is_array($decoded)) {
                $decoded = [];
            }

            $currentTheme = $decoded['theme'] ?? null;
            if ($currentTheme === null || $currentTheme === '' || $currentTheme === 'navy') {
                $decoded['theme'] = 'sky';
                DB::table('display_settings')
                    ->where('id', $row->id)
                    ->update(['settings' => json_encode($decoded)]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('display_settings')) {
            return;
        }

        $rows = DB::table('display_settings')->select(['id', 'settings'])->get();

        foreach ($rows as $row) {
            $decoded = is_string($row->settings) ? json_decode($row->settings, true) : null;
            if (! is_array($decoded)) {
                continue;
            }

            if (($decoded['theme'] ?? null) === 'sky') {
                $decoded['theme'] = 'navy';
                DB::table('display_settings')
                    ->where('id', $row->id)
                    ->update(['settings' => json_encode($decoded)]);
            }
        }
    }
};
