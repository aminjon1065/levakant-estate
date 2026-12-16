<?php

use Illuminate\Support\Facades\Route;

function ipFrom(string $remote, string $forwarded): string
{
    Route::get('/_ip', fn () => request()->ip());

    return test()->withHeaders(['X-Forwarded-For' => $forwarded])
        ->withServerVariables(['REMOTE_ADDR' => $remote])
        ->get('/_ip')
        ->getContent();
}

it('ignores X-Forwarded-For when no trusted proxies are configured', function () {
    expect(ipFrom('10.0.0.5', '203.0.113.7'))->toBe('10.0.0.5');
});

it('uses the forwarded client IP when the sender is a trusted proxy', function () {
    config(['crm.trusted_proxies' => '10.0.0.1']);

    expect(ipFrom('10.0.0.1', '203.0.113.7'))->toBe('203.0.113.7');
});

it('supports a comma list with spaces and CIDR ranges', function () {
    config(['crm.trusted_proxies' => '192.168.1.1, 10.0.0.0/24']);

    expect(ipFrom('10.0.0.9', '203.0.113.7'))->toBe('203.0.113.7');
});

it('ignores X-Forwarded-For from an address that is not a trusted proxy', function () {
    config(['crm.trusted_proxies' => '10.0.0.1']);

    expect(ipFrom('10.0.0.2', '203.0.113.7'))->toBe('10.0.0.2');
});

it('trusts every sender when set to *', function () {
    config(['crm.trusted_proxies' => '*']);

    expect(ipFrom('10.0.0.2', '203.0.113.7'))->toBe('203.0.113.7');
});
