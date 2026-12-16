<?php

it('serves the admin login in Russian, Dushanbe time', function () {
    $this->get('/admin/login')->assertOk();
    expect(app()->getLocale())->toBe('ru')
        ->and(config('app.timezone'))->toBe('Asia/Dushanbe')
        ->and(config('database.default'))->toBe('mysql');
});
