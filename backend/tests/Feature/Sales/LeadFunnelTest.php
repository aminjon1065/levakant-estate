<?php

use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Exceptions\ActionRefused;
use App\Models\Lead;
use App\Services\Clients\ClientDirectory;
use App\Services\Leads\LeadFunnel;

beforeEach(fn () => seedSales());

it('lets a manager take an unassigned lead', function () {
    $m = manager();
    $lead = Lead::factory()->for(clientWith())->create(['status' => LeadStatus::New]);
    app(LeadFunnel::class)->take($lead, $m);
    expect($lead->fresh()->status)->toBe(LeadStatus::InProgress)->and($lead->client->fresh()->manager_id)->toBe($m->id);
});

it('refuses to take a lead of another manager', function () {
    $lead = Lead::factory()->for(clientWith(manager: manager('Алишер')))->create();
    expect(fn () => app(LeadFunnel::class)->take($lead, manager()))->toThrow(ActionRefused::class, 'Алишер');
});

it('schedules a showing as the next contact', function () {
    $m = manager();
    $lead = Lead::factory()->for(clientWith(manager: $m))->create(['status' => LeadStatus::InProgress]);
    $at = now()->addDays(2)->setTime(15, 0);
    app(LeadFunnel::class)->move($lead, LeadStatus::Showing, $m, ['showing_at' => $at]);
    expect($lead->client->fresh()->next_contact_at->equalTo($at))->toBeTrue();
});

it('needs a reason to lose a lead and never sets booked by hand', function () {
    $m = manager();
    $lead = Lead::factory()->for(clientWith(manager: $m))->create(['status' => LeadStatus::InProgress]);
    expect(fn () => app(LeadFunnel::class)->move($lead, LeadStatus::Lost, $m))->toThrow(ActionRefused::class)
        ->and(fn () => app(LeadFunnel::class)->move($lead, LeadStatus::Lost, $m, ['lost_reason' => LostReason::Other]))->toThrow(ActionRefused::class)
        ->and(fn () => app(LeadFunnel::class)->move($lead, LeadStatus::Booked, $m))->toThrow(ActionRefused::class);
    app(LeadFunnel::class)->move($lead, LeadStatus::Lost, $m, ['lost_reason' => LostReason::Expensive]);
    expect($lead->fresh()->lost_reason)->toBe(LostReason::Expensive);
});

it('stops a manager from moving another manager\'s lead', function () {
    $lead = Lead::factory()->for(clientWith(manager: manager()))->create(['status' => LeadStatus::InProgress]);
    expect(fn () => app(LeadFunnel::class)->move($lead, LeadStatus::Lost, manager(), ['lost_reason' => LostReason::Expensive]))
        ->toThrow(ActionRefused::class);
});

it('lets only the director assign a client', function () {
    $client = clientWith();
    expect(fn () => app(ClientDirectory::class)->assign($client, manager(), manager()))->toThrow(ActionRefused::class);
    $m = manager();
    app(ClientDirectory::class)->assign($client, $m, director());
    expect($client->fresh()->manager_id)->toBe($m->id);
});

it('shows lead journal values through labels', function () {
    $m = manager();
    $lead = Lead::factory()->for(clientWith(manager: $m))->create(['status' => LeadStatus::InProgress]);
    app(LeadFunnel::class)->move($lead, LeadStatus::Lost, $m, ['lost_reason' => LostReason::Expensive]);
    $lines = \App\Filament\Resources\Activities\ActivityPresenter::changes(\Spatie\Activitylog\Models\Activity::forSubject($lead)->latest('id')->first());
    expect($lines)->toContain('Статус: В работе → Отказ')->toContain('Причина отказа: — → Дорого');
});

it('denies erased clients to everyone', function () {
    $m = manager();
    $client = clientWith(manager: $m);
    $client->update(['erased_at' => now()]);
    expect(\App\Support\SalesAccess::canWorkClient($m, $client))->toBeFalse()
        ->and(\App\Support\SalesAccess::canWorkClient(director(), $client))->toBeFalse();
});

it('shows showing dates in Dushanbe time in the journal', function () {
    $m = manager();
    $lead = Lead::factory()->for(clientWith(manager: $m))->create(['status' => LeadStatus::InProgress]);
    app(LeadFunnel::class)->move($lead, LeadStatus::Showing, $m, ['showing_at' => \Illuminate\Support\Carbon::parse('2026-12-20 15:00', 'Asia/Dushanbe')]);
    $lines = \App\Filament\Resources\Activities\ActivityPresenter::changes(\Spatie\Activitylog\Models\Activity::forSubject($lead)->latest('id')->first());
    expect($lines)->toContain('Показ: — → 20.12.2026 15:00');
});

it('decides on the fresh row, not on the stale model', function () {
    $m = manager();
    $lead = Lead::factory()->for($client = clientWith())->create(['status' => LeadStatus::New]);
    $stale = Lead::find($lead->id)->load('client');
    $client->update(['manager_id' => manager('Алишер')->id]);
    expect(fn () => app(LeadFunnel::class)->take($stale, $m))->toThrow(ActionRefused::class, 'Алишер');
});
