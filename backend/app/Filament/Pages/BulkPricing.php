<?php

namespace App\Filament\Pages;

use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use App\Services\Pricing\BulkPriceChange;
use App\Services\Pricing\BulkPriceInput;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;

class BulkPricing extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $navigationLabel = 'Массовое изменение';

    protected static ?string $title = 'Массовое изменение цен';

    protected static ?string $slug = 'bulk-pricing';

    protected static ?int $navigationSort = 21;

    protected string $view = 'filament.pages.bulk-pricing';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * Только для показа. «Применить» никогда не использует эти данные.
     *
     * @var array{rates: list<array{floor: string, old: string, new: string}>, units: list<array{code: string, old: string, new: string}>, count: int, oldTotal: string, newTotal: string}|null
     */
    #[Locked]
    public ?array $preview = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isDirector();
    }

    public function mount(): void
    {
        $this->form->fill(['floors' => [], 'type' => 'apartment', 'mode' => 'percent', 'value' => null, 'include_custom' => false]);
    }

    /** Любое изменение формы делает предпросмотр устаревшим. */
    public function updatedData(): void
    {
        $this->preview = null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(2)->components([
            Select::make('floors')->label('Этажи')->multiple()->required()->live()
                ->options(fn () => Floor::query()->where('project_id', Project::current()->id)
                    ->orderByDesc('level')->pluck('label', 'id')->all())
                ->columnSpanFull(),
            Select::make('type')->label('Тип помещений')->required()->native(false)->live()
                ->options(['apartment' => 'Квартиры', 'commercial' => 'Коммерция']),
            Select::make('mode')->label('Режим')->required()->native(false)->live()
                ->options(['percent' => '+/− %', 'rate' => 'Новая ставка']),
            TextInput::make('value')->label(fn (callable $get) => $get('mode') === 'rate' ? 'Новая ставка, сом./м²' : 'Изменение, %')
                ->required()->numeric()->live(onBlur: true)
                // В режиме ставки — целое число не меньше 1 (0,4 округлилось бы до нуля).
                ->integer(fn (callable $get): bool => $get('mode') === 'rate')
                ->minValue(fn (callable $get): ?int => $get('mode') === 'rate' ? 1 : null),
            Toggle::make('include_custom')->label('Включая свои цены')
                ->helperText('Только для режима «+/− %».')->inline(false)->live(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Предпросмотр')->color('gray')
                ->action(fn () => $this->runPreview()),
            Action::make('apply')->label('Применить')
                ->requiresConfirmation()
                ->modalHeading('Применить изменение цен?')
                ->modalDescription(fn () => $this->confirmationText())
                ->visible(fn () => $this->preview !== null)
                ->action(fn () => $this->runApply()),
        ];
    }

    private function confirmationText(): string
    {
        $d = $this->data;
        $floors = Floor::query()->whereIn('id', $d['floors'] ?? [])->orderByDesc('level')->pluck('label')->implode(', ');
        $type = ($d['type'] ?? null) === 'commercial' ? 'коммерция' : 'квартиры';
        $change = ($d['mode'] ?? null) === 'rate'
            ? 'новая ставка '.($d['value'] ?? '').' сом./м²'
            : 'изменение '.($d['value'] ?? '').' %';
        $isRate = ($d['mode'] ?? null) === 'rate';
        $custom = $isRate ? '' : ' Включая свои цены: '.(! empty($d['include_custom']) ? 'да' : 'нет').'.';
        $p = $this->preview;

        return "Этажи: {$floors}. Тип: {$type}. {$change}.{$custom} "
            .'Помещений: '.($p['count'] ?? 0).'. Было: '.($p['oldTotal'] ?? '—').' → стало: '.($p['newTotal'] ?? '—').'. '
            .'Цены будут пересчитаны по текущим ставкам на момент применения.';
    }

    /** @throws InvalidArgumentException */
    private function input(): BulkPriceInput
    {
        $state = $this->form->getState();

        return new BulkPriceInput(
            Project::current(),
            array_map('intval', array_values($state['floors'])),
            UnitType::from($state['type']),
            $state['mode'],
            (float) $state['value'],
            (bool) ($state['include_custom'] ?? false),
        );
    }

    private function runPreview(): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $result = app(BulkPriceChange::class)->preview($this->input());
        } catch (InvalidArgumentException $e) {
            $this->preview = null;
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->preview = [
            'rates' => collect($result->rates)->map(fn (array $p, string $key) => [
                'floor' => $key, 'old' => Money::format($p[0]), 'new' => Money::format($p[1]),
            ])->values()->all(),
            'units' => collect($result->units)->map(fn (array $p, string $code) => [
                'code' => $code, 'old' => Money::format($p[0]), 'new' => Money::format($p[1]),
            ])->values()->all(),
            'count' => $result->count,
            'oldTotal' => Money::format($result->oldTotal),
            'newTotal' => Money::format($result->newTotal),
        ];
    }

    private function runApply(): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->preview === null) {
            Notification::make()->title('Сначала сделайте предпросмотр')->danger()->send();

            return;
        }

        try {
            $result = app(BulkPriceChange::class)->apply($this->input(), auth()->user());
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $changed = collect($result->units)->filter(fn (array $p) => $p[0] !== $p[1])->count();
        $this->preview = null;

        Notification::make()->title("Цены изменены у помещений: {$changed}")->success()->send();
    }
}
