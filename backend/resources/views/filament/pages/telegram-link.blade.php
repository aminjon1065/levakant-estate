<x-filament-panels::page>
    <div class="space-y-4">
        <p>Статус: <strong>{{ $this->isLinked() ? 'Привязан' : 'Не привязан' }}</strong></p>

        @if (! $this->botConfigured())
            <p>Бот не настроен — см. backend/README.md</p>
        @elseif ($link)
            <p>Ссылка действует 15 минут и срабатывает один раз.</p>
            <x-filament::button tag="a" :href="$link" target="_blank" rel="noopener">Открыть Telegram</x-filament::button>
        @endif
    </div>
</x-filament-panels::page>
