<?php

namespace App\Filament\Resources\Bookings\Schemas;

use App\Enums\BookingStatus;
use App\Enums\DealStatus;
use App\Enums\DepositMethod;
use App\Filament\Resources\Bookings\Tables\BookingsTable;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Booking;
use App\Models\Deal;
use App\Support\Money;
use App\Support\PhoneDisplay;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BookingInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Бронь')->columns(3)->schema([
                TextEntry::make('unit.code')->label('Помещение')
                    ->url(fn (Booking $record): string => UnitResource::getUrl('view', ['record' => $record->unit_id])),
                TextEntry::make('client.name')->label('Клиент')
                    ->url(fn (Booking $record): string => ClientResource::getUrl('view', ['record' => $record->client_id])),
                TextEntry::make('phone')->label('Телефон')->placeholder('—')
                    ->state(fn (Booking $record): ?string => ($phone = $record->client->primaryPhone()) === null
                        ? null
                        : PhoneDisplay::for(auth()->user(), $record->client, $phone)),
                TextEntry::make('client.manager.name')->label('Ответственный')->placeholder('Не назначен'),
                TextEntry::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (?BookingStatus $state): ?string => $state?->label())
                    ->color(fn (?BookingStatus $state): ?string => $state?->color()),
                TextEntry::make('creator.name')->label('Поставил')->placeholder('—'),
                TextEntry::make('starts_at')->label('Начало')->dateTime('d.m.Y H:i'),
                TextEntry::make('expires_at')->label('Срок')->dateTime('d.m.Y H:i')
                    ->color(fn (Booking $record): ?string => BookingsTable::termColor($record)),
                TextEntry::make('price')->label('Цена брони, сом.')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state)),
            ]),
            Section::make('Задаток')->columns(3)->schema([
                TextEntry::make('deposit_amount')->label('Сумма, сом.')->placeholder('Не внесён')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                TextEntry::make('deposit_date')->label('Дата')->date('d.m.Y')->placeholder('—'),
                TextEntry::make('deposit_method')->label('Способ')->placeholder('—')
                    ->formatStateUsing(fn (?DepositMethod $state): ?string => $state?->label()),
            ]),
            Section::make('Закрытие')->columns(3)
                ->visible(fn (Booking $record): bool => ! $record->isActive())
                ->schema([
                    TextEntry::make('closed_at')->label('Когда')->dateTime('d.m.Y H:i')->placeholder('—'),
                    TextEntry::make('close_reason')->label('Причина')->placeholder('—')->columnSpan(2),
                ]),
            Section::make('Сделки')
                ->visible(fn (Booking $record): bool => $record->deals()->exists())
                ->schema([
                    RepeatableEntry::make('deals')->hiddenLabel()
                        ->state(fn (Booking $record) => $record->deals()->latest('id')->get())
                        ->table([
                            TableColumn::make('Сделка'),
                            TableColumn::make('Дата'),
                            TableColumn::make('Статус'),
                        ])
                        ->schema([
                            TextEntry::make('id')->formatStateUsing(fn (int $state): string => "№{$state}")
                                ->url(fn (Deal $record): string => DealResource::getUrl('view', ['record' => $record])),
                            TextEntry::make('deal_date')->date('d.m.Y'),
                            TextEntry::make('status')->badge()
                                ->formatStateUsing(fn (?DealStatus $state): ?string => $state?->label())
                                ->color(fn (?DealStatus $state): ?string => $state?->color()),
                        ]),
                ]),
        ]);
    }
}
