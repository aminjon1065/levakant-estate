<x-filament-panels::page>
    <style>.cb-custom{color:var(--warning-700)}.dark .cb-custom{color:var(--warning-400)}</style>
    @if ($allowed)
        <div style="display:flex; flex-wrap:wrap; gap:1rem; align-items:flex-end;">
            <label class="text-sm">
                <span style="display:block; margin-bottom:.25rem;">Тип</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="type">
                        <option value="apartment">Квартиры</option>
                        <option value="commercial">Коммерция</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label class="text-sm">
                <span style="display:block; margin-bottom:.25rem;">Комнат</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="rooms">
                        <option value="">Любое</option>
                        @foreach (range(1, 9) as $n)
                            <option value="{{ $n }}">{{ $n }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label class="text-sm">
                <span style="display:block; margin-bottom:.25rem;">Статус</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="status">
                        <option value="">Любой</option>
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        </div>

        <div style="display:flex; flex-wrap:wrap; gap:.75rem 1.25rem;" class="text-sm">
            @foreach ($legend as $item)
                <span style="display:inline-flex; align-items:center; gap:.4rem;">
                    <span style="width:.9rem; height:.9rem; border-radius:.25rem; border:1px solid var(--{{ $item['color'] }}-500); background:color-mix(in oklab, var(--{{ $item['color'] }}-500) 25%, transparent);"></span>
                    {{ $item['label'] }}: <strong>{{ $item['count'] }}</strong>
                </span>
            @endforeach
        </div>

        <div style="overflow-x:auto;">
            <div style="display:grid; gap:.375rem; min-width:max-content; grid-template-columns:8.5rem repeat({{ $columns }}, 7.25rem);">
                @foreach ($rows as $row)
                    <div class="text-sm font-medium" style="display:flex; align-items:center; position:sticky; left:0; z-index:1; padding-right:.5rem; background:inherit;">{{ $row['title'] }}</div>
                    @foreach ($row['cells'] as $cell)
                        @if ($cell === null)
                            <div></div>
                        @else
                            <a href="{{ $cell['url'] }}" data-code="{{ $cell['code'] }}" data-dim="{{ $cell['dim'] ? 1 : 0 }}" data-custom="{{ $cell['custom'] ? 1 : 0 }}"
                               title="{{ $cell['status'] }}"
                               class="text-xs"
                               style="display:block; min-width:7.25rem; padding:.375rem .5rem; border-radius:.5rem; text-decoration:none; color:inherit; border:1px solid var(--{{ $cell['color'] }}-500); background:color-mix(in oklab, var(--{{ $cell['color'] }}-500) 22%, transparent); opacity:{{ $cell['dim'] ? '.25' : '1' }};">
                                <div class="font-semibold" style="display:flex; justify-content:space-between; gap:.25rem;">
                                    <span>{{ $cell['number'] }}</span>
                                    @if ($cell['custom'])
                                        <span title="Своя цена" aria-label="Своя цена" class="cb-custom" style="line-height:1;">★</span>
                                    @endif
                                </div>
                                <div style="white-space:nowrap;">{{ $cell['rooms'] }} · {{ $cell['area'] }} м²</div>
                                <div>{{ \App\Support\Money::format($cell['price']) }}</div>
                            </a>
                        @endif
                    @endforeach
                @endforeach
            </div>
        </div>
    @endif
</x-filament-panels::page>
