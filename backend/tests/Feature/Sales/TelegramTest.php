<?php

use App\Enums\DealKind;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Events\ContactDue;
use App\Jobs\SendTelegram;
use App\Models\Lead;
use App\Models\Unit;
use App\Services\Deals\DealInput;
use App\Services\Deals\DealService;
use App\Services\Leads\LeadIntake;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramMessages;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    seedSales();
    config(['services.telegram' => ['token' => 'T', 'bot_username' => 'retan_bot', 'group_chat_id' => '-100', 'webhook_secret' => 's']]);
});

it('formats a new site lead like the spec', function () {
    $unit = Unit::firstWhere('code', '5-07');
    $lead = Lead::factory()->for(clientWith())->create(['type' => 'booking', 'unit_id' => $unit->id, 'unit_code' => '5-07',
        'name' => 'Фарход', 'phone' => '+992931234567', 'utm_source' => 'instagram', 'utm_medium' => 'cpc', 'utm_campaign' => 'dekabr']);
    expect(TelegramMessages::newLead($lead, false))->toBe(implode("\n", [
        '🟢 Новая заявка · Забронировать',
        "Квартира 5-07 · {$unit->rooms}-комн., ".str_replace('.', ',', $unit->area).' м² · 5 этаж · '.Money::format($unit->price).' смн',
        'Имя: Фарход · +992 93 123 45 67',
        'Источник: instagram / cpc / dekabr',
        '→ <a href="'.url("/admin/leads/{$lead->id}").'">открыть в админке</a>',
    ]));
});

it('hides the phone of an owned client in the group and tells the owner in full', function () {
    Queue::fake();
    $m = manager('Алишер');
    $m->forceFill(['telegram_chat_id' => '555'])->save();
    clientWith('+992931234567', $m);
    app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567']);
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'group'
        && str_contains($j->html, '+992 93 ••• •• 67') && str_contains($j->html, '→ ответственный: Алишер') && ! str_contains($j->html, '123 45 67'));
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === "user-only:{$m->id}" && str_contains($j->html, '+992 93 123 45 67'));
});

it('keeps the lead when Telegram is down and lets the queue retry', function () {
    Queue::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 502)]);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567']);
    Queue::assertPushed(SendTelegram::class);
    expect(fn () => (new SendTelegram('group', 'x'))->handle(app(TelegramClient::class)))->toThrow(RuntimeException::class)
        ->and(Lead::find($lead->id))->not->toBeNull()
        ->and((new SendTelegram('group', 'x'))->backoff())->toBe([30, 120, 600, 1800, 3600]);
});

it('stays silent without a bot', function () {
    config(['services.telegram.token' => '']);
    Http::fake();
    (new SendTelegram('group', 'x'))->handle(app(TelegramClient::class));
    Http::assertNothingSent();
});

it('falls back to the group for someone without Telegram', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    (new SendTelegram('user:'.manager()->id, 'x'))->handle(app(TelegramClient::class));
    Http::assertSent(fn ($r) => $r['chat_id'] === '-100');
});

it('asks the directors to approve a deal', function () {
    Queue::fake();
    $m = manager();
    $c = clientWith(manager: $m);
    app(DealService::class)->create(new DealInput(unit: Unit::firstWhere('code', '5-07'), buyerIds: [$c->id], primaryBuyerId: $c->id,
        manager: $m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000), $m);
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'directors' && str_contains($j->html, 'Скидка сверх лимита'));
});

it('escapes what people typed', function () {
    $lead = Lead::factory()->for(clientWith())->create(['type' => 'callback', 'name' => '<b>Х</b>', 'phone' => '+992931234567',
        'comment' => 'a & <i>b</i>', 'page' => '/x?a=<s>']);
    $html = TelegramMessages::newLead($lead, false);
    expect($html)->toContain('&lt;b&gt;Х&lt;/b&gt;')->toContain('a &amp; &lt;i&gt;b&lt;/i&gt;')->toContain('сайт, /x?a=&lt;s&gt;')
        ->not->toContain('<b>')->not->toContain('<i>');
});

it('sends to every director with a chat and to the group when there are none', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    (new SendTelegram('directors', 'x'))->handle(app(TelegramClient::class));
    Http::assertSent(fn ($r) => $r['chat_id'] === '-100');

    $d1 = director();
    $d1->forceFill(['telegram_chat_id' => '1'])->save();
    $d2 = director();
    $d2->forceFill(['telegram_chat_id' => '2'])->save();
    director();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    (new SendTelegram('directors', 'x'))->handle(app(TelegramClient::class));
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r['chat_id'] === '1' && $r['parse_mode'] === 'HTML' && $r['disable_web_page_preview'] === true);
    Http::assertSent(fn ($r) => $r['chat_id'] === '2');
});

it('shows the group only the masked lead of an owned client whose owner has no Telegram', function () {
    Queue::fake();
    $m = manager('Алишер');
    clientWith('+992931234567', $m);
    app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567', 'comment' => 'мой второй номер 900 11 22 33']);
    Queue::assertPushed(SendTelegram::class, 2);
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'group'
        && str_contains($j->html, '••• •• 67') && ! str_contains($j->html, '123 45 67') && ! str_contains($j->html, 'Комментарий') && ! str_contains($j->html, '900 11'));
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === "user-only:{$m->id}"
        && str_contains($j->html, '+992 93 123 45 67') && str_contains($j->html, 'Комментарий: мой второй номер'));
    Queue::assertNotPushed(SendTelegram::class, fn ($j) => $j->recipient === "user:{$m->id}");
});

it('sends a user-only message to nobody when the user has no chat', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    (new SendTelegram('user-only:'.manager()->id, 'x'))->handle(app(TelegramClient::class));
    (new SendTelegram('user-only:999999', 'x'))->handle(app(TelegramClient::class));
    Http::assertNothingSent();

    $m = manager();
    $m->forceFill(['telegram_chat_id' => '777'])->save();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    (new SendTelegram("user-only:{$m->id}", 'x'))->handle(app(TelegramClient::class));
    Http::assertSent(fn ($r) => $r['chat_id'] === '777');
});

it('routes contact reminders without leaking the phone to the group', function () {
    Queue::fake();
    $withChat = manager('А');
    $withChat->forceFill(['telegram_chat_id' => '555'])->save();
    $noChat = manager('Б');

    ContactDue::dispatch(clientWith('+992931234567', $withChat));
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === "user-only:{$withChat->id}" && str_contains($j->html, '+992 93 123 45 67'));
    Queue::assertNotPushed(SendTelegram::class, fn ($j) => $j->recipient === 'group');

    ContactDue::dispatch(clientWith('+992931234568', $noChat));
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'group' && str_contains($j->html, '••• •• 68') && ! str_contains($j->html, '123 45 68'));

    ContactDue::dispatch(clientWith('+992931234569'));
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'group' && str_contains($j->html, '+992 93 123 45 69'));
});

it('sends a blocked owner\'s contact reminder to the group with the phone masked', function () {
    Queue::fake();
    $blocked = manager('В');
    $blocked->forceFill(['telegram_chat_id' => '555', 'blocked_at' => now()])->save();

    ContactDue::dispatch(clientWith('+992931234567', $blocked));

    Queue::assertNotPushed(SendTelegram::class, fn ($j) => str_starts_with($j->recipient, 'user'));
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'group' && str_contains($j->html, '••• •• 67') && ! str_contains($j->html, '123 45 67'));
});
