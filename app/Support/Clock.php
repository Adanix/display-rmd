<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class Clock
{
    private ?CarbonImmutable $frozenAt = null;

    public function now(): CarbonImmutable
    {
        return $this->frozenAt ?? CarbonImmutable::now('UTC');
    }

    public function freezeAt(?CarbonImmutable $instant): void
    {
        $this->frozenAt = $instant?->utc();
    }
}
