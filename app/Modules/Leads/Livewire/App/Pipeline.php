<?php

declare(strict_types=1);

namespace App\Modules\Leads\Livewire\App;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Enums\Permission;
use App\Modules\Core\Support\SlimHtml;
use App\Modules\Leads\Actions\ChangeLeadStatus;
use App\Modules\Leads\Exceptions\LeadIsWon;
use App\Modules\Leads\Livewire\Concerns\HandlesLeadUndo;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Models\LeadStatus;
use App\Modules\Leads\Support\AssignableAgents;
use App\Modules\Leads\Support\ProfileNames;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Support\Money;
use App\Modules\Sites\Support\LeadSites;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Kanban pipeline: drag leads between statuses, open one in the slide-over,
 * narrow the board to one owner. Same visibility rules as the list.
 */
#[Layout('components.layouts.app')]
#[Title('Pipeline')]
final class Pipeline extends Component
{
    use AuthorizesRequests;
    use HandlesLeadUndo;

    /** Cards a column shows at first, and how many more each Show more brings. A closed column (Won, Lost) starts with half. */
    public const PAGE = 40;

    /** An open lead nobody has touched for this many days is marked quiet on its card. */
    public const QUIET_AFTER_DAYS = 7;

    public Brand $brand;

    #[Url(except: '')]
    public string $search = '';

    /**
     * Where cards were dropped on this board, like Trello: lead id => the card
     * it was dropped above (null = the bottom of the column), oldest drop
     * first. Kept while the board is open only: there is no saved position,
     * a column's order is otherwise the Sort choice.
     *
     * @var array<int, int|null>
     */
    public array $placed = [];

    /** '' for everyone, 'none' for unassigned, 'mine', or a person's id. */
    #[Url(except: '')]
    public string $owner = '';

    /** How the cards in each column are ordered: column and direction for each choice. */
    public const ORDERS = [
        'newest' => ['Newest first', 'created_at', 'desc'],
        'added' => ['Recently added', 'id', 'desc'],
        'activity' => ['Recent activity', 'last_activity_at', 'desc'],
    ];

    #[Url(except: 'newest')]
    public string $order = 'newest';

    /**
     * How many times Show more was clicked, per column (status id).
     *
     * @var array<int, int>
     */
    public array $more = [];

    public function showMore(int $statusId): void
    {
        $this->more[$statusId] = min(50, ($this->more[$statusId] ?? 0) + 1);
    }

