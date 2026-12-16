<?php

use App\Support\Money;

it('formats somoni', fn () =>
    expect(Money::format(441595))->toBe("441\u{00A0}595")->and(Money::format(null))->toBe('по запросу'));
