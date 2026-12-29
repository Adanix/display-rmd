<?php

namespace App\Jobs;

use App\Models\TvPairingCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class PurgeExpiredPairingCodes implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('purge-pairing-codes'))->expireAfter(60),
        ];
    }

    public function handle(): void
    {
        TvPairingCode::query()
            ->where('expires_at', '<', now()->subDay())
            ->delete();
    }
}
