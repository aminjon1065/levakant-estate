<?php

use App\Enums\UnitStatus;

it('maps leased to sold for the public', fn () =>
    expect(UnitStatus::Leased->public())->toBe('sold')
        ->and(UnitStatus::Free->public())->toBe('free')
        ->and(UnitStatus::Free->label())->toBe('Свободно'));
