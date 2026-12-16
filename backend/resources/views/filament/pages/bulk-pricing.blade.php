<x-filament-panels::page>
    {{ $this->form }}

    @if ($preview)
        <div class="space-y-4 text-sm">
            <div class="font-medium">
                Помещений: {{ $preview['count'] }} · Было: {{ $preview['oldTotal'] }} · Стало: {{ $preview['newTotal'] }}
            </div>

            @if (count($preview['rates']) > 0)
                <table class="w-full text-left">
                    <thead>
                        <tr><th>Этаж</th><th>Ставка было</th><th>Ставка стало</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($preview['rates'] as $row)
                            <tr><td>{{ $row['floor'] }}</td><td>{{ $row['old'] }}</td><td>{{ $row['new'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <table class="w-full text-left">
                <thead>
                    <tr><th>Код</th><th>Было</th><th>Стало</th></tr>
                </thead>
                <tbody>
                    @foreach ($preview['units'] as $row)
                        <tr><td>{{ $row['code'] }}</td><td>{{ $row['old'] }}</td><td>{{ $row['new'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament-panels::page>
