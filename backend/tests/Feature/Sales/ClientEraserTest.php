<?php

use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Activities\ActivityPresenter;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Clients\Pages\ListClients;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Models\Unit;
use App\Services\Bookings\BookingService;
use App\Services\Clients\ClientEditor;
use App\Services\Clients\ClientEraser;
use App\Services\Leads\LeadFunnel;
use App\Services\Leads\LeadIntake;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

use function Pest\Livewire\livewire;

beforeEach(fn () => seedSales());

it('scrubs a client from leads and the journal', function () {
    $client = clientWith('+992931234567', $m = manager(), 'Фарход');
    $client->update(['notes' => 'Звонить вечером']);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567', 'comment' => 'после 18:00']);
    // Пояснение к отказу пишет менеджер — в нём бывают имя и телефоны (R18).
    app(LeadFunnel::class)->move($lead, LeadStatus::Lost, $m, ['lost_reason' => LostReason::Other, 'lost_note' => 'Фарход купил у конкурента, жена 907654321']);
    app(ClientEraser::class)->erase($client, $d = director());
    $journal = Activity::all()->toJson(JSON_UNESCAPED_UNICODE);
    expect($journal)->not->toContain('Фарход')->not->toContain('Звонить вечером')->not->toContain('931234567')
        ->not->toContain('907654321')
        ->and($lead->fresh()->only('name', 'phone', 'comment'))->toBe(['name' => null, 'phone' => null, 'comment' => null])
        ->and($lead->fresh()->lost_note)->toBeNull()
        ->and($lead->fresh()->lost_reason)->toBe(LostReason::Other)
        ->and(Activity::forSubject($lead)->get()->flatMap(fn ($a) => ActivityPresenter::changes($a))->all())
        ->toContain('Статус: Новая → Отказ')->toContain('Причина отказа: — → Другое')
        ->and(Activity::forSubject($client)->sole()->event)->toBe('client_erased')
        ->and(Activity::forSubject($client)->sole()->causer_id)->toBe($d->id);
});

it('leaves no note text and no phone digits anywhere in the journal after notes and phone changes', function () {
    $m = manager();
    $client = clientWith('+992931234567', $m, 'Фарход');
    app(ClientEditor::class)->note($client, 'Перезвонить жене на 907654321', $m);
    app(ClientEditor::class)->update($client, ['name' => 'Фарход', 'phones' => ['931234567', '+7 916 555 44 33']], $m);
    // До удаления журнал их содержит — иначе проверка ниже ничего бы не доказывала.
    expect(DB::table('activity_log')->get()->toJson())->toContain('907654321')->toContain('9165554433')->toContain('931234567')
        ->and(Activity::all()->toJson(JSON_UNESCAPED_UNICODE))->toContain('Перезвонить');

    app(ClientEraser::class)->erase($client, director());

    $decoded = Activity::all()->toJson(JSON_UNESCAPED_UNICODE);
    $raw = DB::table('activity_log')->get()->toJson();
    expect($decoded)->not->toContain('Перезвонить')->not->toContain('Фарход');
    foreach ([$decoded, $raw] as $journal) {
        expect($journal)->not->toContain('931234567')->not->toContain('1234567')
            ->not->toContain('907654321')->not->toContain('9165554433')->not->toContain('5554433');
    }
});

it('refuses to erase a client with a booking', function () {
    $c = clientWith();
    app(BookingService::class)->create(Unit::firstWhere('code', '5-07'), $c, director());
    expect(fn () => app(ClientEraser::class)->erase($c, director()))->toThrow(ActionRefused::class);
});

it('starts a new client when an erased client comes back', function () {
    $old = clientWith('+992931234567');
    app(ClientEraser::class)->erase($old, director());
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567']);
    expect($lead->client_id)->not->toBe($old->id);
});

