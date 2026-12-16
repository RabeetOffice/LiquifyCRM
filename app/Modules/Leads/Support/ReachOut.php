<?php

declare(strict_types=1);

namespace App\Modules\Leads\Support;

use App\Modules\Auth\Models\User;
use App\Modules\Leads\Models\Lead;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Meta\Models\Message;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Support\ClientCare;
use App\Modules\Sales\Support\SalePayments;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Who should hear from us (user request, 16 Dec 2026): leads left in the middle, nobody answering for days, a
 * person gone quiet for a month, a client nobody spoke to in weeks or with money still to come. Worked out from
 * what is already recorded (chat messages, emails, notes, stage moves, follow-ups, payments), whether or not
 * Gmail is connected; no table of its own.
 *
 * "Our last contact" is the latest of: a message we sent (not a team note), an email sent from LiquifyCRM, a
 * note, a stage move, a follow-up done. "Theirs" is the latest message from them.
 */
final class ReachOut
{
    public const UNANSWERED_HOURS = 2;

    public const NEW_HOURS = 2;

    public const QUIET_DAYS = 3;

    public const GONE_DAYS = 30;

    public const CLIENT_QUIET_DAYS = 14;

    public const CLIENT_PAYMENT_DAYS = 30;

    /** Switched on in .env (LIQUIFY_REACH_OUT): off until phone calls are recorded, see config/liquify.php. */
    public static function enabled(): bool
    {
        return (bool) config('liquify.reach_out', false);
    }

    /** Leads further back than this are history, not a list to work. */
    private const LOOK_BACK_DAYS = 180;

    private const MAX = 400;

    /** What the team does that counts as being in touch. */
    public const TEAM_EVENTS = ['leads.note_added', 'leads.status_changed', 'mail.sent', 'leads.follow_up_done', 'leads.client_handed_over'];

    /**
     * The open leads this person works that need somebody, most urgent first.
     *
     * @return list<array{lead: Lead, level: string, reasons: list<array{level: string, text: string}>, lastTeam: ?CarbonImmutable, lastTheirs: ?CarbonImmutable, next: ?CarbonImmutable}>
     */
    public static function leads(User $user): array
    {
        $leads = Lead::query()
            ->workedBy($user)
            ->unarchived()
            ->open()
            ->where('created_at', '>=', now()->subDays(self::LOOK_BACK_DAYS))
            ->with(['status', 'assignee', 'department'])
            ->latest('last_activity_at')
            ->limit(self::MAX)
            ->get();

        $states = self::forLeads($leads);

        return $leads
            ->map(fn (Lead $lead): array => ['lead' => $lead, ...$states[(int) $lead->getKey()]])
            ->filter(fn (array $row): bool => $row['reasons'] !== [])
            ->sortBy(fn (array $row): array => [self::rank($row['level']), $row['lastTeam']?->getTimestamp() ?? 0])
            ->values()
            ->all();
    }

    /**
     * Each lead's state, keyed by its id.
     *
     * @param  Collection<int, Lead>  $leads
     * @return array<int, array{level: string, reasons: list<array{level: string, text: string}>, lastTeam: ?CarbonImmutable, lastTheirs: ?CarbonImmutable, next: ?CarbonImmutable}>
     */
    public static function forLeads(Collection $leads): array
    {
        $ids = $leads->map(fn (Lead $lead): int => (int) $lead->getKey())->values()->all();

        if ($ids === []) {
            return [];
        }

        $team = self::latest(DB::table('activity_log')
            ->where('subject_type', (new Lead)->getMorphClass())
            ->whereIn('subject_id', $ids)
            ->where('causer_type', (new User)->getMorphClass())
            ->whereIn('event', self::TEAM_EVENTS)
            ->groupBy('subject_id')
            ->selectRaw('subject_id as id, max(created_at) as at'));

        $messages = DB::table('messages')
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->whereIn('conversations.lead_id', $ids)
            ->whereNotIn('messages.kind', ['note', 'event'])
            ->groupBy('conversations.lead_id', 'messages.direction')
            ->selectRaw('conversations.lead_id as id, messages.direction as direction, max(messages.created_at) as at')
            ->get();

        $theirs = [];
        $ours = [];

        foreach ($messages as $row) {
            $at = CarbonImmutable::parse((string) $row->at, 'UTC');
            $row->direction === Message::IN ? $theirs[(int) $row->id] = $at : $ours[(int) $row->id] = $at;
        }

        // Gmail (16 Dec 2026): an email is a message too.
        $emailedUs = [];
        $emailedThem = [];

        if (Gmail::ready()) {
            $emails = DB::table('email_messages')
                ->join('email_threads', 'email_threads.id', '=', 'email_messages.email_thread_id')
                ->whereIn('email_threads.lead_id', $ids)
                ->groupBy('email_threads.lead_id', 'email_messages.direction')
                ->selectRaw('email_threads.lead_id as id, email_messages.direction as direction, max(email_messages.sent_at) as at')
                ->get();

            foreach ($emails as $row) {
                if ($row->at === null) {
                    continue;
                }

                $at = CarbonImmutable::parse((string) $row->at, 'UTC');
                $row->direction === 'in' ? $emailedUs[(int) $row->id] = $at : $emailedThem[(int) $row->id] = $at;
            }
        }

        $next = self::latest(DB::table('tasks')->whereIn('lead_id', $ids)->whereNull('done_at')->groupBy('lead_id')->selectRaw('lead_id as id, min(due_at) as at'));

        $states = [];

        foreach ($leads as $lead) {
            $id = (int) $lead->getKey();
            $lastTeam = self::max(self::max($team[$id] ?? null, $ours[$id] ?? null), $emailedThem[$id] ?? null);
            $states[$id] = self::judge($lead, $lastTeam, self::max($theirs[$id] ?? null, $emailedUs[$id] ?? null), $next[$id] ?? null, $emailedThem[$id] ?? null);
        }

        return $states;
    }

