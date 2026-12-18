{{-- One Pipeline card. The board prints it through SlimHtml (one sprite for the icons, no indentation, no block
     markers), so keep it plain markup: it is drawn up to a few hundred times. --}}
<a
    href="{{ route('brand.leads.show', ['brand' => $brand->slug, 'lead' => $lead]) }}"
    class="lq-kcard"
    draggable="false"
    @if (isset($movable[$lead->getKey()]))
        x-on:pointerdown="press($event, {{ $lead->getKey() }})"
    @else
        data-still
    @endif
    onclick="if (! (event.ctrlKey || event.metaKey || event.shiftKey)) event.preventDefault()"
    x-on:click="if (! $event.ctrlKey && ! $event.metaKey && ! $event.shiftKey) { $dispatch('lq-open-lead', { id: {{ $lead->getKey() }}, name: @js($lead->name) }) }"
    wire:key="card-{{ $lead->getKey() }}"
>
    <div class="lq-kcard-top">
        <x-ui.avatar :name="$lead->name" size="sm" tone />
        <span class="lq-kcard-title">{{ $lead->name }}</span>
        @include('leads::partials.heat', ['lead' => $lead])
        @if (in_array($lead->getKey(), $quiet, true))
            <span class="lq-quiet-dot" title="No activity since {{ $lead->last_activity_at?->format('j M') }}"></span>
        @endif
    </div>
    @if ($alias = \App\Modules\Leads\Support\ProfileNames::shown($lead))
        <div class="lq-kcard-note lq-cell-alias" title="On {{ $alias['where'] }}"><x-ui.brand-icon :name="$alias['icon']" /> {{ $alias['name'] }}</div>
    @endif
    @if (filled($lead->fields['service'] ?? null))
        <div class="lq-kcard-note">{{ $lead->fields['service'] }}</div>
    @endif
    <div class="lq-kcard-meta">
        <x-ui.lead-source :lead="$lead" />
        @if ($lead->next_follow_up_at)
            <x-ui.due :at="$lead->next_follow_up_at" :time="false" />
        @endif
    </div>
    <div class="lq-kcard-foot">
        @if ($lead->assignee)
            <span class="lq-person"><x-ui.avatar :name="$lead->assignee->name" :src="$lead->assignee->avatarUrl()" size="xs" /> {{ str($lead->assignee->name)->before(' ') }}</span>
        @else
            <span class="lq-unassigned">Unassigned</span>
        @endif
        <span class="lq-kcard-age" title="Last activity {{ $lead->last_activity_at?->format('j M Y, H:i') }}">{{ $lead->last_activity_at?->diffForHumans(short: true, syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</span>
    </div>
</a>
