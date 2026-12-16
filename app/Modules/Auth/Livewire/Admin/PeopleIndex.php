<?php

declare(strict_types=1);

namespace App\Modules\Auth\Livewire\Admin;

use App\Modules\Auth\Actions\SetPersonPassword;
use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Enums\BrandRole;
use App\Modules\Core\Enums\GlobalRole;
use App\Modules\Core\Enums\MembershipStatus;
use App\Modules\Core\Livewire\Concerns\WithConfirmation;
use App\Modules\Core\Livewire\Concerns\WithTableState;
use App\Modules\Core\Livewire\Concerns\WithToasts;
use App\Modules\Core\Support\Audit;
use App\Modules\Mail\Actions\DisconnectMailbox;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\Gmail;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Everyone who can sign in, across all brands: Super Admins, Admins, IT,
 * Website leads people, Managers and Agents. Super Admins and Admins add and
 * manage them here; a Super Admin is protected and can only be changed by
 * themselves. IT reads the list and sets passwords (27 Oct 2026).
 */
#[Layout('components.layouts.app')]
#[Title('People')]
final class PeopleIndex extends Component
{
    use AuthorizesRequests;
    use WithConfirmation;
    use WithTableState;
    use WithToasts;

    /** all | admins | staff (IT and Website leads) | managers | agents */
    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(as: 'brand', except: '')]
    public string $brandFilter = '';

    /** The person whose password is being set; chosen on the server after the check. */
    #[Locked]
    public ?int $passwordFor = null;

    public bool $showPassword = false;

    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function updatedBrandFilter(): void
    {
        $this->resetPage();
    }

    public function confirmToggle(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->authorize('suspend', $user);

        $suspending = ! $user->isSuspended();

        $this->askConfirmation('toggleStatus', [$userId], ($suspending ? 'Suspend ' : 'Reactivate ').$user->name.'?', $suspending ? 'They cannot sign in until reactivated.' : 'They can sign in again.', $suspending ? 'Suspend' : 'Reactivate', $suspending ? 'danger' : 'primary');
    }

    public function toggleStatus(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->authorize('suspend', $user);

        $suspending = ! $user->isSuspended();
        $user->forceFill(['status' => $suspending ? MembershipStatus::Suspended : MembershipStatus::Active])->save();

        Audit::log($suspending ? 'members.suspended' : 'members.reactivated', $user, ['email' => $user->email], ($suspending ? 'Suspended ' : 'Reactivated ').$user->name, logName: 'members');

        $this->toastSuccess($suspending ? 'Account suspended' : 'Account reactivated');
    }

    /** Gmail on People (user request, 16 Dec 2026): an Admin sees who connected and can disconnect anybody they may edit. */
    public function confirmDisconnectGmail(int $userId): void
    {
        $user = $this->gmailPerson($userId);
        $address = (string) MailAccount::query()->where('user_id', $user->getKey())->value('address');

        $this->askConfirmation('disconnectGmail', [$userId], 'Disconnect '.$user->name.'\'s Gmail?', $address.' stops sending and receiving through LiquifyCRM. Emails already kept stay on their leads and clients, and they can connect again on their profile.', 'Disconnect', 'danger');
    }

    public function disconnectGmail(int $userId, DisconnectMailbox $disconnect): void
    {
        $user = $this->gmailPerson($userId);
        /** @var User $actor */
        $actor = auth()->user();
        $disconnect->handle($user, $actor);

        $this->toastSuccess('Gmail disconnected', $user->name.' was told on the bell.');
    }

    private function gmailPerson(int $userId): User
    {
        abort_unless(Gmail::ready() && (bool) auth()->user()?->isGlobalAdmin(), 403);
        $user = User::query()->findOrFail($userId);
        $this->authorize('update', $user);

        return $user;
    }

    public function confirmDelete(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->authorize('delete', $user);

        $this->askConfirmation('delete', [$userId], 'Remove '.$user->name.'?', 'Their access ends immediately. The account is kept so history stays readable.', 'Remove', 'danger', password: true);
    }

    public function delete(int $userId): void
    {
        $this->ensureConfirmed();

        $user = User::query()->findOrFail($userId);
        $this->authorize('delete', $user);

        $user->delete();

        Audit::log('members.removed', $user, ['email' => $user->email, 'role' => $user->role?->value], 'Removed '.$user->name, logName: 'members');

        $this->toastSuccess($user->name.' removed');
    }

    /** Set somebody's password (Admins and IT, UserPolicy::changePassword). */
    public function openPassword(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->authorize('changePassword', $user);

        $this->passwordFor = (int) $user->getKey();
        $this->reset('newPassword', 'newPassword_confirmation');
        $this->resetErrorBag();
        $this->showPassword = true;
    }

    public function savePassword(SetPersonPassword $setPassword): void
    {
        $user = User::query()->findOrFail((int) $this->passwordFor);
        $this->authorize('changePassword', $user);

        $this->validate(
            ['newPassword' => ['required', 'string', SetPersonPassword::rule($user), 'confirmed']],
            ['newPassword.confirmed' => 'The two passwords are not the same.'],
            ['newPassword' => 'new password'],
        );

        /** @var User $actor */
        $actor = auth()->user();
        $setPassword->handle($user, $this->newPassword, $actor);

        $this->reset('newPassword', 'newPassword_confirmation', 'passwordFor', 'showPassword');
        $this->toastSuccess('New password set for '.$user->name, 'They were signed out everywhere. Give them the new password securely.');
    }

    public function render(): View
    {
        $like = '%'.$this->search.'%';
        $brandId = ctype_digit($this->brandFilter) ? (int) $this->brandFilter : null;
        $globalRoles = [GlobalRole::SuperAdmin->value, GlobalRole::Admin->value];
        $otherRoles = [GlobalRole::It->value, GlobalRole::WebsiteLeads->value];

        $inRole = fn (BrandRole $role): callable => fn (Builder $query): Builder => $query
            ->withoutGlobalScopes()
            ->where('role', $role->value)
            ->when($brandId !== null, fn (Builder $q): Builder => $q->where('brand_id', $brandId));

        $people = User::query()
            ->with(['memberships' => function (Relation $query): void {
                $query->withoutGlobalScopes()->with('brand');
            }])
            ->when($this->tab === 'admins', fn (Builder $query): Builder => $query->whereIn('role', $globalRoles))
            ->when($this->tab === 'staff', fn (Builder $query): Builder => $query->whereIn('role', $otherRoles))
            ->when($this->tab === 'gmail' && Gmail::ready(), fn (Builder $query): Builder => $query->whereIn('id', MailAccount::query()->select('user_id')))
            ->when($this->tab === 'managers', fn (Builder $query): Builder => $query->whereHas('memberships', $inRole(BrandRole::Manager)))
            ->when($this->tab === 'agents', fn (Builder $query): Builder => $query->whereHas('memberships', $inRole(BrandRole::Agent)))
            ->when($brandId !== null && ! in_array($this->tab, ['managers', 'agents'], true), fn (Builder $query): Builder => $query->whereHas('memberships', fn (Builder $q): Builder => $q->withoutGlobalScopes()->where('brand_id', $brandId)))
            ->when($this->search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $q): Builder => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('designation', 'like', $like)))
            ->orderBy($this->sortColumn(['name', 'email', 'last_login_at', 'created_at'], 'name'), $this->sortDirection())
            ->paginate($this->perPage);

        return view('auth::livewire.admin.people-index', [
            'people' => $people,
            'brands' => Brand::query()->orderBy('name')->pluck('name', 'id')->all(),
            'passwordPerson' => $this->showPassword && $this->passwordFor !== null ? User::query()->find($this->passwordFor) : null,
            // IT opens no brand, so the brands are names, not links.
            'linkBrands' => (bool) auth()->user()?->isGlobalAdmin(),
            // Each person's Gmail (address and status), for the badge and the Gmail tab.
            'gmail' => Gmail::ready() ? MailAccount::query()->whereIn('user_id', $people->getCollection()->modelKeys())->get(['user_id', 'address', 'status', 'last_error', ...(Gmail::syncReady() ? ['synced_at'] : [])])->keyBy('user_id') : collect(),
            'gmailOn' => Gmail::ready(),
            'canDisconnect' => Gmail::ready() && (bool) auth()->user()?->isGlobalAdmin(),
            'counts' => [
                'all' => User::query()->count(),
                'admins' => User::query()->whereIn('role', $globalRoles)->count(),
                'staff' => User::query()->whereIn('role', $otherRoles)->count(),
                'managers' => User::query()->whereHas('memberships', fn (Builder $q): Builder => $q->withoutGlobalScopes()->where('role', BrandRole::Manager->value))->count(),
                'agents' => User::query()->whereHas('memberships', fn (Builder $q): Builder => $q->withoutGlobalScopes()->where('role', BrandRole::Agent->value))->count(),
                'gmail' => Gmail::ready() ? MailAccount::query()->count() : 0,
            ],
        ]);
    }
}
