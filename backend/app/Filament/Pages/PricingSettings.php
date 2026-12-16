<?php

namespace App\Filament\Pages;

use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\FloorRate;
use App\Models\Project;
use App\Services\Pricing\Repricer;
use BackedEnum;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Facades\LogBatch;

class PricingSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?string $navigationLabel = 'Цены и условия';

    protected static ?string $title = 'Цены и условия';

    protected static ?string $slug = 'pricing';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.pricing-settings';

    /** Группы быстрых полей: поле формы => [plan_key этажа, подпись]. */
    private const GROUPS = [
        'group_typ' => ['typ', 'Этажи 2–8'],
        'group_f9' => ['f9', '9 этаж'],
        'group_ph' => ['ph', 'Мансарда'],
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isDirector();
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $project = Project::current();
        $floors = $this->floors();
        $rates = FloorRate::query()->whereIn('floor_id', $floors->pluck('id'))->get()
            ->groupBy('floor_id');

        $fill = [
            'rates_apartment' => [],
            'rates_commercial' => [],
            'group_typ' => null,
            'group_f9' => null,
            'group_ph' => null,
            'installment_down_min' => $project->installment_down_min,
            'installment_months' => implode(', ', $project->installment_months ?? []),
            'full_pay_discount' => $project->full_pay_discount,
            'terrace_coef' => (float) $project->terrace_coef,
        ];
        foreach ($floors as $floor) {
            $type = $this->typeOf($floor);
            $row = ($rates[$floor->id] ?? collect())->first(fn (FloorRate $r) => $r->unit_type === $type);
            $fill[$type === UnitType::Apartment ? 'rates_apartment' : 'rates_commercial'][$floor->key] = $row?->rate_per_m2;
        }

        $this->form->fill($fill);
    }

    /** @return \Illuminate\Support\Collection<int, Floor> сверху вниз */
    private function floors()
    {
        return Floor::query()->where('project_id', Project::current()->id)->orderByDesc('level')->get();
    }

    private function typeOf(Floor $floor): UnitType
    {
        return $floor->plan_key === null ? UnitType::Commercial : UnitType::Apartment;
    }

    private function groupPlaceholder(string $planKey): ?string
    {
        $values = [];
        foreach (Floor::query()->where('project_id', Project::current()->id)->where('plan_key', $planKey)->get() as $floor) {
            $values[] = $floor->rate(UnitType::Apartment);
        }
        $values = array_unique($values, SORT_REGULAR);

        return count($values) === 1 && $values[0] !== null ? 'Сейчас: '.$values[0] : null;
    }

    public function form(Schema $schema): Schema
    {
        $rate = fn (string $name, string $label, bool $required) => TextInput::make($name)
            ->label($label)
            ->numeric()->integer()->minValue(1)->maxValue(1000000)
            ->required($required)
            ->suffix('сом./м²')
            ->placeholder($required ? null : 'по запросу');

        $apartment = [];
        $commercial = [];
        foreach ($this->floors() as $floor) {
            $this->typeOf($floor) === UnitType::Apartment
                ? $apartment[] = $rate('rates_apartment.'.$floor->key, $floor->label, true)
                : $commercial[] = $rate('rates_commercial.'.$floor->key, $floor->label, false);
        }

        $groups = [];
        foreach (self::GROUPS as $field => [$planKey, $label]) {
            $groups[] = TextInput::make($field)->label($label)
                ->numeric()->integer()->minValue(1)->maxValue(1000000)
                ->suffix('сом./м²')
                ->placeholder($this->groupPlaceholder($planKey));
        }

        return $schema->statePath('data')->components([
            Section::make('Ставки для квартир по этажам')->columns(3)->schema($apartment),
            Section::make('Быстрая установка по группе')
                ->description('Значение записывается в каждый этаж группы и перекрывает ставки выше. Пустое поле ничего не меняет.')
                ->columns(3)->schema($groups),
            Section::make('Ставки для коммерции')
                ->description('Пустое поле — цена «по запросу».')
                ->columns(2)->schema($commercial),
            Section::make('Условия рассрочки')->columns(2)->schema([
                TextInput::make('installment_down_min')->label('Минимальный первый взнос, %')
                    ->required()->numeric()->integer()->minValue(1)->maxValue(100),
                TextInput::make('installment_months')->label('Сроки, мес. (через запятую)')
                    ->required()->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) {
                        if (self::parseMonths((string) $value) === null) {
                            $fail('Укажите сроки целыми числами от 1 до 120 через запятую, например: 6, 12, 18, 24.');
                        }
                    }),
                TextInput::make('full_pay_discount')->label('Скидка при полной оплате, %')
                    ->required()->numeric()->integer()->minValue(0)->maxValue(50),
                TextInput::make('terrace_coef')->label('Коэффициент террасы (0–1)')
                    ->required()->numeric()->minValue(0)->maxValue(1)->rule('decimal:0,3')
                    ->helperText('Изменение пересчитывает цены всех помещений.'),
            ]),
        ]);
    }

    /** @return list<int>|null отсортированные уникальные сроки; null — ошибка разбора */
    public static function parseMonths(string $input): ?array
    {
        $tokens = preg_split('/[\s,;]+/u', trim($input), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || $tokens === []) {
            return null;
        }
        $months = [];
        foreach ($tokens as $token) {
            if (! preg_match('/^\d{1,3}$/', $token) || (int) $token < 1 || (int) $token > 120) {
                return null;
            }
            $months[] = (int) $token;
        }
        $months = array_values(array_unique($months));
        sort($months);

        return $months;
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $project = Project::current();
        $floors = $this->floors();

        // Желаемые ставки: сначала по этажам, затем группы перекрывают.
        $desired = [];
        foreach ($floors as $floor) {
            $type = $this->typeOf($floor);
            $bucket = $type === UnitType::Apartment ? 'rates_apartment' : 'rates_commercial';
            $value = $state[$bucket][$floor->key] ?? null;
            $desired[$floor->id] = [$type, $value === null || $value === '' ? null : (int) $value];
        }
        foreach (self::GROUPS as $field => [$planKey]) {
            if (($state[$field] ?? null) === null || $state[$field] === '') {
                continue;
            }
            foreach ($floors->where('plan_key', $planKey) as $floor) {
                $desired[$floor->id] = [UnitType::Apartment, (int) $state[$field]];
            }
        }

        DB::transaction(function () use ($state, $project, $floors, $desired) {
            LogBatch::startBatch();

            try {
                foreach ($floors as $floor) {
                    [$type, $value] = $desired[$floor->id];
                    $row = FloorRate::query()->where('floor_id', $floor->id)->where('unit_type', $type->value)->first();

                    if ($row === null) {
                        if ($value !== null) {
                            FloorRate::create(['floor_id' => $floor->id, 'unit_type' => $type, 'rate_per_m2' => $value]);
                            app(Repricer::class)->forFloor($floor, $type);
                        }

                        continue;
                    }
                    if ($row->rate_per_m2 !== $value) {
                        $row->rate_per_m2 = $value;
                        $row->save(); // хук пересчитывает цены этажа
                    }
                }

                $project->fill([
                    'installment_down_min' => (int) $state['installment_down_min'],
                    'installment_months' => self::parseMonths((string) $state['installment_months']),
                    'full_pay_discount' => (int) $state['full_pay_discount'],
                    'terrace_coef' => $state['terrace_coef'],
                ]);
                $project->save();
            } finally {
                LogBatch::endBatch();
            }
        });

        $this->fillForm();

        Notification::make()->title('Сохранено')->success()->send();
    }
}
