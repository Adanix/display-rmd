<?php

namespace App\Enums;

enum DeviceStatus: string
{
    case PairingPending = 'pairing_pending';
    case Online = 'online';
    case Degraded = 'degraded';
    case Offline = 'offline';
    case Revoked = 'revoked';

    public function label(): string
    {
        return __('masjid.status.'.$this->value);
    }
}
