<?php

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Jobs\SendTelegram;
use App\Models\Deal;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;

use function Pest\Livewire\livewire;

beforeEach(function () {
    seedSales();
    config(['services.telegram' => ['token' => 'T', 'bot_username' => 'retan_bot', 'group_chat_id' => '-100', 'webhook_secret' => 's']]);
});

it('answers 403 on the admin panel for a blocked user', function () {
    $m = manager();
    $this->actingAs($m)->get('/admin')->assertSuccessful();
    $m->forceFill(['blocked_at' => now()])->save();
    $this->actingAs($m->fresh())->get('/admin')->assertForbidden();
});

it('does not let blocked_at be mass-assigned', function () {
    $m = manager();
    $m->fill(['blocked_at' => now()])->save();
    expect($m->fresh()->blocked_at)->toBeNull();
});

it('applies the director and admin rules to block and unblock', function () {
    $admin = User::factory()->withMfa()->create(['role' => Role::Admin]);
    $d = director();
    $m = manager();

    expect($d->can('block', $m))->toBeTrue()->and($d->can('unblock', $m))->toBeTrue()
        ->and($admin->can('block', $m))->toBeTrue()
        ->and($admin->can('block', $d))->toBeFalse()->and($admin->can('unblock', $d))->toBeFalse()
        ->and($d->can('block', $d))->toBeFalse()->and($admin->can('block', $admin))->toBeFalse()
        ->and($m->can('block', manager()))->toBeFalse();
});

it('refuses to delete a user who has deals', function () {
    $d = director();
    $seller = manager();
    Deal::factory()->create(['manager_id' => $seller->id]);
    $author = manager();
    Deal::factory()->create(['created_by' => $author->id]);
    $clean = manager();

    expect($d->can('delete', $seller))->toBeFalse()->and($d->can('delete', $author))->toBeFalse()
        ->and($d->can('delete', $clean))->toBeTrue();

    $this->actingAs($d);
    livewire(EditUser::class, ['record' => $seller->getRouteKey()])->assertActionHidden(DeleteAction::class);
    livewire(EditUser::class, ['record' => $clean->getRouteKey()])->assertActionVisible(DeleteAction::class);
});

it('blocks and unblocks from the edit page, unlinks telegram and logs it', function () {
    $d = director();
    $m = manager();
    $m->forceFill(['telegram_chat_id' => '555'])->save();
    $this->actingAs($d);

    livewire(EditUser::class, ['record' => $m->getRouteKey()])
        ->assertActionVisible('block')->assertActionHidden('unblock')
        ->callAction('block');

    $m->refresh();
    expect($m->blocked_at)->not->toBeNull()->and($m->telegram_chat_id)->toBeNull()
        ->and(Activity::where('event', 'blocked')->where('subject_id', $m->id)->where('causer_id', $d->id)->exists())->toBeTrue()
        ->and(Activity::where('event', 'telegram_unlinked')->where('subject_id', $m->id)->exists())->toBeTrue();

    livewire(EditUser::class, ['record' => $m->getRouteKey()])
        ->assertActionHidden('block')->assertActionVisible('unblock')
        ->callAction('unblock');

    expect($m->fresh()->blocked_at)->toBeNull()
        ->and(Activity::where('event', 'unblocked')->where('subject_id', $m->id)->where('causer_id', $d->id)->exists())->toBeTrue();
});

it('blocks from the users table', function () {
    $m = manager();
    $this->actingAs(director());
    livewire(ListUsers::class)->callTableAction('block', $m);
    expect($m->fresh()->blocked_at)->not->toBeNull();
});

it('treats a blocked user as having no telegram chat', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    $m = manager();
    $m->forceFill(['telegram_chat_id' => '555', 'blocked_at' => now()])->save();

    (new SendTelegram('user-only:'.$m->id, 'x'))->handle(app(App\Services\Telegram\TelegramClient::class));
    Http::assertNothingSent();

    (new SendTelegram('user:'.$m->id, 'x'))->handle(app(App\Services\Telegram\TelegramClient::class));
    Http::assertSent(fn ($r) => $r['chat_id'] === '-100');
});

it('skips blocked directors when sending to directors', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    $blocked = director();
    $blocked->forceFill(['telegram_chat_id' => '111', 'blocked_at' => now()])->save();
    $active = director();
    $active->forceFill(['telegram_chat_id' => '222'])->save();

    (new SendTelegram('directors', 'x'))->handle(app(App\Services\Telegram\TelegramClient::class));
    Http::assertSent(fn ($r) => $r['chat_id'] === '222');
    Http::assertNotSent(fn ($r) => $r['chat_id'] === '111');
});

it('presents the access events in Russian', function () {
    $m = manager();
    $this->actingAs(director());
    app(App\Services\UserBlocker::class)->block($m);
    app(App\Services\UserBlocker::class)->unblock($m);

    expect(App\Filament\Resources\Activities\ActivityPresenter::changes(Activity::where('event', 'blocked')->first()))->toBe(['Закрыл доступ'])
        ->and(App\Filament\Resources\Activities\ActivityPresenter::changes(Activity::where('event', 'unblocked')->first()))->toBe(['Открыл доступ']);
});
