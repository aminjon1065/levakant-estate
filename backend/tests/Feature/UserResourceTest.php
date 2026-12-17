<?php

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Database\Seeders\DemoUsersSeeder;
use Filament\Actions\DeleteAction;

use function Pest\Livewire\livewire;

it('lets an admin manage users but not appoint a director', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    livewire(ListUsers::class)->assertOk();
    livewire(CreateUser::class)
        ->fillForm(['name' => 'Ш', 'email' => 's@retan.test', 'role' => 'director', 'password' => 'secret-123'])
        ->call('create')->assertHasFormErrors(['role']);
    expect(User::where('email', 's@retan.test')->exists())->toBeFalse();
});

it('lets an admin create a manager with a hashed password', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    livewire(CreateUser::class)
        ->fillForm(['name' => 'Ш', 'email' => 's@retan.test', 'role' => 'manager', 'password' => 'secret-123'])
        ->call('create')->assertHasNoFormErrors();
    $u = User::firstWhere('email', 's@retan.test');
    expect($u->role)->toBe(Role::Manager)
        ->and($u->password)->not->toBe('secret-123')
        ->and(Hash::check('secret-123', $u->password))->toBeTrue();
});

it('lets a director appoint a director', function () {
    $this->actingAs(User::factory()->withMfa()->create(['role' => Role::Director]));
    livewire(CreateUser::class)
        ->fillForm(['name' => 'Ш', 'email' => 's@retan.test', 'role' => 'director', 'password' => 'secret-123'])
        ->call('create')->assertHasNoFormErrors();
    expect(User::firstWhere('email', 's@retan.test')->role)->toBe(Role::Director);
});

it('rejects short passwords and duplicate emails', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $existing = User::factory()->create();
    livewire(CreateUser::class)
        ->fillForm(['name' => 'Ш', 'email' => $existing->email, 'role' => 'manager', 'password' => 'short'])
        ->call('create')->assertHasFormErrors(['email', 'password']);
});

it('keeps the password when left blank on edit', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $m = User::factory()->create(['role' => Role::Manager, 'password' => 'old-password-1']);
    $old = $m->password;
    livewire(EditUser::class, ['record' => $m->getRouteKey()])
        ->fillForm(['name' => 'Новое имя', 'password' => ''])
        ->call('save')->assertHasNoFormErrors();
    expect($m->refresh()->name)->toBe('Новое имя')->and($m->password)->toBe($old);
});

it('changes the password when filled on edit', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $m = User::factory()->create(['role' => Role::Manager]);
    livewire(EditUser::class, ['record' => $m->getRouteKey()])
        ->fillForm(['password' => 'brand-new-pass'])
        ->call('save')->assertHasNoFormErrors();
    expect(Hash::check('brand-new-pass', $m->refresh()->password))->toBeTrue();
});

it('keeps managers out of users', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get(UserResource::getUrl('index'))->assertForbidden();
});

it('stops an admin from editing or deleting a director', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $d = User::factory()->withMfa()->create(['role' => Role::Director]);
    $this->get(UserResource::getUrl('edit', ['record' => $d]))->assertForbidden();
    expect(auth()->user()->can('update', $d))->toBeFalse()
        ->and(auth()->user()->can('delete', $d))->toBeFalse();
});

it('stops an admin from promoting someone to director on edit', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $m = User::factory()->create(['role' => Role::Manager]);
    livewire(EditUser::class, ['record' => $m->getRouteKey()])
        ->fillForm(['role' => 'director'])
        ->call('save')->assertHasFormErrors(['role']);
    expect($m->refresh()->role)->toBe(Role::Manager);
});

it('lets a director edit and delete others', function () {
    $this->actingAs(User::factory()->withMfa()->create(['role' => Role::Director]));
    $m = User::factory()->create(['role' => Role::Manager]);
    livewire(EditUser::class, ['record' => $m->getRouteKey()])
        ->callAction(DeleteAction::class);
    expect(User::find($m->id))->toBeNull();
});

it('does not let anyone delete themself', function () {
    foreach ([Role::Director, Role::Admin] as $role) {
        $me = User::factory()->withMfa()->create(['role' => $role]);
        $this->actingAs($me);
        expect($me->can('delete', $me))->toBeFalse();
        livewire(EditUser::class, ['record' => $me->getRouteKey()])
            ->assertActionHidden(DeleteAction::class);
    }
});

it('does not let anyone change their own role', function () {
    $me = User::factory()->withMfa()->create(['role' => Role::Director]);
    $this->actingAs($me);
    livewire(EditUser::class, ['record' => $me->getRouteKey()])
        ->fillForm(['role' => 'manager'])
        ->call('save');
    expect($me->refresh()->role)->toBe(Role::Director);
});

it('creates a user from the console', function () {
    $this->artisan('crm:user', ['email' => 'boss@retan.test', '--name' => 'Руководитель', '--role' => 'director'])
        ->expectsQuestion('Пароль', 'secret-123')->assertSuccessful();
    $u = User::firstWhere('email', 'boss@retan.test');
    expect($u->role)->toBe(Role::Director)
        ->and(Hash::check('secret-123', $u->password))->toBeTrue();
});

it('refuses bad console input', function () {
    User::factory()->create(['email' => 'dup@retan.test']);
    $this->artisan('crm:user', ['email' => 'dup@retan.test'])->expectsQuestion('Пароль', 'secret-123')->assertFailed();
    $this->artisan('crm:user', ['email' => 'not-an-email'])->expectsQuestion('Пароль', 'secret-123')->assertFailed();
    $this->artisan('crm:user', ['email' => 'a@retan.test', '--role' => 'boss'])->expectsQuestion('Пароль', 'secret-123')->assertFailed();
    $this->artisan('crm:user', ['email' => 'b@retan.test'])->expectsQuestion('Пароль', 'short')->assertFailed();
    expect(User::count())->toBe(1);
});

it('does not let an admin bulk-delete a director', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $d = User::factory()->withMfa()->create(['role' => Role::Director]);
    $m = User::factory()->create(['role' => Role::Manager]);
    livewire(ListUsers::class)->callTableBulkAction('delete', [$d, $m]);
    expect(User::find($d->id))->not->toBeNull();
});

it('does not let a director bulk-delete themself', function () {
    $me = User::factory()->withMfa()->create(['role' => Role::Director]);
    $m = User::factory()->create(['role' => Role::Manager]);
    $this->actingAs($me);
    livewire(ListUsers::class)->callTableBulkAction('delete', [$me, $m]);
    expect(User::find($me->id))->not->toBeNull();
});

it('does not seed demo users outside local', function () {
    $this->app['env'] = 'production';
    (new DemoUsersSeeder)->run();
    expect(User::count())->toBe(0);
});
