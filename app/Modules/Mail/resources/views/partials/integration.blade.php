{{-- Integrations › Gmail: the Google Cloud project's set-up, then who connected. Expects $configured, $ready, $redirect, $domains, $accounts. --}}
@php
    // The step the guide waits on: 1 the project and keys, 2 domains (from the brands), 3 the update, then people connect.
    $current = ! $configured ? 1 : (! $ready ? 3 : 4);
@endphp
<x-ui.card>
    <div class="lq-integration">
        <span class="lq-logo-tile lq-logo-gmail"><x-ui.brand-icon name="gmail" /></span>
        <div class="min-w-0 flex-1">
            <h2 class="lq-card-title">Gmail for the team</h2>
            <p class="lq-card-desc">Everyone connects their own work Gmail on their profile. Emails to leads and clients then go out from it and are kept on the lead or client.</p>
        </div>
        @if ($configured && $ready)
            <x-ui.badge color="success" icon="heroicon-m-check">Ready</x-ui.badge>
        @else
            <x-ui.badge color="gray">Not set up</x-ui.badge>
        @endif
    </div>

    <div class="lq-divider my-6"></div>

    <ol class="lq-guide">
        <li @class(['lq-guide-step', 'lq-guide-done' => $configured, 'lq-guide-current' => $current === 1])>
            <span class="lq-guide-mark">@if ($configured)<x-heroicon-m-check />@else 1 @endif</span>
            <div>
                <h3 class="lq-guide-title">Make the Google Cloud project</h3>
                @if ($configured)
                    <p class="lq-guide-text">Done. The client ID and secret are in the server's <code class="lq-code">.env</code> file and are never shown here.</p>
                @else
                    <p class="lq-guide-text">At <strong>console.cloud.google.com</strong>, signed in with a work account: a new project, <strong>Gmail API</strong> enabled, the OAuth consent screen set to <strong>Internal</strong> with the scopes <code class="lq-code">gmail.send</code> and <code class="lq-code">gmail.readonly</code>, then <strong>Credentials › OAuth client ID › Web application</strong> with this redirect address:</p>
                @endif
                <div class="lq-guide-body">
                    <div class="lq-copyrow" x-data="copy(@js($redirect))">
                        <span class="lq-copyrow-label">Redirect address</span>
                        <span class="lq-copyrow-value" title="{{ $redirect }}">{{ $redirect }}</span>
                        <button type="button" class="lq-btn lq-btn-secondary lq-btn-sm" x-on:click="copy()">
                            <x-heroicon-o-clipboard-document x-show="! copied" />
                            <x-heroicon-o-check x-show="copied" x-cloak />
                            <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                        </button>
                    </div>
                    @unless ($configured)
                        <p class="lq-help">Then put <code class="lq-code">GOOGLE_CLIENT_ID</code> and <code class="lq-code">GOOGLE_CLIENT_SECRET</code> in the server's <code class="lq-code">.env</code> file and reload this page. Add a second Owner to the project, so it never hangs on one account.</p>
                    @endunless
                </div>
            </div>
        </li>

        <li @class(['lq-guide-step', 'lq-guide-done' => $configured, 'lq-guide-current' => $current === 2, 'lq-guide-later' => $current < 2])>
            <span class="lq-guide-mark">@if ($configured)<x-heroicon-m-check />@else 2 @endif</span>
            <div>
                <h3 class="lq-guide-title">Domains: from your brands</h3>
                <p class="lq-guide-text">Nothing to do for a new brand: a person may connect an address on any brand's website domain or company email domain, or on the domain of their own LiquifyCRM email.@if ($domains !== []) Today that is {{ implode(', ', $domains) }}.@endif</p>
                <p class="lq-help">Another domain goes in <code class="lq-code">GOOGLE_WORKSPACE_DOMAINS</code> in <code class="lq-code">.env</code>, separated by commas. Every domain must also be part of your Google Workspace (Workspace admin › Account › Domains): the app is Internal, so Google refuses an address outside it.</p>
            </div>
        </li>

        <li @class(['lq-guide-step', 'lq-guide-done' => $ready, 'lq-guide-current' => $current === 3, 'lq-guide-later' => $current < 3])>
            <span class="lq-guide-mark">@if ($ready)<x-heroicon-m-check />@else 3 @endif</span>
            <div>
                <h3 class="lq-guide-title">Apply the update</h3>
                <p class="lq-guide-text">{{ $ready ? 'Done.' : 'Click Update system on the Updates screen: it adds the tables for the emails.' }}</p>
            </div>
        </li>

        <li @class(['lq-guide-step', 'lq-guide-current' => $current === 4, 'lq-guide-later' => $current < 4])>
            <span class="lq-guide-mark">4</span>
            <div>
                <h3 class="lq-guide-title">Everyone connects their Gmail</h3>
                <p class="lq-guide-text">Each person clicks <strong>Connect Gmail</strong> (dashboard banner, or Profile › Email) and signs in on Google's page once. From then on their emails with leads and clients come into LiquifyCRM within a minute by themselves: nothing else to set up. If Google says the app is blocked, the Workspace admin marks it Trusted under <strong>Security › API controls</strong>. People › Gmail connected shows who has connected, and an Admin can disconnect anybody there.</p>
            </div>
        </li>
    </ol>
</x-ui.card>

@if ($ready)
    <x-ui.card title="Connected" :description="$accounts->isEmpty() ? 'Nobody has connected their Gmail yet.' : $accounts->count().' '.str('person')->plural($accounts->count()).' connected.'" flush>
        @if ($accounts->isNotEmpty())
            <ul class="lq-linklist">
                @foreach ($accounts as $account)
                    <li class="flex items-center gap-3 px-6 py-3" wire:key="gmail-{{ $account->getKey() }}">
                        <x-ui.avatar :name="$account->user->name ?? '?'" size="sm" />
                        <span class="min-w-0 flex-1">
                            <span class="lq-cell-title block truncate">{{ $account->user->name ?? 'Removed person' }}</span>
                            <span class="lq-help block truncate">{{ $account->address }}@if ($account->getAttribute('synced_at')) · checked {{ $account->getAttribute('synced_at')->diffForHumans() }}@endif @if ($account->last_error) · {{ $account->last_error }}@endif</span>
                        </span>
                        @if ($account->isActive())
                            <x-ui.badge color="success">Connected</x-ui.badge>
                        @else
                            <x-ui.badge color="danger">Needs connecting again</x-ui.badge>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
@endif
