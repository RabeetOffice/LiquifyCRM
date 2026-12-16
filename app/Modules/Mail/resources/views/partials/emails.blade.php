{{-- The Emails tab of a lead or a client. Expects $threads (EmailThread, with messages.sender and user) and $canEmail.
     Phase 2 (16 Dec 2026): their emails come in from Gmail; Reply answers in the same conversation (own mailbox only),
     files open through LiquifyCRM, the formatted email shows in a sandboxed frame, the quoted part is folded. --}}
@php
    use App\Modules\Core\Support\ViewerTime;
    use App\Modules\Mail\Support\GmailMessage;

    $brandSlug = app(\App\Modules\Core\Support\CurrentBrand::class)->get()?->slug ?? '';
    $me = (int) auth()->id();
@endphp
<div class="flex flex-col gap-3">
    @if ($canEmail)
        <div class="flex justify-end">
            <x-ui.button size="sm" icon="heroicon-o-envelope" wire:click="openEmail">Write an email</x-ui.button>
        </div>
    @endif

    @forelse ($threads as $thread)
        @php $own = (int) $thread->user_id === $me; @endphp
        <article @class(['lq-mail-thread', 'lq-mail-thread-unread' => $own && (bool) ($thread->getAttribute('unread') ?? false)]) wire:key="mail-thread-{{ $thread->getKey() }}">
            <header class="lq-mail-thread-head">
                <span class="min-w-0 flex-1">
                    <span class="lq-mail-subject">{{ $thread->subject ?: '(no subject)' }}</span>
                    <span class="lq-mail-meta">{{ $own ? 'Your mailbox' : ($thread->user?->name ?? $thread->mailbox) }} · {{ $thread->messages->count() === 1 ? '1 email' : $thread->messages->count().' emails' }}</span>
                </span>
                @if ($canEmail && $own)
                    <button type="button" class="lq-btn lq-btn-secondary lq-btn-sm lq-mail-reply" wire:click="replyEmail({{ $thread->getKey() }})"><x-heroicon-o-arrow-uturn-left /> Reply</button>
                @endif
                @if ($own)
                    {{-- Only the mailbox's owner can open it in Gmail. --}}
                    <a href="{{ $thread->gmailUrl() }}" target="_blank" rel="noopener noreferrer" class="lq-btn lq-btn-ghost lq-btn-sm"><x-ui.brand-icon name="gmail" /> Open in Gmail</a>
                @endif
            </header>
            <ol class="lq-mail-list">
                @foreach ($thread->messages as $message)
                    @php
                        $words = (string) $message->body_text;
                        $new = GmailMessage::withoutQuote($words);
                        $quoted = $new !== trim($words);
                    @endphp
                    <li @class(['lq-mail', 'lq-mail-out' => $message->isOutgoing(), 'lq-mail-in' => ! $message->isOutgoing()]) wire:key="mail-{{ $message->getKey() }}" x-data="{ formatted: false, quote: false }">
                        <div class="lq-mail-line">
                            @if ($message->isOutgoing())
                                <x-heroicon-o-paper-airplane class="lq-mail-dir" />
                            @else
                                <x-heroicon-o-inbox-arrow-down class="lq-mail-dir lq-mail-dir-in" />
                            @endif
                            <span class="min-w-0 flex-1 truncate">
                                <strong>{{ $message->isOutgoing() ? ($message->sender?->name ?? $message->from_address) : $message->from_address }}</strong>
                                <span class="lq-muted">to {{ implode(', ', $message->to ?? []) }}@if ($message->cc) · cc {{ implode(', ', $message->cc) }}@endif</span>
                            </span>
                            @if ($message->sent_at)
                                <time class="lq-muted lq-tabular" datetime="{{ $message->sent_at->toIso8601String() }}" title="{{ ViewerTime::local($message->sent_at)->format('j M Y, H:i') }}">{{ ViewerTime::local($message->sent_at)->format('j M, H:i') }}</time>
                            @endif
                        </div>
                        <div x-show="! formatted">
                            <p class="lq-mail-body" x-show="! quote">{{ $quoted ? $new : $words }}</p>
                            @if ($quoted)
                                <p class="lq-mail-body" x-show="quote" x-cloak>{{ $words }}</p>
                                <button type="button" class="lq-mail-quote-toggle" x-on:click="quote = ! quote" x-text="quote ? 'Hide the earlier emails' : '··· Show the earlier emails'"></button>
                            @endif
                        </div>
                        @if ($message->body_html)
                            {{-- The email as it was laid out, cleaned (SafeEmailHtml) and in a frame that runs nothing. --}}
                            <template x-if="formatted">
                                <iframe class="lq-mail-frame" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" loading="lazy" title="The email as it was laid out"
                                    srcdoc="{{ '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'"><base target="_blank"><style>body{font:14px/1.55 system-ui,sans-serif;color:#1f2328;margin:12px;word-wrap:break-word}a{color:#c2410c}table{max-width:100%}blockquote{margin:0 0 0 8px;padding-left:10px;border-left:3px solid #ddd;color:#555}</style>'.$message->body_html }}"
></iframe>
                            </template>
                            <button type="button" class="lq-mail-quote-toggle" x-on:click="formatted = ! formatted" x-text="formatted ? 'Show as plain text' : 'Show as it was laid out'"></button>
                        @endif
                        @if ($message->attachments)
                            <ul class="lq-mail-files">
                                @foreach ($message->attachments as $index => $file)
                                    <li>
                                        <x-heroicon-o-paper-clip />
                                        @if (! empty($file['id']) && $brandSlug !== '')
                                            <a href="{{ route('brand.emails.file', ['brand' => $brandSlug, 'message' => $message->getKey(), 'index' => $index]) }}" class="lq-link">{{ $file['name'] }}</a>
                                        @else
                                            {{ $file['name'] }}
                                        @endif
                                        @if (! empty($file['size']))
                                            <span class="lq-muted">{{ \Illuminate\Support\Number::fileSize((int) $file['size']) }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ol>
        </article>
    @empty
        <x-ui.empty icon="heroicon-o-envelope" title="No emails yet" :description="$canEmail ? 'Emails you send from here go out from your Gmail, and their answers come back here.' : 'Emails with them show here.'" />
    @endforelse
</div>
