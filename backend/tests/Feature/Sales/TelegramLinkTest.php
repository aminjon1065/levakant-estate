<?php

use App\Enums\Role;
use App\Jobs\SendTelegram;
use App\Models\User;
use App\Services\Telegram\TelegramLinker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedSales();
    config(['services.telegram' => ['token' => 'T', 'bot_username' => 'retan_bot', 'group_chat_id' => '-100', 'webhook_secret' => 'secret']]);
    Queue::fake();
});

$start = fn (string $code, string $secret = 'secret') => test()->postJson('/api/telegram/webhook',
    ['message' => ['text' => "/start {$code}", 'chat' => ['id' => 777, 'type' => 'private']]],
    ['X-Telegram-Bot-Api-Secret-Token' => $secret]);

it('links a chat through the bot', function () use ($start) {
    $m = manager();
    $link = app(TelegramLinker::class)->start($m);
    expect($link)->toStartWith('https://t.me/retan_bot?start=');
    $start(Str::after($link, 'start='))->assertOk();
    expect($m->fresh()->telegram_chat_id)->toBe('777')->and($m->fresh()->telegram_link_hash)->toBeNull()
        ->and($m->fresh()->telegram_link_expires_at)->toBeNull();
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'chat:777' && str_contains($j->html, 'Готово'));
    $log = Activity::where('event', 'telegram_linked')->first();
    expect($log)->not->toBeNull()->and($log->subject_id)->toBe($m->id)->and(json_encode($log->getAttributes()))->not->toContain('777');
});

it('stores only the hash of a 24 character code and replaces it on restart', function () {
    $m = manager();
    $code = Str::after(app(TelegramLinker::class)->start($m), 'start=');
    expect($code)->toHaveLength(24)->and($m->fresh()->telegram_link_hash)->toBe(hash('sha256', $code))
        ->and($m->fresh()->telegram_link_expires_at->isFuture())->toBeTrue();
    $second = Str::after(app(TelegramLinker::class)->start($m), 'start=');
    expect(app(TelegramLinker::class)->complete($code, '1'))->toBeNull()
        ->and(app(TelegramLinker::class)->complete($second, '1')?->id)->toBe($m->id);
});

it('refuses an old link', function () use ($start) {
    $m = manager();
    $code = Str::after(app(TelegramLinker::class)->start($m), 'start=');
    $this->travel(16)->minutes();
    $start($code)->assertOk();
    expect($m->fresh()->telegram_chat_id)->toBeNull();
    Queue::assertPushed(SendTelegram::class, fn ($j) => str_contains($j->html, 'устарела'));
});

it('does not reuse a code', function () use ($start) {
    $m = manager();
    $code = Str::after(app(TelegramLinker::class)->start($m), 'start=');
    $start($code)->assertOk();
    $start($code)->assertOk();
    Queue::assertPushed(SendTelegram::class, fn ($j) => str_contains($j->html, 'устарела'));
});

it('moves a chat from another user', function () use ($start) {
    $old = manager('Старый');
    $old->forceFill(['telegram_chat_id' => '777'])->save();
    $new = manager('Новый');
    $start(Str::after(app(TelegramLinker::class)->start($new), 'start='))->assertOk();
    expect($old->fresh()->telegram_chat_id)->toBeNull()->and($new->fresh()->telegram_chat_id)->toBe('777');
    expect(Activity::where('event', 'telegram_unlinked')->where('subject_id', $old->id)->exists())->toBeTrue();
});

it('always answers 200 for odd bodies and ignores non-private chats', function () {
    $h = ['X-Telegram-Bot-Api-Secret-Token' => 'secret'];
    $this->postJson('/api/telegram/webhook', [], $h)->assertOk();
    $this->postJson('/api/telegram/webhook', ['message' => 'junk'], $h)->assertOk();
    $this->postJson('/api/telegram/webhook', ['message' => ['text' => 'привет', 'chat' => ['id' => 1, 'type' => 'private']]], $h)->assertOk();
    $this->postJson('/api/telegram/webhook', ['message' => ['text' => '/start abc', 'chat' => ['id' => -5, 'type' => 'group']]], $h)->assertOk();
    Queue::assertNothingPushed();
});

it('ignores calls without the secret', function () use ($start) {
    $start('x', 'wrong')->assertForbidden();
    config(['services.telegram.webhook_secret' => '']);
    $start('x', '')->assertForbidden();
});

it('unlinks and shows the page only to sales staff', function () {
    $m = manager();
    $m->forceFill(['telegram_chat_id' => '777'])->save();
    $this->actingAs($m)->get('/admin/telegram')->assertOk()->assertSee('Привязан')->assertDontSee('Не привязан');
    app(TelegramLinker::class)->unlink($m);
    expect($m->fresh()->telegram_chat_id)->toBeNull();
    expect(Activity::where('event', 'telegram_unlinked')->where('subject_id', $m->id)->exists())->toBeTrue();
    $this->actingAs($m)->get('/admin/telegram')->assertOk()->assertSee('Не привязан');
    $this->actingAs(User::factory()->withMfa()->create(['role' => Role::Admin]))->get('/admin/telegram')->assertForbidden();
});

it('says the bot is not configured', function () {
    config(['services.telegram.bot_username' => '']);
    $this->actingAs(manager())->get('/admin/telegram')->assertOk()->assertSee('Бот не настроен');
});

it('registers the webhook', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
    $this->artisan('telegram:webhook')->assertSuccessful();
    Http::assertSent(fn ($r) => $r->url() === 'https://api.telegram.org/botT/setWebhook'
        && $r['secret_token'] === 'secret' && $r['allowed_updates'] === ['message']
        && $r['url'] === config('app.url').'/api/telegram/webhook');
});

it('refuses to register the webhook without a token', function () {
    config(['services.telegram.token' => '']);
    Http::fake();
    $this->artisan('telegram:webhook')->assertFailed();
    Http::assertNothingSent();
});
