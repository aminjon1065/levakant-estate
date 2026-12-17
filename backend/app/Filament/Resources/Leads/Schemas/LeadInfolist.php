<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Enums\LostReason;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Lead;
use App\Services\Clients\ClientEraser;
use App\Support\PhoneDisplay;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LeadInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $isLost = fn (Lead $record): bool => $record->status === LeadStatus::Lost;

        return $schema->columns(1)->components([
            Section::make('Заявка')->columns(3)->schema([
                TextEntry::make('created_at')->label('Дата')->dateTime('d.m.Y H:i'),
                TextEntry::make('type')->label('Тип')
                    ->formatStateUsing(fn (?LeadType $state): ?string => $state?->label()),
                TextEntry::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (?LeadStatus $state): ?string => $state?->label())
                    ->color(fn (?LeadStatus $state): ?string => $state?->color()),
                TextEntry::make('client.name')->label('Клиент')
                    ->url(fn (Lead $record): ?string => $record->client->erased_at === null
                        ? ClientResource::getUrl('view', ['record' => $record->client_id])
                        : null),
                // У обезличенного клиента имени в заявке нет.
                TextEntry::make('name')->label('Имя в заявке')->placeholder('—')
                    ->state(fn (Lead $record): ?string => $record->name
                        ?? ($record->client->erased_at !== null ? ClientEraser::NAME : null)),
                TextEntry::make('phone')->label('Телефон')->placeholder('—')
                    ->formatStateUsing(fn (Lead $record, string $state): string => PhoneDisplay::for(auth()->user(), $record->client, $state)),
                TextEntry::make('client.manager.name')->label('Ответственный')->placeholder('Не назначен'),
                TextEntry::make('source')->label('Источник')
                    ->formatStateUsing(fn (?LeadSource $state): ?string => $state?->label()),
                TextEntry::make('creator.name')->label('Завёл')->placeholder('Сайт'),
                TextEntry::make('unit_code')->label('Помещение')->placeholder('—'),
                TextEntry::make('layout')->label('Планировка')->placeholder('—'),
                TextEntry::make('floor')->label('Этаж')->placeholder('—'),
                TextEntry::make('visit_at')->label('Удобное время показа')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextEntry::make('showing_at')->label('Показ')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextEntry::make('lost_reason')->label('Причина отказа')->placeholder('—')->visible($isLost)
                    ->formatStateUsing(fn (?LostReason $state): ?string => $state?->label()),
                TextEntry::make('lost_note')->label('Пояснение к отказу')->placeholder('—')->visible($isLost),
                TextEntry::make('comment')->label('Комментарий')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Откуда пришла')->columns(3)->collapsible()->schema([
                TextEntry::make('page')->label('Страница')->placeholder('—'),
                TextEntry::make('referrer')->label('Переход с')->placeholder('—'),
                TextEntry::make('wa_click')->label('Клик WhatsApp')->placeholder('—')
                    ->state(fn (Lead $record): ?string => $record->waClick ? LeadForm::clickLabel($record->waClick) : null),
                TextEntry::make('utm_source')->label('utm_source')->placeholder('—'),
                TextEntry::make('utm_medium')->label('utm_medium')->placeholder('—'),
                TextEntry::make('utm_campaign')->label('utm_campaign')->placeholder('—'),
                TextEntry::make('utm_content')->label('utm_content')->placeholder('—'),
                TextEntry::make('utm_term')->label('utm_term')->placeholder('—'),
            ]),
        ]);
    }
}
