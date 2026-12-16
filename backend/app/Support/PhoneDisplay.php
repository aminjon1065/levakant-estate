<?php

namespace App\Support;

use App\Models\Client;
use App\Models\User;

class PhoneDisplay
{
    /** Полный номер — тем, кто вправе вести клиента; остальным — со скрытой серединой. */
    public static function for(User $viewer, Client $client, string $phone): string
    {
        return SalesAccess::canWorkClient($viewer, $client) ? Phone::format($phone) : Phone::mask($phone);
    }
}
