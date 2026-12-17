@php
    use App\Filament\Resources\Bookings\BookingResource;
    use App\Filament\Resources\Clients\ClientResource;
    use App\Filament\Resources\Deals\DealResource;
    use App\Filament\Resources\Leads\LeadResource;
    use App\Support\PhoneDisplay;

    $fmt = fn ($date) => $date?->timezone('Asia/Dushanbe')->format('d.m.Y H:i');
    $phone = fn ($client) => ($p = $client?->primaryPhone()) ? PhoneDisplay::for($viewer, $client, $p) : '';
@endphp
<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Связаться с клиентами">
            @forelse ($tasks['contacts'] as $client)
                <p>
                    <a href="{{ ClientResource::getUrl('view', ['record' => $client]) }}" class="font-medium text-primary-600">{{ $client->name }}</a>
                    {{ $phone($client) }} — {{ $fmt($client->next_contact_at) }}
                    @if ($client->next_contact_at->isPast()) <x-filament::badge color="danger" tag="span" class="inline-flex">просрочено</x-filament::badge> @endif
                </p>
            @empty
                <p>Нет контактов на сегодня.</p>
            @endforelse
        </x-filament::section>

        <x-filament::section heading="Новые заявки без менеджера">
            @forelse ($tasks['unassigned'] as $lead)
                <p>
                    <a href="{{ LeadResource::getUrl('view', ['record' => $lead]) }}" class="font-medium text-primary-600">{{ $lead->client?->name }}</a>
                    — {{ $fmt($lead->created_at) }}
                </p>
            @empty
                <p>Свободных заявок нет.</p>
            @endforelse
        </x-filament::section>

        <x-filament::section heading="Брони, которые скоро истекают">
            @forelse ($tasks['ending'] as $booking)
                <p>
                    <a href="{{ BookingResource::getUrl('view', ['record' => $booking]) }}" class="font-medium text-primary-600">{{ $booking->unit?->code }}</a>
                    {{ $booking->client?->name }} — до {{ $fmt($booking->expires_at) }}
                </p>
            @empty
                <p>Нет броней, срок которых истекает в ближайшие 24 часа.</p>
            @endforelse
        </x-filament::section>

        @if ($viewer->isDirector())
            <x-filament::section heading="Сделки на согласовании">
                @forelse ($tasks['pendingDeals'] as $deal)
                    <p>
                        <a href="{{ DealResource::getUrl('view', ['record' => $deal]) }}" class="font-medium text-primary-600">{{ $deal->unit?->code }}</a>
                        {{ $deal->buyers->pluck('name')->join(', ') }} — создана {{ $fmt($deal->created_at) }}
                    </p>
                @empty
                    <p>Нет сделок на согласовании.</p>
                @endforelse
            </x-filament::section>

            <x-filament::section heading="Брони: решить после срока">
                @forelse ($tasks['toDecide'] as $booking)
                    <p>
                        <a href="{{ BookingResource::getUrl('view', ['record' => $booking]) }}" class="font-medium text-primary-600">{{ $booking->unit?->code }}</a>
                        {{ $booking->client?->name }} — срок вышел {{ $fmt($booking->expires_at) }}, задаток внесён
                    </p>
                @empty
                    <p>Нет броней, ожидающих решения.</p>
                @endforelse
            </x-filament::section>

            <x-filament::section heading="Закончившаяся аренда">
                @forelse ($tasks['endedLeases'] as $deal)
                    <p>
                        <a href="{{ DealResource::getUrl('view', ['record' => $deal]) }}" class="font-medium text-primary-600">{{ $deal->unit?->code }}</a>
                        {{ $deal->buyers->pluck('name')->join(', ') }} — аренда до {{ $deal->lease_to->format('d.m.Y') }}
                    </p>
                @empty
                    <p>Нет закончившихся аренд.</p>
                @endforelse
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
