<?php

declare(strict_types=1);

namespace App\Modules\Mail\Livewire\App;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Livewire\Concerns\WithToasts;
use App\Modules\Leads\Models\Lead;
use App\Modules\Mail\Livewire\Concerns\SendsEmails;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\EmailHistory;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Sales\Models\Client;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Emails (Gmail phase 2, 16 Dec 2026; laid out like Gmail at the user's request the same day): on the left every
 * email conversation with a lead or a client this person may read (EmailHistory::visibleTo), unread ones bold and
 * first; on the right the open conversation as a chat (their emails left, ours right) with Reply under it. Opening
 * a conversation of one's own mailbox marks it read.
 */
#[Layout('components.layouts.app')]
#[Title('Emails')]
final class EmailsInbox extends Component
{
    use AuthorizesRequests;
    use SendsEmails;
    use WithFileUploads;
    use WithPagination;
    use WithToasts;

    public Brand $brand;

    /** all, unread, mine (my mailbox), in (they wrote last) or out (we wrote last) */
    #[Url(except: 'all')]
    public string $view = 'all';

    #[Url(except: '')]
    public string $search = '';

    /** The conversation open on the right. */
    #[Url(as: 'open', except: null)]
    public ?int $thread = null;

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

    public function openThread(int $threadId): void
    {
        $thread = EmailThread::query()->findOrFail($threadId);
        abort_unless(EmailHistory::canSee($thread, $this->user()), 404);

        $this->thread = (int) $thread->getKey();
        $this->showEmail = false;
        $this->reset('emailCc', 'emailSubject', 'emailBody', 'emailFiles', 'emailStored', 'emailReplyTo');
    }

    public function closeThread(): void
    {
        $this->thread = null;
    }

    /** Reply under the open conversation: the subject and the conversation are filled in, the words are the person's. */
    public function startReply(): void
    {
        $open = $this->openOne() ?? abort(404);
        $this->replyEmail((int) $open->getKey());
    }

    public function cancelReply(): void
    {
        $this->reset('emailCc', 'emailSubject', 'emailBody', 'emailFiles', 'emailStored', 'emailReplyTo');
        $this->resetErrorBag();
    }

    protected function emailAbout(): Lead|Client
    {
        $open = $this->openOne() ?? abort(404);

        return $open->lead ?? $open->client ?? abort(404);
    }

    protected function emailSent(): void
    {
        // The new email shows in the open conversation; the list moves it to the top.
    }

    public function render(): View
    {
        $user = $this->user();
        $view = in_array($this->view, ['all', 'unread', 'mine', 'in', 'out'], true) ? $this->view : 'all';
        $sync = Gmail::syncReady();
        $words = trim($this->search);
        $like = '%'.addcslashes($words, '%_\\').'%';

        $open = $this->openOne();

        // Opened: what came to this person's own mailbox is read now, before the list is drawn (so it is not bold).
        if ($open !== null && $sync && $open->unread && (int) $open->user_id === (int) $user->getKey()) {
            EmailHistory::markRead($user, new Collection([$open]));
            $open->unread = false;
        }

        $threads = EmailHistory::visibleTo($user)
            ->with(['lead.status', 'client', 'user', 'messages' => fn ($query) => $query->reorder()->latest('sent_at')->limit(1)])
            ->withCount('messages')
            ->when($view === 'mine', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->when($view === 'unread' && $sync, fn (Builder $query): Builder => $query->where('user_id', $user->getKey())->where('unread', true))
            ->when($view === 'in' && $sync, fn (Builder $query): Builder => $query->whereNotNull('last_inbound_at')->whereColumn('last_inbound_at', '>=', 'last_message_at'))
            ->when($view === 'out' && $sync, fn (Builder $query): Builder => $query->where(fn (Builder $out): Builder => $out->whereNull('last_inbound_at')->orWhereColumn('last_inbound_at', '<', 'last_message_at')))
            ->when($words !== '', fn (Builder $query): Builder => $query->where(fn (Builder $match): Builder => $match
                ->where('subject', 'like', $like)
                ->orWhereHas('lead', fn (Builder $lead): Builder => $lead->where('name', 'like', $like))
                ->orWhereHas('client', fn (Builder $client): Builder => $client->where('name', 'like', $like))))
            ->when($sync, fn (Builder $query): Builder => $query->orderByRaw('case when user_id = ? and unread = 1 then 0 else 1 end', [$user->getKey()]))
            ->latest('last_message_at')
            ->latest('id')
            ->paginate(30);

        $about = $open === null ? null : ($open->lead ?? $open->client);
        $account = Gmail::accountOf($user);
        $canReply = $open !== null && $about !== null && (int) $open->user_id === (int) $user->getKey() && $this->canEmail($about);

        return view('gmail::livewire.app.emails-inbox', [
            'threads' => $threads,
            'shownView' => $view,
            'unread' => EmailHistory::unread($user),
            'account' => $account,
            'needsRead' => $account !== null && ! $account->hasScope(Gmail::SCOPE_READ),
            'reconnect' => $account !== null && $account->status === MailAccount::RECONNECT,
            'open' => $open,
            'about' => $about,
            'canReply' => $canReply,
            'canOpenRecord' => $about !== null && $user->can('view', $about),
            'recordUrl' => $about === null ? null : ($about instanceof Lead
                ? route('brand.leads.show', ['brand' => $this->brand->slug, 'lead' => $about, 'tab' => 'emails'])
                : route('brand.clients.show', ['brand' => $this->brand->slug, 'client' => $about, 'tab' => 'emails'])),
            'email' => $canReply ? [
                'from' => $account?->address,
                'reconnect' => $account !== null && $account->status === MailAccount::RECONNECT,
                'to' => (string) $about->email,
                'name' => $about->name,
                'draftKey' => 'email:'.$user->getKey().':thread:'.$open->getKey(),
                'extras' => $this->emailExtras($about),
            ] : null,
        ]);
    }

    /** The open conversation, if this person may read it. */
    private function openOne(): ?EmailThread
    {
        if ($this->thread === null) {
            return null;
        }

        $thread = EmailThread::query()->with(['messages.sender', 'lead', 'client', 'user'])->find($this->thread);

        if ($thread === null || ! EmailHistory::canSee($thread, $this->user())) {
            $this->thread = null;

            return null;
        }

        return $thread;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
