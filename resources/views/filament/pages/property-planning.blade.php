@php
    use App\Filament\Resources\Leases\LeaseResource;
    use App\Filament\Resources\Properties\PropertyResource;

    $dayCount = $days->count();
@endphp

<x-filament-panels::page>
    <style>
        .pp-toolbar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
        .pp-toolbar .pp-month { font-size: 1.05rem; font-weight: 600; min-width: 9rem; text-align: center; }
        .pp-legend { display: flex; flex-wrap: wrap; gap: .5rem 1.25rem; font-size: .8125rem; color: var(--gray-500); }
        .pp-legend span { display: inline-flex; align-items: center; gap: .375rem; }
        .pp-legend i { width: .75rem; height: .75rem; border-radius: .25rem; background: var(--c); }
        .pp-active { --c: var(--primary-600); }
        .pp-reserved { --c: var(--warning-500); }
        .pp-ended { --c: var(--gray-400); }

        .pp-scroll { overflow-x: auto; border-radius: .75rem; border: 1px solid var(--gray-200); background: #fff; }
        .dark .pp-scroll { background: var(--gray-900); border-color: rgb(255 255 255 / .1); }
        .pp-row { display: grid; grid-template-columns: 15rem repeat(var(--days), minmax(1.9rem, 1fr)); min-width: calc(15rem + var(--days) * 1.9rem); border-bottom: 1px solid var(--gray-100); }
        .dark .pp-row { border-color: rgb(255 255 255 / .06); }
        .pp-row:last-child { border-bottom: 0; }
        .pp-head { position: sticky; top: 0; z-index: 2; background: inherit; font-size: .7rem; color: var(--gray-500); }
        .pp-name { position: sticky; left: 0; z-index: 1; grid-row: 1; grid-column: 1; padding: .5rem .75rem; background: #fff; border-right: 1px solid var(--gray-200); font-size: .8125rem; overflow: hidden; }
        .dark .pp-name { background: var(--gray-900); border-color: rgb(255 255 255 / .1); }
        .pp-name a { font-weight: 600; color: var(--gray-950); }
        .dark .pp-name a { color: #fff; }
        .pp-name small { display: block; color: var(--gray-500); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pp-day { grid-row: 1; padding: .35rem 0; text-align: center; border-left: 1px solid var(--gray-100); font-variant-numeric: tabular-nums; }
        .dark .pp-day { border-color: rgb(255 255 255 / .05); }
        .pp-day.is-weekend { background: color-mix(in oklab, var(--gray-500) 7%, transparent); }
        .pp-day.is-today { background: color-mix(in oklab, var(--primary-500) 14%, transparent); color: var(--primary-600); font-weight: 700; }
        .pp-bar { grid-row: 1; align-self: center; z-index: 1; margin: .45rem 1px; padding: .2rem .45rem; border-radius: .4rem; font-size: .72rem; font-weight: 600; line-height: 1.2;
            color: #fff; background: var(--c); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-decoration: none; }
        .pp-bar:hover { filter: brightness(1.1); }
        .pp-bar.pp-ended { color: var(--gray-900); }
    </style>

    <div class="pp-toolbar">
        <x-filament::icon-button icon="heroicon-o-chevron-left" wire:click="shiftMonth(-1)" label="Mois précédent" />
        <span class="pp-month">{{ $monthLabel }}</span>
        <x-filament::icon-button icon="heroicon-o-chevron-right" wire:click="shiftMonth(1)" label="Mois suivant" />
        <x-filament::button color="gray" size="sm" wire:click="$set('month', '{{ now()->format('Y-m') }}')">Aujourd'hui</x-filament::button>

        <div style="flex: 1"></div>

        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="type">
                <option value="">Tous les types</option>
                @foreach ($types as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        @if ($buildings->isNotEmpty())
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="buildingId">
                    <option value="">Tous les immeubles</option>
                    @foreach ($buildings as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        @endif
    </div>

    <div class="pp-legend">
        <span class="pp-active"><i></i>En cours</span>
        <span class="pp-reserved"><i></i>Réservée</span>
        <span class="pp-ended"><i></i>Terminée</span>
    </div>

    @if ($properties->isEmpty())
        <x-filament::empty-state icon="heroicon-o-home-modern" heading="Aucun bien ne correspond aux filtres" />
    @else
        <div class="pp-scroll" style="--days: {{ $dayCount }}">
            <div class="pp-row pp-head">
                <div class="pp-name">Bien</div>
                @foreach ($days as $day)
                    <div @class(['pp-day', 'is-weekend' => $day->isWeekend(), 'is-today' => $day->isToday()]) style="grid-column: {{ $loop->iteration + 1 }}">
                        {{ mb_substr($day->locale('fr')->translatedFormat('D'), 0, 2) }}<br>{{ $day->day }}
                    </div>
                @endforeach
            </div>

            @foreach ($properties as $property)
                <div class="pp-row">
                    <div class="pp-name">
                        <a href="{{ PropertyResource::getUrl('view', ['record' => $property]) }}">{{ $property->reference }}</a>
                        <small title="{{ $property->name }}">{{ $property->name }}</small>
                    </div>
                    @foreach ($days as $day)
                        <div @class(['pp-day', 'is-weekend' => $day->isWeekend(), 'is-today' => $day->isToday()]) style="grid-column: {{ $loop->iteration + 1 }}"></div>
                    @endforeach
                    @foreach ($bars[$property->id] as $bar)
                        <a href="{{ LeaseResource::getUrl('view', ['record' => $bar['lease']]) }}"
                           class="pp-bar pp-{{ $bar['status'] }}"
                           style="grid-column: {{ $bar['from'] + 1 }} / span {{ $bar['span'] }}"
                           title="{{ $bar['tooltip'] }}">{{ $bar['label'] }}</a>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
