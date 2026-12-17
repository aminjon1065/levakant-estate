<?php

namespace App\Events;

use App\Models\Client;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class ContactDue implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Client $client) {}
}
