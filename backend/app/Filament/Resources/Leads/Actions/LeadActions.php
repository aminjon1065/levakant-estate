<?php

namespace App\Filament\Resources\Leads\Actions;

use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Exceptions\ActionRefused;
use App\Models\Lead;
use App\Services\Leads\LeadFunnel;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;

/** «Взять» и «Статус» — одни и те же для строки списка и карточки заявки. */
class LeadActions
{
    public static function take(): Action
    {
        return Action::make('take')
            ->label('Взять')
            ->icon('heroicon-o-hand-raised')
            ->color('success')
            ->authorize('take')
            ->action(function (Lead $record) {
                if (self::attempt(fn () => app(LeadFunnel::class)->take($record, auth()->user()))) {
                    Notification::make()->success()->title('Заявка взята в работу')->send();
                }
            });
    }

    public static function status(): Action
    {
        return Action::make('status')
            ->label('Статус')
            ->icon('heroicon-o-arrow-path')
            ->authorize('update')
            ->visible(fn (Lead $record): bool => $record->status !== LeadStatus::Deal)
            ->modalHeading('Статус заявки')
            ->fillForm(fn (Lead $record): array => [
                'status' => array_key_exists($record->status->value, self::targets($record)) ? $record->status->value : null,
                'showing_at' => $record->showing_at,
                'lost_reason' => $record->lost_reason?->value,
                'lost_note' => $record->lost_note,
            ])
            ->schema([
                Select::make('status')->label('Статус')->required()->live()
                    ->options(fn (Lead $record): array => self::targets($record)),
                DateTimePicker::make('showing_at')->label('Дата и время показа')->seconds(false)->required()
                    ->helperText('Станет следующим контактом клиента.')
                    ->visible(fn (Get $get): bool => $get('status') === LeadStatus::Showing->value),
                Select::make('lost_reason')->label('Причина отказа')->required()->live()
                    ->options(collect(LostReason::cases())->mapWithKeys(fn (LostReason $r) => [$r->value => $r->label()])->all())
                    ->visible(fn (Get $get): bool => $get('status') === LeadStatus::Lost->value),
                Textarea::make('lost_note')->label('Пояснение')->rows(2)->maxLength(255)
                    ->required(fn (Get $get): bool => $get('lost_reason') === LostReason::Other->value)
                    ->visible(fn (Get $get): bool => $get('status') === LeadStatus::Lost->value),
            ])
            ->action(function (array $data, Lead $record) {
                $to = LeadStatus::from($data['status']);
                $details = match ($to) {
                    LeadStatus::Showing => ['showing_at' => Carbon::parse($data['showing_at'])],
                    LeadStatus::Lost => ['lost_reason' => LostReason::from($data['lost_reason']), 'lost_note' => $data['lost_note'] ?? null],
                    default => [],
                };
                if (self::attempt(fn () => app(LeadFunnel::class)->move($record, $to, auth()->user(), $details))) {
                    Notification::make()->success()->title('Статус заявки: '.$to->label())->send();
                }
            });
    }

    /**
     * Вручную выбираются только «В работе», «Показ назначен» и «Отказ»;
     * «Бронь» и «Сделка» ставятся сами, а заявку с бронью можно только отклонить.
     *
     * @return array<string, string>
     */
    private static function targets(Lead $lead): array
    {
        $to = $lead->status === LeadStatus::Booked
            ? [LeadStatus::Lost]
            : [LeadStatus::InProgress, LeadStatus::Showing, LeadStatus::Lost];

        return collect($to)->mapWithKeys(fn (LeadStatus $s) => [$s->value => $s->label()])->all();
    }

    /** Отказ по правилу продаж — уведомление `danger` с его текстом; ничего не сохраняется. */
    private static function attempt(Closure $work): bool
    {
        try {
            $work();
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return false;
        }

        return true;
    }
}