    /**
     * @return array{level: string, reasons: list<array{level: string, text: string}>, lastTeam: ?CarbonImmutable, lastTheirs: ?CarbonImmutable, next: ?CarbonImmutable}
     */
    private static function judge(Lead $lead, ?CarbonImmutable $lastTeam, ?CarbonImmutable $lastTheirs, ?CarbonImmutable $next, ?CarbonImmutable $lastEmail = null): array
    {
        $now = CarbonImmutable::now();
        $reasons = [];

        if ($lastTheirs !== null && ($lastTeam === null || $lastTheirs->greaterThan($lastTeam)) && $lastTheirs->lessThan($now->subHours(self::UNANSWERED_HOURS))) {
            $reasons[] = ['level' => 'urgent', 'text' => 'They wrote '.self::ago($lastTheirs).' and nobody answered'];
        } elseif ($lastTeam === null && $lead->created_at !== null && $lead->created_at->lessThan($now->subHours(self::NEW_HOURS))) {
            $reasons[] = ['level' => 'urgent', 'text' => 'Nobody has contacted them yet: they got in touch '.self::ago($lead->created_at)];
        }

        if ($next !== null && $next->lessThan($now)) {
            $reasons[] = ['level' => 'soon', 'text' => 'Follow-up overdue since '.self::ago($next)];
        }

        $planned = $next !== null && $next->greaterThanOrEqualTo($now);

        // Our email was the last word and no answer came: say so instead of "no contact".
        $unansweredEmail = $lastEmail !== null && $lastEmail->equalTo($lastTeam ?? $lastEmail)
            && ($lastTheirs === null || $lastTheirs->lessThan($lastEmail))
            && $lastEmail->lessThan($now->subDays(self::QUIET_DAYS))
            && $lastEmail->greaterThan($now->subDays(self::GONE_DAYS));

        if ($unansweredEmail && ! $planned) {
            $reasons[] = ['level' => 'soon', 'text' => 'You emailed '.self::ago($lastEmail).' and they have not answered'];
        } elseif ($lastTeam !== null && ! $planned && $lastTeam->lessThan($now->subDays(self::QUIET_DAYS))) {
            $days = (int) $lastTeam->diffInDays($now);
            $reasons[] = $days >= self::GONE_DAYS
                ? ['level' => 'urgent', 'text' => 'Gone quiet: no contact for '.$days.' days']
                : ['level' => 'soon', 'text' => 'No contact for '.$days.' days and nothing planned'];
        }

        $level = 'none';

        foreach ($reasons as $reason) {
            if (self::rank($reason['level']) < self::rank($level)) {
                $level = $reason['level'];
            }
        }

        return ['level' => $level, 'reasons' => $reasons, 'lastTeam' => $lastTeam, 'lastTheirs' => $lastTheirs, 'next' => $next];
    }

