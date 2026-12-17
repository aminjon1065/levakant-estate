<?php

use App\Enums\UnitStatus;
use App\Models\Client;
use App\Models\Lead;
use App\Models\Unit;
use App\Models\WaClick;

beforeEach(fn () => seedSales());
$valid = fn (array $over = []) => array_merge(['type' => 'callback', 'name' => 'Фарход', 'phone' => '+992 93 123 45 67', 'consent' => true], $over);

it('accepts a lead and answers only with its number', function () use ($valid) {
    $r = $this->postJson('/api/v1/leads', $valid(['utm_source' => 'instagram']))->assertCreated();
    expect(array_keys($r->json()))->toBe(['number'])->and(Lead::find($r->json('number'))->utm_source)->toBe('instagram');
});

it('requires consent and a real phone', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['consent' => false, 'phone' => '123']))
        ->assertStatus(422)->assertJsonValidationErrors(['consent', 'phone']);
    expect(Lead::count())->toBe(0);
});

it('requires a time for a showing', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['type' => 'visit']))->assertStatus(422)->assertJsonValidationErrors(['visit_at']);
});

it('pretends to accept a bot', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['website' => 'http://spam', 'phone' => 'x']))->assertCreated()->assertJsonStructure(['number']);
    expect(Lead::count())->toBe(0);
});

it('limits ten leads an hour per address', function () use ($valid) {
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/v1/leads', $valid(['phone' => '+99293123450'.($i % 10)]))->assertCreated();
    }
    $this->postJson('/api/v1/leads', $valid())->assertStatus(429);
});

it('merges two submissions with differently written phones', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['phone' => '+992 93 123 45 67']))->assertCreated();
    $this->postJson('/api/v1/leads', $valid(['phone' => '931234567']))->assertCreated();
    expect(Client::count())->toBe(1)->and(Lead::count())->toBe(2);
});

it('does not reserve a unit from a site booking request', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['type' => 'booking', 'unit_code' => '5-07']))->assertCreated();
    expect(Unit::firstWhere('code', '5-07')->status)->toBe(UnitStatus::Free);
});

it('keeps personal data out of every public answer', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['comment' => 'после 18:00']))->assertCreated();
    $json = $this->getJson('/api/v1/inventory')->assertOk()->getContent();
    expect($json)->not->toContain('Фарход')->not->toContain('931234567')->not->toContain('после 18:00');
});

it('stores a WhatsApp click sent as plain text', function () {
    $this->call('POST', '/api/v1/wa-clicks', [], [], [], ['CONTENT_TYPE' => 'text/plain;charset=UTF-8'],
        json_encode(['code' => 'R7K3', 'page' => '/kvartira/b6329/', 'utm_source' => 'instagram']))->assertNoContent();
    expect(WaClick::firstWhere('code', 'R7K3')->utm_source)->toBe('instagram');
});

it('rejects a malformed click code', function () {
    $this->postJson('/api/v1/wa-clicks', ['code' => 'O0I1'])->assertStatus(422);
});

it('answers 422, not a server error, for a phone that is not a string', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['phone' => ['a']]))->assertStatus(422)->assertJsonValidationErrors(['phone']);
});

it('accepts every number the site sends, always with «+»', function (string $phone) use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['phone' => $phone]))->assertCreated();
    expect(\App\Models\Lead::latest('id')->first()->phone)->toBe($phone);
})->with(['+992931234567', '+79161234567', '+77011234567', '+998901234567', '+905321234567', '+12025550123']);

it('names the fields in Russian in 422 messages', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['type' => 'visit']))
        ->assertStatus(422)->assertJsonPath('errors.visit_at.0', 'Заполните поле «время показа».');
    $this->postJson('/api/v1/leads', $valid(['type' => 'visit', 'visit_at' => '2000-01-01T10:00']))
        ->assertStatus(422)->assertJsonPath('errors.visit_at.0', 'Поле «время показа» — дата не раньше сегодняшнего дня.');
    $this->postJson('/api/v1/leads', $valid(['name' => '', 'comment' => str_repeat('а', 1001), 'utm_source' => str_repeat('a', 101)]))
        ->assertStatus(422)
        ->assertJsonPath('errors.name.0', 'Заполните поле «имя».')
        ->assertJsonPath('errors.comment.0', 'Поле «комментарий» — не длиннее 1000 симв.')
        ->assertJsonPath('errors.utm_source.0', 'Поле «метка utm_source» — не длиннее 100 симв.');
});
