<?php

namespace App\Events;

use App\Models\Deal;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class DealActivated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Deal $deal) {}
}
