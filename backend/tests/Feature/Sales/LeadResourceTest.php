<?php

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Enums\LostReason;
use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Leads\Pages\CreateLead;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Models\Lead;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaClick;
use App\Services\Leads\LeadFunnel;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

beforeEach(function () {
    seedSales();
    $this->m = manager();
    $this->actingAs($this->m);
});

it('masks the phone of another manager\'s client in the list', function () {
    $lead = Lead::factory()->for(clientWith('+992931234567', manager()))->create(['phone' => '+992931234567']);
    livewire(ListLeads::class)->assertCanSeeTableRecords([$lead])->assertSee('+992 93 ••• •• 67')->assertDontSee('123 45 67')->assertDontSee('1234567');
});

it('takes an unassigned lead from the list', function () {
    $lead = Lead::factory()->for(clientWith())->create(['status' => LeadStatus::New]);
    livewire(ListLeads::class)->callAction(TestAction::make('take')->table($lead));
    expect($lead->client->fresh()->manager_id)->toBe($this->m->id);
});

it('asks for a reason before losing a lead', function () {
    $lead = Lead::factory()->for(clientWith(manager: $this->m))->create(['status' => LeadStatus::InProgress]);
    livewire(ListLeads::class)->callAction(TestAction::make('status')->table($lead), ['status' => 'lost'])->assertHasActionErrors(['lost_reason']);
});

it('creates a manual lead with a WhatsApp code', function () {
    $click = WaClick::create(['code' => 'R7K3', 'page' => '/kvartira/b6329/', 'utm_source' => 'instagram', 'created_at' => now()]);
    livewire(CreateLead::class)->fillForm(['name' => 'Зарина', 'phone' => '+992 90 111 22 33', 'type' => 'callback',
        'source' => 'whatsapp', 'wa_code' => 'R7K3', 'wa_click_id' => $click->id])->call('create')->assertHasNoFormErrors();
    expect(Lead::latest('id')->first()->utm_source)->toBe('instagram');
});

it('asks for the country code in the manual lead form', function () {
    livewire(CreateLead::class)->fillForm(['phone' => '916 123 45 67', 'type' => 'callback', 'source' => 'call'])
        ->call('create')->assertHasFormErrors(['phone'])->assertSee('укажите его с кодом страны');
    expect(Lead::count())->toBe(0);
});

