<?php

namespace App\Filament\Pages;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Project;
use App\Models\Unit;
use App\Support\FloorName;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;

class Chessboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $navigationLabel = 'Шахматка';

    protected static ?string $title = 'Шахматка';

    protected static ?string $slug = '/';

    protected static ?int $navigationSort = -10;

    protected string $view = 'filament.pages.chessboard';

    #[Url]
    public string $type = 'apartment';

    /** Строка из URL может быть любой — приводим к 1–9 при выводе. */
    #[Url]
    public int|string|null $rooms = null;

    #[Url]
    public ?string $status = null;

    /** Панель открыта всем ролям; страницу видят только те, у кого есть доступ к помещениям. */
    public static function canAccess(): bool
    {
        return true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (bool) auth()->user()?->can('viewAny', Unit::class);
    }

    public function mount(): void
    {
        if (! auth()->user()?->can('viewAny', Unit::class)) {
            $this->redirect(UserResource::getUrl('index'));
        }
    }

    public function getHeading(): string
    {
        return 'Шахматка';
    }

    private function unitType(): UnitType
    {
        return UnitType::tryFrom((string) $this->type) ?? UnitType::Apartment;
    }

    private function roomsFilter(): ?int
    {
        $rooms = filter_var($this->rooms, FILTER_VALIDATE_INT);

        return $rooms !== false && $rooms >= 1 && $rooms <= 9 ? $rooms : null;
    }

    private function statusFilter(): ?UnitStatus
    {
        return $this->status === null ? null : UnitStatus::tryFrom($this->status);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        if (! auth()->user()?->can('viewAny', Unit::class)) {
            return ['allowed' => false];
        }

        $type = $this->unitType();
        $rooms = $this->roomsFilter();
        $status = $this->statusFilter();

        $project = Project::query()->where('slug', config('crm.project'))->first();
        $units = $project === null ? new Collection : Unit::query()
            ->with('floor')
            ->where('project_id', $project->id)
            ->where('type', $type->value)
            ->get();

        $counts = $units->countBy(fn (Unit $u) => $u->status->value);
        $legend = [];
        foreach (UnitStatus::cases() as $case) {
            $legend[] = [
                'label' => $case->label(),
                'color' => $case->color(),
                'count' => $counts[$case->value] ?? 0,
            ];
        }

        $columns = (int) $units->max('position');
        $rows = [];
        foreach ($units->groupBy('floor_id')->sortByDesc(fn ($g) => $g->first()->floor->level) as $group) {
            $floor = $group->first()->floor;
            $byPosition = $group->keyBy('position');
            $cells = [];
            for ($p = 1; $p <= $columns; $p++) {
                $unit = $byPosition[$p] ?? null;
                $cells[] = $unit === null ? null : [
                    'code' => $unit->code,
                    'number' => $unit->number,
                    'url' => UnitResource::getUrl('view', ['record' => $unit]),
                    'rooms' => $type === UnitType::Apartment ? ($unit->rooms ?? '—') : '—',
                    'area' => str_replace('.', ',', rtrim(rtrim((string) $unit->area, '0'), '.')),
                    'custom' => $unit->custom_price !== null,
                    'price' => $unit->price === null ? null : (int) $unit->price,
                    'color' => $unit->status->color(),
                    'status' => $unit->status->label(),
                    'dim' => ($rooms !== null && $unit->rooms !== $rooms)
                        || ($status !== null && $unit->status !== $status),
                ];
            }
            $rows[] = ['title' => FloorName::title($floor->key), 'cells' => $cells];
        }

        return [
            'allowed' => true,
            'legend' => $legend,
            'rows' => $rows,
            'columns' => $columns,
            'statusOptions' => collect(UnitStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
        ];
    }
}
