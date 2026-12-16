{{-- The client at a glance: the AI summary, the journey with its days, the money and what the team did.
     Expects $client, $journey (ClientJourney::of), $currency, $aiOn, $aiSummary, $aiError, $paymentsReady. --}}
@php
    use App\Modules\Core\Support\ViewerTime;
    use App\Modules\Sales\Support\Money;

    $money = $journey['money'];
    $counts = $journey['counts'];
    $tiles = [
        ['icon' => 'heroicon-o-envelope', 'label' => 'Emails sent', 'value' => $counts['emails'], 'sub' => null],
        ['icon' => 'heroicon-o-chat-bubble-left-right', 'label' => 'Chat messages', 'value' => $counts['messagesIn'] + $counts['messagesOut'], 'sub' => $counts['messagesIn'].' from them · '.$counts['messagesOut'].' from us'],
        ['icon' => 'heroicon-o-phone', 'label' => 'Voice calls', 'value' => $counts['calls'], 'sub' => 'From the website chat'],
        ['icon' => 'heroicon-o-calendar-days', 'label' => 'Follow-ups', 'value' => $counts['followUpsDone'], 'sub' => $counts['followUpsOpen'] > 0 ? $counts['followUpsOpen'].' still open' : 'None open'],
        ['icon' => 'heroicon-o-pencil-square', 'label' => 'Notes', 'value' => $counts['notes'], 'sub' => null],
        ['icon' => 'heroicon-o-arrow-path', 'label' => 'Stage moves', 'value' => $counts['moves'], 'sub' => null],
    ];
@endphp
<section class="lq-csum" aria-labelledby="lq-csum-title">
    <header class="lq-csum-head">
        <div class="min-w-0">
            <h2 id="lq-csum-title" class="lq-card-title">Summary</h2>
            <p class="lq-card-desc">Everything about {{ $client->name }} at a glance: where they came from, each step, the money and what the team did.</p>
        </div>
        @if ($aiOn)
            <button type="button" class="lq-btn lq-btn-secondary lq-csum-ai-btn" wire:click="summarise" wire:loading.attr="disabled" wire:target="summarise">
                <x-heroicon-m-sparkles wire:loading.remove wire:target="summarise" />
                <span class="lq-csum-spin" wire:loading wire:target="summarise" aria-hidden="true"></span>
                <span wire:loading.remove wire:target="summarise">{{ $aiSummary !== null ? 'Write it again' : 'Summarise with AI' }}</span>
                <span wire:loading wire:target="summarise">Reading the story…</span>
            </button>
        @endif
    </header>

    @if ($aiSummary !== null || $aiError !== null)
        <div @class(['lq-csum-ai', 'lq-csum-ai-error' => $aiSummary === null]) role="status" wire:key="client-ai-summary">
            <span class="lq-csum-ai-mark"><x-heroicon-m-sparkles /></span>
            <div class="min-w-0 flex-1">
                @if ($aiSummary !== null)
                    @if ($aiSummary['intro'] !== '')
                        <p class="lq-csum-ai-intro">{{ $aiSummary['intro'] }}</p>
                    @endif
                    @if ($aiSummary['points'] !== [])
                        <ul class="lq-csum-ai-points">
                            @foreach ($aiSummary['points'] as $point)
                                <li>{{ $point }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <small>Written by AI from what you can see on this client. It never sees money or contact details: those are below. Check anything important.</small>
                @else
                    <p>{{ $aiError }}</p>
                @endif
            </div>
            <button type="button" class="lq-ai-card-x" wire:click="closeSummary" title="Close" aria-label="Close the summary">&times;</button>
        </div>
    @endif

    <ol class="lq-journey">
        @foreach ($journey['steps'] as $step)
            <li @class(['lq-journey-step', 'lq-journey-done' => $step['done'], 'lq-journey-now' => $step['key'] === 'now'])>
                <span class="lq-journey-dot" aria-hidden="true">
                    @if ($step['done'])
                        <x-heroicon-m-check />
                    @endif
                </span>
                <span class="lq-journey-label">{{ $step['label'] }}</span>
                <span class="lq-journey-date lq-tabular">{{ $step['at'] !== null ? ViewerTime::local($step['at'])->format('j M Y') : ($step['key'] === 'now' ? ViewerTime::now()->format('j M Y') : '—') }}</span>
                <span class="lq-journey-detail">{{ $step['detail'] }}</span>
            </li>
        @endforeach
    </ol>

    <div class="lq-csum-grid">
        <div class="lq-csum-money">
            <div class="lq-csum-money-row">
                <div>
                    <span class="lq-csum-k">Deals</span>
                    <span class="lq-csum-v lq-tabular">{{ Money::format($money['deals'], $currency) }}</span>
                </div>
                <div>
                    <span class="lq-csum-k">Paid</span>
                    <span class="lq-csum-v lq-csum-v-paid lq-tabular">{{ Money::format($money['paid'], $currency) }}</span>
                </div>
                <div>
                    <span class="lq-csum-k">Still to pay</span>
                    <span @class(['lq-csum-v', 'lq-tabular', 'lq-csum-v-due' => $money['due'] > 0])>{{ Money::format($money['due'], $currency) }}</span>
                </div>
            </div>
            <div class="lq-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $money['percent'] }}" aria-label="Paid so far">
                <div class="lq-progress-bar" style="width: {{ $money['percent'] }}%"></div>
            </div>
            <p class="lq-csum-money-note">
                {{ $money['percent'] }}% paid
                @if ($paymentsReady && $money['payments'] > 0)
                    · {{ $money['payments'] }} {{ $money['payments'] === 1 ? 'payment' : 'payments' }}, the last on {{ ViewerTime::local($money['lastPaid'])->format('j M Y') }}
                @endif
            </p>
        </div>

        <ul class="lq-csum-tiles">
            @foreach ($tiles as $tile)
                <li class="lq-csum-tile">
                    <span class="lq-csum-tile-icon">@svg($tile['icon'])</span>
                    <span class="min-w-0">
                        <span class="lq-csum-tile-value lq-tabular">{{ $tile['value'] }}</span>
                        <span class="lq-csum-tile-label">{{ $tile['label'] }}</span>
                        @if ($tile['sub'])
                            <span class="lq-csum-tile-sub">{{ $tile['sub'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