it('lists the clicks of a WhatsApp code from the last 30 days, newest first', function () {
    $this->travelTo(Carbon::parse('2026-12-12 14:05'));
    $click = WaClick::create(['code' => 'R7K3', 'page' => '/kvartira/b6329/', 'utm_source' => 'instagram', 'created_at' => now()]);
    $newer = WaClick::create(['code' => 'R7K3', 'page' => '/', 'created_at' => now()->addHour()]);
    WaClick::create(['code' => 'R7K3', 'page' => '/staryj/', 'created_at' => now()->subDays(31)]);
    WaClick::create(['code' => 'A4C6', 'page' => '/drugoj/', 'created_at' => now()]);
    $this->travel(2)->hours();

    $page = livewire(CreateLead::class)
        ->fillForm(['wa_code' => 'r7k3'])
        ->assertFormSet(['wa_code' => 'R7K3', 'wa_click_id' => null])
        ->assertSee('R7K3 · 12.12 14:05 · /kvartira/b6329/ · instagram')
        ->assertDontSee('/staryj/')->assertDontSee('/drugoj/');
    $newest = mb_strpos($page->html(), 'R7K3 · 12.12 15:05 · / · —');
    $older = mb_strpos($page->html(), 'R7K3 · 12.12 14:05 · /kvartira/b6329/ · instagram');
    expect($newest)->toBeInt()->and($older)->toBeInt()->and($newest)->toBeLessThan($older);

    $page->fillForm(['wa_click_id' => $click->id, 'phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'whatsapp'])
        ->call('create')->assertHasNoFormErrors();

    expect(Lead::sole()->wa_click_id)->toBe($click->id)->and(Lead::sole()->page)->toBe('/kvartira/b6329/')
        ->and($newer->id)->not->toBe($click->id);
});

it('picks the only click of a code by itself', function () {
    $click = WaClick::create(['code' => 'R7K3', 'page' => '/kvartira/b6329/', 'created_at' => now()]);
    livewire(CreateLead::class)->fillForm(['wa_code' => 'R7K3'])->assertFormSet(['wa_click_id' => $click->id]);
});

it('accepts only codes from the WhatsApp alphabet', function () {
    livewire(CreateLead::class)->fillForm(['phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'whatsapp', 'wa_code' => 'R5K2'])
        ->call('create')->assertHasFormErrors(['wa_code']);
    livewire(CreateLead::class)->fillForm(['phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'whatsapp', 'wa_code' => 'R7K'])
        ->call('create')->assertHasFormErrors(['wa_code']);
    expect(Lead::count())->toBe(0);
});

it('never saves a click from another code or older than 30 days', function () {
    $old = WaClick::create(['code' => 'R7K3', 'page' => '/', 'created_at' => now()->subDays(31)]);
    $fresh = WaClick::create(['code' => 'R7K3', 'page' => '/kvartira/b6329/', 'created_at' => now()]);
    $other = WaClick::create(['code' => 'A4C6', 'page' => '/', 'created_at' => now()]);
    livewire(CreateLead::class)->fillForm(['phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'whatsapp',
        'wa_code' => 'R7K3', 'wa_click_id' => $other->id])->call('create')->assertHasFormErrors(['wa_click_id']);
    livewire(CreateLead::class)->fillForm(['phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'whatsapp',
        'wa_code' => 'R7K3', 'wa_click_id' => $old->id])->call('create')->assertHasFormErrors(['wa_click_id']);
    expect(Lead::count())->toBe(0)->and($fresh->id)->not->toBe($old->id);

    // Без подходящих кликов список скрыт, и клик не сохраняется.
    $fresh->delete();
    livewire(CreateLead::class)->fillForm(['phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'whatsapp',
        'wa_code' => 'R7K3', 'wa_click_id' => $old->id])->call('create')->assertHasNoFormErrors();
    expect(Lead::sole()->wa_click_id)->toBeNull();
});

it('offers no site source and checks the phone of a manual lead', function () {
    livewire(CreateLead::class)->fillForm(['phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'site'])
        ->call('create')->assertHasFormErrors(['source']);
    livewire(CreateLead::class)->fillForm(['phone' => '12', 'type' => 'callback', 'source' => 'call'])
        ->call('create')->assertHasFormErrors(['phone']);
    expect(Lead::count())->toBe(0);
});

it('makes the client of a manual lead the manager\'s own', function () {
    $unit = Unit::firstWhere('code', '5-07');
    livewire(CreateLead::class)->fillForm(['name' => 'Зарина', 'phone' => '90 111 22 33', 'type' => 'booking', 'source' => 'call',
        'comment' => 'Хочет 5 этаж', 'unit_id' => $unit->id])->call('create')->assertHasNoFormErrors();
    $lead = Lead::sole();
    expect($lead->status)->toBe(LeadStatus::InProgress)->and($lead->source)->toBe(LeadSource::Call)
        ->and($lead->type)->toBe(LeadType::Booking)->and($lead->unit_code)->toBe('5-07')
        ->and($lead->client->manager_id)->toBe($this->m->id)->and($lead->created_by)->toBe($this->m->id);
});

it('lets the director choose an active manager for a manual lead', function () {
    $blocked = manager('Ушедший');
    $blocked->forceFill(['blocked_at' => now()])->save();
    $to = manager('Алишер');
    $this->actingAs(director());

    livewire(CreateLead::class)->fillForm(['phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'call', 'manager_id' => $blocked->id])
        ->call('create')->assertHasFormErrors(['manager_id']);
    livewire(CreateLead::class)->fillForm(['phone' => '90 111 22 33', 'type' => 'callback', 'source' => 'call', 'manager_id' => $to->id])
        ->call('create')->assertHasNoFormErrors();
    expect(Lead::sole()->client->manager_id)->toBe($to->id);

    $this->actingAs($this->m);
    livewire(CreateLead::class)->assertFormFieldHidden('manager_id');
});

it('schedules a showing from the list as the next contact', function () {
    $lead = Lead::factory()->for(clientWith(manager: $this->m))->create(['status' => LeadStatus::InProgress]);
    livewire(ListLeads::class)->callAction(TestAction::make('status')->table($lead), ['status' => 'showing', 'showing_at' => '2026-12-20 15:00'])
        ->assertHasNoActionErrors();
    expect($lead->fresh()->status)->toBe(LeadStatus::Showing)
        ->and($lead->client->fresh()->next_contact_at->format('d.m.Y H:i'))->toBe('20.12.2026 15:00');
});

it('needs a date for a showing and a note for another reason', function () {
    $lead = Lead::factory()->for(clientWith(manager: $this->m))->create(['status' => LeadStatus::InProgress]);
    livewire(ListLeads::class)->callAction(TestAction::make('status')->table($lead), ['status' => 'showing'])
        ->assertHasActionErrors(['showing_at']);
    livewire(ListLeads::class)->callAction(TestAction::make('status')->table($lead), ['status' => 'lost', 'lost_reason' => 'other'])
        ->assertHasActionErrors(['lost_note']);
    livewire(ListLeads::class)->callAction(TestAction::make('status')->table($lead), ['status' => 'lost', 'lost_reason' => 'expensive'])
        ->assertHasNoActionErrors();
    expect($lead->fresh()->lost_reason)->toBe(LostReason::Expensive);
});

it('offers only the refusal for a booked lead and nothing for a deal', function () {
    $booked = Lead::factory()->for(clientWith('+992931111111', $this->m))->create(['status' => LeadStatus::Booked]);
    $deal = Lead::factory()->for(clientWith('+992932222222', $this->m))->create(['status' => LeadStatus::Deal]);
    livewire(ListLeads::class)
        ->callAction(TestAction::make('status')->table($booked), ['status' => 'in_progress'])->assertHasActionErrors(['status']);
    livewire(ListLeads::class)->assertActionHidden(TestAction::make('status')->table($deal));
    expect($booked->fresh()->status)->toBe(LeadStatus::Booked);
});

it('shows take and status only to those who may use them', function () {
    $foreign = Lead::factory()->for(clientWith('+992931111111', manager()))->create(['status' => LeadStatus::InProgress]);
    $free = Lead::factory()->for(clientWith('+992932222222'))->create(['status' => LeadStatus::New]);
    livewire(ListLeads::class)
        ->assertActionHidden(TestAction::make('take')->table($foreign))->assertActionHidden(TestAction::make('status')->table($foreign))
        ->assertActionVisible(TestAction::make('take')->table($free));

    $this->actingAs(director());
    livewire(ListLeads::class)
        ->assertActionHidden(TestAction::make('take')->table($free))->assertActionVisible(TestAction::make('status')->table($foreign));
});

it('shows a refusal of the funnel as a notice', function () {
    $lead = Lead::factory()->for(clientWith())->create(['status' => LeadStatus::New]);
    $this->mock(LeadFunnel::class)->shouldReceive('take')->andThrow(new ActionRefused('Заявку уже ведёт Алишер.'));
    livewire(ListLeads::class)->callAction(TestAction::make('take')->table($lead))->assertNotified('Заявку уже ведёт Алишер.');
});

it('lists new leads first and filters them', function () {
    $this->travelTo(now()->subHour());
    $old = Lead::factory()->for(clientWith('+992931111111', $this->m))->create(['status' => LeadStatus::InProgress, 'type' => LeadType::Prices]);
    $this->travelBack();
    $new = Lead::factory()->for(clientWith('+992932222222'))->create(['status' => LeadStatus::New, 'source' => LeadSource::Call]);
    $other = Lead::factory()->for(clientWith('+992933333333', manager()))->create(['status' => LeadStatus::Lost, 'lost_reason' => LostReason::Expensive]);

    livewire(ListLeads::class)->assertCanSeeTableRecords([$other, $new, $old], inOrder: true);
    livewire(ListLeads::class)->filterTable('mine')->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$new, $other]);
    livewire(ListLeads::class)->filterTable('unassigned')->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$old, $other]);
    livewire(ListLeads::class)->filterTable('status', 'lost')->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$old, $new]);
    livewire(ListLeads::class)->filterTable('type', 'prices')->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$new, $other]);
    livewire(ListLeads::class)->filterTable('source', 'call')->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$old, $other]);
});

