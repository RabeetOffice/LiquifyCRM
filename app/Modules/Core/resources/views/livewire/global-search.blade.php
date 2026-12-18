<div x-data x-on:open-search.window="$wire.set('open', true)">
    <button type="button" class="lq-search-btn" wire:click="$set('open', true)">
        <x-heroicon-o-magnifying-glass class="h-4 w-4" />
        <span class="lq-search-btn-label">Search</span>
        <span class="lq-kbd" x-text="navigator.platform.toLowerCase().includes('mac') ? '⌘K' : 'Ctrl K'">Ctrl K</span>
    </button>

    <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon sm:hidden" wire:click="$set('open', true)" title="Search">
        <x-heroicon-o-magnifying-glass class="h-5 w-5" />
    </button>

    {{-- The palette is rendered at the end of <body>: the frosted top bar would otherwise trap it.
         Up and down move through the results, Enter opens the lit one. --}}
    <template x-teleport="body">
        <div
            class="lq-modal-backdrop lq-palette"
            x-data="{
                // Live: opening asks for the person's screens to jump to.
                open: $wire.entangle('open').live,
                active: 0,
                items() { return [...this.$root.querySelectorAll('[data-result]')] },
                light(index) {
                    const items = this.items();
                    if (items.length === 0) return;
                    this.active = (index + items.length) % items.length;
                    items.forEach((item, i) => item.classList.toggle('lq-found-on', i === this.active));
                    items[this.active].scrollIntoView({ block: 'nearest' });
                },
                go() { this.items()[this.active]?.click() },
            }"
            x-show="open"
            x-cloak
            x-on:keydown.escape.window="open = false"
            x-on:click.self="open = false"
            x-init="$watch('open', value => value && $nextTick(() => $refs.input.focus()))"
        >
            <div class="lq-modal lq-finder" role="dialog" aria-modal="true" aria-label="Search" x-trap.noscroll="open">
                <div class="lq-palette-field">
                    <x-heroicon-o-magnifying-glass />
                    <input
                        type="search"
                        x-ref="input"
                        wire:model.live.debounce.250ms="query"
                        placeholder="Search leads, clients, numbers, people, screens…"
                        autocomplete="off"
                        spellcheck="false"
                        x-on:keydown.arrow-down.prevent="light(active + 1)"
                        x-on:keydown.arrow-up.prevent="light(active - 1)"
                        x-on:keydown.enter.prevent="go()"
                    >
                    <span class="lq-finder-busy" wire:loading.delay wire:target="query" aria-hidden="true"></span>
                    @if ($query !== '')
                        <button type="button" class="lq-finder-clear" wire:click="$set('query', '')" title="Clear"><x-heroicon-m-x-mark /></button>
                    @endif
                    <span class="lq-kbd">Esc</span>
                </div>

                @if ($hint)
                    <p class="lq-finder-note"><x-heroicon-o-phone /> {{ $hint }}</p>
                @endif

                <div class="lq-palette-results">
                    {{-- A new element for every new answer: it lights the first result again. --}}
                    <span hidden wire:key="drawn-{{ md5($query.count($results)) }}" x-init="$nextTick(() => light(0))"></span>
                    @if ($results !== [])
                        @foreach ($results as $group => $items)
                            <section class="lq-finder-group" wire:key="found-{{ $group }}">
                                <h3 class="lq-finder-head">{{ $group }} <span>{{ count($items) }}</span></h3>
                                @foreach ($items as $item)
                                    @include('core::livewire.partials.found', ['item' => $item])
                                @endforeach
                            </section>
                        @endforeach
                    @elseif ($shortcuts !== [])
                        <section class="lq-finder-group">
                            <h3 class="lq-finder-head">Jump to</h3>
                            @foreach ($shortcuts as $item)
                                @include('core::livewire.partials.found', ['item' => $item])
                            @endforeach
                        </section>
                        <p class="lq-finder-tips">
                            Try a name, an email, a phone number (spaces and +44 are fine), a person, or a screen like <em>Targets</em>.
                        </p>
                    @elseif (mb_strlen(trim($query)) < 2)
                        <p class="lq-palette-hint">Type a name, an email, a phone number, a person or a screen.</p>
                    @else
                        <p class="lq-palette-hint">Nothing found for "{{ $query }}". Check the spelling, or type fewer words.</p>
                    @endif
                </div>

                <footer class="lq-palette-foot">
                    <span><span class="lq-kbd">↑</span> <span class="lq-kbd">↓</span> move</span>
                    <span><span class="lq-kbd">Enter</span> open</span>
                    <span class="ml-auto">Every brand you work in, only what you may open</span>
                </footer>
            </div>
        </div>
    </template>

</div>
