{{-- `sending` holds what was just typed: its bubble shows the moment Send is clicked, and gives way to the real one.
     `bytes` counts the reply as Instagram does (an emoji is four), against `limit` (0: no count shown). --}}
<div class="lq-thread" wire:poll.30s.visible data-live-refresh="chat" x-data="{ sending: [], busy: false, file: '', bytes: 0, limit: {{ $conversation->isInstagram() ? \App\Modules\Meta\Models\Conversation::INSTAGRAM_MAX_BYTES : 0 }}, lastTyped: 0, ping(url, empty) { if (! url) return; if (empty) { if (! this.lastTyped) return; this.lastTyped = 0; } else { if (Date.now() - this.lastTyped < 3000) return; this.lastTyped = Date.now(); } fetch(url + (empty ? '?stop=1' : ''), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '', 'Accept': 'application/json' } }).catch(() => {}); } }">
    @php
        $ends = $conversation->replyWindowEndsAt();
        $open = $conversation->canReply();
        $previousDay = null;
        $channel = $conversation->channelLabel();
        $instagram = $conversation->isInstagram();
        // The newest message the person saw says when ("Seen 14:32"), wherever it stands in the chat.
        $lastSeen = $messages->last(fn ($message): bool => $message->isOutbound() && $message->status === \App\Modules\Meta\Enums\MessageStatus::Read);
    @endphp

    <header class="lq-thread-head">
        @if ($inbox)
            <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon lq-thread-back" x-data x-on:click="$dispatch('inbox-back')" title="Back to the chats"><x-heroicon-o-arrow-left /></button>
        @endif
        <x-ui.avatar :name="$conversation->displayName()" :src="$conversation->pictureUrl()" tone />
        <div class="min-w-0 flex-1">
            <span class="lq-cell-title truncate">{{ $conversation->displayName() }}</span>
            <span class="lq-cell-sub lq-channel-line truncate"><x-ui.brand-icon :name="$conversation->channel" /> {{ $channel }} · {{ $conversation->accountName() }}</span>
        </div>
        @if ($conversation->isLiveChat())
            @if ($closed)
                <x-ui.badge color="gray" icon="heroicon-m-lock-closed">Closed</x-ui.badge>
            @else
                <x-ui.badge color="success" icon="heroicon-m-chat-bubble-oval-left">Open</x-ui.badge>
            @endif
            @if ($canInviteCall && ! $closed)
                <x-ui.button size="sm" variant="ghost" icon="heroicon-o-phone" wire:click="inviteToCall" wire:loading.attr="disabled" wire:target="inviteToCall" title="Send the visitor a button that starts a voice call with you">Invite to a call</x-ui.button>
            @endif
            @if ($canWork)
                @if ($closed)
                    <x-ui.button size="sm" variant="secondary" icon="heroicon-o-arrow-path" wire:click="reopen" wire:loading.attr="disabled" wire:target="reopen">Reopen</x-ui.button>
                @else
                    <x-ui.button size="sm" variant="secondary" icon="heroicon-o-check" wire:click="close" wire:loading.attr="disabled" wire:target="close" title="Close this chat: the visitor can write again later">Close</x-ui.button>
                @endif
            @endif
        @elseif ($open)
            <x-ui.badge color="success" icon="heroicon-m-clock" title="{{ $channel }} lets you reply for 24 hours after this person's last message">Reply within {{ $ends->diffForHumans(['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'short' => true]) }}</x-ui.badge>
        @else
            <x-ui.badge color="warning" icon="heroicon-m-lock-closed">Reply window closed</x-ui.badge>
        @endif
        @if ($aiReady)
            <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon lq-ai-btn" wire:click="summarise" wire:loading.attr="disabled" wire:loading.class="lq-ai-working" wire:target="summarise" title="Summarise this chat (written by AI)" aria-label="Summarise this chat"><x-heroicon-o-sparkles /></button>
        @endif
        {{-- On a screen too narrow for the lead beside the chat, its two actions sit here. --}}
        @if ($inbox)
            @if ($canAssign)
                <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon lq-thread-leadlink" x-data x-on:click="$dispatch('inbox-assign')" title="Assign this chat"><x-heroicon-o-user-plus /></button>
            @endif
            @if ($canReply)
                <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon lq-thread-leadlink" x-data x-on:click="$dispatch('inbox-details')" title="Edit details"><x-heroicon-o-pencil-square /></button>
            @endif
        @endif
        @if ($leadUrl)
            <a href="{{ $leadUrl }}" class="lq-btn lq-btn-ghost lq-btn-icon lq-thread-leadlink" title="Open lead" wire:navigate><x-heroicon-o-arrow-top-right-on-square /></a>
        @endif
    </header>

    {{-- Stays at the newest message while you are near the bottom; reading older ones is left alone. --}}
    <div
        class="lq-thread-body"
        x-data="{ near: true, stick() { this.$el.scrollTop = this.$el.scrollHeight } }"
        x-init="stick(); new MutationObserver(() => near && stick()).observe($el, { childList: true })"
        x-on:scroll.passive="near = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 140"
    >
        @forelse ($messages as $index => $message)
            @php
                // Times as the person reading them lives them (ViewerTime), the days too.
                $at = $message->created_at !== null ? \App\Modules\Core\Support\ViewerTime::local($message->created_at) : null;
                $day = $at?->toDateString();
                $next = $messages[$index + 1] ?? null;
                $nextDay = $next?->created_at !== null ? \App\Modules\Core\Support\ViewerTime::local($next->created_at)->toDateString() : null;
                $failed = $message->status === \App\Modules\Meta\Enums\MessageStatus::Failed;
                // The last bubble of a run from one side carries the tail and the time.
                $last = $next === null
                    || $next->isOutbound() !== $message->isOutbound()
                    || $nextDay !== $day
                    || $next->sent_by !== $message->sent_by;
                // Ticks on every message of the team; under the last bubble of a run they stand beside the time.
                $ticks = $message->isOutbound() && in_array($message->kindOf(), ['text', 'file'], true) && in_array($message->status->value, ['sent', 'delivered', 'read'], true);
                $isLastSeen = $lastSeen !== null && $lastSeen->is($message);
                $inMeta = $last || $failed || $isLastSeen || $message->kindOf() === 'note';
                $hasBubble = ! ($message->isOnlyAttachments() || ($message->kindOf() === 'file' && blank($message->body)));
                $tickLabel = $message->status === \App\Modules\Meta\Enums\MessageStatus::Read ? $message->seenLabel() : null;
            @endphp

            @if ($day !== $previousDay)
                <div class="lq-thread-day" wire:key="day-{{ $day }}">
                    <span>{{ match (true) { $at === null => '', $at->isToday() => 'Today', $at->isYesterday() => 'Yesterday', default => $at->format($at->isCurrentYear() ? 'l, j F' : 'j F Y') } }}</span>
                </div>
                @php $previousDay = $day; @endphp
            @endif

            @if ($message->kindOf() === 'event')
                <div class="lq-thread-event" wire:key="message-{{ $message->getKey() }}" title="{{ $at?->format('j M Y, H:i') }}">{{ $message->body }} · {{ $at?->format('H:i') }}</div>
                @continue
            @endif

            <div @class(['lq-msg', 'lq-msg-out' => $message->isOutbound(), 'lq-msg-last' => $last || $message->kindOf() === 'note', 'lq-msg-failed' => $failed, 'lq-msg-note' => $message->kindOf() === 'note']) wire:key="message-{{ $message->getKey() }}">
                {{-- Pictures, videos, voice notes, files and shared posts, shown from Meta's own address. --}}
                @foreach ($message->attachments() as $file)
                    @if ($file['type'] === 'image')
                        <a href="{{ $file['url'] }}" class="lq-attach lq-attach-image" target="_blank" rel="noopener noreferrer" title="Open the picture">
                            <img src="{{ $file['url'] }}" alt="Picture" decoding="async" referrerpolicy="no-referrer" onerror="this.parentElement.classList.add('lq-attach-gone'); this.replaceWith(document.createTextNode('This picture is no longer kept by {{ $instagram ? 'Instagram' : 'Facebook' }}.'))">
                        </a>
                    @elseif ($file['type'] === 'video')
                        <video class="lq-attach lq-attach-video" controls preload="metadata" src="{{ $file['url'] }}"></video>
                    @elseif ($file['type'] === 'audio')
                        <audio class="lq-attach lq-attach-audio" controls preload="none" src="{{ $file['url'] }}"></audio>
                    @else
                        <a href="{{ $file['url'] }}" class="lq-attach lq-attach-file" target="_blank" rel="noopener noreferrer">
                            @if ($file['type'] === 'link') <x-heroicon-o-link /> @else <x-heroicon-o-paper-clip /> @endif
                            <span class="truncate">{{ $file['name'] }}</span>
                        </a>
                    @endif
                @endforeach

                {{-- Files of a website chat: pictures in place, the rest as a card; opened only through the signed-in route. --}}
                @if ($message->kindOf() === 'file' && $filesReady)
                    @forelse ($message->chatFiles as $chatFile)
                        @php $fileUrl = route('brand.chat-files.show', ['brand' => $brandSlug, 'attachment' => $chatFile->getKey()]); @endphp
                        @if ($chatFile->isImage())
                            <a href="{{ $fileUrl }}" class="lq-attach lq-attach-image" target="_blank" rel="noopener noreferrer" title="{{ $chatFile->original_name }}">
                                <img src="{{ $fileUrl }}" alt="{{ $chatFile->original_name }}" decoding="async">
                            </a>
                        @else
                            <a href="{{ $fileUrl }}" class="lq-attach lq-attach-file" rel="noopener noreferrer" title="Download {{ $chatFile->original_name }}">
                                <x-heroicon-o-paper-clip />
                                <span class="truncate">{{ $chatFile->original_name }}</span>
                                <small class="lq-attach-size">{{ $chatFile->humanSize() }}</small>
                            </a>
                        @endif
                    @empty
                        <div class="lq-bubble"><p class="whitespace-pre-wrap"><em>A file that was removed.</em></p></div>
                    @endforelse
                @endif

                @if ($hasBubble)
                    <div class="lq-bubble" title="{{ $at?->format('j M Y, H:i') }}">
                        <p class="whitespace-pre-wrap">{{ $message->body }}</p>
                        @if ($ticks && ! $inMeta)
                            <x-meta::ticks :status="$message->status" :label="$tickLabel" class="lq-receipt-beside" />
                        @endif
                    </div>
                @endif
                @if ($inMeta || ($ticks && ! $hasBubble))
                    <span class="lq-bubble-meta">
                        @if (! $last && ! $failed && $message->kindOf() !== 'note')
                            {{-- In the middle of a run: the ticks alone, the name and the time stand under its last bubble. --}}
                        @elseif ($isLiveChat && $message->isOutbound())
                            {{ $message->sender?->name ?? ($message->sender_type === 'ai' ? 'Virtual assistant' : 'Team') }} · {{ $at?->format('H:i') }}
                        @elseif ($message->isOutbound())
                            {{ $message->isFromFacebook() ? ($instagram ? 'Sent on Instagram' : 'Sent on Facebook') : ($message->sender?->name ?? 'Team') }} · {{ $at?->format('H:i') }}@unless ($ticks) · {{ $message->status->getLabel() }}@endunless

                        @else
                            {{ $at?->format('H:i') }}
                        @endif
                        @if ($ticks)
                            <x-meta::ticks :status="$message->status" :label="$tickLabel" />
                        @endif
                        @if ($isLastSeen)
                            <span class="lq-seen">{{ $message->seenLabel() }}</span>
                        @endif
                    </span>
                @endif
                @if ($message->error)
                    <span class="lq-bubble-meta lq-bubble-error">{{ $message->error }}</span>
                @endif
            </div>
        @empty
            <p class="lq-thread-empty">No messages yet.</p>
        @endforelse

        {{-- The visitor is typing: the dots, or with the sneak peek the words in their box (not sent yet), kept up to date by
             visitorPeek in app.js. A new key on every refresh gives each drawing a fresh bubble. --}}
        @if ($visitorTyping || $visitorDraft !== null)
            <div class="lq-msg lq-msg-last" wire:key="visitor-typing-{{ now()->getTimestampMs() }}" x-data="visitorPeek({ url: @js($peekUrl), text: @js($visitorDraft), typing: @js($visitorTyping) })" x-show="typing || text">
                <div class="lq-bubble lq-bubble-peek" x-show="text" @if ($visitorDraft === null) style="display: none" @endif><p class="whitespace-pre-wrap" x-text="text">{{ $visitorDraft }}</p></div>
                <div class="lq-bubble lq-typing" x-show="! text" aria-label="The visitor is typing" @if ($visitorDraft !== null) style="display: none" @endif><span></span><span></span><span></span></div>
                <span class="lq-bubble-meta lq-peek-meta" x-show="text" @if ($visitorDraft === null) style="display: none" @endif title="What the visitor is writing. They have not sent it yet and may change it."><x-heroicon-m-eye /> <span x-text="typing ? 'Typing… not sent yet' : 'Not sent yet'">{{ $visitorTyping ? 'Typing… not sent yet' : 'Not sent yet' }}</span></span>
            </div>
        @endif

        {{-- What was just typed, until the answer brings the real bubble. Livewire leaves this block alone. --}}
        <div class="lq-thread-pending" wire:ignore>
            <template x-for="(text, index) in sending" :key="index">
                <div class="lq-msg lq-msg-out lq-msg-last lq-msg-sending">
                    <div class="lq-bubble"><p class="whitespace-pre-wrap" x-text="text"></p></div>
                    <span class="lq-bubble-meta">Sending…</span>
                </div>
            </template>
        </div>
    </div>

    {{-- The assistant's summary: for whoever asked, until they close it. Never saved, never sent. --}}
    @if ($summary !== null || $summaryError !== null)
        <div @class(['lq-ai-card', 'lq-ai-card-error' => $summary === null]) wire:key="ai-summary" role="status">
            <x-heroicon-m-sparkles />
            <div class="min-w-0 flex-1">
                @if ($summary !== null)
                    <strong>Summary of this chat</strong>
                    <p class="whitespace-pre-wrap">{{ $summary }}</p>
                    <small>Written by AI from the messages above. Check anything important against them.</small>
                    @if ($canNote)
                        <button type="button" class="lq-ai-save" wire:click="saveSummaryAsNote" wire:loading.attr="disabled" wire:target="saveSummaryAsNote"><x-heroicon-m-plus /> Save as a note on the lead</button>
                    @endif
                @else
                    <p>{{ $summaryError }}</p>
                @endif
            </div>
            <button type="button" class="lq-ai-card-x" wire:click="closeSummary" title="Close" aria-label="Close the summary">&times;</button>
        </div>
    @endif

    @if ($canReply)
        <form
            @class(['lq-thread-foot', 'lq-composer-note' => $isLiveChat && $mode === 'note'])
            x-on:submit.prevent="
                const text = ($wire.reply ?? '').trim();
                const box = $el.querySelector('textarea');
                if ((text === '' && file === '') || busy || sending.length > 0 || (limit > 0 && bytes > limit)) return;
                busy = true;
                if (text !== '') sending.push(text);
                $nextTick(() => {
                    if (box) { box.value = ''; box.style.height = 'auto'; }
                    bytes = 0;
                    const thread = $root.querySelector('.lq-thread-body');
                    if (thread) thread.scrollTop = thread.scrollHeight;
                });
                $wire.send().finally(() => {
                    sending = [];
                    busy = false;
                    file = '';
                    // Not sent (the window closed, Facebook refused): the words go back into the box.
                    if (box && ($wire.reply ?? '') !== '') box.value = $wire.reply;
                    bytes = box ? new TextEncoder().encode(box.value).length : 0;
                });
            "
        >
            @if ($open)
                @if ($isLiveChat)
                    <div class="lq-composer-modes" role="tablist" aria-label="What you write">
                        <button type="button" role="tab" @class(['lq-composer-mode', 'lq-composer-mode-active' => $mode === 'reply']) wire:click="$set('mode', 'reply')">Reply to visitor</button>
                        <button type="button" role="tab" @class(['lq-composer-mode', 'lq-composer-mode-active' => $mode === 'note']) wire:click="$set('mode', 'note')">Note for the team</button>
                    </div>
                @endif
                <div class="lq-saved-wrap" x-data="savedReplies(@js($savedReplies))" x-on:input="check()" x-on:keydown="key($event)" x-on:click.outside="open = false">
                    <ul class="lq-saved-menu" x-show="open" x-cloak role="listbox" aria-label="Saved replies">
                        <template x-for="(reply, i) in matches" :key="reply.id">
                            <li role="option" x-bind:aria-selected="i === index">
                                <button type="button" class="lq-saved-item" x-bind:class="{ 'lq-saved-item-active': i === index }" x-on:mousedown.prevent="pick(reply)" x-on:mouseenter="index = i">
                                    <span class="lq-saved-top"><code class="lq-code" x-text="reply.shortcut"></code> <span x-text="reply.title"></span></span>
                                    <span class="lq-saved-body" x-text="reply.body"></span>
                                </button>
                            </li>
                        </template>
                    </ul>
                {{-- The assistant (free AI): it writes into the box, the person reads it and sends it, or not. --}}
                <div class="contents" x-data="chatAi" x-on:click.outside="aiOpen = false" x-on:conversation-updated.window="aiDone = false; before = null">
                @if ($aiReady)
                    <ul class="lq-saved-menu lq-ai-menu" x-show="aiOpen" x-cloak role="menu" aria-label="AI help">
                        @unless ($isLiveChat && $mode === 'note')
                            <li role="none">
                                <button type="button" role="menuitem" class="lq-saved-item" x-on:click="run('suggest')">
                                    <span class="lq-saved-top"><x-heroicon-m-sparkles /> Suggest a reply</span>
                                    <span class="lq-saved-body">Writes an answer from the chat so far. You read it and change it before you send.</span>
                                </button>
                            </li>
                        @endunless
                        <li role="none">
                            <button type="button" role="menuitem" class="lq-saved-item" x-on:click="run('improve')">
                                <span class="lq-saved-top"><x-heroicon-m-pencil /> Fix my writing</span>
                                <span class="lq-saved-body">Corrects the spelling and grammar of what you wrote, and keeps your meaning.</span>
                            </button>
                        </li>
                        @unless ($isLiveChat && $mode === 'note')
                            <li role="none">
                                <button type="button" role="menuitem" class="lq-saved-item" x-on:click="run('translate')">
                                    <span class="lq-saved-top"><x-heroicon-m-language /> Translate my reply</span>
                                    <span class="lq-saved-body">Puts what you wrote into the language this person writes in.</span>
                                </button>
                            </li>
                        @endunless
                    </ul>
                @endif
                @if ($isLiveChat && $filesReady && $mode === 'reply')
                    <div class="lq-composer-file" x-show="file !== ''" x-cloak>
                        <x-heroicon-o-document />
                        <span class="truncate" x-text="file"></span>
                        <button type="button" class="lq-composer-file-x" title="Take the file out" x-on:click="file = ''; $wire.set('upload', null); $refs.attach.value = ''">&times;</button>
                    </div>
                @endif
                <div class="lq-composer">
                    @if ($isLiveChat && $filesReady && $mode === 'reply')
                        <label class="lq-composer-attach" title="Attach a file: a picture, a PDF, a Word document or a text file">
                            <x-heroicon-o-paper-clip />
                            <input type="file" class="sr-only" x-ref="attach" wire:model="upload" accept="{{ $accept }}" aria-label="Attach a file" x-on:change="file = $el.files[0] ? $el.files[0].name : ''">
                        </label>
                    @endif
                    <textarea
                        wire:model="reply"
                        name="reply"
                        rows="1"
                        class="lq-composer-input"
                        placeholder="{{ $isLiveChat && $mode === 'note' ? 'Write a note only your team sees…' : 'Write a reply…' }}"
                        aria-label="Reply"
                        x-data
                        x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 160) + 'px'; bytes = new TextEncoder().encode($el.value).length;@if ($isLiveChat && $mode === 'reply' && $typingUrl) ping('{{ $typingUrl }}', $el.value.trim() === '') @endif"
                        x-on:conversation-updated.window="$el.style.height = 'auto'"
                        x-on:keydown.ctrl.enter.prevent="$el.form.requestSubmit()"
                        x-on:keydown.meta.enter.prevent="$el.form.requestSubmit()"
                    ></textarea>
                    <button type="submit" class="lq-composer-send" title="Send (Ctrl + Enter)" wire:loading.attr="disabled" wire:target="upload" x-bind:disabled="busy || sending.length > 0 || (limit > 0 && bytes > limit)">
                        <x-heroicon-m-paper-airplane />
                    </button>
                </div>
                <p class="lq-composer-hint">
                    <kbd class="lq-kbd">Ctrl</kbd> <kbd class="lq-kbd">Enter</kbd> sends
                    @if ($instagram)
                        <span x-bind:class="{ 'lq-composer-over': bytes > limit }" x-text="bytes > 0 ? '· ' + bytes.toLocaleString() + ' / 1,000' + (bytes > limit ? ': too long for Instagram' : '') : '· Instagram takes up to 1,000 characters'">· Instagram takes up to 1,000 characters</span>
                    @endif
                    <button type="button" class="lq-composer-saved" x-show="replies.length > 0" x-cloak x-on:click="all()" title="Put one of your saved replies in the box. Or type a slash.">
                        <x-heroicon-m-bolt /> Saved replies
                    </button>
                    @if ($aiReady)
                        <button type="button" class="lq-composer-saved lq-composer-ai" x-on:click="aiOpen = ! aiOpen" x-bind:disabled="aiBusy !== ''" x-bind:class="{ 'lq-ai-working': aiBusy !== '' }" title="Let the AI suggest a reply, fix your writing or translate it">
                            <x-heroicon-m-sparkles /> <span x-text="aiBusy !== '' ? 'Writing…' : 'AI help'">AI help</span>
                        </button>
                    @endif
                </p>
                @if ($aiReady)
                    <p class="lq-ai-note" x-show="aiDone" x-cloak><x-heroicon-m-sparkles /> <span>Written by AI. Read it before you send.</span> <button type="button" class="lq-ai-undo" x-show="before !== null" x-on:click="undo()">Undo</button></p>
                    <p class="lq-ai-note lq-ai-note-error" x-show="aiError !== ''" x-cloak x-text="aiError"></p>
                @endif
                </div>
                </div>
            @elseif ($isLiveChat)
                <p class="lq-composer-locked"><x-heroicon-o-lock-closed /> <span class="flex-1">This chat is closed. Reopen it to reply; the visitor can also write again, and it opens by itself.</span></p>
            @else
                <p class="lq-composer-locked"><x-heroicon-o-lock-closed /> {{ $instagram ? 'Instagram only lets a business' : 'Messenger only lets a Page' }} reply within 24 hours of the person's last message. You can reply again as soon as they write.</p>
            @endif
            @error('reply')
                <p class="lq-error">{{ $message }}</p>
            @enderror
        </form>
    @elseif ($canTake)
        <div class="lq-thread-foot">
            <p class="lq-composer-locked lq-composer-free">
                <x-heroicon-o-hand-raised />
                <span class="flex-1">Nobody has this chat yet. Take it to reply.</span>
                @if ($inbox)
                    <x-ui.button size="sm" variant="primary" icon="heroicon-o-hand-raised" x-data x-on:click="$dispatch('inbox-take')">Take this chat</x-ui.button>
                @endif
            </p>
        </div>
    @elseif ($owner)
        <div class="lq-thread-foot">
            <p class="lq-composer-locked lq-composer-other"><x-heroicon-o-user /> {{ $owner }} is on this chat, so only they reply.</p>
        </div>
    @endif
</div>
