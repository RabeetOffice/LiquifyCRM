<div class="flex flex-col gap-6" data-live-refresh>
    <x-ui.page-header title="Email templates" subtitle="Ready-made emails for {{ $brand->name }}: a welcome, a quote, a follow-up. Everybody in the brand picks them in the email sheet; their name and the rest fill in by themselves.">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="heroicon-o-plus" wire:click="add">Add template</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card flush>
        @if ($templates->isEmpty())
            <x-ui.empty icon="heroicon-o-document-duplicate" title="No templates yet" description="Write the emails the team sends again and again once, with {name} where their name goes.">
                <x-slot:actions><x-ui.button variant="secondary" icon="heroicon-o-plus" wire:click="add">Add template</x-ui.button></x-slot:actions>
            </x-ui.empty>
        @else
            <ul class="lq-tpl-list">
                @foreach ($templates as $template)
                    <li class="lq-tpl" wire:key="tpl-{{ $template->getKey() }}">
                        <span class="lq-tpl-icon"><x-heroicon-o-document-text /></span>
                        <div class="min-w-0 flex-1">
                            <p class="lq-tpl-name">{{ $template->name }}</p>
                            <p class="lq-tpl-subject">{{ $template->subject }}</p>
                            <p class="lq-tpl-body">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $template->body), 180) }}</p>
                            <p class="lq-tpl-meta">{{ $template->author?->name ?? 'Someone removed' }} · {{ $template->updated_at?->diffForHumans() }}</p>
                        </div>
                        <div class="lq-row-tools">
                            <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon" wire:click="edit({{ $template->getKey() }})" title="Change" aria-label="Change {{ $template->name }}"><x-heroicon-o-pencil-square /></button>
                            <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon lq-btn-icon-danger" wire:click="remove({{ $template->getKey() }})" wire:confirm="Remove the template {{ $template->name }}?" title="Remove" aria-label="Remove {{ $template->name }}"><x-heroicon-o-trash /></button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    <x-ui.modal model="showForm" :title="$editing ? 'Change the template' : 'Add a template'" description="Words in curly brackets fill in by themselves when somebody uses it." size="md">
        <form wire:submit="save" class="lq-form" id="template-form">
            <x-ui.field label="Name" name="name" required help="Only the team sees it, in the email sheet.">
                <x-ui.input wire:model="name" name="name" maxlength="120" placeholder="Welcome after the first call" />
            </x-ui.field>
            <x-ui.field label="Subject" name="subject" required>
                <x-ui.input wire:model="subject" name="subject" maxlength="200" placeholder="Lovely to speak with you, {first_name}" />
            </x-ui.field>
            <x-ui.field label="Message" name="body" required>
                <textarea class="lq-input" rows="10" wire:model="body" name="body" id="body" placeholder="Hi {first_name},&#10;&#10;Thank you for your time today…&#10;&#10;{my_first_name}"></textarea>
            </x-ui.field>
            <div class="lq-tpl-help">
                <p class="lq-help">You can use:</p>
                <ul>
                    @foreach ($placeholders as $word => $means)
                        <li><code class="lq-code">{{ $word }}</code> {{ $means }}</li>
                    @endforeach
                </ul>
            </div>
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" wire:click="$set('showForm', false)">Cancel</x-ui.button>
            <x-ui.button type="submit" form="template-form" variant="primary" wire:loading.attr="disabled" wire:target="save">Save</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
