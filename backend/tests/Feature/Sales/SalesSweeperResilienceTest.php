<?php

use App\Enums\BookingStatus;
use App\Enums\DepositMethod;
use App\Events\BookingEndingSoon;
use App\Events\BookingNeedsDecision;
use App\Events\ContactDue;
use App\Models\Booking;
use App\Models\Unit;
use App\Services\Bookings\BookingService;
use App\Services\Sales\SalesSweeper;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;

// Без Event::fake: сбой поднимается из слушателя события, как при настоящей ошибке отправки.
beforeEach(function () {
    seedSales();
    Queue::fake();
    Exceptions::fake();
});

it('keeps sweeping when one item fails, in every loop, and reports the failure', function () {
    $m = manager();
    $clients = collect(range(1, 8))->map(fn (int $i) => clientWith('+99293123456'.$i, $m));
    $book = fn (string $code, int $i) => app(BookingService::class)->create(Unit::firstWhere('code', $code), $clients[$i], $m);

    [$expireBad, $expireOk] = [$book('5-01', 0), $book('5-02', 1)];
    [$decideBad, $decideOk] = [$book('5-03', 2), $book('5-04', 3)];
    app(BookingService::class)->recordDeposit($decideBad, 5000, now(), DepositMethod::Cash, $m);
    app(BookingService::class)->recordDeposit($decideOk, 5000, now(), DepositMethod::Cash, $m);
    $this->travel(1)->days();
    $this->travel(2)->hours();
    [$endingBad, $endingOk] = [$book('5-05', 4), $book('5-06', 5)];
    $this->travel(6)->days();
    $this->travel(23)->hours();
    [$contactBad, $contactOk] = [$clients[6], $clients[7]];
    $contactBad->update(['next_contact_at' => now()->subMinute()]);
    $contactOk->update(['next_contact_at' => now()->subMinute()]);

    $real = app(BookingService::class);
    $this->app->instance(BookingService::class, Mockery::mock(BookingService::class, function ($mock) use ($real, $expireBad) {
        $mock->shouldReceive('expire')->andReturnUsing(fn (Booking $b) => $b->is($expireBad)
            ? throw new RuntimeException('expire')
            : $real->expire($b));
    }));
    $heard = [];
    $fail = function (string $what, $bad) use (&$heard) {
        return function ($event) use ($what, $bad, &$heard) {
            $subject = $event->booking ?? $event->client;
            if ($subject->is($bad)) {
                throw new RuntimeException($what);
            }
            $heard[] = $what.':'.$subject->id;
        };
    };
    Event::listen(BookingNeedsDecision::class, $fail('decide', $decideBad));
    Event::listen(BookingEndingSoon::class, $fail('ending', $endingBad));
    Event::listen(ContactDue::class, $fail('contact', $contactBad));

    $counts = app(SalesSweeper::class)->run();

    expect($counts)->toBe(['expired' => 1, 'to_decide' => 1, 'ending' => 1, 'contacts' => 1])
        ->and($expireOk->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($expireBad->fresh()->status)->toBe(BookingStatus::Active)
        ->and($heard)->toEqualCanonicalizing(['decide:'.$decideOk->id, 'ending:'.$endingOk->id, 'contact:'.$contactOk->id]);
    foreach (['expire', 'decide', 'ending', 'contact'] as $what) {
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === $what);
    }
});
