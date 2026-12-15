<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Auth\Models\User;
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
}
