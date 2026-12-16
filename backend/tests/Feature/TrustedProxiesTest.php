<?php

use Illuminate\Support\Facades\Route;

it('ignores X-Forwarded-For when no trusted proxies are configured', function () {
    Route::get('/_ip', fn () => request()->ip());

    $this->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
        ->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->get('/_ip')
        ->assertContent('10.0.0.5');
});