    /** Another owner, search or order starts every column from its first cards again. */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'owner', 'order'], true)) {
            $this->more = [];
        }
    }

    public function mount(Brand $brand): void
    {
        $this->brand = $brand;
        $this->authorize('viewAny', Lead::class);
    }

    /** $before: the card it was dropped above, null at the bottom of the column. */
    public function move(int $leadId, int $statusId, ?int $before = null): void
    {
        $lead = Lead::query()->with('assignee')->findOrFail($leadId);
        $this->authorize('view', $lead);

        if (! $this->user()->can('update', $lead)) {
            $this->toastWarning('Not your lead', $lead->assignee ? $lead->assignee->name.' is on '.$lead->name.'.' : 'Take '.$lead->name.' first: open it and click Take this lead.');

            return;
        }

        $status = LeadStatus::query()->findOrFail($statusId);

        if ($lead->status_id === $status->getKey()) {
            return;
        }

        if ($status->is_won) {
            // The slide-over (LeadSheet) opens on that lead with its Mark as Won button.
            $this->dispatch('lq-open-lead', id: $lead->getKey(), name: $lead->name);
            $this->toastWarning('Record the sale first', 'Click Mark as Won on '.$lead->name.' to enter the amount.');

            return;
        }

        $previous = $lead->status_id;

        try {
            app(ChangeLeadStatus::class)->handle($lead, $status, $this->user());
        } catch (LeadIsWon $exception) {
            $this->toastWarning($lead->name.' stays in Won', $exception->getMessage());

            return;
        }

        // The card stays where it was dropped (a later drop of the same card counts, the oldest are forgotten).
        unset($this->placed[(int) $lead->getKey()]);
        $this->placed[(int) $lead->getKey()] = $before;
        $this->placed = array_slice($this->placed, -50, null, true);

        $this->toast($lead->name.' → '.$status->name, null, 'success', $this->undoPayload($lead, 'status', $previous));

        // The card is already where it was dropped in the browser and the counts moved with it: the board is not
        // sent again (it was over a megabyte on a busy brand). A refused move above redraws it, putting the card back.
        $this->skipRender();
    }

    #[On('lead-updated')]
    public function refreshBoard(): void
    {
        // The board re-renders with the latest data.
    }

    #[On('lead-deleted')]
    public function leadDeleted(): void
    {
        // Redraws without the lead; the slide-over (LeadSheet) closes itself.
    }

    /**
     * A column's cards with the ones dropped on this board where they were put:
     * above the card they were dropped on, at the bottom, or at the top when
     * that card is no longer in the column.
     *
     * @param  Collection<int, Lead>  $cards
     * @return Collection<int, Lead>
     */
    private function placeDropped(Collection $cards): Collection
    {
        $list = $cards->all();

        foreach ($this->placed as $id => $before) {
            $at = array_search((int) $id, array_map(fn (Lead $lead): int => (int) $lead->getKey(), $list), true);

            if ($at === false) {
                continue;
            }

            [$card] = array_splice($list, $at, 1);
            $keys = array_map(fn (Lead $lead): int => (int) $lead->getKey(), $list);
            $to = $before === null ? count($list) : array_search((int) $before, $keys, true);
            array_splice($list, $to === false ? 0 : $to, 0, [$card]);
        }

        return new Collection($list);
    }

    public function render(): View
    {
        $user = $this->user();
        $agent = ! $user->isGlobalAdmin() && $user->isAgentIn($this->brand);
        $team = $agent && $user->frontDepartmentIds($this->brand) !== [];
        $like = '%'.$this->search.'%';
        $statuses = LeadStatus::query()->ordered()->get();

        // Every question about the board asks the same leads: this person's, not archived, with the filters.
        $base = fn (): Builder => Lead::query()
            ->visibleTo($user)
            ->unarchived()
            ->when($this->search !== '', fn (Builder $q): Builder => $q->where(fn (Builder $w): Builder => $this->searchContacts($w->where('name', 'like', $like)->when(ProfileNames::ready(), fn (Builder $n): Builder => $n->orWhere('profile_name', 'like', $like)))))
            ->when((! $agent || $team) && $this->owner === 'none', fn (Builder $q): Builder => $q->whereNull('assigned_to'))
            ->when($this->owner === 'mine', fn (Builder $q): Builder => $q->where('assigned_to', $user->getKey()))
            ->when(! $agent && ctype_digit($this->owner), fn (Builder $q): Builder => $q->where('assigned_to', (int) $this->owner));

        $closed = $statuses->filter(fn (LeadStatus $status): bool => $status->is_won || $status->is_lost)->modelKeys();
        $wonIds = $statuses->where('is_won', true)->modelKeys();

        /** @var array<int, int> $counts */
        $counts = $base()->toBase()->selectRaw('status_id, count(*) as n')->groupBy('status_id')->pluck('n', 'status_id')->map(fn (mixed $n): int => (int) $n)->all();

        // Each column brings its first cards only (a closed one half as many), and more on Show more.
        $loaded = (new Lead)->newCollection();
        foreach ($statuses as $status) {
            if (($counts[$status->getKey()] ?? 0) === 0) {
                continue;
            }
            $first = in_array($status->getKey(), $closed, true) ? intdiv(self::PAGE, 2) : self::PAGE;
            $loaded = $loaded->merge($base()
                ->where('status_id', $status->getKey())
                ->with(['assignee', 'department'])
                ->orderBy(self::ORDERS[$this->order][1] ?? 'created_at', self::ORDERS[$this->order][2] ?? 'desc')
                ->orderByDesc('id')
                ->limit($first + self::PAGE * (int) ($this->more[$status->getKey()] ?? 0))
                ->get());
        }

        // A card dropped here stays in view even when its place in the order is past the column's first cards.
        $missing = array_diff(array_map('intval', array_keys($this->placed)), $loaded->modelKeys());
        if ($missing !== []) {
            $loaded = $loaded->merge($base()->whereKey($missing)->with(['assignee', 'department'])->get());
        }
        $leads = $loaded;

        LeadSites::attach($leads);

        $open = $leads->reject(fn (Lead $lead): bool => in_array($lead->status_id, $closed, true));
        $quietBefore = now()->subDays(self::QUIET_AFTER_DAYS);
        $won = $leads->whereIn('status_id', $wonIds);
        // Only the money this person may see: front sales does not add up each other's sales. All won leads, shown or not.
        $wonTotal = array_sum(array_intersect_key($counts, array_flip($wonIds))) === 0 ? 0.0 : (float) Sale::query()->visibleTo($user)->whereIn('lead_id', $base()->whereIn('status_id', $wonIds)->select('id'))->sum('amount');
        $columns = $leads->groupBy('status_id')->map(fn (Collection $cards): Collection => $this->placeDropped($cards->values()));

        // A card moves only for whoever works its lead; a colleague's card is looked at, not dragged.
        $movable = array_flip($user->isGlobalAdmin() || $leads->isEmpty()
            ? $leads->modelKeys()
            : Lead::query()->workedBy($user)->whereKey($leads->modelKeys())->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());

        // A won lead with a recorded sale stays in Won.
        foreach ($won->isEmpty() ? [] : Sale::query()->whereIn('lead_id', $won->modelKeys())->distinct()->pluck('lead_id') as $leadId) {
            unset($movable[(int) $leadId]);
        }

        // The bar's numbers count every lead on the board, not only the cards in view.
        $openTotal = array_sum(array_diff_key($counts, array_flip($closed)));
        $openLeads = fn (): Builder => $base()->whereNotIn('status_id', $closed);

        return view('leads::livewire.app.pipeline', [
            'statuses' => $statuses,
            'counts' => $counts,
            'slim' => new SlimHtml,
            'columns' => $statuses->mapWithKeys(fn (LeadStatus $status): array => [$status->getKey() => $columns->get($status->getKey(), collect())]),
            'movable' => $movable,
            'agent' => $agent,
            'team' => $team,
            'canManageStages' => $user->can('viewAny', LeadStatus::class),
            'agentOptions' => $agent ? [] : app(AssignableAgents::class)->for($user, $this->brand),
            'summary' => [
                'open' => $openTotal,
                'unassigned' => $openTotal === 0 ? 0 : $openLeads()->whereNull('assigned_to')->count(),
                // Overdue follow-ups are counted on the leads you work, as on the Follow-ups screen.
                'overdue' => $openTotal === 0 ? 0 : $openLeads()->when(! $user->isGlobalAdmin(), fn (Builder $q): Builder => $q->workedBy($user))->where('next_follow_up_at', '<', now())->count(),
            ],
            'quiet' => $open->filter(fn (Lead $lead): bool => $lead->last_activity_at !== null && $lead->last_activity_at->lt($quietBefore))->values()->modelKeys(),
            'wonTotal' => $wonTotal > 0 ? Money::format($wonTotal, $this->brand->currency) : null,
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * Email and phone are searched by any part for those who see them in full;
     * for somebody who sees them masked (an Agent) only the whole address or
     * number matches, so typed fragments cannot uncover a masked contact.
     *
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    private function searchContacts(Builder $query): Builder
    {
        $user = auth()->user();
        $full = $user instanceof User && ($user->isGlobalAdmin() || $user->can(Permission::LeadsRevealContact->value));
        $term = trim($this->search);

        return $full
            ? $query->orWhere('email', 'like', '%'.$term.'%')->orWhere('phone', 'like', '%'.$term.'%')
            : $query->orWhere('email', mb_strtolower($term))->orWhere('phone', $term);
    }
}
