@php
    use App\Enums\BedStatus;
    use App\Enums\RoomStatus;
    use App\Filament\Resources\Rooms\RoomResource;
    use App\Filament\Resources\Students\StudentResource;
    use App\Support\Money;

    $stateLabels = ['free' => 'Libre', 'partial' => 'Places libres', 'full' => 'Pleine', 'off' => 'Indisponible'];
    $occupancyRate = $totals['beds'] > 0 ? round($totals['occupied'] / $totals['beds'] * 100) : 0;
@endphp

<x-filament-panels::page>
    <style>
        .rb-toolbar { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
        .rb-stats { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
        .rb-stat { padding: .875rem 1rem; border-radius: .75rem; background: #fff; border: 1px solid var(--gray-200); }
        .dark .rb-stat { background: var(--gray-900); border-color: rgb(255 255 255 / .1); }
        .rb-stat__label { font-size: .8125rem; color: var(--gray-500); }
        .rb-stat__value { margin-top: .125rem; font-size: 1.25rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        .rb-stat__value--danger { color: var(--danger-600); }
        .dark .rb-stat__value--danger { color: var(--danger-400); }

        .rb-legend { display: flex; flex-wrap: wrap; gap: .5rem 1.25rem; font-size: .8125rem; color: var(--gray-500); }
        .rb-legend span { display: inline-flex; align-items: center; gap: .375rem; }
        .rb-legend i { width: .75rem; height: .75rem; border-radius: .25rem; background: var(--c); }

        .rb-layout { display: grid; gap: 1.5rem; grid-template-columns: minmax(0, 1fr); align-items: start; }
        .rb-layout--open .rb-panel { order: -1; }
        @media (min-width: 1024px) {
            .rb-layout--open { grid-template-columns: minmax(0, 1fr) 24rem; }
            .rb-layout--open .rb-panel { order: 0; position: sticky; top: 5rem; max-height: calc(100vh - 6rem); overflow-y: auto; }
        }

        .rb-building { margin: 0 0 .625rem; font-size: .875rem; font-weight: 600; color: var(--gray-600); }
        .dark .rb-building { color: var(--gray-300); }
        .rb-grid { display: grid; gap: .625rem; grid-template-columns: repeat(auto-fill, minmax(8.25rem, 1fr)); margin-bottom: 1.5rem; }

        .rb-free { --c: var(--success-600); }
        .rb-partial { --c: var(--warning-500); }
        .rb-full { --c: var(--danger-600); }
        .rb-off { --c: var(--gray-400); }

        .rb-card { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: .125rem; width: 100%;
            padding: .625rem .75rem .75rem; border-radius: .75rem; text-align: left; cursor: pointer;
            border: 1px solid color-mix(in oklab, var(--c) 40%, transparent); background: color-mix(in oklab, var(--c) 9%, #fff);
            transition: border-color .15s, box-shadow .15s, transform .15s; }
        .dark .rb-card { background: color-mix(in oklab, var(--c) 16%, transparent); }
        .rb-card:hover { border-color: var(--c); transform: translateY(-1px); }
        .rb-card:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; }
        .rb-card.is-selected { border-color: var(--c); box-shadow: 0 0 0 2px var(--c); }
        .rb-card__top { display: flex; width: 100%; justify-content: space-between; align-items: center; font-size: .75rem; font-weight: 600; color: var(--c); font-variant-numeric: tabular-nums; }
        .rb-card__alert { padding: 0 .375rem; border-radius: 999px; background: var(--danger-600); color: #fff; font-size: .6875rem; line-height: 1.125rem; }
        .rb-card__number { font-size: 1.5rem; font-weight: 700; line-height: 1.2; color: var(--gray-950); }
        .dark .rb-card__number { color: #fff; }
        .rb-card__fee { font-size: .8125rem; color: var(--gray-600); font-variant-numeric: tabular-nums; }
        .dark .rb-card__fee { color: var(--gray-300); }
        .rb-card__bar { width: 100%; height: .25rem; margin-top: .375rem; border-radius: 999px; background: color-mix(in oklab, var(--c) 22%, transparent); overflow: hidden; }
        .rb-card__bar > span { display: block; height: 100%; background: var(--c); }
        .rb-card__state { font-size: .75rem; color: var(--gray-500); }

        .rb-panel { border-radius: .75rem; background: #fff; border: 1px solid var(--gray-200); }
        .dark .rb-panel { background: var(--gray-900); border-color: rgb(255 255 255 / .1); }
        .rb-panel__head { display: flex; gap: .75rem; align-items: flex-start; justify-content: space-between; padding: 1rem 1rem .75rem; border-bottom: 1px solid var(--gray-200); }
        .dark .rb-panel__head { border-color: rgb(255 255 255 / .1); }
        .rb-panel__title { font-size: 1.25rem; font-weight: 700; }
        .rb-panel__meta { font-size: .8125rem; color: var(--gray-500); }
        .rb-bed { padding: .875rem 1rem; border-bottom: 1px solid var(--gray-100); }
        .dark .rb-bed { border-color: rgb(255 255 255 / .05); }
        .rb-bed:last-child { border-bottom: 0; }
        .rb-bed__label { font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--gray-500); }
        .rb-bed__name { font-weight: 600; color: var(--primary-600); }
        .dark .rb-bed__name { color: var(--primary-400); }
        .rb-bed__name:hover { text-decoration: underline; }
        .rb-bed__line { font-size: .8125rem; color: var(--gray-600); }
        .dark .rb-bed__line { color: var(--gray-300); }
        .rb-bed__invoice { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .375rem; font-size: .8125rem; }
        .rb-bed__actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .625rem; }
        .rb-muted { font-size: .875rem; color: var(--gray-500); }
    </style>

    <div class="rb-toolbar">
        <label>
            <span class="rb-stat__label">Mois des paiements</span>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="month">
                    @foreach ($monthOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>
        <label>
            <span class="rb-stat__label">Bâtiment</span>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="buildingId">
                    <option value="">Tous les bâtiments</option>
                    @foreach ($buildings as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>
        <label>
            <span class="rb-stat__label">Afficher</span>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="filter">
                    <option value="">Toutes les chambres</option>
                    <option value="free">Avec un lit libre</option>
                    <option value="full">Pleines</option>
                    <option value="outstanding">Avec un impayé du mois</option>
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>
        <label>
            <span class="rb-stat__label">Chambre</span>
            <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                <x-filament::input type="search" wire:model.live.debounce.300ms="search" placeholder="Numéro" />
            </x-filament::input.wrapper>
        </label>
    </div>

    <div class="rb-stats">
        <div class="rb-stat">
            <div class="rb-stat__label">Facturé — {{ $monthLabel }}</div>
            <div class="rb-stat__value">{{ Money::format($totals['billed']) }}</div>
        </div>
        <div class="rb-stat">
            <div class="rb-stat__label">Encaissé sur ces factures</div>
            <div class="rb-stat__value">{{ Money::format($totals['paid']) }}</div>
        </div>
        <div class="rb-stat">
            <div class="rb-stat__label">Reste à encaisser</div>
            <div @class(['rb-stat__value', 'rb-stat__value--danger' => (float) $totals['remaining'] > 0])>{{ Money::format($totals['remaining']) }}</div>
        </div>
        <div class="rb-stat">
            <div class="rb-stat__label">Lits occupés aujourd'hui</div>
            <div class="rb-stat__value">{{ $totals['occupied'] }} / {{ $totals['beds'] }} <span class="rb-muted">({{ $occupancyRate }} %)</span></div>
        </div>
    </div>

    <div class="rb-legend">
        <span class="rb-free"><i></i> Libre</span>
        <span class="rb-partial"><i></i> Places libres</span>
        <span class="rb-full"><i></i> Pleine</span>
        <span class="rb-off"><i></i> En maintenance ou fermée</span>
        <span><span class="rb-card__alert">2</span> occupants avec la facture du mois non soldée</span>
    </div>

    <div @class(['rb-layout', 'rb-layout--open' => $selectedRoom !== null])>
        <div>
            @forelse ($rooms->groupBy(fn ($room) => $room->building->name) as $buildingName => $buildingRooms)
                <h3 class="rb-building">{{ $buildingName }} · {{ $buildingRooms->count() }} chambre(s)</h3>
                <div class="rb-grid">
                    @foreach ($buildingRooms as $room)
                        @php
                            $fill = $room->beds_in_service > 0 ? min(100, round($room->beds_occupied / $room->beds_in_service * 100)) : 0;
                            $freeBeds = max(0, $room->beds_in_service - $room->beds_occupied);
                        @endphp
                        <button
                            type="button"
                            wire:key="room-{{ $room->id }}"
                            wire:click="selectRoom({{ $room->id }})"
                            @class(['rb-card', 'rb-'.$room->board_state, 'is-selected' => $selectedRoom?->id === $room->id])
                            aria-pressed="{{ $selectedRoom?->id === $room->id ? 'true' : 'false' }}"
                            title="{{ $stateLabels[$room->board_state] }}"
                        >
                            <span class="rb-card__top">
                                <span>{{ $room->beds_occupied }}/{{ $room->beds_in_service }}</span>
                                @if ($room->outstanding_count > 0)
                                    <span class="rb-card__alert" title="{{ $room->outstanding_count }} facture(s) du mois non soldée(s)">{{ $room->outstanding_count }}</span>
                                @endif
                            </span>
                            <span class="rb-card__number">{{ $room->number }}</span>
                            <span class="rb-card__fee">{{ Money::format($room->monthly_fee) }}</span>
                            <span class="rb-card__bar"><span style="width: {{ $fill }}%"></span></span>
                            <span class="rb-card__state">
                                @if ($room->board_state === 'off')
                                    {{ $room->status->getLabel() }}
                                @elseif ($room->board_state === 'full')
                                    Pleine
                                @else
                                    {{ $freeBeds }} lit(s) libre(s)
                                @endif
                            </span>
                        </button>
                    @endforeach
                </div>
            @empty
                <x-filament::empty-state icon="heroicon-o-home" heading="Aucune chambre ne correspond aux filtres" />
            @endforelse
        </div>

        @if ($selectedRoom)
            <aside class="rb-panel" wire:key="panel-{{ $selectedRoom->id }}">
                <div class="rb-panel__head">
                    <div>
                        <div class="rb-panel__title">Chambre {{ $selectedRoom->number }}</div>
                        <div class="rb-panel__meta">
                            {{ $selectedRoom->building->name }} · {{ $selectedRoom->floorLabel() }} · {{ Money::format($selectedRoom->monthly_fee) }} par lit
                        </div>
                        <div class="rb-bed__invoice">
                            <x-filament::badge :color="$selectedRoom->status->getColor()">{{ $selectedRoom->status->getLabel() }}</x-filament::badge>
                            <span class="rb-muted">{{ $selectedRoom->beds_occupied }} / {{ $selectedRoom->beds_in_service }} lit(s) occupé(s)</span>
                        </div>
                        @can('view', $selectedRoom)
                            <x-filament::link :href="RoomResource::getUrl('view', ['record' => $selectedRoom])" size="sm" icon="heroicon-o-arrow-top-right-on-square">
                                Fiche de la chambre
                            </x-filament::link>
                        @endcan
                    </div>
                    <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" label="Fermer" wire:click="closeRoom" />
                </div>

                @foreach ($selectedRoom->beds as $bed)
                    @php($stay = $bed->activeStay)
                    @continue($stay === null && $bed->status !== BedStatus::Active)

                    <div class="rb-bed" wire:key="bed-{{ $bed->id }}">
                        <div class="rb-bed__label">Lit {{ $bed->label }}</div>

                        @if ($stay)
                            @php($invoice = $invoicesByStay->get($stay->id))
                            <a class="rb-bed__name" href="{{ StudentResource::getUrl('view', ['record' => $stay->student_id]) }}">{{ $stay->student->full_name }}</a>
                            @if ($stay->student->phone)
                                <div class="rb-bed__line"><a href="tel:{{ $stay->student->phone }}">{{ $stay->student->phone }}</a></div>
                            @endif
                            <div class="rb-bed__line">
                                Depuis le {{ $stay->start_date->format('d/m/Y') }}
                                @if ($stay->planned_end_date)
                                    · fin prévue le {{ $stay->planned_end_date->format('d/m/Y') }}
                                @endif
                            </div>
                            <div class="rb-bed__line">
                                Loyer {{ Money::format($stay->monthly_fee) }}{{ $stay->with_meals ? ' (repas compris)' : '' }}
                                · caution {{ Money::format($stay->deposit) }}
                            </div>
                            <div class="rb-bed__invoice">
                                <span class="rb-muted">{{ $monthLabel }} :</span>
                                @if ($invoice)
                                    <x-filament::badge :color="$invoice->status->getColor()">{{ $invoice->status->getLabel() }}</x-filament::badge>
                                    @php($remaining = Money::fromMillimes(Money::toMillimes($invoice->amount) - Money::toMillimes($invoice->paid_amount)))
                                    @if ((float) $remaining > 0)
                                        <span>reste {{ Money::format($remaining) }} sur {{ Money::format($invoice->amount) }}</span>
                                    @endif
                                @else
                                    <x-filament::badge color="gray">Non facturé</x-filament::badge>
                                @endif
                            </div>
                            <div class="rb-bed__actions">
                                {{ ($this->recordPaymentAction)(['student' => $stay->student_id]) }}
                                {{ ($this->transferAction)(['stay' => $stay->id]) }}
                                {{ ($this->checkOutAction)(['stay' => $stay->id]) }}
                                <x-filament::button tag="a" :href="route('contracts.show', $stay)" target="_blank" size="sm" color="gray" icon="heroicon-o-document-text">Contrat</x-filament::button>
                            </div>
                        @else
                            <div class="rb-muted">Libre</div>
                            @if ($selectedRoom->status === RoomStatus::Available)
                                <div class="rb-bed__actions">
                                    {{ ($this->checkInAction)(['bed' => $bed->id]) }}
                                </div>
                            @endif
                        @endif
                    </div>
                @endforeach
            </aside>
        @endif
    </div>
</x-filament-panels::page>
