<?php

use App\Enums\Role;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Facades\Filament;

it('sends guests to login', fn () => $this->get('/admin')->assertRedirect('/admin/login'));

it('lets a manager in', fn () =>
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))->get('/admin')->assertOk());

it('makes a director set up 2FA first', fn () =>
    $this->actingAs(User::factory()->create(['role' => Role::Director]))->get('/admin')
        ->assertRedirect(Filament::getPanel('admin')->getProfileUrl()));

it('lets a director with 2FA in', fn () =>
    $this->actingAs(User::factory()->withMfa()->create(['role' => Role::Director]))->get('/admin')->assertOk());

it('lets a director without 2FA reach the profile page', fn () =>
    $this->actingAs(User::factory()->create(['role' => Role::Director]))
        ->get(Filament::getPanel('admin')->getProfileUrl())->assertOk());

it('lets an admin in without 2FA and sends them to users', fn () =>
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->get('/admin')
        ->assertRedirect(UserResource::getUrl('index')));

it('allows every role into the panel', function () {
    $panel = Filament::getPanel('admin');
    foreach (Role::cases() as $role) {
        expect(User::factory()->make(['role' => $role])->canAccessPanel($panel))->toBeTrue();
    }
});

it('keeps secrets out of serialization', function () {
    $user = User::factory()->withMfa()->create();
    expect($user->toArray())->not->toHaveKeys(['app_authentication_secret', 'app_authentication_recovery_codes', 'password']);
});