it('clears the client card and the analytics ids of its leads', function () {
    $client = clientWith('+992931234567', manager(), 'Фарход');
    $client->update(['notes' => 'Звонить вечером', 'next_contact_at' => now()->addDay()]);
    $client->phones()->create(['phone' => '+79161234567']);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567',
        'ym_uid' => '123', 'ga_cid' => '456.789', 'utm_source' => 'instagram']);

    app(ClientEraser::class)->erase($client, director());

    $client->refresh();
    expect($client->only('name', 'notes', 'next_contact_at', 'manager_id'))
        ->toBe(['name' => 'Удалён по просьбе', 'notes' => null, 'next_contact_at' => null, 'manager_id' => null])
        ->and($client->erased_at)->not->toBeNull()
        ->and($client->phones()->count())->toBe(0)
        ->and($lead->fresh()->only('ym_uid', 'ga_cid', 'utm_source'))->toBe(['ym_uid' => null, 'ga_cid' => null, 'utm_source' => 'instagram'])
        ->and(Activity::forSubject($client)->sole()->description)->toBe('Данные клиента удалены по просьбе')
        ->and(Activity::forSubject($client)->sole()->properties->all())->toBe([])
        ->and(ActivityPresenter::changes(Activity::forSubject($client)->sole()))->toBe(['Клиент удалён по просьбе'])
        ->and(Activity::forSubject($lead)->exists())->toBeTrue();
});

it('refuses to erase twice and keeps managers away from it', function () {
    $c = clientWith();
    expect(fn () => app(ClientEraser::class)->erase($c, manager()))->toThrow(ActionRefused::class);
    app(ClientEraser::class)->erase($c, director());
    expect(fn () => app(ClientEraser::class)->erase($c, director()))->toThrow(ActionRefused::class)
        ->and(fn () => app(ClientEditor::class)->note($c, 'новая заметка', director()))->toThrow(ActionRefused::class);
});

it('erases from the client card and leaves the leads nameless', function () {
    $client = clientWith('+992931234567', manager(), 'Фарход');
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567', 'comment' => 'после 18:00']);
    $this->actingAs(director());

    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->assertActionVisible('erase')
        ->callAction('erase')
        ->assertNotified()
        ->assertRedirect(ClientResource::getUrl('index'));

    expect($client->fresh()->erased_at)->not->toBeNull();
    livewire(ListClients::class)->assertCanNotSeeTableRecords([$client]);
    livewire(ListLeads::class)->assertCanSeeTableRecords([$lead])
        ->assertSee('Удалён по просьбе')->assertDontSee('Фарход')->assertDontSee('123 45 67')->assertDontSee('1234567');
    livewire(ViewLead::class, ['record' => $lead->getKey()])
        ->assertSee('Удалён по просьбе')->assertDontSee('Фарход')->assertDontSee('после 18:00')
        ->assertActionHidden('status')->assertActionHidden('take');
    $this->get(ClientResource::getUrl('view', ['record' => $client]))->assertNotFound();
});

it('asks to confirm the erasure with what will be lost', function () {
    $client = clientWith();
    $this->actingAs(director());
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->mountAction('erase')
        ->assertMountedActionModalSee('Имя, телефоны и заметки будут стёрты без возврата');
});

it('hides erasure from a manager and for a client with a booking', function () {
    $m = manager();
    $client = clientWith(manager: $m);
    $this->actingAs($m);
    livewire(ViewClient::class, ['record' => $client->getKey()])->assertActionHidden('erase');

    $d = director();
    app(BookingService::class)->create(Unit::firstWhere('code', '5-07'), $client, $d);
    $this->actingAs($d);
    livewire(ViewClient::class, ['record' => $client->getKey()])->assertActionHidden('erase');
});

it('shows a refusal of the erasure as a notice', function () {
    $client = clientWith();
    $this->mock(ClientEraser::class)->shouldReceive('erase')->andThrow(new ActionRefused('У клиента есть брони.'));
    $this->actingAs(director());
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->callAction('erase')
        ->assertNotified('У клиента есть брони.')
        ->assertNoRedirect();
});
