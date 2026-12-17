<?php

use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Activities\ActivityPresenter;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Clients\Pages\CreateClient;
use App\Filament\Resources\Clients\Pages\EditClient;
use App\Filament\Resources\Clients\Pages\ListClients;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Filament\Resources\Clients\Schemas\ClientTimeline;
use App\Filament\Resources\Clients\Tables\ManagerFilter;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Unit;
use App\Models\User;
use App\Services\Bookings\BookingService;
use App\Services\Clients\ClientDirectory;
use App\Services\Leads\LeadIntake;
use Filament\Forms\Components\Repeater;
use Spatie\Activitylog\Models\Activity;

use function Pest\Livewire\livewire;

beforeEach(fn () => seedSales());

it('keeps a manager out of another manager\'s client form', function () {
    $client = clientWith(manager: manager());
    $this->actingAs(manager())->get(ClientResource::getUrl('edit', ['record' => $client]))->assertForbidden();
});

it('refuses a phone that belongs to another client', function () {
    clientWith('+992931234567', name: 'Фарход');
    $this->actingAs(manager());
    livewire(CreateClient::class)->fillForm(['name' => 'Новый', 'phones' => [['phone' => '93 123 45 67']]])
        ->call('create')->assertHasFormErrors();
});

it('lets the director transfer a client', function () {
    $this->actingAs(director());
    $client = clientWith(manager: manager());
    $to = manager('Алишер');
    livewire(ViewClient::class, ['record' => $client->getKey()])->callAction('transfer', ['manager_id' => $to->id]);
    expect($client->fresh()->manager_id)->toBe($to->id);
});

it('names the client who already has the phone', function () {
    clientWith('+992931234567', name: 'Фарход');
    $this->actingAs(manager());
    livewire(CreateClient::class)->fillForm(['name' => 'Новый', 'phones' => [['phone' => '+992 93 123-45-67']]])
        ->call('create')->assertSee('Этот телефон уже есть у клиента Фарход');
    expect(Client::count())->toBe(1);
});

it('refuses an invalid or repeated phone', function () {
    $this->actingAs(manager());
    livewire(CreateClient::class)->fillForm(['name' => 'Новый', 'phones' => [['phone' => '123']]])
        ->call('create')->assertHasFormErrors();
    livewire(CreateClient::class)->fillForm(['name' => 'Новый', 'phones' => [['phone' => '931234567'], ['phone' => '+992 93 123 45 67']]])
        ->call('create')->assertHasFormErrors();
    expect(Client::count())->toBe(0);
});

it('asks for the country code of a foreign number typed without «+»', function () {
    $this->actingAs(manager());
    livewire(CreateClient::class)->fillForm(['name' => 'Новый', 'phones' => [['phone' => '916 123 45 67']]])
        ->call('create')->assertHasFormErrors()->assertSee('укажите его с кодом страны');
    livewire(CreateClient::class)->fillForm(['name' => 'Новый', 'phones' => [['phone' => '8 916 123 45 67']]])
        ->call('create')->assertHasNoFormErrors();
    expect(Client::sole()->phones->pluck('phone')->all())->toBe(['+79161234567']);
});

it('creates a client for the manager with the first phone primary and journals the phones', function () {
    $m = manager();
    $this->actingAs($m);
    livewire(CreateClient::class)
        ->fillForm(['name' => 'Зарина', 'phones' => [['phone' => '90 111 22 33'], ['phone' => '+7 916 123 45 67']], 'notes' => 'Ищет 2 комнаты'])
        ->call('create')->assertHasNoFormErrors();

    $client = Client::firstWhere('name', 'Зарина');
    $log = Activity::forSubject($client)->where('event', 'phones_changed')->sole();
    expect($client->primaryPhone())->toBe('+992901112233')
        ->and($client->phones()->orderBy('id')->pluck('phone')->all())->toBe(['+992901112233', '+79161234567'])
        ->and($client->manager_id)->toBe($m->id)
        ->and($log->properties['from'])->toBe([])
        ->and($log->properties['to'])->toBe(['+992901112233', '+79161234567'])
        ->and(ActivityPresenter::changes($log))->toBe(['Телефоны: — → +992 90 111 22 33, +79161234567']);
});

it('changes phones and the primary one from the form and journals the change', function () {
    $m = manager();
    $client = clientWith('+992931234567', $m);
    $this->actingAs($m);
    $undoRepeaterFake = Repeater::fake();
    livewire(EditClient::class, ['record' => $client->getKey()])
        ->assertFormSet(['phones' => [['phone' => '+992 93 123 45 67']]])
        ->fillForm(['phones' => [['phone' => '+7 916 123 45 67'], ['phone' => '93 123 45 67']]])
        ->call('save')->assertHasNoFormErrors();
    $undoRepeaterFake();

    $log = Activity::forSubject($client)->where('event', 'phones_changed')->sole();
    expect($client->fresh()->primaryPhone())->toBe('+79161234567')
        ->and($log->properties['from'])->toBe(['+992931234567'])
        ->and($log->properties['to'])->toBe(['+79161234567', '+992931234567'])
        ->and($log->causer_id)->toBe($m->id);

    livewire(EditClient::class, ['record' => $client->getKey()])->fillForm(['name' => 'Фарход Н.'])->call('save')->assertHasNoFormErrors();
    expect(Activity::forSubject($client)->where('event', 'phones_changed')->count())->toBe(1);
});

