{{-- The SendsEmails sheet. Expects $email = ['from' => ?string, 'reconnect' => bool, 'to' => string, 'name' => string, 'draftKey' => string]. --}}
<x-ui.modal model="showEmail" :title="'Email '.$email['name']" description="It goes out from your own Gmail, so their reply comes back to you there. A copy stays here and in your Gmail's Sent." size="md">
    @if ($email['from'] === null || $email['reconnect'])
        <div class="lq-mail-connect">
            <x-ui.brand-icon name="gmail" class="lq-mail-connect-mark" />
            <div class="min-w-0 flex-1">
                <p class="lq-mail-connect-title">{{ $email['reconnect'] ? 'Connect your Gmail again' : 'Connect your Gmail first' }}</p>
                <p class="lq-help">{{ $email['reconnect'] ? 'Google no longer accepts LiquifyCRM for '.$email['from'].'. It takes one click on your profile.' : 'Once, on your profile: sign in with your work Gmail and LiquifyCRM can send from it.' }}</p>
            </div>
            <x-ui.button variant="primary" :href="route('mail.google.connect')" :navigate="false">Connect Gmail</x-ui.button>
        </div>
    @else
        <form wire:submit="sendEmail" class="lq-form" id="email-form" x-data="draft({ property: 'emailBody', key: @js($email['draftKey']) })">
            <dl class="lq-mail-route">
                <div><dt>From</dt><dd>{{ auth()->user()?->name }} &lt;{{ $email['from'] }}&gt;</dd></div>
                <div><dt>To</dt><dd>{{ $email['name'] }} &lt;{{ $email['to'] }}&gt;</dd></div>
            </dl>
            <x-ui.field label="Cc" name="emailCc" help="Optional. Separate addresses with commas.">
                <x-ui.input wire:model="emailCc" name="emailCc" inputmode="email" autocomplete="off" />
            </x-ui.field>
            <x-ui.field label="Subject" name="emailSubject" required>
                <x-ui.input wire:model="emailSubject" name="emailSubject" maxlength="200" />
            </x-ui.field>
            @if (\App\Modules\Core\Support\Ai\Ai::enabled())
                <div class="lq-mail-ai">
                    <span class="lq-help">Not sure what to write? AI drafts a follow-up from their story; you read and change it before sending.</span>
                    <button type="button" class="lq-btn lq-btn-secondary lq-btn-sm lq-csum-ai-btn" wire:click="draftEmail" wire:loading.attr="disabled" wire:target="draftEmail">
                        <x-heroicon-m-sparkles wire:loading.remove wire:target="draftEmail" />
                        <span class="lq-csum-spin" wire:loading wire:target="draftEmail" aria-hidden="true"></span>
                        <span wire:loading.remove wire:target="draftEmail">Write with AI</span>
                        <span wire:loading wire:target="draftEmail">Writing…</span>
                    </button>
                </div>
            @endif
            <x-ui.field label="Message" name="emailBody" required>
                <textarea class="lq-input" rows="9" wire:model="emailBody" name="emailBody" id="emailBody" data-draft
                    x-on:keydown.ctrl.enter.prevent="$el.form.requestSubmit()" x-on:keydown.meta.enter.prevent="$el.form.requestSubmit()"></textarea>
            </x-ui.field>
            <x-ui.field label="Attach files" name="emailFiles" :help="'Up to '.\App\Modules\Mail\Support\Gmail::MAX_FILES.' files, '.(\App\Modules\Mail\Support\Gmail::MAX_TOTAL_KB / 1024).' MB together.'">
                <input type="file" class="lq-input lq-input-file" multiple wire:model="emailFiles" name="emailFiles" id="emailFiles">
                <span class="lq-help" wire:loading wire:target="emailFiles">Uploading…</span>
                <x-sales::picked-files :files="$emailFiles" name="emailFiles" />
            </x-ui.field>
        </form>
    @endif
    <x-slot:footer>
        <x-ui.button variant="ghost" wire:click="$set('showEmail', false)">Cancel</x-ui.button>
        @if ($email['from'] !== null && ! $email['reconnect'])
            <x-ui.button type="submit" form="email-form" variant="primary" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled" wire:target="sendEmail,emailFiles">
                <span wire:loading.remove wire:target="sendEmail">Send</span><span wire:loading wire:target="sendEmail">Sending…</span>
            </x-ui.button>
        @endif
    </x-slot:footer>
</x-ui.modal>
