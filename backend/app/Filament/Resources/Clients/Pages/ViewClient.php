<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Exceptions\ActionRefused;
use App\Filament\Resources\Bookings\Actions\BookingActions;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Clients\Schemas\ClientForm;
use App\Models\Client;
use App\Models\User;
use App\Services\Clients\ClientDirectory;
use App\Services\Clients\ClientEditor;
use App\Services\Clients\ClientEraser;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Carbon;

class ViewClient extends ViewRecord
{
    protected static string $resource = ClientResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            BookingActions::bookClient(),
            BookingActions::sellClient(),
            Action::make('note')
                ->label('Заметка')
                ->icon('heroicon-o-pencil-square')
                ->authorize('update')
                ->modalHeading('Заметка о клиенте')
                ->schema([
                    Textarea::make('text')->label('Текст')->required()->rows(4)->maxLength(2000),
                ])
                ->action(function (array $data, Client $record) {
                    if ($this->attempt(fn () => app(ClientEditor::class)->note($record, $data['text'], auth()->user()))) {
                        Notification::make()->success()->title('Заметка добавлена')->send();
                    }
                }),
            Action::make('nextContact')
                ->label('Следующий контакт')
                ->icon('heroicon-o-calendar')
                ->authorize('update')
                ->modalHeading('Когда связаться с клиентом')
                ->fillForm(fn (Client $record): array => ['next_contact_at' => $record->next_contact_at])
                ->schema([
                    DateTimePicker::make('next_contact_at')->label('Дата и время')->seconds(false)
                        ->helperText('Пусто — напоминания не будет.'),
                ])
                ->action(function (array $data, Client $record) {
                    $at = filled($data['next_contact_at'] ?? null) ? Carbon::parse($data['next_contact_at']) : null;
                    if ($this->attempt(fn () => app(ClientEditor::class)->scheduleContact($record, $at, auth()->user()))) {
                        Notification::make()->success()->title('Следующий контакт сохранён')->send();
                    }
                }),
            Action::make('transfer')
                ->label('Передать')
                ->icon('heroicon-o-arrows-right-left')
                ->authorize('transfer')
                ->modalHeading('Передать клиента другому менеджеру')
                ->modalDescription('Вместе с клиентом менеджеру переходят его заявки, брони и сделки.')
                ->schema([
                    Select::make('manager_id')->label('Менеджер')->required()
                        ->options(fn (Client $record): array => collect(ClientForm::managerOptions())->except($record->manager_id)->all()),
                ])
                ->action(function (array $data, Client $record) {
                    $to = User::findOrFail($data['manager_id']);
                    if ($this->attempt(fn () => app(ClientDirectory::class)->assign($record, $to, auth()->user()))) {
                        Notification::make()->success()->title('Клиент передан: '.$to->name)->send();
                    }
                }),
            Action::make('erase')
                ->label('Удалить по просьбе')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->authorize('erase')
                ->requiresConfirmation()
                ->modalHeading('Удалить данные клиента по его просьбе?')
                ->modalDescription('Имя, телефоны и заметки будут стёрты без возврата')
                ->modalSubmitActionLabel('Удалить')
                ->action(function (Client $record) {
                    if ($this->attempt(fn () => app(ClientEraser::class)->erase($record, auth()->user()))) {
                        Notification::make()->success()->title('Данные клиента удалены')->send();
                        $this->redirect(ClientResource::getUrl('index'));
                    }
                }),
        ];
    }

    /** Отказ по правилу продаж — уведомление `danger` с его текстом; ничего не сохраняется. */
    private function attempt(Closure $work): bool
    {
        try {
            $work();
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return false;
        }
        $this->record->refresh();

        return true;
    }
}
