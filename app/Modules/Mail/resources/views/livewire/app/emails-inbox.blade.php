@php
    use App\Modules\Core\Support\ViewerTime;
    use App\Modules\Mail\Support\GmailMessage;

    $me = (int) auth()->id();
    // Gmail's own way of showing a time: today the hour, this year the day, else the date.
    $when = function ($at): string {
        if ($at === null) {
            return '';
        }

        $local = ViewerTime::local($at);
        $now = ViewerTime::now();

        return match (true) {
            $local->isSameDay($now) => $local->format('H:i'),
            $local->isSameYear($now) => $local->format('j M'),
            default => $local->format('j/n/y'),
        };
    };
@endphp
<div @class(['lq-wide flex flex-col gap-4', 'lq-inbox-reading' => $open !== null]) data-live-refresh="chat">
    <x-ui.page-header title="Emails" subtitle="Your emails with leads and clients, like Gmail: bold ones are new, the arrow says who wrote last.">
        @if ($account !== null && ! $reconnect)
            <x-slot:actions>
                <x-ui.button variant="primary" icon="heroicon-o-pencil-square" wire:click="openCompose">Compose</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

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

    <div class="lq-inbox">
        {{-- The list, like Gmail's --}}
        <section class="lq-inbox-list" aria-label="Conversations">
            <div class="lq-inbox-tools">
                <label class="lq-search lq-inbox-search">
                    <x-heroicon-o-magnifying-glass />
                    <input type="search" placeholder="Search a name or subject" wire:model.live.debounce.400ms="search" aria-label="Search emails">
                </label>
                <div class="lq-inbox-views" role="tablist" aria-label="Which emails">
                    @foreach (['all' => 'All', 'unread' => 'Unread', 'in' => 'They wrote last', 'out' => 'You wrote last', 'mine' => 'My mailbox'] as $key => $label)
                        <button type="button" role="tab" @class(['lq-inbox-view', 'lq-inbox-view-on' => $shownView === $key]) wire:click="$set('view', '{{ $key }}')">
                            {{ $label }}@if ($key === 'unread' && $unread > 0) <span class="lq-inbox-count">{{ $unread }}</span>@endif
                        </button>
                    @endforeach
                </div>
            </div>

            @if ($threads->isEmpty())
                <x-ui.empty icon="heroicon-o-envelope" :title="$shownView === 'unread' ? 'Nothing unread' : 'No emails here'" description="Emails you send from a lead or client, and their answers, show here." />
            @else
                <ul class="lq-inbox-rows">
                    @foreach ($threads as $row)
                        @php
                            $last = $row->messages->first();
                            $who = $row->lead?->name ?? $row->client?->name ?? '(gone)';
                            $fresh = (bool) ($row->getAttribute('unread') ?? false) && (int) $row->user_id === $me;
                            $theirs = $last !== null && ! $last->isOutgoing();
                        @endphp
                        <li wire:key="inbox-row-{{ $row->getKey() }}">
                            <button type="button" wire:click="openThread({{ $row->getKey() }})"
                                @class(['lq-inbox-row', 'lq-inbox-row-new' => $fresh, 'lq-inbox-row-open' => $open?->getKey() === $row->getKey()])>
                                <span @class(['lq-inbox-dir', 'lq-inbox-dir-in' => $theirs]) title="{{ $theirs ? 'They wrote last' : 'You wrote last' }}">
                                    @if ($theirs)<x-heroicon-m-arrow-down-left />@else<x-heroicon-m-arrow-up-right />@endif
                                </span>
                                <span class="lq-inbox-who">
                                    {{ $theirs ? $who : 'To: '.$who }}
                                    @if ($row->messages_count > 1)<span class="lq-inbox-n">{{ $row->messages_count }}</span>@endif
                                    <span @class(['lq-inbox-said', 'lq-inbox-said-in' => $theirs])>{{ $theirs ? 'They wrote' : 'You wrote' }}</span>
                                </span>
                                <span class="lq-inbox-line">
                                    <span class="lq-inbox-subject">{{ $row->subject ?: '(no subject)' }}</span>
                                    @if ($last?->getAttribute('snippet'))
                                        <span class="lq-inbox-snippet"> – {{ $last->getAttribute('snippet') }}</span>
                                    @endif
                                </span>
                                <span class="lq-inbox-when">
                                    @if ($row->client && ! $row->lead)<span class="lq-inbox-tag">Client</span>@endif
                                    @if ((int) $row->user_id !== $me)<span class="lq-inbox-tag" title="In {{ $row->user?->name ?? $row->mailbox }}'s mailbox">{{ \Illuminate\Support\Str::of($row->user?->name ?? $row->mailbox)->before(' ') }}</span>@endif
                                    <time datetime="{{ $row->last_message_at?->toIso8601String() }}">{{ $when($row->last_message_at) }}</time>
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
                <div class="lq-inbox-pages">{{ $threads->links() }}</div>
            @endif
        </section>

        {{-- The open conversation, as a chat --}}
        <section class="lq-inbox-pane" aria-label="The open conversation">
            @if ($open === null)
                <div class="lq-inbox-pick">
                    <span class="lq-inbox-pick-icon"><x-heroicon-o-envelope-open /></span>
                    <p class="lq-inbox-pick-title">Pick a conversation</p>
                    <p class="lq-help">Their emails show on the left, yours on the right, like a chat.</p>
                </div>
            @else
                <header class="lq-convo-head">
                    <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon lq-convo-back" wire:click="closeThread" title="Back to the list" aria-label="Back to the list"><x-heroicon-o-arrow-left /></button>
                    <x-ui.avatar :name="$about?->name ?? '?'" tone />
                    <div class="min-w-0 flex-1">
                        <h2 class="lq-convo-subject">{{ $open->subject ?: '(no subject)' }}</h2>
                        <p class="lq-convo-meta">
                            {{ $about?->name ?? '(gone)' }}
                            · {{ (int) $open->user_id === $me ? 'your mailbox' : ($open->user?->name ?? $open->mailbox)."'s mailbox" }}
                        </p>
                    </div>
                    @if ($canOpenRecord && $recordUrl)
                        <x-ui.button size="sm" variant="ghost" :href="$recordUrl" icon="heroicon-o-arrow-top-right-on-square">Open {{ $about instanceof \App\Modules\Leads\Models\Lead ? 'lead' : 'client' }}</x-ui.button>
                    @endif
                    @if ((int) $open->user_id === $me)
                        <a href="{{ $open->gmailUrl() }}" target="_blank" rel="noopener noreferrer" class="lq-btn lq-btn-ghost lq-btn-sm"><x-ui.brand-icon name="gmail" /> Gmail</a>
                    @endif
                </header>

                <ol class="lq-convo" x-data x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)">
                    @php $day = null; @endphp
                    @foreach ($open->messages as $message)
                        @php
                            $mine = $message->isOutgoing();
                            $words = (string) $message->body_text;
                            $new = GmailMessage::withoutQuote($words);
                            $quoted = $new !== trim($words);
                            $thisDay = $message->sent_at ? ViewerTime::local($message->sent_at)->format('Y-m-d') : null;
                        @endphp
                        @if ($thisDay !== null && $thisDay !== $day)
                            @php $day = $thisDay; $date = \Carbon\CarbonImmutable::parse($thisDay); @endphp
                            <li class="lq-convo-day"><span>{{ $date->isToday() ? 'Today' : ($date->isYesterday() ? 'Yesterday' : $date->format('l, j M Y')) }}</span></li>
                        @endif
                        <li @class(['lq-bubble-row', 'lq-bubble-row-mine' => $mine]) wire:key="convo-{{ $message->getKey() }}" x-data="{ quote: false, formatted: false }">
                            @unless ($mine)
                                <x-ui.avatar :name="$about?->name ?? $message->from_address" size="sm" tone />
                            @endunless
                            <div @class(['lq-bubble', 'lq-bubble-mine' => $mine, 'lq-bubble-theirs' => ! $mine])>
                                <div class="lq-bubble-head">
                                    <strong>{{ $mine ? 'You'.($message->sender && $message->sender->getKey() !== $me ? ' ('.$message->sender->name.')' : '') : ($about?->name ?? $message->from_address) }}</strong>
                                    @if ($message->sent_at)
                                        <time title="{{ ViewerTime::local($message->sent_at)->format('j M Y, H:i') }}">{{ ViewerTime::local($message->sent_at)->format('H:i') }}</time>
                                    @endif
                                </div>
                                @if ($message->subject && $message->subject !== $open->subject && ! str_ends_with((string) $message->subject, (string) $open->subject))
                                    <p class="lq-bubble-subject">{{ $message->subject }}</p>
                                @endif
                                <div x-show="! formatted">
                                    <p class="lq-bubble-body" x-show="! quote">{{ $quoted ? $new : $words }}</p>
                                    @if ($quoted)
                                        <p class="lq-bubble-body" x-show="quote" x-cloak>{{ $words }}</p>
                                    @endif
                                </div>
                                @if ($message->body_html)
                                    <template x-if="formatted">
                                        <iframe class="lq-mail-frame" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" title="The email as it was laid out"
                                            srcdoc="{{ '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'"><base target="_blank"><style>body{font:14px/1.55 system-ui,sans-serif;color:#1f2328;margin:12px;word-wrap:break-word}a{color:#c2410c}table{max-width:100%}blockquote{margin:0 0 0 8px;padding-left:10px;border-left:3px solid #ddd;color:#555}</style>'.$message->body_html }}"></iframe>
                                    </template>
                                @endif
                                @if ($message->attachments)
                                    <ul class="lq-mail-files">
                                        @foreach ($message->attachments as $index => $file)
                                            <li>
                                                <x-heroicon-o-paper-clip />
                                                @if (! empty($file['id']))
                                                    <a href="{{ route('brand.emails.file', ['brand' => $brand->slug, 'message' => $message->getKey(), 'index' => $index]) }}">{{ $file['name'] }}</a>
                                                @else
                                                    {{ $file['name'] }}
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if ($quoted || $message->body_html)
                                    <div class="lq-bubble-tools">
                                        @if ($quoted)
                                            <button type="button" x-on:click="quote = ! quote; formatted = false" x-text="quote ? 'Hide earlier emails' : 'Show earlier emails'"></button>
                                        @endif
                                        @if ($message->body_html)
                                            <button type="button" x-on:click="formatted = ! formatted" x-text="formatted ? 'Plain text' : 'As it was laid out'"></button>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>

                {{-- Reply, under the conversation --}}
                @if ($canReply && $email !== null && $email['from'] !== null && ! $email['reconnect'])
                    @if ($emailReplyTo === $open->getKey())
                        <form wire:submit="sendEmail" class="lq-convo-reply" x-data="draft({ property: 'emailBody', key: @js($email['draftKey']) })">
                            <div class="lq-convo-reply-top">
                                <span class="lq-help">To {{ $email['name'] }} &lt;{{ $email['to'] }}&gt; · from {{ $email['from'] }}</span>
                                <div class="flex items-center gap-2">
                                    @if ($email['extras']['templates'] !== [])
                                        <select class="lq-input lq-input-sm" style="width: 11rem" aria-label="Start from a template" x-on:change="if ($event.target.value) { $wire.useTemplate(Number($event.target.value)); $event.target.value = '' }">
                                            <option value="">Template…</option>
                                            @foreach ($email['extras']['templates'] as $template)
                                                <option value="{{ $template['id'] }}">{{ $template['name'] }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                    @if (\App\Modules\Core\Support\Ai\Ai::enabled())
                                        <button type="button" class="lq-btn lq-btn-secondary lq-btn-sm lq-csum-ai-btn" wire:click="draftEmail" wire:loading.attr="disabled" wire:target="draftEmail">
                                            <x-heroicon-m-sparkles wire:loading.remove wire:target="draftEmail" />
                                            <span class="lq-csum-spin" wire:loading wire:target="draftEmail" aria-hidden="true"></span>
                                            <span wire:loading.remove wire:target="draftEmail">Write with AI</span>
                                            <span wire:loading wire:target="draftEmail">Writing…</span>
                                        </button>
                                    @endif
                                </div>
                            </div>
                            <textarea class="lq-input lq-convo-reply-box" rows="5" wire:model="emailBody" name="emailBody" data-draft placeholder="Write your reply…" aria-label="Your reply"
                                x-init="$nextTick(() => $el.focus())"
                                x-on:keydown.ctrl.enter.prevent="$el.form.requestSubmit()" x-on:keydown.meta.enter.prevent="$el.form.requestSubmit()"></textarea>
                            @error('emailBody')<p class="lq-error">{{ $message }}</p>@enderror
                            @error('emailSubject')<p class="lq-error">{{ $message }}</p>@enderror
                            @error('emailFiles')<p class="lq-error">{{ $message }}</p>@enderror
                            <div class="lq-convo-reply-foot">
                                <label class="lq-btn lq-btn-ghost lq-btn-sm lq-convo-attach" title="Attach files">
                                    <x-heroicon-o-paper-clip /> Attach
                                    <input type="file" multiple wire:model="emailFiles" class="sr-only">
                                </label>
                                <span class="lq-help" wire:loading wire:target="emailFiles">Uploading…</span>
                                <x-sales::picked-files :files="$emailFiles" name="emailFiles" />
                                <span class="flex-1"></span>
                                <button type="button" class="lq-btn lq-btn-ghost lq-btn-sm" wire:click="cancelReply">Cancel</button>
                                <x-ui.button type="submit" size="sm" variant="primary" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled" wire:target="sendEmail,emailFiles">
                                    <span wire:loading.remove wire:target="sendEmail">Send</span><span wire:loading wire:target="sendEmail">Sending…</span>
                                </x-ui.button>
                            </div>
                        </form>
                    @else
                        <div class="lq-convo-reply lq-convo-reply-closed">
                            <button type="button" class="lq-convo-reply-start" wire:click="startReply">
                                <x-heroicon-o-arrow-uturn-left /> Reply to {{ $email['name'] }}…
                            </button>
                        </div>
                    @endif
                @elseif ((int) $open->user_id !== $me)
                    <p class="lq-convo-note">This conversation is in {{ $open->user?->name ?? 'a colleague' }}'s mailbox: only they can answer it in place.</p>
                @endif
            @endif
        </section>
    </div>

    {{-- Compose: who to write to, from the CRM --}}
    <x-ui.modal model="showPicker" title="New email" description="Pick a lead or client: their address comes from LiquifyCRM." size="md">
        <label class="lq-search lq-pick-search">
            <x-heroicon-o-magnifying-glass />
            <input type="search" placeholder="Search by name, or type their whole email address" wire:model.live.debounce.300ms="pickSearch" aria-label="Search leads and clients" x-init="$nextTick(() => $el.focus())">
        </label>
        @if ($recipients === [])
            <p class="lq-help mt-3">Nobody found with an email address. Search another name.</p>
        @else
            <ul class="lq-pick-list">
                @foreach ($recipients as $person)
                    <li wire:key="pick-{{ $person['type'] }}-{{ $person['id'] }}">
                        @if ($person['can'])
                            <button type="button" class="lq-pick-row" wire:click="pickRecipient('{{ $person['type'] }}', {{ $person['id'] }})">
                                <x-ui.avatar :name="$person['name']" size="sm" tone />
                                <span class="min-w-0 flex-1">
                                    <span class="lq-pick-name">{{ $person['name'] }}</span>
                                    <span class="lq-pick-sub">{{ $person['sub'] }}</span>
                                </span>
                                <x-heroicon-o-pencil-square class="lq-pick-go" />
                            </button>
                        @else
                            <span class="lq-pick-row lq-pick-row-off" title="Open their contact on the lead first (Reveal), then you can email them">
                                <x-ui.avatar :name="$person['name']" size="sm" tone />
                                <span class="min-w-0 flex-1">
                                    <span class="lq-pick-name">{{ $person['name'] }}</span>
                                    <span class="lq-pick-sub">{{ $person['sub'] }} · reveal their contact on the lead first</span>
                                </span>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.modal>

    @if ($composing !== null)
        @include('gmail::partials.compose-sheet', ['email' => $composing])
    @endif
</div>
