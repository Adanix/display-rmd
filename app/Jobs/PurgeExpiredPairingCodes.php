<?php

namespace App\Jobs;

use App\Models\TvPairingCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PurgeExpiredPairingCodes implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        TvPairingCode::query()
            ->where('expires_at', '<', now()->subDay())
            ->delete();
    }
}
