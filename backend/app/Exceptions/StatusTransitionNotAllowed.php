<?php

namespace App\Exceptions;

use App\Enums\UnitStatus;
use DomainException;

class StatusTransitionNotAllowed extends DomainException
{
    public static function between(UnitStatus $from, UnitStatus $to): self
    {
        return new self("Нельзя вручную сменить статус «{$from->label()}» на «{$to->label()}»");
    }
}
