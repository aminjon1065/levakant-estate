<?php

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Events\LeadReceived;
use App\Exceptions\ActionRefused;
use App\Models\Client;
use App\Models\Lead;
use App\Models\WaClick;
use App\Services\Clients\ClientDirectory;
use App\Services\Clients\ClientEraser;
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
        ->toThrow(ActionRefused::class, 'укажите его с кодом страны');
    $lead = app(LeadIntake::class)->manual(['phone' => '8 916 123 45 67', 'type' => LeadType::Callback,
        'source' => LeadSource::Call], manager());
    expect($lead->phone)->toBe('+79161234567');
});

/** Удаление по просьбе проходит ровно между поиском клиента по номеру и его блокировкой. */
function eraseRightAfterFind(): void
{
    app()->instance(ClientDirectory::class, new class extends ClientDirectory
    {
        private bool $erased = false;

        public function findOrCreate(string $phone, string $name, ?LeadSource $source, bool $lock = false): Client
        {
            $client = parent::findOrCreate($phone, $name, $source, $lock);
            if (! $this->erased) {
                $this->erased = true;
                app(ClientEraser::class)->erase($client, director());
            }

            return $client;
        }
    });
}

it('puts a site lead on a new client when the found one is erased before the lock', function () {
    Event::fake([LeadReceived::class]);
    $old = clientWith('+992931234567', manager());
    eraseRightAfterFind();

    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '+992931234567']);

    expect($old->fresh()->erased_at)->not->toBeNull()
        ->and($lead->client_id)->not->toBe($old->id)
        ->and($lead->client->erased_at)->toBeNull()
        ->and($lead->client->phones->pluck('phone')->all())->toBe(['+992931234567'])
        ->and($lead->client->manager_id)->toBeNull();
});

it('puts a manual lead on a new client when the found one is erased before the lock', function () {
    $m = manager();
    $old = clientWith('+992931234567', $m);
    eraseRightAfterFind();

    $lead = app(LeadIntake::class)->manual(['name' => 'Фарход', 'phone' => '+992931234567', 'type' => LeadType::Callback,
        'source' => LeadSource::Call], $m);

    expect($old->fresh()->erased_at)->not->toBeNull()
        ->and($lead->client_id)->not->toBe($old->id)
        ->and($lead->client->erased_at)->toBeNull()
        ->and($lead->client->phones->pluck('phone')->all())->toBe(['+992931234567'])
        ->and($lead->client->manager_id)->toBe($m->id);
});

it('refuses a manual lead assigned to someone who is not a manager or whose access is closed', function () {
    $d = director();
    $blocked = manager('Борис');
    $blocked->forceFill(['blocked_at' => now()])->save();
    $data = fn (int $id) => ['phone' => '+992931234567', 'type' => LeadType::Callback, 'source' => LeadSource::Call, 'manager_id' => $id];

    expect(fn () => app(LeadIntake::class)->manual($data($blocked->id), $d))->toThrow(ActionRefused::class, 'закрыт доступ');
    expect(fn () => app(LeadIntake::class)->manual($data($d->id), $d))->toThrow(ActionRefused::class, 'только менеджер');
    expect(fn () => app(LeadIntake::class)->manual($data(999999), $d))->toThrow(ActionRefused::class, 'только менеджер');
    expect(Lead::count())->toBe(0)->and(Client::count())->toBe(0);

    $ok = manager('Алишер');
    expect(app(LeadIntake::class)->manual($data($ok->id), $d)->client->manager_id)->toBe($ok->id);
});
