<?php

use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use App\Support\PhoneDisplay;

beforeEach(function () {
    seedSales();
    $this->own = manager();
    $this->other = manager();
    $this->client = clientWith(manager: $this->own);
});

it('shows a full phone only to those who may work the client', function () {
    expect(PhoneDisplay::for($this->own, $this->client, '+992931234567'))->toBe('+992 93 123 45 67')
        ->and(PhoneDisplay::for($this->other, $this->client, '+992931234567'))->toBe('+992 93 ••• •• 67')
        ->and(PhoneDisplay::for($this->other, clientWith('+992900000001'), '+992900000001'))->toBe('+992 90 000 00 01');
});

it('lets managers see all clients but change only their own', function () {
    expect($this->other->can('view', $this->client))->toBeTrue()
        ->and($this->other->can('update', $this->client))->toBeFalse()
        ->and($this->own->can('update', $this->client))->toBeTrue()
        ->and($this->own->can('transfer', $this->client))->toBeFalse()
        ->and(director()->can('erase', $this->client))->toBeTrue();
});

it('closes everything sales to the administrator', function () {
    $admin = User::factory()->withMfa()->create(['role' => Role::Admin]);
    expect($admin->can('viewAny', Client::class))->toBeFalse()->and($admin->can('viewAny', Lead::class))->toBeFalse()
        ->and($admin->can('viewAny', Booking::class))->toBeFalse()->and($admin->can('viewAny', Deal::class))->toBeFalse();
});

it('guards deal decisions for the director', function () {
    $deal = Deal::factory()->create(['status' => DealStatus::Pending, 'manager_id' => $this->own->id]);
    expect($this->own->can('update', $deal))->toBeTrue()->and($this->own->can('approve', $deal))->toBeFalse()
        ->and(director()->can('approve', $deal))->toBeTrue()->and($this->other->can('update', $deal))->toBeFalse();
});

it('lets the deal\'s manager, not its author, edit a reassigned pending deal', function () {
    $deal = Deal::factory()->create(['status' => DealStatus::Pending, 'manager_id' => $this->other->id, 'created_by' => $this->own->id]);
    expect($this->other->can('update', $deal))->toBeTrue()->and($this->own->can('update', $deal))->toBeFalse();
});

it('never deletes sales records', function () {
    $deal = Deal::factory()->create();
    $d = director();
    expect($d->can('delete', $this->client))->toBeFalse()->and($d->can('deleteAny', Client::class))->toBeFalse()
        ->and($d->can('delete', $deal))->toBeFalse()->and($d->can('deleteAny', Deal::class))->toBeFalse()
        ->and($d->can('deleteAny', Lead::class))->toBeFalse()->and($d->can('deleteAny', Booking::class))->toBeFalse();
});

it('limits erasing a client to the director without history', function () {
    $d = director();
    $withDeal = clientWith('+992900000002');
    $deal = Deal::factory()->create();
    $deal->buyers()->attach($withDeal->id, ['is_primary' => true]);
    $erased = clientWith('+992900000003');
    $erased->forceFill(['erased_at' => now()])->save();

    expect($d->can('erase', $withDeal))->toBeFalse()->and($d->can('erase', $erased))->toBeFalse()
        ->and($this->own->can('erase', $this->client))->toBeFalse()
        ->and($d->can('transfer', $this->client))->toBeTrue();
});

it('lets a manager take only unassigned leads', function () {
    $free = Lead::factory()->create(['client_id' => clientWith('+992900000004')->id]);
    $taken = Lead::factory()->create(['client_id' => $this->client->id]);

    expect($this->other->can('take', $free))->toBeTrue()->and($this->other->can('take', $taken))->toBeFalse()
        ->and(director()->can('take', $free))->toBeFalse()
        ->and($this->own->can('update', $taken))->toBeTrue()->and($this->other->can('update', $taken))->toBeFalse();
});

it('hides booking buttons when the director must decide', function () {
    $booking = Booking::factory()->create(['client_id' => $this->client->id]);
    expect($this->own->can('extend', $booking))->toBeTrue()->and($this->own->can('cancel', $booking))->toBeTrue()
        ->and($this->own->can('update', $booking))->toBeFalse()->and($this->other->can('cancel', $booking))->toBeFalse();

    $booking->forceFill(['deposit_amount' => 1000, 'expires_at' => now()->subDay()])->save();
    expect($booking->needsDecision())->toBeTrue()
        ->and($this->own->can('extend', $booking))->toBeFalse()->and($this->own->can('cancel', $booking))->toBeFalse()
        ->and(director()->can('extend', $booking))->toBeTrue()->and(director()->can('cancel', $booking))->toBeTrue();
});

it('allows director deal decisions by status and kind', function () {
    $d = director();
    $active = Deal::factory()->create(['status' => DealStatus::Active]);
    $lease = Deal::factory()->create(['status' => DealStatus::Active, 'kind' => DealKind::Lease]);
    $pending = Deal::factory()->create(['status' => DealStatus::Pending]);

    expect($d->can('terminate', $active))->toBeTrue()->and($d->can('terminate', $pending))->toBeFalse()
        ->and($d->can('manageLease', $lease))->toBeTrue()->and($d->can('manageLease', $active))->toBeFalse()
        ->and($d->can('reject', $pending))->toBeTrue()->and($this->own->can('terminate', $active))->toBeFalse();
});
