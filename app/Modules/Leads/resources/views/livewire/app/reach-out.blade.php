<div class="flex flex-col gap-6" data-live-refresh>
    <x-ui.page-header title="Reach out" subtitle="The leads and clients who should hear from us now: unanswered messages, nobody in touch for days, follow-ups overdue, people gone quiet, money still to come." />

    @php
        $urgent = $leadRows->where('level', 'urgent')->count() + $clientRows->where('level', 'urgent')->count();
        $unanswered = $leadRows->filter(fn (array $row): bool => collect($row['reasons'])->contains(fn (array $reason): bool => str_contains($reason['text'], 'nobody answered')))->count();
        $quiet = $leadRows->filter(fn (array $row): bool => collect($row['reasons'])->contains(fn (array $reason): bool => str_starts_with($reason['text'], 'Gone quiet')))->count();
    @endphp
    <div class="lq-minis">
        <x-ui.mini label="Leads to reach" :value="number_format($leadRows->count())" icon="heroicon-o-inbox-arrow-down" />
        <x-ui.mini label="Clients to reach" :value="number_format($clientRows->count())" icon="heroicon-o-user-group" />
        <x-ui.mini label="Waiting for an answer" :value="number_format($unanswered)" icon="heroicon-o-chat-bubble-left-ellipsis" :tone="$unanswered > 0 ? 'fail' : null" />
        <x-ui.mini label="Gone quiet a month" :value="number_format($quiet)" icon="heroicon-o-moon" />
        <x-ui.mini label="Most urgent" :value="number_format($urgent)" icon="heroicon-o-fire" :tone="$urgent > 0 ? 'fail' : 'ok'" />
    </div>

    <x-ui.card flush>
        <div class="lq-viewbar">
            <div class="lq-views" role="tablist" aria-label="Who to reach">
                <button type="button" @class(['lq-view', 'lq-view-active' => $shownTab === 'leads']) wire:click="$set('tab', 'leads')" role="tab"><x-heroicon-o-inbox-arrow-down /> Leads <span class="lq-view-count">{{ $leadRows->count() }}</span></button>
                <button type="button" @class(['lq-view', 'lq-view-active' => $shownTab === 'clients']) wire:click="$set('tab', 'clients')" role="tab"><x-heroicon-o-user-group /> Clients <span class="lq-view-count">{{ $clientRows->count() }}</span></button>
            </div>
        </div>

        @php $rows = $shownTab === 'clients' ? $clientRows : $leadRows; @endphp
        @if ($rows->isEmpty())
            <x-ui.empty :title="$shownTab === 'clients' ? 'Every client heard from us lately' : 'Nobody is waiting on you'" description="When somebody writes and nobody answers, a follow-up is missed or a person goes quiet for days, they show here." icon="heroicon-o-check-circle" />
        @else
            <ul class="lq-reach">
                @foreach ($rows as $row)
                    @php
                        $record = $row['lead'] ?? $row['client'];
                        $isLead = isset($row['lead']);
                        $owner = $isLead ? $record->assignee?->name : $record->owner?->name;
                    @endphp
                    <li @class(['lq-reach-row', 'lq-reach-urgent' => $row['level'] === 'urgent']) wire:key="reach-{{ $isLead ? 'l' : 'c' }}{{ $record->getKey() }}">
                        <span class="lq-reach-bar" aria-hidden="true"></span>
                        <x-ui.avatar :name="$record->name" tone />
                        <div class="min-w-0 flex-1">
                            <div class="lq-reach-name">
                                @if ($isLead)
                                    <button type="button" class="lq-cell-title" x-on:click="$dispatch('lq-open-lead', { id: {{ $record->getKey() }}, name: @js($record->name) })">{{ $record->name }}</button>
                                    <x-ui.status-pill :status="$record->status" />
                                @else
                                    <a href="{{ route('brand.clients.show', ['brand' => $brand->slug, 'client' => $record]) }}" class="lq-cell-title" wire:navigate>{{ $record->name }}</a>
                                    <x-ui.badge color="success">Client</x-ui.badge>
                                @endif
                            </div>
                            <ul class="lq-reach-why">
                                @foreach ($row['reasons'] as $reason)
                                    <li @class(['lq-reach-chip', 'lq-reach-chip-urgent' => $reason['level'] === 'urgent'])>
                                        @if ($reason['level'] === 'urgent')<x-heroicon-m-exclamation-circle />@else<x-heroicon-m-clock />@endif
                                        {{ $reason['text'] }}
                                    </li>
                                @endforeach
                            </ul>
                            <p class="lq-reach-meta">
                                Last contact from us: {{ $row['lastTeam'] !== null ? \App\Modules\Leads\Support\ReachOut::ago($row['lastTeam']) : 'none on record' }}
                                @if ($isLead && $row['lastTheirs'] !== null) · Their last message {{ \App\Modules\Leads\Support\ReachOut::ago($row['lastTheirs']) }} @endif
                                @if ($manager && $owner) · {{ $owner }} @elseif ($manager && $isLead) · Nobody yet @endif
                            </p>
                        </div>
                        <div class="lq-reach-actions">
                            @if ($canEmail($record))
                                <button type="button" class="lq-btn lq-btn-secondary lq-btn-sm" wire:click="{{ $isLead ? 'emailLead' : 'emailClient' }}({{ $record->getKey() }})" wire:loading.attr="disabled">
                                    <x-heroicon-o-envelope /> Email
                                </button>
                            @endif
                            @if ($isLead)
                                <button type="button" class="lq-btn lq-btn-ghost lq-btn-sm" x-on:click="$dispatch('lq-open-lead', { id: {{ $record->getKey() }}, name: @js($record->name) })">Open</button>
                            @else
                                <x-ui.button size="sm" variant="ghost" :href="route('brand.clients.show', ['brand' => $brand->slug, 'client' => $record])">Open</x-ui.button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    @if ($email !== null)
        @include('gmail::partials.compose-sheet', ['email' => $email])
    @endif

    @livewire(\App\Modules\Leads\Livewire\App\LeadSheet::class, [], key('lead-sheet'))
</div>