it('lets only the director set the manager in the form', function () {
    $m = manager();
    $client = clientWith(manager: $m);
    $this->actingAs($m);
    livewire(EditClient::class, ['record' => $client->getKey()])->assertFormFieldHidden('manager_id');

    $to = manager('Алишер');
    $this->actingAs(director());
    livewire(EditClient::class, ['record' => $client->getKey()])->assertFormFieldVisible('manager_id')
        ->fillForm(['manager_id' => $to->id])->call('save')->assertHasNoFormErrors();
    expect($client->fresh()->manager_id)->toBe($to->id);
});

it('keeps blocked users and admins out of the manager pickers', function () {
    $blocked = manager('Ушедший');
    $blocked->forceFill(['blocked_at' => now()])->save();
    $admin = User::factory()->create(['role' => Role::Admin]);
    $client = clientWith(manager: manager());
    $this->actingAs(director());

    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->callAction('transfer', ['manager_id' => $blocked->id])->assertHasActionErrors(['manager_id']);
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->callAction('transfer', ['manager_id' => $admin->id])->assertHasActionErrors(['manager_id']);
    livewire(EditClient::class, ['record' => $client->getKey()])
        ->fillForm(['manager_id' => $blocked->id])->call('save')->assertHasFormErrors(['manager_id']);
    expect(fn () => app(ClientDirectory::class)->assign($client, $blocked, director()))->toThrow(ActionRefused::class);
});

it('keeps a client whose manager was blocked editable', function () {
    $gone = manager('Ушедший');
    $client = clientWith(manager: $gone);
    $gone->forceFill(['blocked_at' => now()])->save();
    $this->actingAs(director());
    livewire(EditClient::class, ['record' => $client->getKey()])->fillForm(['notes' => 'Передать'])->call('save')->assertHasNoFormErrors();
    expect($client->fresh()->manager_id)->toBe($gone->id);
});

it('lists clients with foreign phones masked and erased clients hidden', function () {
    $m = manager();
    $own = clientWith('+992931111111', $m, 'Свой');
    $foreign = clientWith('+992932222222', manager(), 'Чужой');
    $free = clientWith('+992933333333', name: 'Ничей');
    $erased = clientWith('+992934444444', name: 'Стёртый');
    $erased->forceFill(['erased_at' => now()])->save();
    $this->actingAs($m);

    livewire(ListClients::class)
        ->assertCanSeeTableRecords([$own, $foreign, $free])->assertCanNotSeeTableRecords([$erased])
        ->assertSee('+992 93 111 11 11')->assertSee('+992 93 333 33 33')
        ->assertSee('+992 93 ••• •• 22')->assertDontSee('222 22 22')->assertDontSee('2222222');
});

it('finds a client by a phone written any way or by name', function () {
    $this->actingAs(manager());
    $a = clientWith('+992931234567', name: 'Фарход');
    $b = clientWith('+992900000001', name: 'Зарина');
    livewire(ListClients::class)->searchTable('93 123-45-67')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);
    livewire(ListClients::class)->searchTable('зари')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
    livewire(ListClients::class)->searchTable('4567')->assertCanNotSeeTableRecords([$a, $b]);
});

it('filters my and unassigned clients', function () {
    $m = manager();
    $mine = clientWith('+992931111111', $m);
    $free = clientWith('+992932222222');
    $other = clientWith('+992933333333', manager());
    $this->actingAs($m);
    livewire(ListClients::class)->filterTable('mine')->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$free, $other]);
    livewire(ListClients::class)->filterTable('unassigned')->assertCanSeeTableRecords([$free])->assertCanNotSeeTableRecords([$mine, $other]);
});

it('adds a note and the next contact from the card', function () {
    $m = manager();
    $client = clientWith(manager: $m);
    $this->actingAs($m);
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->callAction('note', ['text' => 'Перезвонить после обеда'])->assertHasNoActionErrors()
        ->callAction('nextContact', ['next_contact_at' => '2026-12-20 10:00'])->assertHasNoActionErrors();

    $note = Activity::forSubject($client)->where('event', 'note')->sole();
    expect($note->causer_id)->toBe($m->id)
        ->and(ActivityPresenter::changes($note))->toBe(['Заметка: Перезвонить после обеда'])
        ->and($client->fresh()->next_contact_at->format('d.m.Y H:i'))->toBe('20.12.2026 10:00');
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->assertSee('Заметка: Перезвонить после обеда')->assertSee('Следующий контакт: — → 20.12.2026 10:00');
});

