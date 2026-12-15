<div class="flex flex-col gap-6" wire:poll.60s.visible data-live-refresh>
    <x-ui.page-header title="Dashboard" :subtitle="'Here is the summary for '.$brand->name.'.'">
        <x-slot:actions>
            @can('create', \App\Modules\Leads\Models\Lead::class)
                <x-ui.button variant="primary" icon="heroicon-o-plus" :href="route('brand.leads.create', ['brand' => $brand->slug])">Add lead</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if ($gmail !== null)
        @php
            $gmailBack = '/'.ltrim(parse_url(route('brand.dashboard', ['brand' => $brand->slug]), PHP_URL_PATH) ?: '', '/');
            $gmailConnect = route('mail.google.connect', ['back' => $gmailBack]);
            $gmailNotice = $gmail['notice'];
        @endphp
        @if ($gmailNotice !== null && $gmail['state'] === 'connected')
            <div class="lq-mailcta lq-mailcta-done" role="status">
                <span class="lq-mailcta-icon"><x-heroicon-m-check /></span>
                <div class="lq-mailcta-text">
                    <p class="lq-mailcta-title">Gmail connected</p>
                    <p class="lq-mailcta-desc">{{ $gmailNotice['message'] ?? '' }}</p>
                </div>
            </div>
        @else
            <section class="lq-mailcta" aria-labelledby="lq-mailcta-title"
                x-data="{ hidden: false, key: 'lq_gmail_banner:{{ $user->getKey() }}', init() { const until = Number(localStorage.getItem(this.key) || 0); this.hidden = {{ $gmail['state'] === 'connect' && $gmailNotice === null ? 'true' : 'false' }} && until > Date.now(); }, later() { localStorage.setItem(this.key, String(Date.now() + 3 * 86400000)); this.hidden = true; } }"
                x-show="! hidden" x-cloak>
                <span class="lq-mailcta-icon lq-mailcta-gmail"><x-ui.brand-icon name="gmail" /></span>
                <div class="lq-mailcta-text">
                    @if ($gmail['state'] === 'reconnect')
                        <p id="lq-mailcta-title" class="lq-mailcta-title">Connect your Gmail again</p>
                        <p class="lq-mailcta-desc">Google stopped letting LiquifyCRM send from {{ $gmail['address'] }}. One click puts it back.</p>
                    @else
                        <p id="lq-mailcta-title" class="lq-mailcta-title"><span class="lq-mailcta-new">New</span> Email your leads and clients from your own Gmail</p>
                        <p class="lq-mailcta-desc">Connect your work Gmail once. Every email you send from a lead or client goes out from your address and stays on their record for the whole team.</p>
                    @endif
                    @if ($gmailNotice !== null)
                        <p @class(['lq-mailcta-error', 'lq-mailcta-warn' => ($gmailNotice['type'] ?? '') === 'warning'])>{{ $gmailNotice['message'] ?? '' }}</p>
                    @endif
                </div>
                <div class="lq-mailcta-actions">
                    <a href="{{ $gmailConnect }}" class="lq-btn lq-btn-secondary lq-mailcta-btn">
                        <x-ui.brand-icon name="gmail" /> {{ $gmail['state'] === 'reconnect' ? 'Connect again' : 'Connect Gmail' }}
                    </a>
                    @if ($gmail['state'] === 'connect')
                        <button type="button" class="lq-mailcta-later" x-on:click="later()">Later</button>
                    @endif
                </div>
            </section>
        @endif
    @endif

    @if ($checklist !== null && $checklist['done'] < $checklist['total'])
        @php $nextStep = collect($checklist['steps'])->search(fn (array $step): bool => ! $step['done'] && blank($step['soon'])); @endphp
        <section class="lq-setup" aria-labelledby="lq-setup-title">
            <header class="lq-setup-head">
                <div class="lq-setup-ring" style="--lq-ring: {{ $checklist['percent'] }}" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $checklist['percent'] }}" aria-label="Setup progress">
                    <span class="lq-tabular">{{ $checklist['percent'] }}%</span>
                </div>
                <div class="min-w-0 flex-1">
                    <h2 id="lq-setup-title" class="lq-card-title">Set up {{ $brand->name }}</h2>
                    <p class="lq-card-desc">{{ $checklist['done'] }} of {{ $checklist['total'] }} steps done. Each one ticks itself when it is finished.</p>
                </div>
            </header>

            <ol class="lq-setup-grid">
                @foreach ($checklist['steps'] as $i => $step)
                    <li @class(['lq-setup-step', 'lq-setup-step-done' => $step['done'], 'lq-setup-step-next' => $i === $nextStep, 'lq-step-soon' => filled($step['soon'])])>
                        <span class="lq-step-mark" aria-hidden="true">
                            @if ($step['done'])
                                <x-heroicon-m-check />
                            @else
                                {{ $loop->iteration }}
                            @endif
                        </span>
                        <div class="lq-step-body">
                            <div class="lq-step-title">
                                <span>{{ $step['title'] }}</span>
                                @if ($i === $nextStep)
                                    <span class="lq-pill lq-pill-orange">Next</span>
                                @endif
                                @if ($step['soon'])
                                    <span class="lq-pill">Coming in {{ $step['soon'] }}</span>
                                @endif
                            </div>
                            <p class="lq-step-desc">{{ $step['description'] }}</p>
                        </div>
                        @if ($step['url'])
                            @if ($step['done'])
                                <a href="{{ $step['url'] }}" class="lq-setup-view" wire:navigate aria-label="View: {{ $step['title'] }}"><x-heroicon-m-chevron-right /></a>
                            @else
                                <x-ui.button size="sm" :href="$step['url']">Open</x-ui.button>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    <div class="lq-grid-stats">
        <x-ui.stat label="New leads today" :value="$todayCount" icon="heroicon-o-sparkles" description="Compared with yesterday" :delta="$todayDelta['text'] ?? null" :up="$todayDelta['up'] ?? null" hero />
        <x-ui.stat label="Last 7 days" :value="$weekCount" icon="heroicon-o-calendar" description="Compared with the week before" :delta="$weekDelta['text'] ?? null" :up="$weekDelta['up'] ?? null" />
        @if ($agent)
            <x-ui.stat label="My open leads" :value="$myOpen" icon="heroicon-o-inbox-arrow-down" description="Assigned to you and not closed" :href="route('brand.leads.index', ['brand' => $brand->slug])" link="Open my leads" />
        @else
            <x-ui.stat label="Unassigned" :value="$unassigned" icon="heroicon-o-inbox-arrow-down" description="Waiting in the New / Unassigned queue" :href="route('brand.leads.index', ['brand' => $brand->slug, 'tab' => 'unassigned'])" link="Open the queue" />
        @endif
        <x-ui.stat label="Overdue follow-ups" :value="$overdue" icon="heroicon-o-calendar-days" :description="$overdue > 0 ? 'Past their date and not done' : 'Nothing overdue'" :description-color="$overdue > 0 ? 'danger' : 'success'" :href="route('brand.follow-ups', ['brand' => $brand->slug])" link="See follow-ups" />
    </div>

    <div class="lq-grid-main">
        <div class="flex min-w-0 flex-col gap-6">
            @if (! $agent || $team)
                <x-ui.card :title="$team ? 'Free leads' : 'New / Unassigned'" :description="$team ? 'Oldest first. Take one and it is yours: nobody else can take it then.' : 'Oldest first. Pick a person to assign in one click.'" flush :class="$agent ? '' : 'flex-1'">
                    <x-slot:actions>
                        <x-ui.button size="sm" :href="route('brand.leads.index', ['brand' => $brand->slug, 'tab' => 'unassigned'])">All unassigned</x-ui.button>
                    </x-slot:actions>

                    @if ($queue->isEmpty())
                        <x-ui.empty :title="$team ? 'No free leads right now' : 'The queue is empty'" :description="$team ? 'Every lead of your team has someone on it. A new one shows here the moment it arrives.' : 'Every lead has an owner. New leads land here first.'" icon="heroicon-o-check-circle" />
                    @else
                        <div class="lq-table-wrap">
                            <table class="lq-table">
                                <thead>
                                    <tr>
                                        <th>Lead</th>
                                        <th>Source</th>
                                        <th>Waiting</th>
                                        <th class="lq-table-end">{{ $team ? 'Take' : 'Assign to' }}</th>
                                    </tr>
                                </thead>
                                <tbody class="lq-live">
                                    @foreach ($queue as $lead)
                                        <tr wire:key="queue-{{ $lead->getKey() }}">
                                            <td>
                                                <span class="lq-person">
                                                    <x-ui.avatar :name="$lead->name" size="sm" tone />
                                                    <span class="min-w-0">
                                                        <a href="{{ route('brand.leads.show', ['brand' => $brand->slug, 'lead' => $lead]) }}" class="lq-cell-title" wire:navigate>{{ $lead->name }}</a>
                                                        <span class="lq-cell-sub">{{ $lead->department?->name ?? 'No department yet' }}</span>
                                                    </span>
                                                </span>
                                            </td>
                                            <td><x-ui.lead-source :lead="$lead" /></td>
                                            <td class="lq-num">{{ $lead->created_at?->diffForHumans(short: true, syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</td>
                                            <td class="lq-table-end">
                                                @if ($team)
                                                    <button type="button" class="lq-btn lq-btn-secondary lq-btn-sm" wire:click="takeLead({{ $lead->getKey() }})" wire:loading.attr="disabled" wire:target="takeLead({{ $lead->getKey() }})" title="Take this lead: it becomes yours">
                                                        <x-heroicon-o-hand-raised /> Take
                                                    </button>
                                                @else
                                                    @can('assign', $lead)
                                                        <select class="lq-input lq-input-sm" style="width: 11rem" wire:change="assign({{ $lead->getKey() }}, $event.target.value)">
                                                            <option value="">Choose a person…</option>
                                                            @foreach ($agents as $id => $name)
                                                                <option value="{{ $id }}">{{ $name }}</option>
                                                            @endforeach
                                                        </select>
                                                    @endcan
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-ui.card>
            @endif

            @if ($agent)
                <x-ui.card title="Follow-ups due today" description="Oldest first" flush class="flex-1">
                    @if ($followUps->isEmpty())
                        <x-ui.empty title="Nothing due today" description="Set a follow-up on a lead and it shows up here on the day." icon="heroicon-o-check-circle" />
                    @else
                        <ul class="flex flex-col">
                            @foreach ($followUps as $task)
                                <li class="flex items-center gap-3 px-6 py-3" style="border-top: 1px solid var(--lq-hairline)">
                                    <div class="min-w-0 flex-1">
                                        <a href="{{ $task->lead ? route('brand.leads.show', ['brand' => $brand->slug, 'lead' => $task->lead]) : '#' }}" class="lq-cell-title" wire:navigate>{{ $task->lead?->name ?? 'Task' }}</a>
                                        <span class="lq-cell-sub">{{ $task->title }} · {{ \App\Modules\Core\Support\ViewerTime::local($task->due_at)->format('H:i') }}</span>
                                    </div>
                                    @if ($task->isOverdue())
                                        <x-ui.badge color="danger">Overdue</x-ui.badge>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>
            @endif
        </div>

        <x-ui.card title="Conversion" :description="$conversion !== null ? $won.' won of '.$total.' leads' : 'No leads yet'">
            <div class="flex items-baseline gap-2">
                <span class="lq-stat-value">{{ $conversion !== null ? $conversion.'%' : '—' }}</span>
                <span class="lq-muted text-sm">of leads marked Won</span>
            </div>
            @if ($chartStatus['values'] !== [] && array_sum($chartStatus['values']) > 0)
                <div class="lq-chart mt-4" style="height: 11rem" wire:ignore wire:key="status-{{ md5(json_encode($chartStatus)) }}" x-data="chart({
                    type: 'bar',
                    data: { labels: @js($chartStatus['labels']), datasets: [{ data: @js($chartStatus['values']), backgroundColor: @js($chartStatus['colors']), borderRadius: 6, maxBarThickness: 28 }] },
                    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } }, y: { grid: { display: false } } } }
                })">
                    <canvas x-ref="canvas"></canvas>
                </div>
            @endif
        </x-ui.card>
    </div>

    <div class="lq-grid-main">
        <x-ui.card title="Leads per day" description="Last 30 days">
            <div class="lq-chart" wire:ignore x-data="chart({
                type: 'line',
                data: { labels: @js($chartDays['labels']), datasets: [{ label: 'Leads', data: @js($chartDays['values']), borderColor: '#ff6b2c', backgroundColor: 'rgba(255, 107, 44, 0.12)', fill: true, tension: 0.35, pointRadius: 2, borderWidth: 2 }] },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } } } }
            })">
                <canvas x-ref="canvas"></canvas>
            </div>
        </x-ui.card>

        <x-ui.card title="By source" description="Last 30 days">
            @if ($chartSource['values'] === [])
                <p class="lq-help">No leads in the last 30 days.</p>
            @else
                <div class="lq-chart" wire:ignore x-data="chart({
                    type: 'doughnut',
                    data: { labels: @js($chartSource['labels']), datasets: [{ data: @js($chartSource['values']), backgroundColor: ['#ff6b2c', '#0369a1', '#6d28d9', '#15803d', '#a16207', '#57534e'], borderWidth: 0 }] },
                    options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { position: 'bottom' } } }
                })">
                    <canvas x-ref="canvas"></canvas>
                </div>
            @endif
        </x-ui.card>
    </div>

    {{-- Why leads were lost: what people chose on the lead, or what the assistant read in its notes and chat. --}}
    @if ($lostWhy !== null)
        <x-ui.card title="Why leads were lost" description="Last 30 days. Chosen on each lost lead, or read by AI from its notes and chat.">
            <ul class="lq-why">
                @foreach ($lostWhy as $row)
                    <li class="lq-why-row">
                        <span class="lq-why-label">{{ $row['label'] }}</span>
                        <span class="lq-why-bar"><span style="width: {{ max(2, $row['share']) }}%"></span></span>
                        <span class="lq-why-count">{{ $row['count'] }} <small>{{ $row['share'] }}%</small></span>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    {{-- The audit trail: Admins only. --}}
    @if ($activity !== null)
    <x-ui.card title="Recent activity" description="Latest entries in this brand's audit trail" flush>
        @if ($activity->isEmpty())
            <p class="lq-help px-6 py-6">Nothing logged yet.</p>
        @else
            <ul class="flex flex-col">
                @foreach ($activity as $entry)
                    <li class="flex items-start gap-3 px-6 py-3" style="border-top: 1px solid var(--lq-hairline)">
                        <x-ui.avatar :name="$entry->causer?->name ?? 'System'" size="sm" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm">{{ $entry->description }}</div>
                            <div class="text-xs lq-muted">{{ $entry->causer?->name ?? 'System' }} · {{ $entry->created_at?->diffForHumans() }}</div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
    @endif

    <x-ui.confirm :confirm="$confirm ?? null" />
</div>
