<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EmergencyOverridePublished implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public readonly string $publishedAt;

    public function __construct(
        public readonly string $mosqueId,
        public readonly string $overrideId,
        public readonly string $level,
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
            'override_id' => $this->overrideId,
            'level' => $this->level,
            'published_at' => $this->publishedAt,
        ];
    }
}
