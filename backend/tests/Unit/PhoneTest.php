<?php

use App\Support\Phone;

it('normalizes phones', fn (string $raw, ?string $expected) => expect(Phone::normalize($raw))->toBe($expected))->with([
    ['+992 93 123-45-67', '+992931234567'],
    ['93 123 45 67', '+992931234567'],
    ['992931234567', '+992931234567'],
    ['00992931234567', '+992931234567'],
    ['+7 916 123-45-67', '+79161234567'],
    ['+90 532 123 45 67', '+905321234567'],
    ['+992 93 123 45', null],
    ['12345', null],
    ['телефон', null],
]);

it('formats and masks', function () {
    expect(Phone::format('+992931234567'))->toBe('+992 93 123 45 67')
        ->and(Phone::mask('+992931234567'))->toBe('+992 93 ••• •• 67')
        ->and(Phone::format('+79161234567'))->toBe('+79161234567')
        ->and(Phone::mask('+79161234567'))->toBe('+7916 ••• 67');
});
