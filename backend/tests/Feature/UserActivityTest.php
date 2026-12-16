<?php

use App\Enums\Role;
use App\Filament\Resources\Activities\ActivityPresenter;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

it('journals a created user without secrets', function () {
    $user = User::factory()->create(['name' => 'Саид', 'email' => 'said@retan.test', 'role' => Role::Manager, 'password' => 'secret-123']);
    $log = Activity::query()->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)->where('event', 'created')->firstOrFail();
    expect(collect($log->properties['attributes'])->sortKeys()->all())->toBe(['email' => 'said@retan.test', 'name' => 'Саид', 'role' => 'manager'])
        ->and(ActivityPresenter::object($log))->toBe('Пользователь Саид');
});

it('journals a role change with Russian labels', function () {
    $user = User::factory()->create(['role' => Role::Manager]);
    Activity::query()->delete();
    $user->update(['role' => Role::Admin]);
    $log = Activity::query()->latest('id')->firstOrFail();
    expect(Activity::count())->toBe(1)
        ->and(ActivityPresenter::changes($log))->toBe(['Роль: Менеджер → Администратор']);
});

it('journals a password change without any value', function () {
    $user = User::factory()->create();
    Activity::query()->delete();
    $user->update(['password' => 'brand-new-secret']);
    $log = Activity::query()->latest('id')->firstOrFail();
    expect(Activity::count())->toBe(1)
        ->and($log->description)->toBe('пароль изменён')
        ->and($log->event)->toBe('password_changed')
        ->and(ActivityPresenter::changes($log))->toBe(['Пароль изменён']);
});

it('never stores a password hash or MFA secret in the journal', function () {
    $user = User::factory()->withMfa()->create(['password' => 'secret-123']);
    $user->update(['password' => 'another-secret', 'name' => 'Новое имя', 'app_authentication_secret' => 'ZZZZSECRET']);
    $dump = Activity::query()->get()->toJson(JSON_UNESCAPED_UNICODE);
    expect($dump)->not->toContain($user->fresh()->password)
        ->and($dump)->not->toContain('another-secret')
        ->and($dump)->not->toContain('ZZZZSECRET')
        ->and($dump)->not->toContain('app_authentication')
        ->and($dump)->not->toContain('remember_token');
});
