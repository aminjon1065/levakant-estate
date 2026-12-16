@php($entries = $getState())

@if (count($entries) === 0)
    <p class="text-sm text-gray-500">История пуста</p>
@else
    <ul class="space-y-3">
        @foreach ($entries as $entry)
            <li class="text-sm">
                <div class="font-medium">{{ $entry['when'] }} · {{ $entry['who'] }} · {{ $entry['title'] }}</div>
                @foreach ($entry['changes'] as $change)
                    <div>{{ $change['label'] }}: {{ $change['from'] }} → {{ $change['to'] }}</div>
                @endforeach
                @if ($entry['reason'])
                    <div class="text-gray-500">Причина: {{ $entry['reason'] }}</div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
