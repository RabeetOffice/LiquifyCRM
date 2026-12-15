{{-- Profile › Email: this person's own Gmail. Expects $account (?MailAccount), $notice (?array) and $domains. --}}
<x-ui.card id="email" title="Email" description="Connect your work Gmail and the emails you send leads and clients from LiquifyCRM go out from it. Their replies come back to your Gmail as always.">
    @if (is_array($notice))
        <div @class(['lq-alert mb-4', 'lq-alert-'.($notice['type'] ?? 'info') => in_array($notice['type'] ?? '', ['success', 'warning', 'danger'], true)]) role="status">
            <x-heroicon-o-information-circle />
            <span>{{ $notice['message'] ?? '' }}</span>
        </div>
    @endif

    <div class="lq-integration">
        <span class="lq-logo-tile lq-logo-gmail"><x-ui.brand-icon name="gmail" /></span>
        <div class="min-w-0 flex-1">
            @if ($account)
                <p class="lq-cell-title truncate">{{ $account->address }}</p>
                <p class="lq-help">
                    @if ($account->isActive())
                        Connected {{ $account->connected_at?->diffForHumans() }}.
                    @else
                        Google no longer accepts LiquifyCRM for this mailbox. Connect it again.
                    @endif
                </p>
            @else
                <p class="lq-cell-title">Gmail</p>
                <p class="lq-help">Not connected. You sign in on Google's own page; LiquifyCRM never sees your password.{{ $domains !== [] ? ' Work addresses only: '.implode(', ', $domains).'.' : '' }}</p>
            @endif
        </div>
        @if ($account && $account->isActive())
            <x-ui.badge color="success" icon="heroicon-m-check">Connected</x-ui.badge>
        @elseif ($account)
            <x-ui.badge color="danger">Needs connecting again</x-ui.badge>
        @endif
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2">
        @if (! $account || ! $account->isActive())
            <x-ui.button variant="secondary" :href="route('mail.google.connect')" :navigate="false"><x-ui.brand-icon name="gmail" /> Connect Gmail</x-ui.button>
        @endif
        @if ($account)
            <x-ui.button variant="ghost" wire:click="disconnectGmail" wire:confirm="Disconnect {{ $account->address }}? LiquifyCRM can no longer send from it. The emails you already sent stay on their leads and clients.">Disconnect</x-ui.button>
        @endif
    </div>
    <p class="lq-help mt-3">LiquifyCRM sends only the emails you write here, and keeps only the emails with your leads and clients, never the rest of your mailbox.</p>
</x-ui.card>
