<?php

use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use Database\Seeders\ProjectSeeder;

beforeEach(fn () => $this->seed(ProjectSeeder::class));

it('creates Retan Plaza with floors top to bottom', function () {
    $p = Project::current();
    expect($p->name)->toBe('Retan Plaza')
        ->and($p->floors()->orderByDesc('level')->pluck('key')->all())
        ->toBe(['M', '9', '8', '7', '6', '5', '4', '3', '2', '1', 'B'])
        ->and($p->floors()->where('key', 'M')->value('plan_key'))->toBe('ph')
        ->and($p->floors()->where('key', '9')->value('plan_key'))->toBe('f9')
        ->and($p->floors()->where('key', '2')->value('plan_key'))->toBe('typ')
        ->and($p->floors()->where('key', 'B')->value('label'))->toBe('Нижний уровень (−1)');
});

it('sets demo rates and installment terms', function () {
    $p = Project::current();
    $rate = fn ($key, $type) => $p->floors()->where('key', $key)->first()->rate($type);
    expect($rate('M', UnitType::Apartment))->toBe(6200)
        ->and($rate('9', UnitType::Apartment))->toBe(5800)
        ->and($rate('5', UnitType::Apartment))->toBe(5500)
        ->and(collect(['2', '3', '4', '5', '6', '7', '8'])->map(fn ($k) => $rate($k, UnitType::Apartment))->unique()->values()->all())->toBe([5500])
        ->and($rate('1', UnitType::Commercial))->toBeNull()
        ->and($rate('1', UnitType::Apartment))->toBeNull()
        ->and($p->installment_down_min)->toBe(30)
        ->and($p->installment_months)->toBe([6, 12, 18, 24])
        ->and($p->full_pay_discount)->toBe(5)
        ->and((float) $p->terrace_coef)->toBe(0.0);
});

it('is idempotent', function () {
    $this->seed(ProjectSeeder::class);
    expect(Project::count())->toBe(1)->and(Floor::count())->toBe(11);
});

it('does not overwrite director edits when re-run', function () {
    $p = Project::current();
    $p->floors()->where('key', '5')->first()->rates()->where('unit_type', UnitType::Apartment->value)->update(['rate_per_m2' => 7000]);
    $p->update(['installment_months' => [12, 36], 'installment_down_min' => 40, 'full_pay_discount' => 7, 'terrace_coef' => 0.5]);

    $this->seed(ProjectSeeder::class);

    $p = Project::current();
    expect($p->floors()->where('key', '5')->first()->rate(UnitType::Apartment))->toBe(7000)
        ->and($p->installment_months)->toBe([12, 36])
        ->and($p->installment_down_min)->toBe(40)
        ->and($p->full_pay_discount)->toBe(7)
        ->and((float) $p->terrace_coef)->toBe(0.5);
});
