<?php

namespace App\Jobs;

use App\Models\DisplayOverride;
use App\Models\Mosque;
use App\Models\PlaylistEntry;
use App\Models\RunningText;
use App\Models\SerambiBooking;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExpirePublishedContent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [10, 30];

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('expire-published-content'))->expireAfter(90),
        ];
    }

    public function handle(DisplaySnapshotService $snapshotService, AuditLogService $audit): void
    {
        $now = now()->utc();
        $windowStart = $now->copy()->subMinutes(2);
        $affectedMosques = [];

        $expiredOverrides = DisplayOverride::query()
            ->where('status', 'active')
            ->whereNull('ended_at')
            ->where('ends_at', '<=', $now)
            ->get();

        foreach ($expiredOverrides as $override) {
            $updated = DisplayOverride::query()
                ->whereKey($override->id)
                ->where('status', 'active')
                ->whereNull('ended_at')
                ->update([
                    'status' => 'expired',
                    'ended_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($updated > 0) {
                $affectedMosques[$override->mosque_id] = true;
                $audit->record(
                    action: 'display.emergency_expired',
                    mosqueId: $override->mosque_id,
                    target: $override,
                    after: ['status' => 'expired'],
                );
            }
        }

        // Detect newly activated/expired scheduled RunningText, PlaylistEntry, or ended SerambiBooking
        $rtMosques = RunningText::query()
            ->where('enabled', true)
            ->where(function ($q) use ($windowStart, $now): void {
                $q->whereBetween('starts_at', [$windowStart, $now])
                    ->orWhereBetween('ends_at', [$windowStart, $now]);
            })
            ->pluck('mosque_id');

        $peMosques = PlaylistEntry::query()
            ->where('enabled', true)
            ->where(function ($q) use ($windowStart, $now): void {
                $q->whereBetween('active_from', [$windowStart, $now])
                    ->orWhereBetween('active_until', [$windowStart, $now]);
            })
            ->pluck('mosque_id');

        $serambiMosques = SerambiBooking::query()
            ->where('status', 'approved')
            ->where('show_on_tv', true)
            ->whereBetween('ends_at', [$windowStart, $now])
            ->pluck('mosque_id');

        foreach ($rtMosques->merge($peMosques)->merge($serambiMosques)->unique() as $mosqueId) {
            $affectedMosques[(string) $mosqueId] = true;
        }

        foreach (array_keys($affectedMosques) as $mosqueId) {
            try {
                $mosque = Mosque::query()->whereKey($mosqueId)->where('is_active', true)->first();
                if ($mosque !== null) {
                    $snapshotService->publish($mosque);
                }
            } catch (Throwable $e) {
                Log::warning('Failed to republish snapshot during ExpirePublishedContent.', [
                    'mosque_id' => $mosqueId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
