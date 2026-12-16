<?php

namespace App\Filament\Resources\Units\Schemas;

use App\Enums\DealType;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Unit;
use App\Support\Money;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;

class UnitInfolist
{
    public static function planUrl(Unit $unit): ?string
    {
        if ($unit->type === UnitType::Apartment) {
            return filled($unit->layout_id)
                ? rtrim(config('crm.site_url'), '/')."/img/apt/{$unit->layout_id}.webp"
                : null;
        }

        return filled($unit->plan_image) ? Storage::disk('public')->url($unit->plan_image) : null;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Помещение')->columns(3)->schema([
                TextEntry::make('code')->label('Код'),
                TextEntry::make('number')->label('Номер'),
                TextEntry::make('floor.key')->label('Этаж'),
                TextEntry::make('type')->label('Тип')
                    ->formatStateUsing(fn (?UnitType $state): ?string => $state?->label()),
                TextEntry::make('rooms')->label('Комнат')->placeholder('—'),
                TextEntry::make('area')->label('Площадь, м²'),
                TextEntry::make('price_area')->label('Площадь для цены, м²'),
                TextEntry::make('terrace_area')->label('Терраса, м²'),
                TextEntry::make('price')->label('Цена, сом.')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                TextEntry::make('custom_price')->label('Своя цена, сом.')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state))
                    ->placeholder('не задана'),
                TextEntry::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (?UnitStatus $state): ?string => $state?->label())
                    ->color(fn (?UnitStatus $state): ?string => $state?->color()),
                TextEntry::make('deal_type')->label('Вид сделки')
                    ->formatStateUsing(fn (?DealType $state): ?string => $state?->label())
                    ->placeholder('—'),
                TextEntry::make('note')->label('Заметка')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('План')->schema([
                ImageEntry::make('plan')->label('')->hiddenLabel()
                    ->state(fn (Unit $record): ?string => self::planUrl($record))
                    ->imageHeight('auto')
                    ->visible(fn (Unit $record): bool => self::planUrl($record) !== null),
                TextEntry::make('plan_missing')->label('')->hiddenLabel()
                    ->state('План не загружен')
                    ->visible(fn (Unit $record): bool => self::planUrl($record) === null),
            ]),
            Section::make('История')->schema([
                ViewEntry::make('history')->hiddenLabel()
                    ->view('filament.units.history')
                    ->state(fn (Unit $record): array => UnitHistory::entries($record)),
            ]),
        ]);
    }
}
