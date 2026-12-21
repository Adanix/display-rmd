<?php

namespace App\Jobs;

use App\Enums\ContentStatus;
use App\Models\ContentItem;
use App\Models\DisplayOverride;
use App\Models\Mosque;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpirePublishedContent implements ShouldQueue
{
    use Queueable;

    public function handle(DisplaySnapshotService $snapshotService): void
    {
        $now = now()->utc();
        $affectedMosques = [];

        $expiredItems = ContentItem::query()
            ->where('status', ContentStatus::Published->value)
            ->where(function ($query) use ($now): void {
                $query->where(function ($q) use ($now): void {
                    $q->whereNotNull('ends_at')->where('ends_at', '<=', $now);
                })->orWhere(function ($q) use ($now): void {
                    $q->whereNotNull('unpublish_at')->where('unpublish_at', '<=', $now);
                });
            })
            ->get();

        foreach ($expiredItems as $item) {
            $item->update(['status' => ContentStatus::Archived]);
            $affectedMosques[$item->mosque_id] = true;
        }

        $expiredOverrides = DisplayOverride::query()
            ->where('status', 'active')
            ->where('ends_at', '<=', $now)
            ->get();

        foreach ($expiredOverrides as $override) {
            $override->update(['status' => 'expired', 'ended_at' => $now]);
            $affectedMosques[$override->mosque_id] = true;
        }

        foreach (array_keys($affectedMosques) as $mosqueId) {
            $mosque = Mosque::query()->find($mosqueId);
            if ($mosque !== null) {
                $snapshotService->publish($mosque);
            }
        }
    }
}
