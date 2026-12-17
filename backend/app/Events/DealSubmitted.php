<?php

namespace App\Events;

use App\Models\Deal;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class DealSubmitted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Deal $deal) {}
}
