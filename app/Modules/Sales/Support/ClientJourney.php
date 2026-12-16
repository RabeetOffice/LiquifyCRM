<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Modules\Activity\Models\Activity;
use App\Modules\Auth\Models\User;
use App\Modules\Chat\Models\ChatCall;
use App\Modules\Chat\Support\LiveChat;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Models\LeadStatus;
use App\Modules\Leads\Models\Task;
use App\Modules\Meta\Models\Conversation;
use App\Modules\Meta\Models\Message;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\Sale;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A client's whole story in one place (user request, 16 Dec 2026): where they came from, each step with its day,
 * the money in and still to come, what the team did, and one timeline of the enquiries and the client together.
 *
 * Built only from what the viewer may see on the client page already: the enquiries `Lead::visibleTo()` gives, the
 * sales the page lists (front sales: its own), sales lines of an enquiry only for whoever may work it or the care
 * team, and the client's own lines only for the care team.
 */
final class ClientJourney
{
    /** Lines that are about looking, not about what happened. */
    private const QUIET = ['leads.contact_viewed', 'leads.contact_revealed', 'leads.note_edited', 'clients.secret_viewed'];

    private const TIMELINE = 150;

    /**
     * @param  Collection<int, Lead>  $leads  the enquiries the viewer sees
     * @param  Collection<int, Sale>  $sales  the sales the viewer sees, oldest first
     * @return array{steps: list<array{key: string, label: string, at: ?CarbonInterface, detail: string, done: bool}>, money: array{deals: float, paid: float, due: float, percent: int, payments: int, lastPaid: ?CarbonInterface}, counts: array<string, int>, timeline: Collection<int, Activity>, source: ?Lead}
     */
    public static function of(Client $client, User $viewer, bool $care, Collection $leads, Collection $sales): array
    {
        $timeline = self::timeline($client, $viewer, $care, $leads);
        $first = $leads->sortBy(fn (Lead $lead): int => (int) $lead->created_at?->getTimestamp())->first();

        return [
            'steps' => self::steps($client, $first, $timeline, $sales),
            'money' => self::money($sales),
            'counts' => self::counts($leads, $timeline),
            'timeline' => $timeline,
            'source' => $first,
        ];
    }

    /**
     * The enquiries' lines and (care team) the client's own, newest first.
     *
     * @param  Collection<int, Lead>  $leads
     * @return Collection<int, Activity>
     */
    public static function timeline(Client $client, User $viewer, bool $care, Collection $leads): Collection
    {
        $leadType = (new Lead)->getMorphClass();
        $worked = self::keys($care ? $leads : $leads->filter(fn (Lead $lead): bool => $viewer->can('update', $lead)));
        $others = array_values(array_diff(self::keys($leads), $worked));

        if ($leads->isEmpty() && ! $care) {
            return new Collection;
        }

        return Activity::query()
            ->where(function (Builder $query) use ($leadType, $worked, $others, $care, $client): void {
                if ($worked !== []) {
                    $query->orWhere(fn (Builder $on): Builder => $on->where('subject_type', $leadType)->whereIn('subject_id', $worked));
                }

                // An enquiry this person only reads: its sales lines carry money, as on the lead itself.
                if ($others !== []) {
                    $query->orWhere(fn (Builder $on): Builder => $on->where('subject_type', $leadType)->whereIn('subject_id', $others)->where('event', 'not like', 'sales.%'));
                }

                if ($care) {
                    $query->orWhere(fn (Builder $on): Builder => $on->where('subject_type', $client->getMorphClass())->where('subject_id', $client->getKey()));
                }
            })
            ->whereNotIn('event', self::QUIET)
            ->with('causer')
            ->latest('created_at')
            ->latest('id')
            ->limit(self::TIMELINE)
            ->get();
    }

