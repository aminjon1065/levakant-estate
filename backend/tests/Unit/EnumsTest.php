<?php

use App\Enums\ApprovalReason;
use App\Enums\BookingStatus;
use App\Enums\DealStatus;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Enums\LostReason;
use App\Enums\UnitStatus;

it('maps leased to sold for the public', fn () =>
    expect(UnitStatus::Leased->public())->toBe('sold')
        ->and(UnitStatus::Free->public())->toBe('free')
        ->and(UnitStatus::Free->label())->toBe('Свободно'));

it('labels sales enums in Russian', function () {
    expect(LeadType::Prices->label())->toBe('Прислать цены и планировки')
        ->and(LeadStatus::Showing->label())->toBe('Показ назначен')
        ->and(LeadStatus::Showing->isOpen())->toBeTrue()
        ->and(LeadStatus::Booked->isOpen())->toBeFalse()
        ->and(BookingStatus::Converted->label())->toBe('Перешла в сделку')
        ->and(DealStatus::Pending->label())->toBe('На согласовании')
        ->and(ApprovalReason::NoListPrice->label())->toBe('Нет цены по прайсу')
        ->and(LostReason::BoughtElsewhere->label())->toBe('Купил в другом месте');
});
