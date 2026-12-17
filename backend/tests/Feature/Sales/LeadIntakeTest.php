<?php

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Events\LeadReceived;
use App\Models\WaClick;
use App\Services\Leads\LeadIntake;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => seedSales());

it('creates a client and a new lead from the site', function () {
    Event::fake([LeadReceived::class]);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'booking', 'name' => 'Фарход', 'phone' => '93 123 45 67',
        'unit_code' => '5-07', 'utm_source' => 'instagram', 'page' => '/kvartira/b6329/']);
    expect($lead->status)->toBe(LeadStatus::New)->and($lead->source)->toBe(LeadSource::Site)
        ->and($lead->unit->code)->toBe('5-07')
        ->and($lead->client->phones->pluck('phone')->all())->toBe(['+992931234567'])
        ->and($lead->client->source)->toBe(LeadSource::Site);
    Event::assertDispatched(LeadReceived::class);
});

it('attaches a repeat lead to the same client and keeps its manager', function () {
    $m = manager();
    $client = clientWith('+992931234567', $m);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Другое имя', 'phone' => '+992 93 123-45-67']);
    expect($lead->client_id)->toBe($client->id)->and($client->fresh()->manager_id)->toBe($m->id)
        ->and($client->fresh()->name)->toBe('Фарход');
});

it('copies the WhatsApp click into a manual lead and assigns the client', function () {
    $m = manager();
    $click = WaClick::create(['code' => 'R5K2', 'page' => '/kvartira/b6329/', 'unit_code' => '5-07', 'layout' => 'b6329', 'utm_source' => 'instagram', 'created_at' => now()]);
    $lead = app(LeadIntake::class)->manual(['name' => 'Зарина', 'phone' => '+7 916 123 45 67', 'type' => LeadType::Callback,
        'source' => LeadSource::WhatsApp, 'wa_click_id' => $click->id], $m);
    expect($lead->status)->toBe(LeadStatus::InProgress)->and($lead->utm_source)->toBe('instagram')
        ->and($lead->page)->toBe('/kvartira/b6329/')->and($lead->unit_code)->toBe('5-07')->and($lead->layout)->toBe('b6329')
        ->and($lead->client->manager_id)->toBe($m->id);
});

it('keeps personal data out of the lead journal', function () {
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567', 'comment' => 'после 18:00']);
    $json = Activity::forSubject($lead)->get()->toJson(JSON_UNESCAPED_UNICODE);
    expect($json)->not->toContain('Фарход')->not->toContain('931234567')->not->toContain('после 18:00');
});

it('refuses a manual lead with a number that has no country code', function () {
    expect(fn () => app(LeadIntake::class)->manual(['phone' => '916 123 45 67', 'type' => LeadType::Callback,
        'source' => LeadSource::Call], manager()))
        ->toThrow(App\Exceptions\ActionRefused::class, 'укажите его с кодом страны');
    $lead = app(LeadIntake::class)->manual(['phone' => '8 916 123 45 67', 'type' => LeadType::Callback,
        'source' => LeadSource::Call], manager());
    expect($lead->phone)->toBe('+79161234567');
});
