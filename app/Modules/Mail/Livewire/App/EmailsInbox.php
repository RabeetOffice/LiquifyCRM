<?php

declare(strict_types=1);

namespace App\Modules\Mail\Livewire\App;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\EmailHistory;
use App\Modules\Mail\Support\Gmail;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Emails (Gmail phase 2, 16 Dec 2026): every email conversation with a lead or a client this person may read
 * (EmailHistory::visibleTo), the unread ones of their own mailbox first. A row opens the lead or client on its
 * Emails tab, where it is read and answered.
 */
#[Layout('components.layouts.app')]
#[Title('Emails')]
final class EmailsInbox extends Component
{
    use WithPagination;

    public Brand $brand;

    /** all, unread or mine */
    #[Url(except: 'all')]
    public string $view = 'all';

    #[Url(except: '')]
    public string $search = '';

    public function mount(Brand $brand): void
    {
        abort_unless(Gmail::ready(), 404);
        $this->brand = $brand;
    }

    public function paginationView(): string
    {
        return 'pagination.lq';
    }

    public function updatedView(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $user = $this->user();
        $view = in_array($this->view, ['all', 'unread', 'mine'], true) ? $this->view : 'all';
        $sync = Gmail::syncReady();
        $words = trim($this->search);

        $threads = EmailHistory::visibleTo($user)
            ->with(['lead.status', 'client', 'user', 'messages' => fn ($query) => $query->reorder()->latest('sent_at')->limit(1)])
            ->when($view === 'mine', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->when($view === 'unread' && $sync, fn (Builder $query): Builder => $query->where('user_id', $user->getKey())->where('unread', true))
            ->when($words !== '', fn (Builder $query): Builder => $query->where(fn (Builder $match): Builder => $match
                ->where('subject', 'like', '%'.addcslashes($words, '%_\\').'%')
                ->orWhereHas('lead', fn (Builder $lead): Builder => $lead->where('name', 'like', '%'.addcslashes($words, '%_\\').'%'))
                ->orWhereHas('client', fn (Builder $client): Builder => $client->where('name', 'like', '%'.addcslashes($words, '%_\\').'%'))))
            ->when($sync, fn (Builder $query): Builder => $query->orderByRaw('case when user_id = ? and unread = 1 then 0 else 1 end', [$user->getKey()]))
            ->latest('last_message_at')
            ->latest('id')
            ->paginate(25);

        $account = Gmail::accountOf($user);

        return view('gmail::livewire.app.emails-inbox', [
            'threads' => $threads,
            'shownView' => $view,
            'unread' => EmailHistory::unread($user),
            'account' => $account,
            'receiving' => $account !== null && Gmail::reads($account),
            'needsRead' => $account !== null && ! $account->hasScope(Gmail::SCOPE_READ),
            'reconnect' => $account !== null && $account->status === MailAccount::RECONNECT,
            'link' => fn (EmailThread $thread): ?string => match (true) {
                $thread->lead !== null && $user->can('view', $thread->lead) => route('brand.leads.show', ['brand' => $this->brand->slug, 'lead' => $thread->lead, 'tab' => 'emails']),
                $thread->client !== null && $user->can('view', $thread->client) => route('brand.clients.show', ['brand' => $this->brand->slug, 'client' => $thread->client, 'tab' => 'emails']),
                default => null,
            },
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
