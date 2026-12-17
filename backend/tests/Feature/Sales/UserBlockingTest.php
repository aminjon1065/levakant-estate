<?php

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Jobs\SendTelegram;
use App\Models\Deal;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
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

it('clears a pending link on block and refuses to complete it', function () {
    $m = manager();
    $this->actingAs(director());
    $code = Illuminate\Support\Str::after(app(App\Services\Telegram\TelegramLinker::class)->start($m), 'start=');
    app(App\Services\UserBlocker::class)->block($m);
    expect($m->fresh()->telegram_link_hash)->toBeNull()->and($m->fresh()->telegram_link_expires_at)->toBeNull();

    // Ссылка, выданная до блокировки и сохранённая у себя, тоже не работает.
    $m2 = manager();
    $code2 = Illuminate\Support\Str::after(app(App\Services\Telegram\TelegramLinker::class)->start($m2), 'start=');
    $m2->forceFill(['blocked_at' => now()])->save();
    expect(app(App\Services\Telegram\TelegramLinker::class)->complete($code2, '999'))->toBeNull()
        ->and($m2->fresh()->telegram_chat_id)->toBeNull();
});

it('hides block for an admin on a director and for anyone on themselves', function () {
    $admin = User::factory()->withMfa()->create(['role' => Role::Admin]);
    $d = director();
    $this->actingAs($admin);
    livewire(EditUser::class, ['record' => $d->getRouteKey()])->assertForbidden();
    livewire(ListUsers::class)->assertActionHidden(TestAction::make('block')->table($d));
    livewire(EditUser::class, ['record' => $admin->getRouteKey()])->assertActionHidden('block');
    livewire(ListUsers::class)->assertActionHidden(TestAction::make('block')->table($admin));

    $this->actingAs($d);
    livewire(EditUser::class, ['record' => $d->getRouteKey()])->assertActionHidden('block');
    livewire(ListUsers::class)->assertActionHidden(TestAction::make('block')->table($d));
    livewire(ListUsers::class)->assertActionVisible(TestAction::make('block')->table($admin));
});

it('bulk-deletes only users without deals', function () {
    $seller = manager();
    Deal::factory()->create(['manager_id' => $seller->id]);
    $clean = manager();
    $this->actingAs(director());
    livewire(ListUsers::class)->selectTableRecords([$seller->getKey(), $clean->getKey()])
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());
    expect(User::find($seller->id))->not->toBeNull()->and(User::find($clean->id))->toBeNull();
});

it('releases the blocked manager\'s clients with one journal entry each, and unblock does not restore them', function () {
    $d = director();
    $m = manager('Иван');
    $other = manager('Алишер');
    $a = clientWith('+992931234561', $m);
    $b = clientWith('+992931234562', $m);
    $c = clientWith('+992931234563', $other);
    $this->actingAs($d);

    app(App\Services\UserBlocker::class)->block($m);

    expect($a->fresh()->manager_id)->toBeNull()->and($b->fresh()->manager_id)->toBeNull()
        ->and($c->fresh()->manager_id)->toBe($other->id);
    $released = Activity::where('event', 'manager_released')->orderBy('subject_id')->get();
    expect($released->pluck('subject_id')->all())->toBe([$a->id, $b->id])
        ->and($released->pluck('causer_id')->unique()->all())->toBe([$d->id])
        ->and(Activity::forSubject($a)->where('event', 'updated')->exists())->toBeFalse()
        ->and(App\Filament\Resources\Activities\ActivityPresenter::changes($released->first()))
        ->toBe(['Ответственный снят: доступ сотрудника закрыт']);
    $timeline = App\Filament\Resources\Clients\Schemas\ClientTimeline::entries($a->fresh(), $d);
    expect($timeline[0]['lines'])->toBe(['Ответственный снят: доступ сотрудника закрыт'])
        ->and($timeline[0]['who'])->toBe($d->name);

    app(App\Services\UserBlocker::class)->unblock($m);
    expect($a->fresh()->manager_id)->toBeNull()->and($b->fresh()->manager_id)->toBeNull();
});

it('puts a new site lead of a released client in another manager\'s unassigned list, and lets them take it', function () {
    Queue::fake();
    $m = manager('Иван');
    $client = clientWith('+992931234567', $m);
    $this->actingAs(director());
    app(App\Services\UserBlocker::class)->block($m);

    $lead = app(App\Services\Leads\LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '+992931234567']);
    expect($lead->client_id)->toBe($client->id);

    $other = manager('Алишер');
    expect(app(App\Services\Tasks\TodayTasks::class)->for($other)['unassigned']->pluck('id')->all())->toBe([$lead->id]);

    $this->actingAs($other);
    livewire(App\Filament\Resources\Leads\Pages\ListLeads::class)->callAction(TestAction::make('take')->table($lead));
    expect($client->fresh()->manager_id)->toBe($other->id);
});
