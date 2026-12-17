<?php

namespace App\Filament\Resources\Deals\Schemas;

use App\Enums\ApprovalReason;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DealType;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Filament\Resources\Clients\Schemas\ClientForm;
use App\Filament\Resources\Clients\Schemas\ClientPicker;
use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Models\Booking;
use App\Models\Deal;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Services\Deals\DealInput;
use App\Support\Money;
use BackedEnum;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

/**
 * Форма продажи или аренды: оформление (из брони, с карточки помещения или клиента) и правка.
 * Блок «Расчёт» — подсказка по правилам DealService; решает сервис при сохранении.
 */
class DealForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Сделка')->columns(2)->columnSpanFull()->schema([
                Select::make('unit_id')->label('Помещение')->required()
                    ->searchable()
                    ->searchPrompt('Код помещения, например 5-07')
                    ->getSearchResultsUsing(fn (string $search): array => Unit::query()
                        ->where('status', UnitStatus::Free->value)
                        ->where('code', 'like', addcslashes(trim($search), '\\%_').'%')
                        ->orderBy('code')->limit(20)->pluck('code', 'id')->all())
                    ->getOptionLabelUsing(fn ($value): ?string => Unit::whereKey($value)->value('code'))
                    // Из брони помещение — её; у оформленной сделки помещение не меняется.
                    ->disabled(fn (?Deal $record, $livewire): bool => $record !== null || self::booking($record, $livewire) !== null)
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, ?Deal $record, $livewire) {
                        $unit = self::unit($get, $record, $livewire);
                        if (! array_key_exists((string) self::value($get('kind')), self::kindOptions($unit))) {
                            $set('kind', self::defaultKind($unit));
                        }
                    }),
                Radio::make('kind')->label('Вид сделки')->required()->inline()->live()
                    ->options(fn (Get $get, ?Deal $record, $livewire): array => self::kindOptions(self::unit($get, $record, $livewire)))
                    ->disabled(fn (?Deal $record): bool => $record?->status === DealStatus::Active),
                Select::make('buyer_ids')->label('Покупатели')->required()->multiple()
                    ->searchable()
                    ->searchPrompt('Имя или телефон')
                    ->getSearchResultsUsing(fn (string $search): array => ClientPicker::search(auth()->user(), $search))
                    ->getOptionLabelsUsing(fn (array $values, ?Deal $record): array => ClientPicker::labels(auth()->user(), $values, self::keptBuyers($record)))
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $ids = array_map('intval', (array) $get('buyer_ids'));
                        if (! in_array((int) $get('primary_buyer_id'), $ids, true)) {
                            $set('primary_buyer_id', $ids[0] ?? null);
                        }
                    }),
                Select::make('primary_buyer_id')->label('Основной покупатель')->required()
                    ->options(fn (Get $get, ?Deal $record): array => ClientPicker::labels(auth()->user(), (array) $get('buyer_ids'), self::keptBuyers($record))),
                // Менеджер оформляет сделку только на себя; руководитель выбирает из менеджеров с открытым доступом.
                Select::make('manager_id')->label('Менеджер')->required()
                    ->options(fn (?Deal $record): array => ClientForm::managerOptions($record?->manager_id))
                    ->disabled(fn (): bool => (bool) auth()->user()?->isManager()),
                DatePicker::make('deal_date')->label('Дата сделки')->required()
                    ->helperText('Можно задним числом.'),
            ]),
            Section::make('Оплата')->columns(2)->columnSpanFull()
                ->visible(fn (Get $get): bool => self::value($get('kind')) === DealKind::Sale->value)
                ->schema([
                    Radio::make('payment')->label('Способ оплаты')->required()->inline()->live()
                        ->options(self::labels(PaymentMethod::cases())),
                    TextInput::make('list_price')->label('Цена по прайсу, сом.')->required()->integer()->minValue(1)
                        ->live(debounce: 500)
                        ->helperText('У помещения нет цены по прайсу — сделка уйдёт на согласование.')
                        ->visible(fn (Get $get, ?Deal $record, $livewire): bool => self::asksListPrice($get, $record, $livewire)),
                    TextInput::make('down_payment')->label('Первый взнос, сом.')->required()->integer()->minValue(1)
                        ->live(debounce: 500)
                        ->visible(fn (Get $get): bool => self::value($get('payment')) === PaymentMethod::Installment->value),
                    TextInput::make('installment_months')->label('Срок рассрочки, мес.')->required()->integer()->minValue(1)->maxValue(255)
                        ->live(debounce: 500)
                        ->helperText(fn (Get $get, ?Deal $record, $livewire): string => 'Разрешённые сроки: '
                            .implode(', ', (self::unit($get, $record, $livewire)?->project ?? Project::current())->installment_months ?? []).'.')
                        ->visible(fn (Get $get): bool => self::value($get('payment')) === PaymentMethod::Installment->value),
                    Select::make('discount_type')->label('Своя скидка')->placeholder('Без скидки')->live()
                        ->options(self::labels(DiscountType::cases()))
                        ->requiredWith('discount_value'),
                    TextInput::make('discount_value')->label('Размер скидки')->integer()->minValue(0)
                        ->maxValue(fn (Get $get): ?int => self::value($get('discount_type')) === DiscountType::Percent->value ? 100 : null)
                        ->suffix(fn (Get $get): string => self::value($get('discount_type')) === DiscountType::Percent->value ? '%' : 'сом.')
                        ->live(debounce: 500),
                ]),
            Section::make('Аренда')->columns(3)->columnSpanFull()
                ->visible(fn (Get $get): bool => self::value($get('kind')) === DealKind::Lease->value)
                ->schema([
                    TextInput::make('lease_rate')->label('Ставка в месяц, сом.')->required()->integer()->minValue(1)->live(debounce: 500),
                    DatePicker::make('lease_from')->label('С')->required(),
                    DatePicker::make('lease_to')->label('По')->required()->after('lease_from'),
                ]),
            Section::make('Расчёт')->columns(3)->columnSpanFull()
                ->visible(fn (Get $get, ?Deal $record, $livewire): bool => self::preview($get, $record, $livewire) !== null)
                ->schema([
                    self::calc('calc_list', 'По прайсу, сом.', fn (DealPreview $p) => $p->listPrice === null ? null : Money::format($p->listPrice)),
                    self::calc('calc_standard', 'Скидка за оплату сразу, сом.', fn (DealPreview $p) => $p->quote === null || $p->fullPayDiscount === null
                        ? null
                        : Money::format($p->quote->standardDiscount)." ({$p->fullPayDiscount} %)"),
                    self::calc('calc_own', 'Своя скидка, сом.', fn (DealPreview $p) => $p->quote === null || $p->quote->ownDiscount === 0
                        ? null
                        : Money::format($p->quote->ownDiscount)),
                    self::calc('calc_final', 'Итог, сом.', fn (DealPreview $p) => $p->quote === null ? null : Money::format($p->quote->finalPrice)),
                    self::calc('calc_deposit', 'Задаток, сом.', fn (DealPreview $p) => $p->deposit === null ? null : Money::format($p->deposit)),
                    self::calc('calc_due', 'К оплате, сом.', fn (DealPreview $p) => $p->quote === null ? null : Money::format($p->quote->finalPrice - ($p->deposit ?? 0))),
                    self::calc('calc_rate', 'Ставка в месяц, сом.', fn (DealPreview $p) => $p->leaseRate === null ? null : Money::format($p->leaseRate).' в месяц', DealKind::Lease),
                    TextEntry::make('calc_approval')->hiddenLabel()->columnSpanFull()
                        ->color('warning')
                        ->icon('heroicon-o-exclamation-triangle')
                        ->state(fn (Get $get, ?Deal $record, $livewire): ?string => ($reasons = self::preview($get, $record, $livewire)?->reasons ?? []) === []
                            ? null
                            : 'Сделка уйдёт на согласование: '.self::reasonLabels($reasons))
                        ->visible(fn (Get $get, ?Deal $record, $livewire): bool => (self::preview($get, $record, $livewire)?->reasons ?? []) !== []),
                ]),
            Textarea::make('note')->label('Заметка')->rows(3)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    /** Данные формы → вход сервиса. Закрытых полей в $data нет: помещение — из брони или сделки, менеджер — сам менеджер. */
    public static function input(array $data, Unit $unit, ?Booking $booking, User $by, ?Deal $deal = null): DealInput
    {
        $kind = filled($data['kind'] ?? null) ? DealKind::from(self::value($data['kind'])) : $deal->kind;

        return new DealInput(
            unit: $unit,
            buyerIds: array_map('intval', (array) ($data['buyer_ids'] ?? [])),
            primaryBuyerId: (int) ($data['primary_buyer_id'] ?? 0),
            manager: $by->isManager() ? $by : User::findOrFail($data['manager_id']),
            date: Carbon::parse($data['deal_date']),
            kind: $kind,
            payment: PaymentMethod::tryFrom((string) self::value($data['payment'] ?? null)),
            downPayment: self::int($data['down_payment'] ?? null),
            months: self::int($data['installment_months'] ?? null),
            discountType: DiscountType::tryFrom((string) self::value($data['discount_type'] ?? null)),
            discountValue: self::int($data['discount_value'] ?? null),
            listPrice: self::int($data['list_price'] ?? null),
            leaseRate: self::int($data['lease_rate'] ?? null),
            leaseFrom: filled($data['lease_from'] ?? null) ? Carbon::parse($data['lease_from']) : null,
            leaseTo: filled($data['lease_to'] ?? null) ? Carbon::parse($data['lease_to']) : null,
            note: $data['note'] ?? null,
            booking: $booking,
        );
    }

    /** «Продажа оформлена» / «Аренда оформлена» или «Отправлено на согласование: причины». */
    public static function savedNotification(Deal $deal): Notification
    {
        if ($deal->status === DealStatus::Pending) {
            return Notification::make()->warning()
                ->title('Отправлено на согласование: '.self::reasonLabels(array_map(
                    fn (string $reason) => ApprovalReason::from($reason), $deal->approval_reasons ?? [])));
        }

        return Notification::make()->success()->title($deal->kind === DealKind::Lease ? 'Аренда оформлена' : 'Продажа оформлена');
    }

    /** @param list<ApprovalReason> $reasons */
    public static function reasonLabels(array $reasons): string
    {
        return implode(', ', array_map(fn (ApprovalReason $reason) => $reason->label(), $reasons));
    }

    /** Бронь сделки: у оформленной — её, при оформлении — из адреса страницы (?booking=). */
    public static function booking(?Deal $record, $livewire): ?Booking
    {
        if ($record !== null) {
            return $record->booking;
        }

        return $livewire instanceof CreateDeal ? $livewire->bookingRecord() : null;
    }

    public static function unit(Get $get, ?Deal $record, $livewire): ?Unit
    {
        return $record?->unit ?? self::booking($record, $livewire)?->unit ?? Unit::find($get('unit_id'));
    }

    /** @return array<string, string> */
    public static function kindOptions(?Unit $unit): array
    {
        $kinds = match (true) {
            $unit === null => DealKind::cases(),
            $unit->type === UnitType::Apartment, $unit->deal_type === DealType::Sale => [DealKind::Sale],
            $unit->deal_type === DealType::Lease => [DealKind::Lease],
            default => DealKind::cases(),
        };

        return self::labels($kinds);
    }

    public static function defaultKind(?Unit $unit): string
    {
        return array_key_first(self::kindOptions($unit));
    }

    /**
     * Цену по прайсу вводят, только когда её нет ни у брони, ни у помещения; у оформленной сделки — если она была введена
     * вручную (правило DealService::listPrice).
     */
    private static function asksListPrice(Get $get, ?Deal $record, $livewire): bool
    {
        if ($record?->list_price !== null) {
            return $record->manual_list_price;
        }
        $unit = self::unit($get, $record, $livewire);

        return $unit !== null && (self::booking($record, $livewire)?->price ?? $unit->price) === null;
    }

    private static function preview(Get $get, ?Deal $record, $livewire): ?DealPreview
    {
        return DealPreview::for($livewire, self::unit($get, $record, $livewire), self::booking($record, $livewire), $record, [
            'kind' => self::value($get('kind')),
            'payment' => self::value($get('payment')),
            'down_payment' => self::int($get('down_payment')),
            'installment_months' => self::int($get('installment_months')),
            'discount_type' => self::value($get('discount_type')),
            'discount_value' => self::int($get('discount_value')),
            'list_price' => self::int($get('list_price')),
            'lease_rate' => self::int($get('lease_rate')),
        ]);
    }

    /** Строка расчёта: видна для своего вида сделки, пустое значение — «—». */
    private static function calc(string $name, string $label, Closure $value, DealKind $kind = DealKind::Sale): TextEntry
    {
        return TextEntry::make($name)->label($label)->placeholder('—')
            ->state(fn (Get $get, ?Deal $record, $livewire): ?string => ($preview = self::preview($get, $record, $livewire)) === null
                ? null
                : $value($preview))
            ->visible(fn (Get $get): bool => self::value($get('kind')) === $kind->value);
    }

    /** @return list<int> */
    private static function keptBuyers(?Deal $record): array
    {
        return $record === null ? [] : $record->buyers->pluck('id')->all();
    }

    /**
     * @param  list<BackedEnum>  $cases
     * @return array<string, string>
     */
    private static function labels(array $cases): array
    {
        return collect($cases)->mapWithKeys(fn (BackedEnum $case) => [$case->value => $case->label()])->all();
    }

    private static function value(mixed $value): ?string
    {
        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_string($value) && $value !== '' => $value,
            default => null,
        };
    }

    private static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
