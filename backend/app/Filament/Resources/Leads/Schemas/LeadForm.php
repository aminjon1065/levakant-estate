<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Enums\LeadSource;
use App\Enums\LeadType;
use App\Filament\Resources\Clients\Schemas\ClientForm;
use App\Models\Unit;
use App\Models\WaClick;
use App\Support\Phone;
use Closure;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;

/** Ручная заявка за пару полей: звонок, WhatsApp, офис. */
class LeadForm
{
    /** Алфавит кодов кликов WhatsApp: без похожих букв и цифр (как на сайте). */
    public const WA_CODE = '/^[ACDEFGHJKMNPQRTUVWXY34679]{4}$/';

    /** @return Collection<int, WaClick> клики с этим кодом за 30 дней, новые сверху */
    public static function clicks(?string $code): Collection
    {
        $code = strtoupper(trim((string) $code));
        if (! preg_match(self::WA_CODE, $code)) {
            return collect();
        }

        return WaClick::query()
            ->where('code', $code)
            ->where('created_at', '>=', now()->subDays(30))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get();
    }

    /** «R7K3 · 12.12 14:05 · /kvartira/b6329/ · instagram» */
    public static function clickLabel(WaClick $click): string
    {
        return implode(' · ', [
            $click->code,
            $click->created_at->timezone('Asia/Dushanbe')->format('d.m H:i'),
            filled($click->page) ? $click->page : '—',
            filled($click->utm_source) ? $click->utm_source : '—',
        ]);
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Имя')->maxLength(100),
            TextInput::make('phone')->label('Телефон')->tel()->required()->maxLength(30)
                ->placeholder('+992 93 123 45 67')
                ->helperText('Номер Таджикистана можно вводить без +992, остальные — с кодом страны.')
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    if (Phone::normalize((string) $value) === null) {
                        $fail(Phone::HINT);
                    }
                }),
            Select::make('type')->label('Тип')->required()
                ->options(collect(LeadType::cases())->mapWithKeys(fn (LeadType $t) => [$t->value => $t->label()])->all())
                ->default(LeadType::Callback->value),
            // «Сайт» ставит только форма сайта.
            Select::make('source')->label('Источник')->required()
                ->options(collect(LeadSource::cases())->reject(fn (LeadSource $s) => $s === LeadSource::Site)
                    ->mapWithKeys(fn (LeadSource $s) => [$s->value => $s->label()])->all()),
            Select::make('unit_id')->label('Помещение')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => Unit::query()
                    ->where('code', 'like', addcslashes(trim($search), '\\%_').'%')
                    ->orderBy('code')->limit(20)->pluck('code', 'id')->all())
                ->getOptionLabelUsing(fn ($value): ?string => Unit::find($value)?->code)
                ->placeholder('Код помещения, например 5-07'),
            TextInput::make('wa_code')->label('Код WhatsApp')
                ->maxLength(4)
                ->placeholder('R7K3')
                ->extraInputAttributes(['style' => 'text-transform: uppercase'])
                ->live(debounce: 500)
                ->afterStateUpdated(function (?string $state, Set $set) {
                    $code = strtoupper(trim((string) $state));
                    if ($code !== $state) {
                        $set('wa_code', $code);
                    }
                    // Один клик с этим кодом — выбираем его сразу; несколько — выбирает менеджер.
                    $clicks = self::clicks($code);
                    $set('wa_click_id', $clicks->count() === 1 ? $clicks->first()->id : null);
                })
                ->helperText(fn (Get $get): string => preg_match(self::WA_CODE, strtoupper((string) $get('wa_code'))) && self::clicks($get('wa_code'))->isEmpty()
                    ? 'Кликов с этим кодом за 30 дней нет — заявка заведётся без них.'
                    : '4 знака из сообщения клиента в WhatsApp.')
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    if (filled($value) && ! preg_match(self::WA_CODE, strtoupper(trim((string) $value)))) {
                        $fail('Код — 4 знака из сообщения клиента, например R7K3.');
                    }
                }),
            Radio::make('wa_click_id')->label('Клик с сайта')
                ->options(fn (Get $get): array => self::clicks($get('wa_code'))
                    ->mapWithKeys(fn (WaClick $click) => [$click->id => self::clickLabel($click)])->all())
                ->visible(fn (Get $get): bool => self::clicks($get('wa_code'))->isNotEmpty())
                ->columnSpanFull(),
            Select::make('manager_id')->label('Ответственный')
                ->options(fn (): array => ClientForm::managerOptions())
                ->placeholder('Не назначен')
                ->helperText('Если у клиента уже есть ответственный, он останется прежним.')
                ->visible(fn (): bool => (bool) auth()->user()?->isDirector()),
            Textarea::make('comment')->label('Комментарий')->rows(3)->maxLength(2000)->columnSpanFull(),
        ]);
    }
}
