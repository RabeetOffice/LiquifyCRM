<div class="flex flex-col gap-6" data-live-refresh>
    <x-ui.page-header title="People" subtitle="Everyone who can sign in. Admins see every brand; Managers and Agents work inside the brand and department you give them.">
        <x-slot:actions>
            @can('create', \App\Modules\Auth\Models\User::class)
                <x-ui.button variant="primary" icon="heroicon-o-user-plus" :href="route('admin.people.create')">Add person</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="lq-tabs" role="tablist">
            @foreach (array_filter(['all' => 'Everyone', 'admins' => 'Admins', 'staff' => $counts['staff'] > 0 || $tab === 'staff' ? 'IT and website leads' : null, 'managers' => 'Managers', 'agents' => 'Agents', 'gmail' => $gmailOn ? 'Gmail connected' : null]) as $key => $label)
                <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" @class(['lq-tab', 'lq-tab-active' => $tab === $key]) aria-selected="{{ $tab === $key ? 'true' : 'false' }}">
                    {{ $label }} <span class="lq-muted lq-tabular">{{ $counts[$key] }}</span>
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($brands !== [])
                <x-ui.select wire:model.live="brandFilter" placeholder="Every brand" class="lq-input-sm" style="width: 12rem" aria-label="Brand">
                    @foreach ($brands as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-ui.select>
            @endif
            <div class="relative w-full sm:w-64">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 lq-muted" />
                <input type="search" wire:model.live.debounce.300ms="search" class="lq-input lq-input-sm" style="padding-inline-start: 2.25rem" placeholder="Name, email or designation…">
            </div>
        </div>
    </div>

    <x-ui.card flush>
        @if ($people->isEmpty())
            <x-ui.empty title="Nobody here yet" description="Add a Manager or an Agent and place them in a brand, or add another Admin." icon="heroicon-o-users">
                @can('create', \App\Modules\Auth\Models\User::class)
                    <x-ui.button variant="primary" icon="heroicon-o-user-plus" :href="route('admin.people.create')">Add person</x-ui.button>
                @endcan
            </x-ui.empty>
        @else
            <div class="lq-table-wrap">
                <table class="lq-table lq-table-rows">
                    <thead>
                        <tr>
                            <x-ui.sort-th field="name" :sort="$sort" :direction="$direction" label="Person" />
                            <th>Role</th>
                            <th>Works in</th>
                            <th>Status</th>
                            <x-ui.sort-th field="last_login_at" :sort="$sort" :direction="$direction" label="Last sign-in" class="lq-col-wide" />
                            <th class="lq-table-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($people as $person)
                            @php
                                $memberships = $person->memberships;
                                $firstRole = $memberships->first()?->role;
                            @endphp
                            <tr wire:key="person-{{ $person->getKey() }}">
                                <td class="lq-td-person">
                                    <span class="lq-person">
                                        <x-ui.avatar :name="$person->name" :src="$person->avatarUrl()" />
                                        <span class="min-w-0">
                                            <span class="lq-cell-title">{{ $person->name }}</span>
                                            <span class="lq-cell-sub" title="{{ $person->email }}">{{ $person->designation ? $person->designation.' · ' : '' }}{{ $person->email }}</span>
                                        </span>
                                    </span>
                                </td>
                                <td>
                                    @if ($person->role)
                                        <x-ui.badge :color="$person->role->getColor()" :icon="$person->isSuperAdmin() ? 'heroicon-m-shield-check' : null">{{ $person->role->getLabel() }}</x-ui.badge>
                                    @elseif ($firstRole)
                                        {{-- Each brand has its own role: a Manager in one and an Agent in another shows both. --}}
                                        <span class="flex flex-wrap gap-1">
                                            @foreach ($memberships->pluck('role')->unique(fn ($role) => $role->value)->sortBy(fn ($role) => $role === \App\Modules\Core\Enums\BrandRole::Manager ? 0 : 1) as $role)
                                                <x-ui.badge :color="$role->getColor()">{{ $role->getLabel() }}</x-ui.badge>
                                            @endforeach
                                        </span>
                                    @else
                                        <span class="lq-muted">No role yet</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($person->isGlobalAdmin())
                                        <span class="lq-muted">Every brand</span>
                                    @elseif ($person->isIt())
                                        <span class="lq-muted">People and System</span>
                                    @elseif ($person->isWebsiteLeads())
                                        <span class="lq-muted">Website leads</span>
                                    @elseif ($memberships->isEmpty())
                                        <span class="lq-muted">—</span>
                                    @elseif ($memberships->filter(fn ($membership) => $membership->brand)->count() === 1)
                                        @php $membership = $memberships->first(fn ($item) => $item->brand); @endphp
                                        <{{ $linkBrands ? 'a' : 'span' }} @if ($linkBrands) href="{{ route('brand.members.index', ['brand' => $membership->brand->slug]) }}" wire:navigate @endif class="lq-badge lq-badge-brand" title="{{ $membership->role->getLabel() }} in {{ $membership->brand->name }}">
                                            <x-ui.avatar :name="$membership->brand->name" :src="$membership->brand->avatarUrl()" :color="$membership->brand->primaryColor()" :tile="$membership->brand->tileColor()" size="xs" brand />
                                            {{ $membership->brand->name }}
                                        </{{ $linkBrands ? 'a' : 'span' }}>
                                    @else
                                        {{-- Several brands: their marks side by side, the brand and role on hover; the list is on Edit. --}}
                                        @php $shown = $memberships->filter(fn ($membership) => $membership->brand)->sortBy(fn ($membership) => $membership->brand->name); @endphp
                                        <{{ $linkBrands ? 'a' : 'span' }} @if ($linkBrands) href="{{ route('admin.people.edit', ['userId' => $person->getKey()]) }}" wire:navigate @endif class="lq-brand-stack" title="{{ $shown->map(fn ($membership) => $membership->role->getLabel().' in '.$membership->brand->name)->implode("\n") }}">
                                            <span class="lq-brand-stack-marks">
                                                @foreach ($shown->take(4) as $membership)
                                                    <x-ui.avatar :name="$membership->brand->name" :src="$membership->brand->avatarUrl()" :color="$membership->brand->primaryColor()" :tile="$membership->brand->tileColor()" size="xs" brand />
                                                @endforeach
                                            </span>
                                            <span>{{ $shown->count() }} brands</span>
                                        </{{ $linkBrands ? 'a' : 'span' }}>
                                    @endif
                                </td>
                                <td>
                                    <span class="lq-person-status">
                                        <x-ui.badge :color="$person->status->getColor()">{{ $person->status->getLabel() }}</x-ui.badge>
                                        @if ($gmailOn)
                                            @php $mailbox = $gmail->get($person->getKey()); @endphp
                                            @if ($mailbox === null)
                                                <span class="lq-gmail-tag lq-gmail-tag-off" title="Gmail not connected"><x-ui.brand-icon name="gmail" /> Not connected</span>
                                            @elseif ($mailbox->status === \App\Modules\Mail\Models\MailAccount::RECONNECT)
                                                <span class="lq-gmail-tag lq-gmail-tag-warn" title="Google stopped accepting {{ $mailbox->address }}: they need to connect again"><x-ui.brand-icon name="gmail" /> Needs connecting again</span>
                                            @else
                                                <span class="lq-gmail-tag" title="{{ $mailbox->address }}{{ $mailbox->getAttribute('synced_at') ? ' · checked '.$mailbox->getAttribute('synced_at')->diffForHumans() : '' }}{{ $mailbox->last_error ? ' · '.$mailbox->last_error : '' }}"><x-ui.brand-icon name="gmail" /> <span class="lq-gmail-tag-text">{{ $mailbox->address }}</span></span>
                                            @endif
                                        @endif
                                    </span>
                                </td>
                                <td class="lq-muted whitespace-nowrap lq-col-wide">{{ $person->last_login_at?->diffForHumans() ?? 'never' }}</td>
                                <td class="lq-table-end">
                                    <div class="lq-row-tools">
                                        @can('update', $person)
                                            <x-ui.button size="sm" variant="ghost" :href="route('admin.people.edit', ['userId' => $person->getKey()])" icon="heroicon-o-pencil-square">Edit</x-ui.button>
                                        @endcan
                                        @can('changePassword', $person)
                                            <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon" wire:click="openPassword({{ $person->getKey() }})" title="Set a new password" aria-label="Set a new password for {{ $person->name }}"><x-heroicon-o-key /></button>
                                        @endcan
                                        @if ($canDisconnect && $gmail->has($person->getKey()))
                                            @can('update', $person)
                                                <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon" wire:click="confirmDisconnectGmail({{ $person->getKey() }})" title="Disconnect their Gmail" aria-label="Disconnect {{ $person->name }}'s Gmail"><x-heroicon-o-link-slash /></button>
                                            @endcan
                                        @endif
                                        @can('suspend', $person)
                                            @php $toggle = $person->isSuspended() ? 'Reactivate' : 'Suspend'; @endphp
                                            <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon" wire:click="confirmToggle({{ $person->getKey() }})" title="{{ $toggle }}" aria-label="{{ $toggle }} {{ $person->name }}">@svg($person->isSuspended() ? 'heroicon-o-check-circle' : 'heroicon-o-no-symbol')</button>
                                        @endcan
                                        @can('delete', $person)
                                            <button type="button" class="lq-btn lq-btn-ghost lq-btn-icon lq-btn-icon-danger" wire:click="confirmDelete({{ $person->getKey() }})" title="Remove" aria-label="Remove {{ $person->name }}"><x-heroicon-o-trash /></button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $people->links('pagination.lq') }}
        @endif
    </x-ui.card>

    <x-ui.modal model="showPassword" :title="$passwordPerson ? 'New password for '.$passwordPerson->name : 'New password'" description="They are signed out everywhere and told on the bell. Give them the new password securely." size="sm">
        <form wire:submit="savePassword" id="set-password" class="flex flex-col gap-4">
            <x-ui.field label="New password" name="newPassword" required :help="'At least '.($passwordPerson && ($passwordPerson->isGlobalAdmin() || $passwordPerson->isIt()) ? '12' : '10').' characters with letters and numbers.'">
                <x-ui.input type="password" wire:model="newPassword" name="newPassword" autocomplete="new-password" required />
            </x-ui.field>
            <x-ui.field label="Type it again" name="newPassword_confirmation" required>
                <x-ui.input type="password" wire:model="newPassword_confirmation" name="newPassword_confirmation" autocomplete="new-password" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="open = false">Cancel</x-ui.button>
            <x-ui.button type="submit" form="set-password" variant="primary" wire:loading.attr="disabled" wire:target="savePassword">Set password</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.confirm :confirm="$confirm" />
</div>
