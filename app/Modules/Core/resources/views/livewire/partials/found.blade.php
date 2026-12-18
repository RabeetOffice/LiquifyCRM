{{-- One Ctrl K result: a mark (a person's initials or photo, a brand's tile, or the screen's icon), the name and one
     line under it, and on the right the lead's stage or the person's role and the brand it belongs to. --}}
<a href="{{ $item['url'] }}" class="lq-found" data-result wire:navigate x-on:click="open = false" x-on:mouseenter="light(items().indexOf($el))">
    @if (isset($item['avatar']))
        <x-ui.avatar :name="$item['avatar']['name']" :src="$item['avatar']['src'] ?? null" :color="$item['avatar']['color'] ?? null" :tile="$item['avatar']['tile'] ?? null" :brand="$item['avatar']['brand'] ?? false" size="sm" :tone="! ($item['avatar']['brand'] ?? false)" />
    @else
        <span class="lq-found-icon">@svg($item['icon'])</span>
    @endif
    <span class="lq-found-text">
        <span class="lq-found-label">{{ $item['label'] }}</span>
        @if ($item['detail'])
            <span class="lq-found-detail">{{ $item['detail'] }}</span>
        @endif
    </span>
    @if (! empty($item['tag']))
        <span class="lq-found-tag" @if ($item['tag']['color']) style="--tag: {{ $item['tag']['color'] }}" @endif>{{ $item['tag']['text'] }}</span>
    @endif
    @if (! empty($item['brand']))
        <span class="lq-found-brand" title="{{ $item['brand']['name'] }}">
            <x-ui.avatar :name="$item['brand']['name']" :src="$item['brand']['src']" :color="$item['brand']['color']" :tile="$item['brand']['tile']" size="xs" brand />
        </span>
    @endif
    <x-heroicon-m-arrow-turn-down-left class="lq-found-enter" />
</a>