    /**
     * @param  Collection<int, Activity>  $timeline
     * @param  Collection<int, Sale>  $sales
     * @return list<array{key: string, label: string, at: ?CarbonInterface, detail: string, done: bool}>
     */
    private static function steps(Client $client, ?Lead $first, Collection $timeline, Collection $sales): array
    {
        $enquired = $first?->created_at;
        $steps = [[
            'key' => 'enquired',
            'label' => 'Got in touch',
            'at' => $enquired,
            'detail' => $first !== null ? self::sourceName($first) : 'Added as a client',
            'done' => true,
        ]];

        // The first answer: the enquiry left New, as Team › Performance counts it.
        $new = LeadStatus::query()->where('is_default', true)->value('id');
        $replied = $first === null ? null : $timeline
            ->filter(fn (Activity $line): bool => $line->event === 'leads.status_changed' && (int) $line->subject_id === (int) $first->getKey()
                && (int) ($line->properties['from_id'] ?? $new) === (int) $new)
            ->sortBy(fn (Activity $line): int => (int) $line->created_at?->getTimestamp())
            ->first()?->created_at;

        if ($first !== null) {
            // Moved straight on before stages were counted, or sold at once: the step is behind them, its day unknown.
            $past = $replied === null && ($client->first_sale_at !== null || $sales->isNotEmpty());
            $steps[] = ['key' => 'replied', 'label' => 'First contact', 'at' => $replied, 'detail' => match (true) {
                $replied !== null && $enquired !== null => self::after($enquired, $replied).' after getting in touch',
                $past => 'Day not on record',
                default => 'Waiting for the first contact',
            }, 'done' => $replied !== null || $past];
        }

        $won = $sales->first(fn (Sale $sale): bool => ! $sale->isUpsell())?->closed_at;
        $won ??= $client->first_sale_at;
        $steps[] = ['key' => 'won', 'label' => 'First sale', 'at' => $won, 'detail' => $won !== null && $enquired !== null ? self::after($enquired, $won).' after getting in touch' : 'Not yet', 'done' => $won !== null];

        if (ClientCare::ready()) {
            $team = $client->department?->name;
            $owner = $client->owner?->name;
            $steps[] = ['key' => 'handover', 'label' => 'Handed over', 'at' => $client->handed_over_at, 'detail' => $client->handed_over_at !== null ? trim(($team ?? 'Upsell').($owner !== null ? ' · '.$owner : '')) : 'Still with front sales', 'done' => $client->handed_over_at !== null];
        }

        $upsells = $sales->filter(fn (Sale $sale): bool => $sale->isUpsell());
        $steps[] = ['key' => 'upsells', 'label' => 'More sales', 'at' => $upsells->last()?->closed_at, 'detail' => $upsells->isEmpty() ? 'None yet' : $upsells->count().' more '.($upsells->count() === 1 ? 'sale' : 'sales'), 'done' => $upsells->isNotEmpty()];

        $closed = ClientCare::ready() ? $client->closed_at : null;
        $since = $client->first_sale_at ?? $won;
        $steps[] = $closed !== null
            ? ['key' => 'now', 'label' => 'Closed', 'at' => $closed, 'detail' => $since !== null ? 'Client for '.self::after($since, $closed) : 'Closed', 'done' => true]
            : ['key' => 'now', 'label' => 'Today', 'at' => null, 'detail' => $since !== null ? 'Client for '.self::after($since, now()) : 'Open', 'done' => false];

        return $steps;
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return array{deals: float, paid: float, due: float, percent: int, payments: int, lastPaid: ?CarbonInterface}
     */
    private static function money(Collection $sales): array
    {
        $deals = round((float) $sales->sum(fn (Sale $sale): float => (float) $sale->amount), 2);
        $paid = round((float) $sales->sum(fn (Sale $sale): float => $sale->paid()), 2);
        $payments = SalePayments::ready() ? $sales->flatMap(fn (Sale $sale): Collection => $sale->relationLoaded('payments') ? $sale->payments : new Collection) : new Collection;

        return [
            'deals' => $deals,
            'paid' => $paid,
            'due' => max(0.0, round($deals - $paid, 2)),
            'percent' => $deals > 0 ? (int) min(100, round($paid / $deals * 100)) : 0,
            'payments' => $payments->count(),
            'lastPaid' => $payments->max('paid_at'),
        ];
    }

    /**
     * @param  Collection<int, Lead>  $leads
     * @param  Collection<int, Activity>  $timeline
     * @return array<string, int>
     */
    private static function counts(Collection $leads, Collection $timeline): array
    {
        $ids = self::keys($leads);
        $chats = $ids === [] ? [] : Conversation::query()->whereIn('lead_id', $ids)->pluck('id')->all();
        $tasks = $ids === [] ? new Collection : Task::query()->whereIn('lead_id', $ids)->get(['id', 'done_at']);

        return [
            'emails' => $timeline->where('event', 'mail.sent')->count(),
            'notes' => $timeline->whereIn('event', ['leads.note_added', 'clients.note_added'])->count(),
            'followUpsDone' => $tasks->whereNotNull('done_at')->count(),
            'followUpsOpen' => $tasks->whereNull('done_at')->count(),
            'messagesIn' => $chats === [] ? 0 : Message::query()->whereIn('conversation_id', $chats)->where('direction', Message::IN)->count(),
            'messagesOut' => $chats === [] ? 0 : Message::query()->whereIn('conversation_id', $chats)->where('direction', Message::OUT)->whereNotIn('kind', ['note', 'event'])->count(),
            'calls' => $chats === [] || ! LiveChat::callsReady() ? 0 : ChatCall::query()->whereIn('conversation_id', $chats)->where('status', ChatCall::ENDED)->count(),
            'moves' => $timeline->where('event', 'leads.status_changed')->count(),
        ];
    }

    /**
     * @param  Collection<int, Lead>  $leads
     * @return list<int>
     */
    private static function keys(Collection $leads): array
    {
        return $leads->map(fn (Lead $lead): int => (int) $lead->getKey())->values()->all();
    }

    public static function sourceName(Lead $lead): string
    {
        $site = $lead->relationLoaded('site') ? $lead->getRelation('site') : null;

        return $site !== null ? $lead->source_type->getLabel().' ('.$site->name.')' : $lead->source_type->getLabel();
    }

    /** "3 days", "5 hours", "2 months": how long from one moment to the next. */
    public static function after(CarbonInterface $from, CarbonInterface $to): string
    {
        return $from->diffForHumans($to, ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 1]);
    }
}
