<?php

namespace App\Filament\Resources\Deals\Schemas;

use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Deals\Tables\DealsTable;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DealInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Сделка')->columns(3)->schema([
                TextEntry::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (?DealStatus $state): ?string => $state?->label())
                    ->color(fn (?DealStatus $state): ?string => $state?->color()),
                TextEntry::make('kind')->label('Вид')
                    ->formatStateUsing(fn (?DealKind $state): ?string => $state?->label()),
                TextEntry::make('deal_date')->label('Дата сделки')->date('d.m.Y'),
                TextEntry::make('unit.code')->label('Помещение')
                    ->url(fn (Deal $record): string => UnitResource::getUrl('view', ['record' => $record->unit_id])),
                TextEntry::make('area')->label('Площадь')
                    ->formatStateUsing(fn ($state): string => str_replace('.', ',', (string) $state).' м²'),
                TextEntry::make('booking')->label('Бронь')->placeholder('Без брони')
                    ->state(fn (Deal $record): ?string => $record->booking === null ? null : 'от '.$record->booking->starts_at->format('d.m.Y H:i'))
                    ->url(fn (Deal $record): ?string => $record->booking_id === null ? null : BookingResource::getUrl('view', ['record' => $record->booking_id])),
                TextEntry::make('buyers')->label('Покупатели')->listWithLineBreaks()
                    ->state(fn (Deal $record): array => $record->buyers->sortBy('id')
                        ->map(fn (Client $client): string => $client->pivot->is_primary ? $client->name.' (основной)' : $client->name)
                        ->values()->all()),
                TextEntry::make('manager.name')->label('Менеджер'),
                TextEntry::make('creator.name')->label('Оформил'),
                TextEntry::make('note')->label('Заметка')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Цена')->columns(3)
                ->visible(fn (Deal $record): bool => $record->kind === DealKind::Sale)
                ->schema([
                    TextEntry::make('list_price')->label('Цена по прайсу, сом.')
                        ->formatStateUsing(fn (Deal $record): string => Money::format($record->list_price)
                            .($record->manual_list_price ? ' (введена вручную)' : '')),
                    TextEntry::make('payment')->label('Оплата')
                        ->formatStateUsing(fn (?PaymentMethod $state): ?string => $state?->label()),
                    TextEntry::make('standard_discount')->label('Скидка за оплату сразу, сом.')->placeholder('—')
                        ->state(fn (Deal $record): ?string => $record->payment === PaymentMethod::Full
                            ? Money::format($record->standard_discount)." ({$record->full_pay_discount} %)"
                            : null),
                    TextEntry::make('own_discount')->label('Своя скидка, сом.')->placeholder('—')
                        ->state(fn (Deal $record): ?string => $record->own_discount ? Money::format($record->own_discount)
                            .($record->discount_type === DiscountType::Percent ? " ({$record->discount_value} %)" : '') : null),
                    TextEntry::make('final_price')->label('Итог, сом.')
                        ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                    TextEntry::make('deposit')->label('Задаток, сом.')->placeholder('—')
                        ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                    TextEntry::make('due')->label('К оплате, сом.')
                        ->state(fn (Deal $record): string => Money::format($record->final_price - ($record->deposit ?? 0))),
                    TextEntry::make('down_payment')->label('Первый взнос, сом.')
                        ->formatStateUsing(fn (?int $state): string => Money::format($state))
                        ->visible(fn (Deal $record): bool => $record->payment === PaymentMethod::Installment),
                    TextEntry::make('installment_months')->label('Срок рассрочки, мес.')
                        ->visible(fn (Deal $record): bool => $record->payment === PaymentMethod::Installment),
                ]),
            Section::make('Аренда')->columns(3)
                ->visible(fn (Deal $record): bool => $record->kind === DealKind::Lease)
                ->schema([
                    TextEntry::make('lease_rate')->label('Ставка, сом.')
                        ->state(fn (Deal $record): ?string => DealsTable::total($record)),
                    TextEntry::make('lease_from')->label('С')->date('d.m.Y'),
                    TextEntry::make('lease_to')->label('По')->date('d.m.Y'),
                ]),
            Section::make('Согласование')->columns(3)
                ->visible(fn (Deal $record): bool => ($record->approval_reasons ?? []) !== [] || $record->decided_at !== null)
                ->schema([
                    TextEntry::make('approval_reasons')->label('Причины')->listWithLineBreaks()->placeholder('—')
                        ->state(fn (Deal $record): array => DealsTable::reasons($record)),
                    TextEntry::make('decided_at')->label('Решение')->placeholder('Ждёт решения руководителя')
                        ->state(fn (Deal $record): ?string => $record->decided_at === null ? null : implode(' · ', array_filter([
                            $record->decided_at->format('d.m.Y H:i'),
                            User::find($record->decided_by)?->name,
                        ]))),
                    TextEntry::make('decision_note')->label('Причина отказа')->placeholder('—')
                        ->visible(fn (Deal $record): bool => $record->status === DealStatus::Rejected),
                ]),
            Section::make('Окончание')->columns(3)
                ->visible(fn (Deal $record): bool => $record->ended_at !== null)
                ->schema([
                    TextEntry::make('ended_at')->label('Когда')->dateTime('d.m.Y H:i'),
                    TextEntry::make('end_reason')->label('Причина')->placeholder('—')->columnSpan(2),
                ]),
        ]);
    }
}
