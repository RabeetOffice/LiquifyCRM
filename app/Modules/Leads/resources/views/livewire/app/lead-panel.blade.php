@php
    $icons = [
        'leads.created' => 'heroicon-o-inbox-arrow-down',
        'leads.repeat_enquiry' => 'heroicon-o-arrow-path-rounded-square',
        'leads.form_joined' => 'heroicon-o-clipboard-document-list',
        'leads.chat_joined' => 'heroicon-o-chat-bubble-left-right',
        'leads.ad_tapped' => 'heroicon-o-megaphone',
        'leads.merged' => 'heroicon-o-arrows-pointing-in',
        'leads.assigned' => 'heroicon-o-user-plus',
        'leads.unassigned' => 'heroicon-o-user-minus',
        'leads.sent_to_department' => 'heroicon-o-arrow-right-circle',
        'leads.routed' => 'heroicon-o-arrow-right-circle',
        'leads.client_handed_over' => 'heroicon-o-arrows-right-left',
        'sales.recorded' => 'heroicon-o-trophy',
        'sales.payment_recorded' => 'heroicon-o-banknotes',
        'sales.invoice_created' => 'heroicon-o-document-text',
        'leads.archived' => 'heroicon-o-archive-box',
        'leads.unarchived' => 'heroicon-o-arrow-uturn-left',
        'leads.status_changed' => 'heroicon-o-arrow-path',
        'leads.note_added' => 'heroicon-o-pencil-square',
        'leads.note_edited' => 'heroicon-o-pencil',
        'mail.sent' => 'heroicon-o-envelope',
        'leads.contact_from_chat' => 'heroicon-o-identification',
        'leads.contact_revealed' => 'heroicon-o-eye',
        'leads.contact_viewed' => 'heroicon-o-eye',
        'leads.follow_up_scheduled' => 'heroicon-o-calendar-days',
        'leads.follow_up_done' => 'heroicon-o-check-circle',
        'leads.imported' => 'heroicon-o-arrow-up-tray',
        'leads.deleted' => 'heroicon-o-trash',
    ];

    // One action is the obvious next step and is the only orange one.
    $next = match (true) {
        $can['take'] => 'take',
        $can['assign'] && ! $lead->assigned_to => 'assign',
        $can['recordSale'] && ! $lead->status->is_won => 'won',
        default => null,
    };

    $brandSlug = app(\App\Modules\Core\Support\CurrentBrand::class)->get()?->slug ?? '';
    $shown = in_array($tab, ['notes', 'tasks', 'timeline'], true) || ($tab === 'chat' && $conversationId) || ($tab === 'emails' && ($emails['shown'] ?? false)) ? $tab : 'notes';
@endphp
{{-- The order on one column (the slide-over, a narrow page) is set in the stylesheet: who, where it stands, what
     you can do, how to reach them, what they asked for, then the facts and the history. On a wide page the two
     columns stand side by side. --}}
<div
    @class(['lq-lead', 'lq-lead-page' => $page])
    x-data="assignMenu({ people: @js($people), teams: @js($teamChoices), assign: (lead, person) => $wire.quickAssign(person), send: (lead, team) => $wire.quickSend(team), unassign: (lead) => $wire.unassign() })"
    data-live-refresh="chat"
    x-on:keydown.window="
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName) || $event.metaKey || $event.ctrlKey || $event.altKey) return;
        if ($event.key === 'a') $refs.assign?.click();
        if ($event.key === 't') $refs.take?.click();
        if ($event.key === 's' && @js($can['update'])) $wire.openStatus();
        if ($event.key === 'n' && @js($can['update'])) $wire.openNote();
        if ($event.key === 'f' && @js($can['update'])) $wire.openFollowUp();
        if ($event.key === 'e' && @js($emails['can'] ?? false)) $wire.openEmail();
    "
