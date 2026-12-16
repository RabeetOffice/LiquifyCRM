<div class="flex flex-col gap-6" data-live-refresh="chat">
    <x-ui.page-header title="Emails" subtitle="Every email with your leads and clients, from your own Gmail and the leads you work. The unread ones are first." />

    @if ($account === null)
        <div class="lq-mail-connect">
            <x-ui.brand-icon name="gmail" class="lq-mail-connect-mark" />
            <div class="min-w-0 flex-1">
                <p class="lq-mail-connect-title">Connect your Gmail to see your emails here</p>
                <p class="lq-help">Once connected, emails from your leads and clients come in by themselves within a minute.</p>
            </div>
            <x-ui.button variant="primary" :href="route('mail.google.connect', ['back' => '/b/'.$brand->slug.'/emails'])" :navigate="false">Connect Gmail</x-ui.button>
        </div>
    @elseif ($reconnect || $needsRead)
        <div class="lq-mail-connect">
            <x-ui.brand-icon name="gmail" class="lq-mail-connect-mark" />
            <div class="min-w-0 flex-1">
                <p class="lq-mail-connect-title">{{ $reconnect ? 'Connect your Gmail again' : 'Connect your Gmail again to receive emails' }}</p>
                <p class="lq-help">{{ $reconnect ? 'Google no longer accepts LiquifyCRM for '.$account->address.'.' : 'It was connected before LiquifyCRM could read new email. One click gives it the permission.' }}</p>
            </div>
            <x-ui.button variant="primary" :href="route('mail.google.connect', ['back' => '/b/'.$brand->slug.'/emails'])" :navigate="false">Connect again</x-ui.button>
        </div>
    @endif

    <x-ui.card flush>
        <div class="lq-viewbar">
            <div class="lq-views" role="tablist" aria-label="Which emails">
                <button type="button" @class(['lq-view', 'lq-view-active' => $shownView === 'all']) wire:click="$set('view', 'all')" role="tab"><x-heroicon-o-inbox-stack /> All</button>
                <button type="button" @class(['lq-view', 'lq-view-active' => $shownView === 'unread']) wire:click="$set('view', 'unread')" role="tab"><x-heroicon-o-envelope /> Unread @if ($unread > 0)<span class="lq-view-count">{{ $unread }}</span>@endif</button>
                <button type="button" @class(['lq-view', 'lq-view-active' => $shownView === 'mine']) wire:click="$set('view', 'mine')" role="tab"><x-heroicon-o-user /> My mailbox</button>
            </div>
            <label class="lq-search">
                <x-heroicon-o-magnifying-glass />
                <input type="search" placeholder="Search a name or subject" wire:model.live.debounce.400ms="search" aria-label="Search emails">
            </label>
        </div>

        @if ($threads->isEmpty())
            <x-ui.empty icon="heroicon-o-envelope" :title="$shownView === 'unread' ? 'Nothing unread' : 'No emails yet'" description="Emails you send from a lead or client, and their answers, show here." />
        @else
            <ul class="lq-mailbox">
                @foreach ($threads as $thread)
                    @php
                        $last = $thread->messages->first();
                        $who = $thread->lead?->name ?? $thread->client?->name ?? '(gone)';
                        $url = $link($thread);
                        $isUnread = (bool) ($thread->getAttribute('unread') ?? false) && (int) $thread->user_id === (int) auth()->id();
                    @endphp
                    <li wire:key="mailbox-{{ $thread->getKey() }}">
                        <a @if ($url) href="{{ $url }}" wire:navigate @endif @class(['lq-mailbox-row', 'lq-mailbox-unread' => $isUnread])>
                            <span class="lq-mailbox-dot" aria-hidden="true"></span>
                            <x-ui.avatar :name="$who" tone />
                            <span class="min-w-0 flex-1">
                                <span class="lq-mailbox-top">
                                    <span class="lq-mailbox-who">{{ $who }}</span>
                                    @if ($thread->client && ! $thread->lead)
                                        <x-ui.badge color="success">Client</x-ui.badge>
                                    @endif
                                    @if ($last)
                                        <span @class(['lq-mailbox-dir', 'lq-mailbox-dir-in' => ! $last->isOutgoing()])>{{ $last->isOutgoing() ? 'You wrote' : 'They wrote' }}</span>
                                    @endif
                                </span>
                                <span class="lq-mailbox-subject">{{ $thread->subject ?: '(no subject)' }}</span>
                                @if ($last?->getAttribute('snippet'))
                                    <span class="lq-mailbox-snippet">{{ $last->getAttribute('snippet') }}</span>
                                @endif
                            </span>
                            <span class="lq-mailbox-side">
                                @if ($thread->last_message_at)
                                    <time class="lq-tabular" datetime="{{ $thread->last_message_at->toIso8601String() }}">{{ \App\Modules\Leads\Support\ReachOut::ago($thread->last_message_at) }}</time>
                                @endif
                                @if ((int) $thread->user_id !== (int) auth()->id())
                                    <span class="lq-muted">{{ $thread->user?->name ?? $thread->mailbox }}</span>
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="px-6 py-4">{{ $threads->links() }}</div>
        @endif
    </x-ui.card>
</div>
