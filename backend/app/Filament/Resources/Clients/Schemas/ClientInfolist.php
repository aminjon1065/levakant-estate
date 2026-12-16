<?php

namespace App\Filament\Resources\Clients\Schemas;

use App\Enums\BookingStatus;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Support\Money;
use App\Support\PhoneDisplay;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ClientInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Клиент')->columns(3)->schema([
                TextEntry::make('name')->label('Имя'),
                TextEntry::make('phones')->label('Телефоны')->listWithLineBreaks()->placeholder('—')
                    ->state(fn (Client $record): array => $record->phones->sortBy('id')
                        ->map(fn ($phone) => PhoneDisplay::for(auth()->user(), $record, $phone->phone))
                        ->values()->all()),
                TextEntry::make('manager.name')->label('Ответственный')->placeholder('Не назначен'),
                TextEntry::make('next_contact_at')->label('Следующий контакт')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextEntry::make('source')->label('Источник')->placeholder('—')
                    ->formatStateUsing(fn (?LeadSource $state): ?string => $state?->label()),
                TextEntry::make('created_at')->label('Создан')->dateTime('d.m.Y H:i'),
                TextEntry::make('notes')->label('Заметки')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Заявки')->schema([
                RepeatableEntry::make('leads')->hiddenLabel()->placeholder('Заявок нет')
                    ->state(fn (Client $record) => $record->leads()->latest('id')->get())
                    ->table([
                        TableColumn::make('Дата'),
                        TableColumn::make('Тип'),
                        TableColumn::make('Статус'),
                        TableColumn::make('Помещение'),
                        TableColumn::make('Источник'),
                    ])
                    ->schema([
                        TextEntry::make('created_at')->dateTime('d.m.Y H:i')
                            ->url(fn (Lead $record): string => LeadResource::getUrl('view', ['record' => $record])),
                        TextEntry::make('type')->formatStateUsing(fn (?LeadType $state): ?string => $state?->label()),
                        TextEntry::make('status')->badge()
                            ->formatStateUsing(fn (?LeadStatus $state): ?string => $state?->label())
                            ->color(fn (?LeadStatus $state): ?string => $state?->color()),
                        TextEntry::make('unit_code')->placeholder('—'),
                        TextEntry::make('source')->formatStateUsing(fn (?LeadSource $state): ?string => $state?->label()),
                    ]),
            ]),
            Section::make('Брони')->schema([
                RepeatableEntry::make('bookings')->hiddenLabel()->placeholder('Броней нет')
                    ->state(fn (Client $record) => $record->bookings()->with('unit')->latest('id')->get())
                    ->table([
                        TableColumn::make('Помещение'),
                        TableColumn::make('Статус'),
                        TableColumn::make('Срок'),
                        TableColumn::make('Задаток, сом.'),
                    ])
                    ->schema([
                        TextEntry::make('unit.code'),
                        TextEntry::make('status')->badge()
                            ->formatStateUsing(fn (?BookingStatus $state): ?string => $state?->label())
                            ->color(fn (?BookingStatus $state): ?string => $state?->color()),
                        TextEntry::make('expires_at')->dateTime('d.m.Y H:i'),
                        TextEntry::make('deposit_amount')->placeholder('—')
                            ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                    ]),
            ]),
            Section::make('Сделки')->schema([
                RepeatableEntry::make('deals')->hiddenLabel()->placeholder('Сделок нет')
                    ->state(fn (Client $record) => $record->deals()->with('unit')->latest('deals.id')->get())
                    ->table([
                        TableColumn::make('Дата'),
                        TableColumn::make('Помещение'),
                        TableColumn::make('Вид'),
                        TableColumn::make('Статус'),
                        TableColumn::make('Итог или ставка, сом.'),
                    ])
                    ->schema([
                        TextEntry::make('deal_date')->date('d.m.Y'),
                        TextEntry::make('unit.code'),
                        TextEntry::make('kind')->formatStateUsing(fn (?DealKind $state): ?string => $state?->label()),
                        TextEntry::make('status')->badge()
                            ->formatStateUsing(fn (?DealStatus $state): ?string => $state?->label())
                            ->color(fn (?DealStatus $state): ?string => $state?->color()),
                        TextEntry::make('final_price')->placeholder('—')
                            ->state(fn (Deal $record): ?string => $record->kind === DealKind::Lease
                                ? ($record->lease_rate === null ? null : Money::format($record->lease_rate).' в месяц')
                                : ($record->final_price === null ? null : Money::format($record->final_price))),
                    ]),
            ]),
            Section::make('Лента событий')->schema([
                ViewEntry::make('timeline')->hiddenLabel()
                    ->view('filament.clients.timeline')
                    ->state(fn (Client $record): array => ClientTimeline::entries($record, auth()->user())),
            ]),
        ]);
    }
}
