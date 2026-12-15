{{-- The Emails tab of a lead or a client. Expects $threads (EmailThread, with messages.sender and user) and $canEmail. --}}
<div class="flex flex-col gap-3">
    @if ($canEmail)
        <div class="flex justify-end">
            <x-ui.button size="sm" icon="heroicon-o-envelope" wire:click="openEmail">Write an email</x-ui.button>
        </div>
    @endif

    @forelse ($threads as $thread)
        <article class="lq-mail-thread" wire:key="mail-thread-{{ $thread->getKey() }}">
            <header class="lq-mail-thread-head">
                <span class="min-w-0 flex-1">
                    <span class="lq-mail-subject">{{ $thread->subject ?: '(no subject)' }}</span>
                    <span class="lq-mail-meta">{{ $thread->mailbox }} · {{ $thread->messages->count() === 1 ? '1 email' : $thread->messages->count().' emails' }}</span>
                </span>
                @if ($thread->user_id === auth()->id())
                    {{-- Only the mailbox's owner can open it in Gmail. --}}
                    <a href="{{ $thread->gmailUrl() }}" target="_blank" rel="noopener noreferrer" class="lq-btn lq-btn-ghost lq-btn-sm"><x-ui.brand-icon name="gmail" /> Open in Gmail</a>
                @endif
            </header>
            <ol class="lq-mail-list">
                @foreach ($thread->messages as $message)
                    <li @class(['lq-mail', 'lq-mail-out' => $message->isOutgoing()]) wire:key="mail-{{ $message->getKey() }}">
                        <div class="lq-mail-line">
                            <x-heroicon-o-paper-airplane class="lq-mail-dir" />
                            <span class="min-w-0 flex-1 truncate">
                                <strong>{{ $message->isOutgoing() ? ($message->sender?->name ?? $message->from_address) : $message->from_address }}</strong>
                                <span class="lq-muted">to {{ implode(', ', $message->to ?? []) }}@if ($message->cc) · cc {{ implode(', ', $message->cc) }}@endif</span>
                            </span>
                            @if ($message->sent_at)
                                <time class="lq-muted lq-tabular" datetime="{{ $message->sent_at->toIso8601String() }}" title="{{ \App\Modules\Core\Support\ViewerTime::local($message->sent_at)->format('j M Y, H:i') }}">{{ \App\Modules\Core\Support\ViewerTime::local($message->sent_at)->format('j M, H:i') }}</time>
                            @endif
                        </div>
                        <p class="lq-mail-body">{{ $message->body_text }}</p>
                        @if ($message->attachments)
                            <ul class="lq-mail-files">
                                @foreach ($message->attachments as $file)
                                    <li><x-heroicon-o-paper-clip /> {{ $file['name'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ol>
        </article>
    @empty
        <x-ui.empty icon="heroicon-o-envelope" title="No emails yet" :description="$canEmail ? 'Emails you send from here go out from your Gmail and are kept here.' : 'Emails sent from LiquifyCRM are kept here.'" />
    @endforelse
</div>
