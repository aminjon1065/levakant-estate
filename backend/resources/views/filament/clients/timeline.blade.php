@php($entries = $getState())

@if (count($entries) === 0)
    <p class="text-sm text-gray-500">Событий пока нет</p>
@else
    <ul class="space-y-3">
        @foreach ($entries as $entry)
            <li class="text-sm">
                <div class="font-medium">{{ $entry['when'] }} · {{ $entry['who'] }} · {{ $entry['title'] }}</div>
                @foreach ($entry['lines'] as $line)
                    <div class="whitespace-pre-line">{{ $line }}</div>
                @endforeach
                @if ($entry['reason'])
                    <div class="text-gray-500">Причина: {{ $entry['reason'] }}</div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
