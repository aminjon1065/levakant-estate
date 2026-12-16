<?php

namespace App\Filament\Resources\Units\Pages;

use App\Enums\UnitStatus;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Unit;
use App\Services\Units\StatusChanger;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use InvalidArgumentException;

class ViewUnit extends ViewRecord
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            $this->statusAction('takeOffSale', 'Снять с продажи', UnitStatus::Free, UnitStatus::Unavailable, 'warning'),
            $this->statusAction('returnToSale', 'Вернуть в продажу', UnitStatus::Unavailable, UnitStatus::Free, 'success'),
            DeleteAction::make()->label('Удалить лот'),
        ];
    }

    private function statusAction(string $name, string $label, UnitStatus $visibleFrom, UnitStatus $to, string $color): Action
    {
        return Action::make($name)
            ->label($label)
            ->color($color)
            ->authorize('changeStatus')
            ->visible(fn (Unit $record): bool => $record->status === $visibleFrom)
            ->modalHeading($label)
            ->schema([
                Textarea::make('reason')->label('Причина')->required()->maxLength(500),
            ])
            ->action(function (array $data, Unit $record) use ($to, $label): void {
                try {
                    app(StatusChanger::class)->change($record, $to, auth()->user(), $data['reason']);
                } catch (DomainException|InvalidArgumentException $e) {
                    Notification::make()->danger()->title($label.': не удалось')->body($e->getMessage())->send();

                    return;
                }
                $this->record->refresh();
                Notification::make()->success()->title('Статус изменён')->send();
            });
    }
}
