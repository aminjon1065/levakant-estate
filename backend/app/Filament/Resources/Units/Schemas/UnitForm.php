<?php

namespace App\Filament\Resources\Units\Schemas;

use App\Enums\DealType;
use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class UnitForm
{
    /** Этажи без плана квартир — коммерческие (1 и B). */
    public static function commercialFloors(): array
    {
        return Floor::query()
            ->where('project_id', Project::current()->id)
            ->whereNull('plan_key')
            ->orderByDesc('level')
            ->pluck('key', 'id')
            ->map(fn (string $key) => "Этаж {$key}")
            ->all();
    }

    public static function configure(Schema $schema): Schema
    {
        $isLot = fn (?Unit $record): bool => $record === null || $record->type === UnitType::Commercial;

        return $schema->components([
            Select::make('floor_id')
                ->label('Этаж')
                ->options(fn () => self::commercialFloors())
                ->required()
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    if (! array_key_exists((int) $value, self::commercialFloors())) {
                        $fail('Лот можно добавить только на коммерческий этаж (1 или B).');
                    }
                })
                ->visible(fn (string $operation): bool => $operation === 'create'),
            TextInput::make('number')
                ->label('Номер')
                ->maxLength(20)
                ->required(fn (string $operation): bool => $operation === 'edit')
                ->helperText(fn (string $operation): ?string => $operation === 'create' ? 'Если не указан, будет равен коду.' : null),
            TextInput::make('area')
                ->label('Площадь, м²')
                ->numeric()
                ->required()
                ->minValue(0.01)
                ->visible($isLot),
            Select::make('deal_type')
                ->label('Вид сделки')
                ->options(collect(DealType::cases())->mapWithKeys(fn (DealType $t) => [$t->value => $t->label()])->all())
                ->default(DealType::SaleOrLease->value)
                ->required()
                ->visible($isLot),
            TextInput::make('price_area')
                ->label('Площадь для цены, м²')
                ->numeric()
                ->minValue(0)
                ->required()
                ->visible(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('terrace_area')
                ->label('Терраса, м²')
                ->numeric()
                ->minValue(0)
                ->required()
                ->visible(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('custom_price')
                ->label('Своя цена, сом.')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->helperText('Пусто — цена считается по ставке этажа (у лота без ставки — «по запросу»).'),
            FileUpload::make('plan_image')
                ->label('План')
                ->disk('public')
                ->directory('units/plans')
                ->image()
                // SVG не принимаем: он может нести скрипт и открывается с домена админки.
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(5120)
                ->visible($isLot),
            Textarea::make('note')
                ->label('Заметка')
                ->maxLength(2000)
                ->columnSpanFull(),
        ]);
    }
}
