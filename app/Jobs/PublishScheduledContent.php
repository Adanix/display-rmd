<?php

namespace App\Jobs;

use App\Enums\ContentStatus;
use App\Models\ContentItem;
use App\Models\Mosque;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PublishScheduledContent implements ShouldQueue
{
    use Queueable;

    public function handle(DisplaySnapshotService $snapshotService): void
    {
        $now = now()->utc();
        $affectedMosques = [];

        $items = ContentItem::query()
            ->where('status', ContentStatus::Scheduled->value)
            ->whereNotNull('publish_at')
            ->where('publish_at', '<=', $now)
            ->get();

        foreach ($items as $item) {
            $item->update([
                'status' => ContentStatus::Published,
                'published_at' => $now,
            ]);
            $affectedMosques[$item->mosque_id] = true;
        }

        foreach (array_keys($affectedMosques) as $mosqueId) {
            $mosque = Mosque::query()->find($mosqueId);
            if ($mosque !== null) {
                $snapshotService->publish($mosque);
            }
        }
    }
}