it('needs text for a note and keeps other managers to viewing', function () {
    $client = clientWith(manager: manager());
    $this->actingAs(manager());
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->assertActionHidden('note')->assertActionHidden('nextContact')->assertActionHidden('transfer')->assertActionHidden('edit');

    $this->actingAs(director());
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->callAction('note', ['text' => ''])->assertHasActionErrors(['text']);
});

it('shows the journal of the client, its leads, bookings and deals newest first', function () {
    $d = director();
    $this->travelTo(now()->subMinutes(10));
    $client = clientWith('+992931234567', name: 'Фарход');
    Client::whereKey($client->id)->first()->update(['notes' => 'Первая заметка']);
    $this->travel(1)->minutes();
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567']);
    $this->travel(1)->minutes();
    $booking = app(BookingService::class)->create(Unit::firstWhere('code', '5-07'), $client, $d);
    $this->travel(1)->minutes();
    $deal = Deal::factory()->create();
    $deal->buyers()->attach($client->id, ['is_primary' => true]);
    Deal::whereKey($deal->id)->first()->update(['note' => 'Сделка клиента']);
    $this->travelBack();

    $titles = collect(ClientTimeline::entries($client->fresh(), $d))->pluck('title')->unique()->values()->all();
    expect($titles)->toBe(["Сделка №{$deal->id}, {$deal->unit->code}", "Заявка №{$lead->id}", "Бронь №{$booking->id}, 5-07", 'Клиент Фарход']);

    $this->actingAs($d);
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->assertSeeInOrder(['Заметка: — → Сделка клиента', 'Статус: Новая → Бронь', 'Заметки: — → Первая заметка', 'Имя: — → Фарход'])
        ->assertDontSee('Менеджер: — → —')
        ->assertSee(LeadResource::getUrl('view', ['record' => $lead]));
});

it('masks phones in the journal for a manager who does not own the client', function () {
    $owner = manager();
    $client = clientWith('+992931234567', $owner);
    $this->actingAs($owner);
    livewire(EditClient::class, ['record' => $client->getKey()])
        ->fillForm(['phones' => [['phone' => '93 123 45 67'], ['phone' => '90 765 43 21']]])->call('save')->assertHasNoFormErrors();

    $this->actingAs(manager());
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->assertSee('+992 93 ••• •• 67')->assertSee('+992 90 ••• •• 21')
        ->assertDontSee('123 45 67')->assertDontSee('765 43 21')
        ->assertDontSee('1234567')->assertDontSee('7654321');
});

it('keeps the administrator out of clients', function () {
    $this->actingAs(User::factory()->withMfa()->create(['role' => Role::Admin]))
        ->get(ClientResource::getUrl('index'))->assertForbidden();
});

it('shows a refusal of the transfer as a notice', function () {
    $client = clientWith(manager: manager());
    $to = manager('Алишер');
    $this->mock(ClientDirectory::class)->shouldReceive('assign')->andThrow(new ActionRefused('Данные клиента удалены.'));
    $this->actingAs(director());
    livewire(ViewClient::class, ['record' => $client->getKey()])
        ->callAction('transfer', ['manager_id' => $to->id])
        ->assertNotified('Данные клиента удалены.');
});

it('serves the client card and lists at the addresses Telegram and the menu use', function () {
    $client = clientWith(manager: manager());
    $this->actingAs(manager());
    expect(ClientResource::getUrl('view', ['record' => $client]))->toEndWith("/admin/clients/{$client->id}");
    $this->get("/admin/clients/{$client->id}")->assertSuccessful()->assertSee('+992 93 ••• •• 67')
        ->assertDontSee('123 45 67')->assertDontSee('1234567');
    $this->get(ClientResource::getUrl('index'))->assertSuccessful()->assertSee('Продажи');
    $this->get(ClientResource::getUrl('create'))->assertSuccessful();
    $this->get(LeadResource::getUrl('index'))->assertSuccessful();
    $this->get(LeadResource::getUrl('create'))->assertSuccessful();
    expect([ClientResource::getNavigationGroup(), ClientResource::getNavigationSort()])->toBe(['Продажи', 10])
        ->and([LeadResource::getNavigationGroup(), LeadResource::getNavigationSort()])->toBe(['Продажи', 20]);
});

it('filters clients by the responsible manager: active, blocked and none', function () {
    $this->actingAs(director());
    $ivan = manager('Иван');
    $boris = manager('Борис');
    $boris->forceFill(['blocked_at' => now()])->save();
    $a = clientWith('+992931234561', $ivan, 'А');
    $b = clientWith('+992931234562', $boris, 'Б');
    $c = clientWith('+992931234563', null, 'В');

    livewire(ListClients::class)
        ->filterTable('manager', $ivan->id)->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b, $c])
        ->filterTable('manager', $boris->id)->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a, $c])
        ->filterTable('manager', 'none')->assertCanSeeTableRecords([$c])->assertCanNotSeeTableRecords([$a, $b]);
    expect(ManagerFilter::options())
        ->toBe([$ivan->id => 'Иван', $boris->id => 'Борис (доступ закрыт)', 'none' => 'Без ответственного']);
});
