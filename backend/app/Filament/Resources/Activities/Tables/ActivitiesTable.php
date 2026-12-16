<?php

namespace App\Filament\Resources\Activities\Tables;

use App\Filament\Resources\Activities\ActivityPresenter;
use App\Models\FloorRate;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

class ActivitiesTable
{
    /** @var array<string, int> */
    private static array $batchSizes = [];

    private static function batchSize(string $uuid): int
    {
        return self::$batchSizes[$uuid] ??= Activity::query()->where('batch_uuid', $uuid)->count();
    }

    public static function configure(Table $table): Table
    {
        self::$batchSizes = [];

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'causer',
                'subject' => fn (MorphTo $morph) => $morph->morphWith([FloorRate::class => ['floor']]),
            ]))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->paginationPageOptions([50])
            ->defaultPaginationPageOption(50)
            ->deferFilters(false)
            ->columns([
                TextColumn::make('created_at')->label('Когда')
                    ->state(fn (Activity $record): string => $record->created_at->timezone('Asia/Dushanbe')->format('d.m.Y H:i')),
                TextColumn::make('causer')->label('Кто')
                    ->state(fn (Activity $record): string => $record->causer?->name ?? 'Система'),
                TextColumn::make('object')->label('Объект')
                    ->state(fn (Activity $record): string => ActivityPresenter::object($record)),
                TextColumn::make('changes')->label('Изменения')
                    ->state(fn (Activity $record): array => ActivityPresenter::changes($record))
                    ->listWithLineBreaks(),
                TextColumn::make('reason')->label('Причина')->placeholder('—')
                    ->state(fn (Activity $record): ?string => ActivityPresenter::reason($record)),
                TextColumn::make('batch_uuid')->label('Пакет')->badge()
                    ->state(fn (Activity $record): ?string => $record->batch_uuid)
                    ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : 'Массовое изменение · '.self::batchSize($state))
                    ->tooltip('Показать только это массовое изменение')
                    ->action(function (Activity $record, HasTable $livewire): void {
                        if ($record->batch_uuid === null) {
                            return;
                        }
                        $livewire->tableFilters['batch'] = ['batch_uuid' => $record->batch_uuid];
                        $livewire->resetPage();
                    }),
            ])
            ->filters([
                SelectFilter::make('subject_type')->label('Тип объекта')
                    ->options(fn (): array => collect(ActivityPresenter::typeLabels())
                        ->mapWithKeys(fn (string $label, string $class) => [(new $class)->getMorphClass() => $label])->all()),
                SelectFilter::make('causer_id')->label('Пользователь')
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $data['value'])
                        : $query),
                Filter::make('period')->label('Период')
                    ->schema([
                        DatePicker::make('from')->label('С'),
                        DatePicker::make('until')->label('По'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->where('created_at', '>=', Carbon::parse($d, 'Asia/Dushanbe')->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->where('created_at', '<=', Carbon::parse($d, 'Asia/Dushanbe')->endOfDay()->utc())))
                    ->indicateUsing(function (array $data): array {
                        $out = [];
                        if ($data['from'] ?? null) {
                            $out[] = 'С '.Carbon::parse($data['from'])->format('d.m.Y');
                        }
                        if ($data['until'] ?? null) {
                            $out[] = 'По '.Carbon::parse($data['until'])->format('d.m.Y');
                        }

                        return $out;
                    }),
                Filter::make('batch')->label('Массовое изменение')
                    ->schema([TextInput::make('batch_uuid')->label('Пакет (UUID)')->uuid()])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['batch_uuid'] ?? null, fn (Builder $q, $uuid) => $q->where('batch_uuid', $uuid)))
                    ->indicateUsing(fn (array $data): array => ($data['batch_uuid'] ?? null) ? ['Массовое изменение'] : []),
            ]);
    }
}
