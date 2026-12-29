<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DisplaySnapshotPublished implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public readonly string $publishedAt;

    public function __construct(
        public readonly string $mosqueId,
        public readonly string $snapshotId,
        public readonly int $version,
        ?string $publishedAt = null,
    ) {
        $this->publishedAt = $publishedAt ?? now()->utc()->toIso8601String();
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("mosque.{$this->mosqueId}.display"),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'snapshot_id' => $this->snapshotId,
            'version' => $this->version,
            'published_at' => $this->publishedAt,
        ];
    }
}