    /**
     * The open clients this person sees that nobody spoke to for a while, or that still owe money with no payment
     * lately (only from the sales the person may see).
     *
     * @return list<array{client: Client, level: string, reasons: list<array{level: string, text: string}>, lastTeam: ?CarbonImmutable}>
     */
    public static function clients(User $user): array
    {
        if (! ClientCare::ready()) {
            return [];
        }

        $clients = Client::query()->visibleTo($user)->whereNull('closed_at')->with('owner')->latest('last_sale_at')->limit(self::MAX)->get();
        $ids = $clients->map(fn (Client $client): int => (int) $client->getKey())->values()->all();

        if ($ids === []) {
            return [];
        }

        $onClient = self::latest(DB::table('activity_log')
            ->where('subject_type', (new Client)->getMorphClass())
            ->whereIn('subject_id', $ids)
            ->where('causer_type', (new User)->getMorphClass())
            ->whereNotIn('event', ['clients.secret_viewed'])
            ->groupBy('subject_id')
            ->selectRaw('subject_id as id, max(created_at) as at'));

        // The client's enquiries count as contact too.
        $leadIds = Lead::query()->whereIn('client_id', $ids)->pluck('client_id', 'id');
        $onLeads = [];

        foreach (self::latest(DB::table('activity_log')
            ->where('subject_type', (new Lead)->getMorphClass())
            ->whereIn('subject_id', $leadIds->keys()->all())
            ->where('causer_type', (new User)->getMorphClass())
            ->whereIn('event', self::TEAM_EVENTS)
            ->groupBy('subject_id')
            ->selectRaw('subject_id as id, max(created_at) as at')) as $leadId => $at) {
            $clientId = (int) $leadIds[$leadId];
            $onLeads[$clientId] = self::max($onLeads[$clientId] ?? null, $at);
        }

        $sales = Sale::query()->whereIn('client_id', $ids)->visibleTo($user)
            ->with(SalePayments::ready() ? ['payments'] : [])
            ->get()
            ->groupBy('client_id');

        $now = CarbonImmutable::now();

        return $clients->map(function (Client $client) use ($onClient, $onLeads, $sales, $now): array {
            $id = (int) $client->getKey();
            $lastTeam = self::max(self::max($onClient[$id] ?? null, $onLeads[$id] ?? null), $client->last_sale_at !== null ? CarbonImmutable::instance($client->last_sale_at) : null);
            $reasons = [];

            if ($lastTeam === null || $lastTeam->lessThan($now->subDays(self::CLIENT_QUIET_DAYS))) {
                $days = $lastTeam !== null ? (int) $lastTeam->diffInDays($now) : null;
                $reasons[] = ['level' => $days !== null && $days >= self::GONE_DAYS * 2 ? 'urgent' : 'soon', 'text' => $days !== null ? 'Nobody spoke to them for '.$days.' days' : 'No contact on record'];
            }

            $own = $sales->get($id, new Collection);
            $due = (float) $own->sum(fn (Sale $sale): float => $sale->due());

            if ($due > 0) {
                $paid = $own->flatMap(fn (Sale $sale): Collection => $sale->relationLoaded('payments') ? $sale->payments : new Collection)->max('paid_at');
                $since = $paid ?? $own->max('closed_at');

                if ($since === null || CarbonImmutable::instance($since)->lessThan($now->subDays(self::CLIENT_PAYMENT_DAYS))) {
                    $reasons[] = ['level' => 'soon', 'text' => 'Money still to come, no payment '.($paid !== null ? 'since '.self::ago(CarbonImmutable::instance($paid)) : 'yet')];
                }
            }

            $level = collect($reasons)->contains('level', 'urgent') ? 'urgent' : ($reasons === [] ? 'none' : 'soon');

            return ['client' => $client, 'level' => $level, 'reasons' => $reasons, 'lastTeam' => $lastTeam];
        })
            ->filter(fn (array $row): bool => $row['reasons'] !== [])
            ->sortBy(fn (array $row): array => [self::rank($row['level']), $row['lastTeam']?->getTimestamp() ?? 0])
            ->values()
            ->all();
    }

    /** How many leads and clients wait on this person, for the menu (two minutes cached). */
    public static function count(User $user, int $brandId): int
    {
        return (int) Cache::remember('reach-out:'.$brandId.':'.$user->getKey(), now()->addMinutes(2), fn (): int => count(self::leads($user)) + count(self::clients($user)));
    }

    public static function ago(CarbonImmutable $at): string
    {
        return $at->diffForHumans(['parts' => 1]);
    }

    private static function rank(string $level): int
    {
        return match ($level) {
            'urgent' => 0,
            'soon' => 1,
            default => 2,
        };
    }

    /**
     * @return array<int, CarbonImmutable>
     */
    private static function latest(Builder $query): array
    {
        $found = [];

        foreach ($query->get() as $row) {
            if ($row->at !== null) {
                $found[(int) $row->id] = CarbonImmutable::parse((string) $row->at, 'UTC');
            }
        }

        return $found;
    }

    private static function max(?CarbonImmutable $a, ?CarbonImmutable $b): ?CarbonImmutable
    {
        if ($a === null) {
            return $b;
        }

        return $b !== null && $b->greaterThan($a) ? $b : $a;
    }
}
