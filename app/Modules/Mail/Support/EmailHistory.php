<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Auth\Models\User;
use App\Modules\Core\Support\Live;
use App\Modules\Leads\Models\Lead;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Sales\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The emails shown on a lead and on a client. A lead's are for whoever may
 * `update` it (the screen checks). On a client, the people looking after it
 * see every email with it and its enquiries; front sales sees only the ones
 * from its own mailbox and of the enquiries it works, as it sees only its
 * own sales there.
 */
final class EmailHistory
{
    /** @return Collection<int, EmailThread> */
    public static function forLead(Lead $lead): Collection
    {
        if (! Gmail::ready()) {
            return new Collection;
        }

        return self::load(EmailThread::query()->where('lead_id', $lead->getKey()));
    }

    /**
     * @param  list<int>  $leadIds  the client's enquiries the viewer sees
     * @param  list<int>  $workedLeadIds  those of them the viewer may `update` (their own, their team's as a Manager)
     * @return Collection<int, EmailThread>
     */
    public static function forClient(Client $client, User $viewer, bool $care, array $leadIds, array $workedLeadIds = []): Collection
    {
        if (! Gmail::ready()) {
            return new Collection;
        }

        $query = EmailThread::query()->where(fn (Builder $about): Builder => $about
            ->where('client_id', $client->getKey())
            ->when($leadIds !== [], fn (Builder $leads): Builder => $leads->orWhereIn('lead_id', $leadIds)));

        // Front sales: what went out from its own mailbox, and the emails of the enquiries it works.
        if (! $care) {
            $query->where(fn (Builder $own): Builder => $own
                ->where('user_id', $viewer->getKey())
                ->when($workedLeadIds !== [], fn (Builder $worked): Builder => $worked->orWhereIn('lead_id', $workedLeadIds)));
        }

        return self::load($query);
    }

    /**
     * @param  Builder<EmailThread>  $query
     * @return Collection<int, EmailThread>
     */
    private static function load(Builder $query): Collection
    {
        return $query->with(['messages.sender', 'user'])->latest('last_message_at')->latest('id')->limit(50)->get();
    }

    /**
     * Whether this person may read one conversation, by the same rules as the Emails tabs: their own mailbox; a
     * lead's for whoever may `update` the lead; a client's for the people looking after it (`care`), or front
     * sales for the enquiry it works.
     */
    public static function canSee(EmailThread $thread, User $user): bool
    {
        if ((int) $thread->user_id === (int) $user->getKey() || $user->isGlobalAdmin()) {
            return true;
        }

        $lead = $thread->lead_id !== null ? Lead::query()->find($thread->lead_id) : null;

        if ($lead !== null && $user->can('update', $lead)) {
            return true;
        }

        $client = $thread->client_id !== null ? Client::query()->find($thread->client_id) : null;

        return $client !== null && $user->can('care', $client);
    }

    /**
     * Every conversation this person may read in the brand, for the Emails screen: their own mailbox, the leads
     * they work, the clients they look after. Unread of their own first.
     *
     * @return Builder<EmailThread>
     */
    public static function visibleTo(User $user): Builder
    {
        $query = EmailThread::query();

        if ($user->isGlobalAdmin()) {
            return $query;
        }

        $leads = Lead::query()->workedBy($user)->select('id');
        $clients = Client::query()->inCareOf($user)->select('id');

        return $query->where(fn (Builder $mine): Builder => $mine
            ->where('user_id', $user->getKey())
            ->orWhereIn('lead_id', $leads)
            // A client's conversations for the people looking after it (front sales: its own above, and its leads').
            ->orWhereIn('client_id', $clients));
    }

    /**
     * The person opened these conversations: what came to their own mailbox is read now.
     *
     * @param  Collection<int, EmailThread>  $threads
     */
    public static function markRead(User $user, Collection $threads): void
    {
        if (! Gmail::syncReady()) {
            return;
        }

        $ids = $threads->filter(fn (EmailThread $thread): bool => (int) $thread->user_id === (int) $user->getKey() && $thread->unread)->modelKeys();

        if ($ids !== []) {
            EmailThread::query()->whereKey($ids)->update(['unread' => false]);
            Live::touchChat((int) $threads->first()?->brand_id);
        }
    }

    /** How many conversations of this person's own mailbox wait to be read, in the current brand. */
    public static function unread(User $user): int
    {
        return Gmail::syncReady() ? EmailThread::query()->where('user_id', $user->getKey())->where('unread', true)->count() : 0;
    }
}