it('opens a lead card with the phone masked for a foreign client and takes it from there', function () {
    $foreign = Lead::factory()->for(clientWith('+992931234567', manager()))->create(['phone' => '+992931234567', 'comment' => 'после 18:00']);
    livewire(ViewLead::class, ['record' => $foreign->getKey()])
        ->assertSee('+992 93 ••• •• 67')->assertDontSee('123 45 67')->assertDontSee('1234567')->assertSee('после 18:00')->assertActionHidden('take');

    $free = Lead::factory()->for(clientWith('+992900000001'))->create(['phone' => '+992900000001', 'status' => LeadStatus::New]);
    livewire(ViewLead::class, ['record' => $free->getKey()])->assertSee('+992 90 000 00 01')->callAction('take');
    expect($free->fresh()->status)->toBe(LeadStatus::InProgress)->and($free->client->fresh()->manager_id)->toBe($this->m->id);
});

it('serves the lead card at the address Telegram links to', function () {
    $lead = Lead::factory()->for(clientWith())->create();
    expect(LeadResource::getUrl('view', ['record' => $lead]))->toEndWith("/admin/leads/{$lead->id}");
    $this->get("/admin/leads/{$lead->id}")->assertSuccessful();
});

it('keeps the administrator out of leads', function () {
    $this->actingAs(User::factory()->withMfa()->create(['role' => Role::Admin]))
        ->get(LeadResource::getUrl('index'))->assertForbidden();
});

it('filters leads by the client\'s responsible manager: active, blocked and none', function () {
    $this->actingAs(director());
    $ivan = manager('Иван');
    $boris = manager('Борис');
    $boris->forceFill(['blocked_at' => now()])->save();
    $a = Lead::factory()->for(clientWith('+992931234561', $ivan))->create();
    $b = Lead::factory()->for(clientWith('+992931234562', $boris))->create();
    $c = Lead::factory()->for(clientWith('+992931234563'))->create();

    livewire(ListLeads::class)
        ->filterTable('manager', $ivan->id)->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b, $c])
        ->filterTable('manager', $boris->id)->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a, $c])
        ->filterTable('manager', 'none')->assertCanSeeTableRecords([$c])->assertCanNotSeeTableRecords([$a, $b]);
});
