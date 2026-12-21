<?php

namespace App\Jobs;

use App\Models\Mosque;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class BuildDisplaySnapshot implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $mosqueId,
        public readonly ?string $publishedByUserId = null,
    ) {}

    public function handle(DisplaySnapshotService $snapshotService): void
    {
        $mosque = Mosque::query()->find($this->mosqueId);

        if ($mosque === null) {
            return;
        }

        $actor = $this->publishedByUserId !== null
            ? User::query()->find($this->publishedByUserId)
            : null;

        $snapshotService->publish($mosque, $actor);
    }
}