>
    {{-- Who this is --}}
    <header class="lq-lead-hero">
        <x-ui.avatar :name="$lead->name" size="lg" tone />
        <div class="min-w-0 flex-1">
            <h2 class="lq-lead-name">{{ $lead->name }}</h2>
            @if ($profileName)
                {{-- The name Messenger and Instagram search by: a lead form only has what the person typed. --}}
                <p class="lq-lead-alias">
                    <x-ui.brand-icon :name="$profileName['icon']" class="lq-lead-alias-mark" />
                    <span class="min-w-0 truncate" title="The name on their {{ $profileName['where'] }} profile. Search for it in {{ $profileName['where'] === 'Instagram' ? 'Instagram' : 'Messenger' }}.">On {{ $profileName['where'] }}: <strong>{{ $profileName['name'] }}</strong></span>
                    <button type="button" class="lq-lead-alias-copy" x-data="copy(@js($profileName['name']))" x-on:click="copy()" x-bind:title="copied ? 'Copied' : @js('Copy the '.$profileName['where'].' name')" aria-label="Copy the {{ $profileName['where'] }} name">
                        <x-heroicon-o-clipboard x-show="! copied" />
                        <x-heroicon-o-check x-show="copied" x-cloak />
                    </button>
                </p>
            @endif
            <div class="lq-lead-meta">
                <x-ui.lead-source :lead="$lead" />
                @include('leads::partials.heat', ['lead' => $lead, 'all' => true])
                @if ($insights['canRate'])
                    <button type="button" class="lq-heat-rate" wire:click="rateHeat" wire:loading.attr="disabled" wire:loading.class="lq-ai-working" wire:target="rateHeat" title="Let the AI rate how ready to buy this enquiry sounds"><x-heroicon-m-sparkles /> {{ $lead->getAttribute('heat') ? 'Rate again' : 'Rate' }}</button>
                @endif
                <span>Received <x-ui.received :at="$lead->created_at" inline /></span>
                @if ($lead->last_activity_at && $lead->last_activity_at->gt($lead->created_at))
                    <span title="{{ $lead->last_activity_at->format('j M Y, H:i') }}">· Last activity {{ $lead->last_activity_at->diffForHumans() }}</span>
                @endif
            </div>
        </div>
        {{-- One click copies who they are and what they asked for, ready to paste anywhere. --}}
        <button type="button" class="lq-btn lq-btn-secondary lq-btn-icon lq-lead-copy" x-data="copy(@js($copyText))" x-on:click="copy()" x-bind:title="copied ? 'Copied' : 'Copy name, phone, email and what they asked for'" x-bind:class="copied && 'lq-lead-copied'" aria-label="Copy name, phone, email and what they asked for">
            <x-heroicon-o-clipboard-document-list x-show="! copied" />
            <x-heroicon-o-check x-show="copied" x-cloak />
        </button>
    </header>

    <div class="lq-lead-col lq-lead-col-main">
        {{-- Where it stands: one click on a step moves the lead there. --}}
        <nav class="lq-path" aria-label="Pipeline step" @if ($wonLocked) title="Won with a recorded sale: it stays in Won" @endif x-data x-init="$nextTick(() => { const step = $el.querySelector('[aria-current]'); if (step) $el.scrollLeft = step.offsetLeft - ($el.clientWidth - step.offsetWidth) / 2 })">
            @foreach ($path as $step)
                <button
                    type="button"
                    @class(['lq-path-step', 'lq-path-'.$step['state']])
                    style="--pill-color: {{ $step['status']->color }}"
                    @if ($step['state'] === 'current') aria-current="step" @endif
                    @if ($can['update'] && $step['state'] !== 'current' && ! $wonLocked)
                        wire:click="moveTo({{ $step['status']->getKey() }})"
                        title="Move to {{ $step['status']->name }}"
                    @else
                        disabled
                    @endif
                >
                    @if ($step['state'] === 'done')
                        <x-heroicon-m-check />
                    @endif
                    <span>{{ $step['status']->name }}</span>
                </button>
            @endforeach
        </nav>

        {{-- Lost: why. The assistant's reading of the notes and the chat, or what a person chose. --}}
        @if ($insights['lost'] !== null)
            <div class="lq-lost-why">
                <x-heroicon-o-question-mark-circle />
                <div class="min-w-0 flex-1">
                    <strong>Why it was lost</strong>
                    @if ($insights['lost']['reason'] !== null)
                        <span>{{ \App\Modules\Leads\Support\LeadInsights::LOST[$insights['lost']['reason']].(filled($insights['lost']['note']) ? ': '.$insights['lost']['note'] : '') }}</span>
                        @if ($insights['lost']['byAi'])<small>Read by AI from the notes and the chat. Change it if it is wrong.</small>@endif
                    @else
                        <span class="lq-lost-why-none">{{ $can['update'] ? 'Not said yet. Choose a reason, so the numbers show why leads are lost.' : 'Not said yet.' }}</span>
                    @endif
                </div>
                @if ($can['update'])
                    <select class="lq-input lq-lost-why-pick" aria-label="Why it was lost" wire:change="setLostReason($event.target.value)">
                        <option value="">{{ $insights['lost']['reason'] !== null ? 'No reason' : 'Choose…' }}</option>
                        @foreach (\App\Modules\Leads\Support\LeadInsights::LOST as $key => $label)
                            <option value="{{ $key }}" @selected($insights['lost']['reason'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        @endif

        {{-- Archived: out of the lists, nothing lost. --}}
        @if ($archived)
            <div class="lq-archived-note">
                <span class="lq-archived-note-icon"><x-heroicon-o-archive-box /></span>
                <p class="min-w-0 flex-1">
                    <strong>Archived{{ $archived['by'] ? ' by '.$archived['by'] : '' }}</strong>
                    <span title="{{ $archived['at']?->format('j M Y, H:i') }}">{{ $archived['at']?->diffForHumans() }}</span>.
                    It is out of the lists, and comes back by itself if they get in touch again.
                </p>
            </div>
        @endif

        {{-- What you can do --}}
        @if ($can['take'] || $can['assign'] || $can['update'] || $can['distribute'] || $can['recordSale'] || $can['archive'] || $can['delete'])
            <div class="lq-actions">
                @if ($can['take'])
                    {{-- Front sales: "I am on it". Whoever clicks first gets it; the others see their name at once. --}}
                    <button type="button" x-ref="take" @class(['lq-action', 'lq-action-primary' => $next === 'take']) wire:click="takeLead({{ $lead->getKey() }})" wire:loading.attr="disabled" wire:target="takeLead">
                        <span class="lq-action-icon"><x-heroicon-o-hand-raised /></span>
                        <span class="lq-action-label" wire:loading.remove wire:target="takeLead">Take this lead</span>
                        <span class="lq-action-label" wire:loading wire:target="takeLead">Taking…</span>
                        <kbd class="lq-kbd">T</kbd>
                    </button>
                @endif
                @if ($can['assign'])
                    {{-- Opens the people right here: one more click and the lead is theirs. --}}
                    <button type="button" x-ref="assign" @class(['lq-action', 'lq-action-primary' => $next === 'assign']) x-on:click="openFor($el, { lead: {{ $lead->getKey() }}, dept: {{ $lead->department_id ?? 'null' }}, owner: {{ $lead->assigned_to ?? 'null' }} })" aria-haspopup="dialog" x-bind:aria-expanded="open.toString()">
                        <span class="lq-action-icon"><x-heroicon-o-user-plus /></span>
                        <span class="lq-action-label" x-text="pending[{{ $lead->getKey() }}] ? 'Assigning…' : @js($lead->assigned_to ? 'Reassign' : 'Assign')">{{ $lead->assigned_to ? 'Reassign' : 'Assign' }}</span>
                        <kbd class="lq-kbd">A</kbd>
                    </button>
                @endif
                @if ($can['update'])
                    <button type="button" class="lq-action" wire:click="openNote">
                        <span class="lq-action-icon"><x-heroicon-o-pencil-square /></span>
                        <span class="lq-action-label">Add note</span>
                        <kbd class="lq-kbd">N</kbd>
                    </button>
                    <button type="button" class="lq-action" wire:click="openFollowUp">
                        <span class="lq-action-icon"><x-heroicon-o-calendar-days /></span>
                        <span class="lq-action-label">Follow up</span>
                        <kbd class="lq-kbd">F</kbd>
                    </button>
                    @if ($emails['can'] ?? false)
                        {{-- From the person's own Gmail (docs/GMAIL_PLAN.md). --}}
                        <button type="button" class="lq-action" wire:click="openEmail">
                            <span class="lq-action-icon"><x-heroicon-o-envelope /></span>
                            <span class="lq-action-label">Email</span>
                            <kbd class="lq-kbd">E</kbd>
                        </button>
                    @endif
                @endif
                @if ($can['distribute'])
                    <button type="button" class="lq-action" wire:click="openSend">
                        <span class="lq-action-icon"><x-heroicon-o-arrow-right-circle /></span>
                        <span class="lq-action-label">Send to team</span>
                    </button>
                @endif
                @if ($can['recordSale'])
                    <button type="button" @class(['lq-action', 'lq-action-primary' => $next === 'won']) wire:click="openWon">
                        <span class="lq-action-icon"><x-heroicon-o-trophy /></span>
                        <span class="lq-action-label">{{ $lead->status->is_won ? 'Add another sale' : 'Mark as Won' }}</span>
                    </button>
                @endif
                @if ($can['archive'])
                    @if ($archived)
                        <button type="button" class="lq-action" wire:click="bringBack" wire:loading.attr="disabled" wire:target="bringBack">
                            <span class="lq-action-icon"><x-heroicon-o-arrow-uturn-left /></span>
                            <span class="lq-action-label">Bring back</span>
                        </button>
                    @else
                        {{-- Spam, a wrong number, nobody answering: out of the lists, nothing deleted. --}}
                        <button type="button" class="lq-action" wire:click="archive" wire:loading.attr="disabled" wire:target="archive" title="Take it out of the lists. Nothing is deleted.">
                            <span class="lq-action-icon"><x-heroicon-o-archive-box /></span>
                            <span class="lq-action-label">Archive</span>
                        </button>
                    @endif
                @endif
                @if ($can['delete'])
                    <button type="button" class="lq-action lq-action-danger" wire:click="confirmDelete">
                        <span class="lq-action-icon"><x-heroicon-o-trash /></span>
                        <span class="lq-action-label">Delete</span>
                    </button>
                @endif
            </div>
        @endif

        {{-- One person, two leads: say so, and offer to make them one. --}}
        @if ($twins !== [])
            <div class="lq-twins">
                @foreach ($twins as $twin)
                    <div class="lq-twin" wire:key="twin-{{ $twin['lead']->getKey() }}">
                        <span class="lq-twin-icon"><x-heroicon-o-users /></span>
                        <div class="min-w-0 flex-1">
                            <p class="lq-twin-title">{{ $twin['sure'] ? 'This person has another lead' : 'This may be the same person' }}</p>
                            <p class="lq-twin-text">
                                <a class="lq-link" href="{{ route('brand.leads.show', ['brand' => $brandSlug, 'lead' => $twin['lead']->getKey()]) }}" target="_blank" rel="noopener">{{ $twin['lead']->name }}</a>
                                · {{ $twin['lead']->source_type->getLabel() }} · {{ $twin['lead']->status->name }} · received {{ $twin['lead']->created_at?->diffForHumans() }} · {{ $twin['why'] }}
                            </p>
                            @unless ($twin['mergeable'])
                                <p class="lq-twin-text">{{ $twin['lead']->assignee ? 'It is '.$twin['lead']->assignee->name.'\'s lead' : 'It is not yours to merge' }}: their Manager or an Admin can make the two one.</p>
                            @endunless
                        </div>
                        @if ($twin['mergeable'])
                            <x-ui.button size="sm" variant="secondary" icon="heroicon-o-arrows-pointing-in" wire:click="confirmMerge({{ $twin['lead']->getKey() }})">Merge</x-ui.button>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        {{-- The lead at a glance (16 Dec 2026): why it needs somebody now (ReachOut) and its story in numbers. --}}
        @if ($glance !== null)
            @php $topReason = $glance['reasons'][0] ?? null; @endphp
            <section class="lq-lead-section lq-lead-glance">
                <div class="lq-glance-head">
                    <h3 class="lq-lead-heading"><x-heroicon-o-bolt /> At a glance</h3>
                    @if ($aiReady)
                        <button type="button" class="lq-btn lq-btn-secondary lq-btn-sm lq-csum-ai-btn" wire:click="summarise" wire:loading.attr="disabled" wire:target="summarise" title="This lead in a few lines, written by AI from what they asked for, the notes, the follow-ups and the chat">
                            <x-heroicon-m-sparkles wire:loading.remove wire:target="summarise" />
                            <span class="lq-csum-spin" wire:loading wire:target="summarise" aria-hidden="true"></span>
                            <span wire:loading.remove wire:target="summarise">{{ $aiSummary !== null ? 'Write it again' : 'Summarise with AI' }}</span>
                            <span wire:loading wire:target="summarise">Reading the lead…</span>
                        </button>
                    @endif
                </div>
                {{-- The assistant's summary: for whoever asked, until they close it. Saved only as a note, by a person. --}}
                @if ($aiSummary !== null || $aiError !== null)
                    @php $aiParts = $aiSummary !== null ? \App\Modules\Sales\Support\ClientSummary::split($aiSummary) : null; @endphp
                    <div @class(['lq-csum-ai', 'lq-csum-ai-error' => $aiSummary === null]) wire:key="ai-summary" role="status">
                        <span class="lq-csum-ai-mark"><x-heroicon-m-sparkles /></span>
                        <div class="min-w-0 flex-1">
                            @if ($aiParts !== null)
                                @if ($aiParts['intro'] !== '')
                                    <p class="lq-csum-ai-intro">{{ $aiParts['intro'] }}</p>
                                @endif
                                @if ($aiParts['points'] !== [])
                                    <ul class="lq-csum-ai-points">
                                        @foreach ($aiParts['points'] as $point)
                                            <li>{{ $point }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                                <small>Written by AI from this lead's notes, follow-ups and chat. Check anything important against them.</small>
                                @if ($can['update'])
                                    <button type="button" class="lq-ai-save" wire:click="saveSummaryAsNote" wire:loading.attr="disabled" wire:target="saveSummaryAsNote"><x-heroicon-m-plus /> Save as a note</button>
                                @endif
                            @else
                                <p>{{ $aiError }}</p>
                            @endif
                        </div>
                        <button type="button" class="lq-ai-card-x" wire:click="closeSummary" title="Close" aria-label="Close the summary">&times;</button>
                    </div>
                @endif
                @if ($topReason !== null)
                    <div @class(['lq-glance-alert', 'lq-glance-alert-urgent' => $topReason['level'] === 'urgent'])>
                        <span class="lq-glance-alert-icon">
                            @if ($topReason['level'] === 'urgent')<x-heroicon-m-exclamation-triangle />@else<x-heroicon-m-clock />@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="lq-glance-alert-title">{{ $topReason['level'] === 'urgent' ? 'Needs you now' : 'Worth a follow-up' }}</p>
                            @foreach ($glance['reasons'] as $reason)
                                <p class="lq-glance-alert-text">{{ $reason['text'] }}</p>
                            @endforeach
                        </div>
                        @if ($emails['can'] ?? false)
                            <button type="button" class="lq-btn lq-btn-secondary lq-btn-sm lq-glance-alert-btn" wire:click="openEmail"><x-heroicon-o-envelope /> Email a follow-up</button>
                        @endif
                    </div>
                @endif
                <dl class="lq-glance-grid">
                    @foreach ($glance['facts'] as $fact)
                        <div @class(['lq-glance-fact', 'lq-glance-fact-quiet' => $fact['quiet']])>
                            <span class="lq-glance-fact-icon">@svg($fact['icon'])</span>
                            <div class="min-w-0">
                                <dt>{{ $fact['label'] }}</dt>
                                <dd>{{ $fact['value'] }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        {{-- What they asked for, in view without a click, each part under where it came from: the form's answers,
             and what they wrote in the chat as a chat (user report, 4 Nov 2026: the two looked the same). --}}
        <section class="lq-lead-section lq-enquiry">
            <h3 class="lq-lead-heading"><x-heroicon-o-chat-bubble-bottom-center-text /> What they asked for</h3>
            @forelse ($enquiry as $part)
                <div @class(['lq-ask', 'lq-ask-chat' => $part['kind'] === 'chat']) wire:key="ask-{{ $part['kind'] }}">
                    <div class="lq-ask-head">
                        <span class="lq-ask-mark lq-ask-mark-{{ $part['brand'] ? $part['icon'] : 'plain' }}">
                            @if ($part['brand'])
                                <x-ui.brand-icon :name="$part['icon']" />
                            @else
                                @svg($part['icon'])
                            @endif
                        </span>
                        <span class="lq-ask-title">{{ $part['title'] }}</span>
                        @if ($part['detail'])
                            <span class="lq-ask-detail">· {{ $part['detail'] }}</span>
                        @endif
                        @if ($part['at'])
                            <x-ui.received :at="$part['at']" inline class="lq-ask-at" />
                        @endif
                    </div>
                    @if ($part['kind'] === 'chat')
                        <div class="lq-ask-thread">
                            <p class="lq-ask-bubble">{{ $part['message'] }}</p>
                        </div>
                        @if ($conversationId)
                            <button type="button" class="lq-ask-open"
                                x-on:click="const lead = $el.closest('.lq-lead'); $wire.$set('tab', 'chat').then(() => lead?.querySelector('.lq-lead-main')?.scrollIntoView({ behavior: 'smooth', block: 'start' }))">
                                Open the {{ $chatChannel === 'Live chat' ? 'live' : $chatChannel }} chat <x-heroicon-m-arrow-right />
                            </button>
                        @endif
                    @else
                        @if ($part['message'])
                            <blockquote class="lq-quote">{{ $part['message'] }}</blockquote>
                        @endif
                        @if ($part['answers'] !== [])
                            <dl class="lq-answers">
                                @foreach ($part['answers'] as $answer)
                                    <div>
                                        <dt>{{ $answer['label'] }}</dt>
                                        <dd>{{ $answer['value'] }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif
                    @endif
                </div>
            @empty
                <p class="lq-help">{{ $conversationId ? 'This lead began as a chat. The conversation is under '.$chatChannel.' below.' : 'This lead came with no message and no answers.' }}</p>
            @endforelse
        </section>

        {{-- Notes, follow-ups, the chat and the history --}}
        <div class="lq-lead-main">
            <div class="lq-views" role="tablist">
                <button type="button" @class(['lq-view', 'lq-view-active' => $shown === 'notes']) wire:click="$set('tab', 'notes')" role="tab"><x-heroicon-o-pencil-square /> Notes @if ($lead->notes->isNotEmpty())<span class="lq-view-count">{{ $lead->notes->count() }}</span>@endif</button>
                <button type="button" @class(['lq-view', 'lq-view-active' => $shown === 'tasks']) wire:click="$set('tab', 'tasks')" role="tab"><x-heroicon-o-calendar-days /> Follow-ups @if ($openTasks->isNotEmpty())<span class="lq-view-count lq-view-count-primary">{{ $openTasks->count() }}</span>@endif</button>
                @if ($conversationId)
                    <button type="button" @class(['lq-view', 'lq-view-active' => $shown === 'chat']) wire:click="$set('tab', 'chat')" role="tab"><x-heroicon-o-chat-bubble-left-right /> {{ $chatChannel }}</button>
                @endif
                @if ($emails['shown'] ?? false)
                    <button type="button" @class(['lq-view', 'lq-view-active' => $shown === 'emails']) wire:click="$set('tab', 'emails')" role="tab"><x-heroicon-o-envelope /> Emails @if ($emails['threads']->isNotEmpty())<span class="lq-view-count">{{ $emails['threads']->count() }}</span>@endif</button>
                @endif
                <button type="button" @class(['lq-view', 'lq-view-active' => $shown === 'timeline']) wire:click="$set('tab', 'timeline')" role="tab"><x-heroicon-o-clock /> Timeline</button>
            </div>

            <div class="lq-lead-tab">
                @if ($shown === 'chat')
                    <div class="lq-thread-embed">
                        @livewire(\App\Modules\Meta\Livewire\App\ConversationThread::class, ['conversationId' => $conversationId], key('lead-thread-'.$conversationId))
                    </div>
                @elseif ($shown === 'emails')
                    @include('gmail::partials.emails', ['threads' => $emails['threads'], 'canEmail' => $emails['can']])
                @elseif ($shown === 'notes')
                    <div class="flex flex-col gap-3">
                        @if ($can['update'])
                            {{-- A note is written here, where the notes are, not in a dialog. What is typed is kept on this
                                 computer until it is saved, so a reload or a closed slide-over never loses it. --}}
                            <form wire:submit="addNote" class="lq-notebox" x-data="draft({ property: 'note', key: @js('note:'.auth()->id().':'.$lead->getKey()) })">
                                <textarea class="lq-input" rows="2" wire:model="note" name="note" id="lead-note" data-draft aria-label="Write a note" placeholder="Write a note: what happened, what is next…"
                                    x-on:focus-note.window="setTimeout(() => $el.focus(), 80)" x-on:keydown.ctrl.enter.prevent="$el.form.requestSubmit()" x-on:keydown.meta.enter.prevent="$el.form.requestSubmit()"></textarea>
                                @error('note')
                                    <p class="lq-error">{{ $message }}</p>
                                @enderror
                                <div class="lq-notebox-foot">
                                    <span class="lq-help lq-notebox-back" x-show="restored" x-cloak><x-heroicon-o-arrow-uturn-left /> Your note was not saved yet, so it is back here.</span>
                                    <span class="lq-help" x-show="! restored">Only your team sees notes. Ctrl + Enter saves.</span>
                                    <x-ui.button type="submit" size="sm" variant="secondary" icon="heroicon-o-plus" wire:loading.attr="disabled" wire:target="addNote">Add note</x-ui.button>
                                </div>
                            </form>
                            {{-- A note that names a day: the assistant offers the follow-up, the person adds it or not. --}}
                            @if ($followUpHint !== null)
                                <div class="lq-ai-card" wire:key="follow-up-hint" role="status">
                                    <x-heroicon-m-sparkles />
                                    <div class="min-w-0 flex-1">
                                        <strong>Add a follow-up?</strong>
                                        <p>{{ $followUpHint['title'] }} · {{ $followUpHint['label'] }}</p>
                                        <small>Read by AI from your note. You can change the day and the words before it is saved.</small>
                                        <button type="button" class="lq-ai-save" wire:click="useFollowUpHint"><x-heroicon-m-calendar-days /> Add it</button>
                                    </div>
                                    <button type="button" class="lq-ai-card-x" wire:click="dropFollowUpHint" title="No thanks" aria-label="No follow-up">&times;</button>
                                </div>
                            @endif
                        @endif

                        @forelse ($lead->notes as $noteItem)
                            @php
                                $editable = in_array($noteItem->getKey(), $editableNotes, true);
                                $editedAt = \App\Modules\Leads\Support\NoteEdits::ready() ? $noteItem->edited_at : null;
                                $editor = $editedAt !== null && $noteItem->edited_by !== $noteItem->user_id ? $noteItem->editor?->name : null;
                            @endphp
                            {{-- A wrong note is corrected in place: the box opens in the browser at once, Save sends it. --}}
                            <article @class(['lq-note', 'lq-note-editable' => $editable]) wire:key="note-{{ $noteItem->getKey() }}"
                                @if ($editable) x-data="{ editing: false, body: '', saving: false, async save() { if (this.saving) return; this.saving = true; try { if (await $wire.saveNote({{ $noteItem->getKey() }}, this.body)) this.editing = false } finally { this.saving = false } } }" @endif>
                                <header class="lq-note-head">
                                    <x-ui.avatar :name="$noteItem->author?->name ?? '?'" :src="$noteItem->author?->avatarUrl()" size="xs" />
                                    <span class="lq-note-author">{{ $noteItem->author?->name ?? 'Unknown' }}</span>
                                    <span title="{{ $noteItem->created_at?->format('j M Y, H:i') }}">{{ $noteItem->created_at?->diffForHumans() }}</span>
                                    @if ($editedAt !== null)
                                        <span class="lq-note-edited" title="Edited {{ $editedAt->format('j M Y, H:i') }}">· {{ $editor !== null ? 'edited by '.$editor : 'edited' }}</span>
                                    @endif
                                    @if ($editable)
                                        <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon lq-btn-sm lq-note-edit" x-show="! editing"
                                            x-on:click="body = @js($noteItem->body); editing = true; $nextTick(() => { $refs.box.focus(); $refs.box.setSelectionRange(body.length, body.length) })"
                                            title="Edit note" aria-label="Edit this note"><x-heroicon-o-pencil-square /></button>
                                    @endif
                                </header>
                                <p class="lq-note-body" @if ($editable) x-show="! editing" @endif>{{ $noteItem->body }}</p>
                                @if ($editable)
                                    <form class="lq-notebox lq-note-editbox" x-show="editing" x-cloak x-on:submit.prevent="save()">
                                        <textarea x-ref="box" class="lq-input" rows="3" x-model="body" aria-label="Edit the note"
                                            x-on:keydown.escape.stop.prevent="editing = false" x-on:keydown.ctrl.enter.prevent="save()" x-on:keydown.meta.enter.prevent="save()"></textarea>
                                        @error('noteEdit')
                                            <p class="lq-error">{{ $message }}</p>
                                        @enderror
                                        <div class="lq-notebox-foot">
                                            <span class="lq-help">Ctrl + Enter saves, Esc cancels.</span>
                                            <div class="lq-note-editbox-actions">
                                                <x-ui.button size="sm" variant="ghost" x-on:click="editing = false">Cancel</x-ui.button>
                                                <x-ui.button type="submit" size="sm" variant="secondary" icon="heroicon-o-check" x-bind:disabled="saving">Save</x-ui.button>
                                            </div>
                                        </div>
                                    </form>
                                @endif
                            </article>
                        @empty
                            <p class="lq-help">{{ $can['update'] ? 'No notes yet. The first one you write shows here and on the timeline.' : 'No notes yet.' }}</p>
                        @endforelse
                    </div>
                @elseif ($shown === 'tasks')
                    @if ($lead->tasks->isEmpty())
                        <x-ui.empty title="No follow-ups yet" description="Plan the next step so this lead does not go quiet." icon="heroicon-o-calendar-days">
                            @if ($can['update'])
                                <x-slot:actions><x-ui.button size="sm" wire:click="openFollowUp" icon="heroicon-o-plus">Set a follow-up</x-ui.button></x-slot:actions>
                            @endif
                        </x-ui.empty>
                    @else
                        <ul class="lq-tasks">
                            @foreach ($lead->tasks->sortByDesc(fn ($task) => [$task->done_at === null, $task->due_at]) as $task)
                                <li @class(['lq-task', 'lq-task-done' => $task->isDone()]) wire:key="task-{{ $task->getKey() }}">
                                    @if ($task->isDone())
                                        <span class="lq-task-check lq-task-check-done"><x-heroicon-m-check /></span>
                                    @elseif ($can['update'])
                                        <button type="button" class="lq-task-check" wire:click="completeTask({{ $task->getKey() }})" title="Mark done"><x-heroicon-m-check /></button>
                                    @else
                                        <span class="lq-task-check"></span>
                                    @endif
                                    <span class="lq-task-title">
                                        {{ $task->title }}
                                        @if (! $task->isDone() && ($there = $task->theirTime()) !== null)
                                            <span class="lq-task-zone" title="The time as it was agreed">{{ $there }}</span>
                                        @endif
                                    </span>
                                    <x-ui.due :at="$task->due_at" :done="$task->isDone()" />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @else
                    @if ($timeline->isEmpty())
                        <p class="lq-help">Nothing on the timeline yet.</p>
                    @else
                        <ol class="lq-timeline">
                            @foreach ($timeline as $entry)
                                <li class="lq-timeline-item" wire:key="activity-{{ $entry->getKey() }}">
                                    <span @class(['lq-timeline-dot', 'lq-timeline-dot-primary' => in_array($entry->event, ['leads.created', 'leads.assigned', 'leads.status_changed'], true)])>
                                        @svg($icons[$entry->event] ?? 'heroicon-o-clock')
                                    </span>
                                    <div class="lq-timeline-body">
                                        <div class="lq-timeline-title">{{ $entry->description }}</div>
                                        @if (($entry->event === 'leads.note_added') && ! empty($entry->properties['excerpt']))
                                            {{-- A corrected note shows its words as they are now: the wrong ones stay only in the Admins' log. --}}
                                            @php($nowNote = \App\Modules\Leads\Support\NoteEdits::ready() ? $lead->notes->firstWhere('id', $entry->properties['note_id'] ?? 0) : null)
                                            <div class="lq-timeline-quote">{{ $nowNote !== null && $nowNote->edited_at !== null ? str($nowNote->body)->limit(140) : $entry->properties['excerpt'] }}</div>
                                        @elseif (in_array($entry->event, ['leads.repeat_enquiry', 'leads.form_joined', 'leads.chat_joined', 'leads.merged'], true) && ! empty($entry->properties['message']))
                                            <div class="lq-timeline-quote">{{ str($entry->properties['message'])->limit(200) }}</div>
                                        @elseif ($entry->event === 'mail.sent' && ! empty($entry->properties['subject']))
                                            <div class="lq-timeline-quote">{{ $entry->properties['subject'] }}</div>
                                        @endif
                                        <div class="lq-timeline-meta">{{ $entry->causer?->name ?? 'System' }} · <span title="{{ $entry->created_at?->format('j M Y, H:i') }}">{{ $entry->created_at?->diffForHumans() }}</span></div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                @endif
            </div>
        </div>
    </div>

    {{-- How to reach them, the facts, where it came from, and the sales --}}
    <aside class="lq-lead-col lq-lead-col-side">
        <section class="lq-lead-section lq-lead-contact">
            <h3 class="lq-lead-heading">Contact</h3>
            <ul class="lq-facts">
                <li class="lq-fact">
                    <span class="lq-fact-icon"><x-heroicon-o-phone /></span>
                    <span class="lq-fact-text">
                        <span class="lq-fact-label">Phone</span>
                        @if (! $lead->phone)
                            <span class="lq-fact-value lq-muted">No phone</span>
                        @elseif ($canSeeFull)
                            <a href="tel:{{ $lead->phone }}" class="lq-fact-value lq-tabular hover:underline">{{ $lead->phone }}</a>
                        @else
                            <span class="lq-fact-value lq-tabular">{{ $lead->maskedPhone() }}</span>
                        @endif
                    </span>
                    @if ($lead->phone && $canSeeFull)
                        <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon" x-data="copy(@js($lead->phone))" x-on:click="copy()" x-bind:title="copied ? 'Copied' : 'Copy phone'">
                            <x-heroicon-o-clipboard x-show="! copied" />
                            <x-heroicon-o-check x-show="copied" x-cloak />
                        </button>
                    @endif
                </li>
                <li class="lq-fact">
                    <span class="lq-fact-icon"><x-heroicon-o-envelope /></span>
                    <span class="lq-fact-text">
                        <span class="lq-fact-label">Email</span>
                        @if (! $lead->email)
                            <span class="lq-fact-value lq-muted">No email</span>
                        @elseif ($canSeeFull)
                            <a href="mailto:{{ $lead->email }}" class="lq-fact-value hover:underline">{{ $lead->email }}</a>
                        @else
                            <span class="lq-fact-value">{{ $lead->maskedEmail() }}</span>
                        @endif
                    </span>
                    @if ($lead->email && $canSeeFull)
                        <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon" x-data="copy(@js($lead->email))" x-on:click="copy()" x-bind:title="copied ? 'Copied' : 'Copy email'">
                            <x-heroicon-o-clipboard x-show="! copied" />
                            <x-heroicon-o-check x-show="copied" x-cloak />
                        </button>
                    @endif
                </li>
            </ul>

            @if ($can['reveal'])
                <div class="lq-reveal">
                    <p>Contact details stay masked until you reveal them. Every reveal is logged, and an Admin sets how many you can do per hour.</p>
                    <x-ui.button size="sm" wire:click="reveal" icon="heroicon-o-eye">Reveal contact details</x-ui.button>
                </div>
            @elseif (! $canSeeFull && $can['take'])
                <p class="lq-help mt-3">Take this lead and its phone and email open at once.</p>
            @elseif (! $canSeeFull && ! $can['update'] && $lead->assignee)
                <p class="lq-help mt-3">{{ $lead->assignee->name }} is on this lead, so the phone and email stay with them.</p>
            @endif
        </section>

        <section class="lq-lead-section lq-lead-details">
            <h3 class="lq-lead-heading lq-lead-heading-row">
                Details
                @if ($can['update'])
                    <button type="button" class="lq-link text-xs" wire:click="openDetails">Edit details</button>
                @endif
            </h3>
            <dl class="lq-kv">
                <div>
                    <dt>Owner</dt>
                    <dd>
                        @if ($can['assign'])
                            {{-- The same menu as the Assign tile, from the fact itself. --}}
                            <button type="button" class="lq-owner lq-owner-inline" x-on:click="openFor($el, { lead: {{ $lead->getKey() }}, dept: {{ $lead->department_id ?? 'null' }}, owner: {{ $lead->assigned_to ?? 'null' }} })" title="{{ $lead->assigned_to ? 'Give to someone else' : 'Assign' }}">
                                @if ($lead->assignee)
                                    <span class="lq-person"><x-ui.avatar :name="$lead->assignee->name" :src="$lead->assignee->avatarUrl()" size="xs" /> <span x-text="pending[{{ $lead->getKey() }}] ?? @js($lead->assignee->name)">{{ $lead->assignee->name }}</span></span>
                                @else
                                    <span class="lq-unassigned" x-text="pending[{{ $lead->getKey() }}] ?? 'Unassigned'">Unassigned</span>
                                @endif
                                <x-heroicon-m-chevron-down class="lq-owner-caret" />
                            </button>
                        @elseif ($lead->assignee)
                            <span class="lq-person"><x-ui.avatar :name="$lead->assignee->name" :src="$lead->assignee->avatarUrl()" size="xs" /> {{ $lead->assignee->name }}</span>
                        @elseif ($can['take'])
                            <span class="lq-unassigned">Unassigned</span> · <button type="button" class="lq-link" wire:click="takeLead({{ $lead->getKey() }})">Take it</button>
                        @else
                            <span class="lq-unassigned">Unassigned</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>Department</dt>
                    <dd>{{ $lead->department?->name ?? 'Not sent to a department yet' }}</dd>
                </div>
                <div>
                    <dt>Next follow-up</dt>
                    <dd><x-ui.due :at="$lead->next_follow_up_at" empty="None set" /></dd>
                </div>
                @if (filled($lead->fields['company'] ?? null))
                    <div>
                        <dt>Company</dt>
                        <dd>{{ $lead->fields['company'] }}</dd>
                    </div>
                @endif
                @if (filled($lead->fields['address'] ?? null))
                    <div>
                        <dt>Address</dt>
                        <dd class="whitespace-pre-line">{{ $lead->fields['address'] }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        @if ($sourceFacts !== [] || $inboxUrl)
            <section class="lq-lead-section lq-lead-source">
                <h3 class="lq-lead-heading">Where it came from</h3>
                @if ($sourceFacts !== [])
                    <dl class="lq-kv">
                        @foreach ($sourceFacts as $fact)
                            <div>
                                <dt>{{ $fact['label'] }}</dt>
                                <dd title="{{ $fact['value'] }}">
                                    @if ($fact['link'])
                                        <a class="lq-link" href="{{ $fact['link'] }}" target="_blank" rel="noopener noreferrer">{{ str($fact['value'])->after('://')->limit(48) }}</a>
                                    @else
                                        {{ str($fact['value'])->limit(80) }}
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
                @if ($inboxUrl)
                    <a class="lq-btn lq-btn-secondary lq-btn-sm lq-btn-block mt-3" href="{{ $inboxUrl }}" target="_blank" rel="noopener noreferrer"><x-heroicon-o-arrow-top-right-on-square /> Open their chat on Facebook</a>
                @endif
            </section>
        @endif

        @if ($sales->isNotEmpty())
            <section class="lq-lead-section lq-lead-sales">
                <h3 class="lq-lead-heading"><x-heroicon-o-trophy /> {{ $sales->count() === 1 ? 'Sale' : 'Sales' }}</h3>
                <ul class="lq-sales">
                    @foreach ($sales as $sale)
                        <li>
                            <span class="lq-sales-amount">{{ $sale->label() }}</span>
                            <span class="lq-sales-meta">{{ $sale->service ? $sale->service.' · ' : '' }}{{ $sale->closed_at->format('j M Y') }}{{ $sale->closer ? ' · '.$sale->closer->name : '' }}</span>
                            <x-sales::sale-payments :sale="$sale" :can-pay="auth()->user()?->can('recordPayment', $sale) ?? false" />
                            @can('invoice', $sale)
                                <div class="lq-sale-tools">
                                    <x-ui.button size="sm" variant="secondary" icon="heroicon-o-document-text" wire:click="openInvoice({{ $sale->getKey() }})">Create invoice</x-ui.button>
                                </div>
                            @endcan
                        </li>
                    @endforeach
                </ul>
                @if ($client)
                    {{-- Front sales ends with the hand-over: the Upsell team takes the client from there. --}}
                    <div class="lq-handover">
                        @if ($client->isClosed())
                            <span class="lq-handover-state"><x-heroicon-m-lock-closed /> This client is closed.</span>
                        @elseif ($client->isHandedOver())
                            <span class="lq-handover-state lq-handover-done"><x-heroicon-m-check-circle /> With {{ $client->department?->name ?? 'Upsell' }}{{ $client->owner ? ': '.$client->owner->name : ', waiting for a person' }}</span>
                        @else
                            <span class="lq-handover-state"><x-heroicon-m-arrow-right-circle /> Not handed to Upsell yet</span>
                            @if ($can['handOver'])
                                <x-ui.button size="sm" variant="secondary" icon="heroicon-o-arrows-right-left" wire:click="openHandOver">Hand over</x-ui.button>
                            @endif
                        @endif
                    </div>

                    @if ($clientFiles->isNotEmpty() || $can['addFile'])
                        <ul class="lq-handover-files">
                            @foreach ($clientFiles as $file)
                                <li wire:key="client-file-{{ $file->getKey() }}">
                                    <a href="{{ route('brand.clients.files.show', ['brand' => $brandSlug, 'client' => $client->getKey(), 'file' => $file->getKey()]) }}{{ $file->opensInBrowser() ? '?open=1' : '' }}" @if ($file->opensInBrowser()) target="_blank" rel="noopener" @endif title="{{ $file->original_name }}">
                                        @svg($file->icon())
                                        <span class="truncate">{{ $file->original_name }}</span>
                                    </a>
                                    <span class="lq-muted">{{ $file->categoryLabel() }}</span>
                                    @can('deleteFile', [$client, $file])
                                        <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon" wire:click="confirmRemoveClientFile({{ $file->getKey() }})" title="Remove" aria-label="Remove {{ $file->original_name }}"><x-heroicon-o-x-mark /></button>
                                    @endcan
                                </li>
                            @endforeach
                            @if ($can['addFile'])
                                <li><button type="button" class="lq-link text-sm" wire:click="openClientFile">{{ $clientFiles->isEmpty() ? 'Add the contract or an invoice' : 'Add another file' }}</button></li>
                            @endif
                        </ul>
                    @endif

                    @if ($can['openClient'])
                        <a class="lq-link text-sm" href="{{ route('brand.clients.show', ['brand' => $brandSlug, 'client' => $client->getKey()]) }}" wire:navigate>Open the client</a>
                    @endif
                @elseif (auth()->user()?->isGlobalAdmin() && $lead->client_id)
                    <a class="lq-link text-sm" href="{{ route('brand.clients.show', ['brand' => $brandSlug, 'client' => $lead->client_id]) }}" wire:navigate>Correct or remove a sale</a>
                @endif
            </section>
        @endif
    </aside>

    @if ($can['assign'])
        <x-leads::assign-menu />
    @endif

    {{-- Modals --}}
    @include('leads::livewire.app.partials.lead-details')

    <x-ui.modal model="showSend" title="Send to department" size="sm">
        <form wire:submit="sendToDepartment" class="lq-form" id="send-form">
            <x-ui.field label="Department" name="sendTo" required>
                <x-ui.select wire:model="sendTo" name="sendTo" placeholder="Choose a department…">
                    @foreach ($departmentOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" wire:click="$set('showSend', false)">Cancel</x-ui.button>
            <x-ui.button type="submit" form="send-form" variant="primary">Send</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal model="showStatus" title="Change status" size="sm">
        <form wire:submit="changeStatus" class="lq-form" id="status-form">
            <x-ui.field label="Status" name="statusTo" required>
                <x-ui.select wire:model="statusTo" name="statusTo">
                    @foreach ($statuses as $status)
                        <option value="{{ $status->getKey() }}">{{ $status->name }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" wire:click="$set('showStatus', false)">Cancel</x-ui.button>
            <x-ui.button type="submit" form="status-form" variant="primary">Save</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @include('sales::partials.payment-sheet')
    @include('sales::partials.invoice-sheet')
    @if ($emails['can'] ?? false)
        @include('gmail::partials.compose-sheet', ['email' => $emails])
    @endif

    <x-ui.modal model="showWon" title="Mark as Won" description="Record the sale. The person becomes a client of this brand and the sale counts towards this month's targets." size="sm">
        <form wire:submit="recordSale" class="lq-form" id="won-form">
            @include('sales::partials.deal-amount', [
                'amountModel' => 'wonAmount',
                'currencyModel' => 'wonCurrency',
                'label' => $paymentsReady ? 'Deal amount' : 'Amount',
                'help' => $paymentsReady ? 'The full price they agreed to, in the currency they paid in. It counts towards the targets.' : null,
            ])
            @if ($paymentsReady)
                <x-ui.field label="Paid now" name="wonPaid" help="Only if they paid part of it up front. Leave it empty when they paid it all; the rest is recorded later with Record payment.">
                    <div class="lq-input-group">
                        <span class="lq-input-prefix" x-text="$wire.wonCurrency || @js($brandCurrency)">{{ $brandCurrency }}</span>
                        <x-ui.input type="number" step="0.01" min="0" wire:model="wonPaid" name="wonPaid" inputmode="decimal" placeholder="All of it" />
                    </div>
                </x-ui.field>
            @endif
            <x-ui.field label="Service or package" name="wonService">
                <x-ui.input wire:model="wonService" name="wonService" placeholder="Publishing package" />
            </x-ui.field>
            <x-ui.field label="Close date" name="wonClosedAt" required>
                <x-ui.input type="date" wire:model="wonClosedAt" name="wonClosedAt" max="{{ now()->toDateString() }}" />
            </x-ui.field>
            @if ($careReady)
                <x-ui.field label="Contract or invoice" name="wonContract" help="Optional. It goes into the client's files; up to {{ $maxMb }} MB.">
                    <input type="file" class="lq-input lq-input-file" wire:model="wonContract" name="wonContract" id="wonContract">
                    <span class="lq-help" wire:loading wire:target="wonContract">Uploading…</span>
                </x-ui.field>
                @if ($teams !== [] && ! $client?->isHandedOver())
                    <x-ui.field label="Hand the client to" name="wonHandTo" help="The Upsell team takes the client from here. You can also do this later from the lead.">
                        <x-ui.select wire:model="wonHandTo" name="wonHandTo" placeholder="Later">
                            @foreach ($teams as $team)
                                <optgroup label="{{ $team['department']->name }}">
                                    <option value="{{ $team['department']->getKey() }}">{{ $team['department']->name }}: {{ $team['department']->assignment_mode === \App\Modules\Core\Enums\AssignmentMode::RoundRobin ? 'the next person in turn' : 'the team decides' }}</option>
                                    @foreach ($team['people'] as $id => $name)
                                        <option value="{{ $team['department']->getKey() }}:{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                @endif
            @endif
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" wire:click="$set('showWon', false)">Cancel</x-ui.button>
            <x-ui.button type="submit" form="won-form" variant="primary" wire:loading.attr="disabled" wire:target="recordSale, wonContract">Record sale</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @if ($can['handOver'])
        <x-ui.modal model="showHandOver" title="Hand over to Upsell" description="Your part is done. The Upsell team takes the client from here: the project, and every sale after this one." size="sm">
            @if ($teams === [])
                <p class="lq-help">There is no Upsell department yet. An Admin or a Manager creates one under Departments and sets what it does to Upsell.</p>
            @else
                <form wire:submit="handOverClient" class="lq-form" id="lead-handover-form">
                    <x-ui.field label="Give the client to" name="handTo" required>
                        <x-ui.select wire:model="handTo" name="handTo" placeholder="Choose a team or a person…">
                            @foreach ($teams as $team)
                                <optgroup label="{{ $team['department']->name }}">
                                    <option value="{{ $team['department']->getKey() }}">{{ $team['department']->name }}: {{ $team['department']->assignment_mode === \App\Modules\Core\Enums\AssignmentMode::RoundRobin ? 'the next person in turn' : 'the team decides' }}</option>
                                    @foreach ($team['people'] as $id => $name)
                                        <option value="{{ $team['department']->getKey() }}:{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                </form>
            @endif
            <x-slot:footer>
                <x-ui.button variant="ghost" wire:click="$set('showHandOver', false)">Cancel</x-ui.button>
                @if ($teams !== [])
                    <x-ui.button type="submit" form="lead-handover-form" variant="primary" wire:loading.attr="disabled" wire:target="handOverClient">Hand over</x-ui.button>
                @endif
            </x-slot:footer>
        </x-ui.modal>
    @endif

    @if ($can['addFile'])
        <x-ui.modal model="showClientFile" title="Add to the client's files" description="The contract, the invoice, anything the Upsell team needs. Up to 10 files, {{ $maxMb }} MB each." size="sm">
            <form wire:submit="saveClientFiles" class="lq-form" id="lead-file-form">
                <x-ui.field label="What are they" name="clientFileCategory">
                    <x-ui.select wire:model="clientFileCategory" name="clientFileCategory">
                        @foreach ($fileCategories as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field label="Files" name="clientUploads">
                    <input type="file" class="lq-input lq-input-file" multiple wire:model="clientUploads" name="clientUploads" id="clientUploads">
                    <span class="lq-help" wire:loading wire:target="clientUploads">Uploading…</span>
                    <x-sales::picked-files :files="$clientUploads" name="clientUploads" />
                </x-ui.field>
            </form>
            <x-slot:footer>
                <x-ui.button variant="ghost" wire:click="$set('showClientFile', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="lead-file-form" variant="primary" wire:loading.attr="disabled" wire:target="saveClientFiles, clientUploads">Add files</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    <x-ui.modal model="showFollowUp" title="Follow up on" size="sm">
        <form wire:submit="scheduleFollowUp" class="lq-form" id="followup-form">
            <x-ui.field label="When" name="followUpAt" required>
                <x-ui.input type="datetime-local" wire:model="followUpAt" name="followUpAt" step="900" />
            </x-ui.field>
            {{-- The client said "5 PM UK time": the time above is read in this zone, and the reminders come at that moment
                 wherever the owner is. Shown once the dialog is open, so the picker starts with this lead's choices. --}}
            @if ($followUpZones !== null)
                <x-ui.field label="In whose time" name="followUpZone">
                    <x-ui.picker model="followUpZone" name="followUpZone" :options="$followUpZones" :pinned="array_column($followUpZones, 'value')" remote placeholder="Search a city or a country…" more="Type a city or a country to see every time zone." />
                    <p class="lq-help" x-data="zoneHint({ own: @js(\App\Modules\Core\Support\ViewerTime::zone()) })" x-text="text"></p>
                </x-ui.field>
            @endif
            <x-ui.field label="What" name="followUpTitle" required>
                <x-ui.input wire:model="followUpTitle" name="followUpTitle" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" wire:click="$set('showFollowUp', false)">Cancel</x-ui.button>
            <x-ui.button type="submit" form="followup-form" variant="primary">Set follow-up</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.confirm :confirm="$confirm" />
</div>
