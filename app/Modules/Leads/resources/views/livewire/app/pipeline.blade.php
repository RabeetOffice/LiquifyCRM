{{-- The board reloads when something in the brand changes (lq-changed, see app.js) and once a minute anyway,
     but never while a card is being dragged. Dragging is Trello's: the card lifts and tilts under the pointer, the
     columns make room, and a dropped card lands at the top of its column (`kanban` in app.js, `$lifted`). --}}
<div
    class="lq-wide flex flex-col gap-5"
    x-data="kanban"
    x-on:lq-changed.window="reload()"
>
    <x-ui.page-header title="Pipeline" subtitle="Drag a card to move a lead along. Click one to open it.">
        <x-slot:actions>
            @if (! $agent || $team)
                <x-ui.select wire:model.live="owner" class="lq-input-sm" style="width: 12rem" aria-label="Show leads of">
                    <option value="">{{ $team ? 'The whole team' : 'Everyone\'s leads' }}</option>
                    <option value="none">Unassigned</option>
                    <option value="mine">Mine</option>
                    @foreach ($agentOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-ui.select>
            @endif
            <label class="lq-sortpick" title="Order of the cards in each column">
                <x-heroicon-o-arrows-up-down />
                <select wire:model.live="order" aria-label="Sort cards">
                    @foreach (\App\Modules\Leads\Livewire\App\Pipeline::ORDERS as $key => [$label])
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="lq-search">
                <x-heroicon-o-magnifying-glass />
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search leads" aria-label="Search leads">
            </label>
            @if ($canManageStages)
                <x-ui.button variant="secondary" icon="heroicon-o-queue-list" :href="route('brand.leads.stages', ['brand' => $brand->slug])" title="Add, rename, colour or remove the stages of {{ $brand->name }}">Stages</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="lq-boardbar">
        <span class="lq-boardbar-item"><strong>{{ $summary['open'] }}</strong> open {{ str('lead')->plural($summary['open']) }}</span>
        @if (! $agent || $team)
            <a href="{{ route('brand.leads.index', ['brand' => $brand->slug, 'tab' => 'unassigned']) }}" @class(['lq-boardbar-item', 'lq-boardbar-warn' => $summary['unassigned'] > 0]) wire:navigate>
                <x-heroicon-m-user /> <strong>{{ $summary['unassigned'] }}</strong> unassigned
            </a>
        @endif
        <a href="{{ route('brand.leads.index', ['brand' => $brand->slug, 'tab' => 'follow-ups']) }}" @class(['lq-boardbar-item', 'lq-boardbar-late' => $summary['overdue'] > 0]) wire:navigate>
            <x-heroicon-m-exclamation-circle /> <strong>{{ $summary['overdue'] }}</strong> {{ $summary['overdue'] === 1 ? 'follow-up' : 'follow-ups' }} overdue
        </a>
        @if ($quiet !== [])
            <span class="lq-boardbar-item" title="Open leads with no activity for {{ \App\Modules\Leads\Livewire\App\Pipeline::QUIET_AFTER_DAYS }} days or more"><span class="lq-quiet-dot"></span> <strong>{{ count($quiet) }}</strong> gone quiet</span>
        @endif
    </div>

    <div class="lq-board">
        @foreach ($statuses as $status)
            @php
                $cards = $columns[$status->getKey()];
                $total = $counts[$status->getKey()] ?? 0;
                $hidden = max(0, $total - $cards->count());
            @endphp
            <section
                class="lq-column"
                style="--pill-color: {{ $status->color }}"
                data-status="{{ $status->getKey() }}"
                :class="{ 'lq-column-over': over === {{ $status->getKey() }} }"
                wire:key="column-{{ $status->getKey() }}"
            >
                <header class="lq-column-head">
                    <span class="lq-column-dot"></span>
                    <h2 class="lq-column-title">{{ $status->name }}</h2>
                    <span class="lq-column-count">{{ $total }}</span>
                    @if ($status->is_won && $wonTotal)
                        <span class="lq-column-sum" title="Sales recorded on these leads">{{ $wonTotal }}</span>
                    @endif
                </header>

                <div class="lq-column-body">
                    @forelse ($cards as $lead)
                        {!! $slim->piece(view('leads::livewire.app.partials.kcard', ['lead' => $lead, 'brand' => $brand, 'movable' => $movable, 'quiet' => $quiet])->render()) !!}
                    @empty
                        <p class="lq-column-empty">No leads here</p>
                    @endforelse
                    {{-- A long column shows its first cards; the rest come a page at a time, and a closed one points to the list. --}}
                    @if ($hidden > 0)
                        <div class="lq-column-more" wire:key="more-{{ $status->getKey() }}">
                            <button type="button" class="lq-btn lq-btn-ghost lq-btn-sm" wire:click="showMore({{ $status->getKey() }})" wire:loading.attr="disabled" wire:target="showMore({{ $status->getKey() }})">
                                Show {{ min($hidden, \App\Modules\Leads\Livewire\App\Pipeline::PAGE) }} more
                            </button>
                            @if ($status->is_won || $status->is_lost)
                                <a class="lq-link" href="{{ route('brand.leads.index', ['brand' => $brand->slug, 'status' => $status->getKey()]) }}" wire:navigate>All {{ number_format($total) }} in Leads</a>
                            @endif
                        </div>
                    @endif
                </div>
            </section>
        @endforeach
        {!! $slim->sprite() !!}
    </div>

    @livewire(\App\Modules\Leads\Livewire\App\LeadSheet::class, [], key('lead-sheet'))
</div>
