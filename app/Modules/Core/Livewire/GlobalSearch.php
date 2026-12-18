<?php

declare(strict_types=1);

namespace App\Modules\Core\Livewire;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Enums\Permission;
use App\Modules\Core\Navigation\Menu;
use App\Modules\Core\Scopes\BrandScope;
use App\Modules\Core\Support\CurrentBrand;
use App\Modules\Core\Support\SearchTerms;
use App\Modules\Departments\Models\Department;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Support\ProfileNames;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Support\ClientCare;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Ctrl K / ⌘K: one search over everything the person may open (user request,
 * 18 Dec 2026: "an Admin should not have to go into a brand to find a lead").
 *
 * - Leads and clients of every brand the person works in (the open brand
 *   first), each with its brand; only what `visibleTo()` gives in that brand.
 * - Names by every word in any order; phone numbers by their digits, so
 *   spaces, "+44" or a leading 0 do not matter (SearchTerms). Contacts the
 *   viewer sees masked match only as a whole and are shown masked.
 * - People for whoever may look after them (Admins every account, IT the
 *   People list, a Manager their brand's Members), brands, the brand's
 *   departments for those who edit them, and the screens and settings of the
 *   person's own menu: nothing the person could not open from the sidebar.
 *
 * @phpstan-type Result array{label: string, detail: ?string, url: string, icon: string, kind: string, avatar?: array{name: string, src?: ?string, color?: ?string, tile?: ?string, brand?: bool}, tag?: ?array{text: string, color: ?string}, brand?: ?array{name: string, src: ?string, color: ?string, tile: ?string}}
 */
final class GlobalSearch extends Component
{
    /** How many of each kind are shown. */
    public const LIMITS = ['Leads' => 8, 'Clients' => 5, 'People' => 5, 'Brands' => 4, 'Departments' => 4, 'Screens' => 6];

    public bool $open = false;

    public string $query = '';

    /** @return array<string, list<Result>> */
    public function results(): array
    {
        $terms = SearchTerms::from($this->query);

        if (mb_strlen($terms->text) < 2) {
            return [];
        }

        /** @var User $user */
        $user = auth()->user();
        $current = app(CurrentBrand::class);
        $here = $current->get() ?? Menu::homeBrand($user);
        $brands = $user->accessibleBrands();

        $results = [
            'Leads' => $this->leads($user, $brands, $here, $terms),
            'Clients' => $this->clients($user, $brands, $here, $terms),
            'People' => $terms->phoneLike ? [] : $this->people($user, $here, $terms),
            'Brands' => $terms->phoneLike ? [] : $this->brands($brands, $terms),
            'Departments' => $terms->phoneLike || $here === null ? [] : $current->within($here, fn (): array => $this->departments($user, $here, $terms)),
            'Screens' => $terms->phoneLike ? [] : $this->screens($user, $here, $terms),
        ];

        return array_filter($results, fn (array $items): bool => $items !== []);
    }

    /**
     * The person's own screens, for an empty box: somewhere to jump to.
     *
     * @return list<Result>
     */
    public function shortcuts(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $here = app(CurrentBrand::class)->get() ?? Menu::homeBrand($user);

        return array_slice($this->menuItems($user, $here), 0, 8);
    }

    public function render(): View
    {
        $terms = SearchTerms::from($this->query);

        return view('core::livewire.global-search', [
            'results' => $this->open ? $this->results() : [],
            'shortcuts' => $this->open && mb_strlen($terms->text) < 2 ? $this->shortcuts() : [],
            'hint' => $terms->phoneLike ? 'Looking for the number '.$terms->text.', spaces and country code do not matter.' : null,
        ]);
    }

    /**
     * @param  Collection<int, Brand>  $brands
     * @return list<Result>
     */
    private function leads(User $user, Collection $brands, ?Brand $here, SearchTerms $terms): array
    {
        $names = ProfileNames::ready() ? ['name', 'profile_name'] : ['name'];

        $found = $this->acrossBrands($user, $brands, $here, fn (Brand $brand, bool $full): Builder => $terms->apply(
            Lead::query()->visibleTo($user), $names, 'email', 'phone', $full,
            // The stage belongs to the lead's own brand, which for an Admin's search is not always the open one.
        )->with(['status' => fn ($status) => $status->withoutGlobalScope(BrandScope::class), 'assignee']))
            ->take(self::LIMITS['Leads']);

        return $found->map(function (array $row) use ($terms): array {
            /** @var Lead $lead */
            $lead = $row['model'];
            $brand = $row['brand'];
            $contact = $terms->phoneLike
                ? ($row['full'] ? $lead->phone : $lead->maskedPhone())
                : ($row['full'] ? ($lead->email ?? $lead->phone) : ($lead->maskedEmail() ?? $lead->maskedPhone()));
            $profile = ProfileNames::shown($lead);

            return [
                'kind' => 'lead',
                'label' => $lead->name,
                // Found by the name on their profile: say which one.
                'detail' => implode(' · ', array_filter([
                    $profile !== null ? $profile['where'].': '.$profile['name'] : null,
                    $contact,
                    $lead->assignee !== null ? $lead->assignee->name : 'Unassigned',
                    $lead->isArchived() ? 'Archived' : null,
                ])),
                'url' => $brand->url('leads/'.$lead->getKey()),
                'icon' => 'heroicon-o-user',
                'avatar' => ['name' => $lead->name],
                'tag' => ['text' => $lead->status->name, 'color' => $lead->status->color],
                'brand' => $this->brandMark($brand),
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, Brand>  $brands
     * @return list<Result>
     */
    private function clients(User $user, Collection $brands, ?Brand $here, SearchTerms $terms): array
    {
        if (! ClientCare::ready()) {
            return [];
        }

        // A client's contact is open to whoever may see the client.
        $found = $this->acrossBrands($user, $brands, $here, fn (Brand $brand, bool $full): Builder => $terms->apply(
            Client::query()->visibleTo($user), ['name'], 'email', 'phone', true,
        )->with('owner'))
            ->take(self::LIMITS['Clients']);

        return $found->map(function (array $row) use ($terms): array {
            /** @var Client $client */
            $client = $row['model'];

            return [
                'kind' => 'client',
                'label' => $client->name,
                'detail' => implode(' · ', array_filter([
                    $terms->phoneLike ? $client->phone : ($client->email ?? $client->phone),
                    $client->owner?->name,
                ])),
                'url' => route('brand.clients.show', ['brand' => $row['brand']->slug, 'client' => $client->getKey()]),
                'icon' => 'heroicon-o-briefcase',
                'avatar' => ['name' => $client->name],
                'tag' => ['text' => 'Client', 'color' => null],
                'brand' => $this->brandMark($row['brand']),
            ];
        })->values()->all();
    }

    /**
     * Run one search in every brand the person works in and put the open brand first.
     * An Admin sees every lead, so theirs is a single question across the brands.
     *
     * @param  Collection<int, Brand>  $brands
     * @param  callable(Brand, bool): (Builder<Lead>|Builder<Client>)  $search  the brand and whether contacts are seen in full
     * @return Collection<int, array{model: Lead|Client, brand: Brand, full: bool}>
     */
    private function acrossBrands(User $user, Collection $brands, ?Brand $here, callable $search): Collection
    {
        if ($brands->isEmpty()) {
            return collect();
        }

        $byId = $brands->keyBy(fn (Brand $brand): int => (int) $brand->getKey());
        $current = app(CurrentBrand::class);
        $rows = collect();

        if ($user->isGlobalAdmin()) {
            $first = $byId->first();
            $models = $current->within($first, fn () => $search($first, true)
                ->withoutGlobalScope(BrandScope::class)
                ->whereIn('brand_id', $byId->keys()->all())
                ->when($here !== null, fn (Builder $q): Builder => $q->orderByRaw('brand_id = ? desc', [$here->getKey()]))
                ->latest('updated_at')
                ->limit(10)
                ->get());

            foreach ($models as $model) {
                $rows->push(['model' => $model, 'brand' => $byId->get((int) $model->getAttribute('brand_id')), 'full' => true]);
            }

            return $rows->filter(fn (array $row): bool => $row['brand'] !== null)->values();
        }

        // The open brand first, then the others in name order.
        $ordered = $here !== null && $byId->has((int) $here->getKey())
            ? collect([$byId->get((int) $here->getKey())])->merge($byId->except([(int) $here->getKey()])->values())
            : $byId->values();

        foreach ($ordered as $brand) {
            $current->within($brand, function () use ($user, $brand, $search, $rows): void {
                $full = $user->can(Permission::LeadsRevealContact->value);

                foreach ($search($brand, $full)->latest('updated_at')->limit(10)->get() as $model) {
                    $rows->push(['model' => $model, 'brand' => $brand, 'full' => $full]);
                }
            });

            if ($rows->count() >= 10) {
                break;
            }
        }

        return $rows;
    }

    /** @return list<Result> */
    private function people(User $user, ?Brand $here, SearchTerms $terms): array
    {
        $admin = $user->isGlobalAdmin();
        $staff = $admin || $user->isIt();
        $manages = ! $staff && $here !== null && app(CurrentBrand::class)->within($here, fn (): bool => $user->can(Permission::UsersManage->value));

        if (! $staff && ! $manages) {
            return [];
        }

        $people = $terms->apply(User::query(), ['name', 'designation'], 'email', null, true)
            ->when($manages, fn (Builder $q): Builder => $q->whereHas('brands', fn (Builder $b): Builder => $b->whereKey($here?->getKey())))
            ->orderBy('name')
            ->limit(self::LIMITS['People'] * 2)
            ->get()
            ->filter(fn (User $person): bool => $staff || $user->can('view', $person))
            ->take(self::LIMITS['People']);

        return $people->map(fn (User $person): array => [
            'kind' => 'person',
            'label' => $person->name,
            'detail' => implode(' · ', array_filter([$person->designation, $person->email])),
            'url' => match (true) {
                $admin => route('admin.people.edit', ['userId' => $person->getKey()]),
                $staff => route('admin.people.index', ['search' => $person->email]),
                default => route('brand.members.index', ['brand' => $here->slug, 'search' => $person->email]),
            },
            'icon' => 'heroicon-o-identification',
            'avatar' => ['name' => $person->name, 'src' => $person->avatarUrl()],
            'tag' => ['text' => $person->roleLabelIn($here), 'color' => null],
        ])->values()->all();
    }

    /**
     * @param  Collection<int, Brand>  $brands
     * @return list<Result>
     */
    private function brands(Collection $brands, SearchTerms $terms): array
    {
        return $brands->filter(fn (Brand $brand): bool => $terms->matchesText($brand->name))
            ->take(self::LIMITS['Brands'])
            ->map(fn (Brand $brand): array => [
                'kind' => 'brand',
                'label' => $brand->name,
                'detail' => 'Open this brand',
                'url' => $brand->url(),
                'icon' => 'heroicon-o-building-storefront',
                'avatar' => ['name' => $brand->name, 'src' => $brand->avatarUrl(), 'color' => $brand->primaryColor(), 'tile' => $brand->tileColor(), 'brand' => true],
            ])->values()->all();
    }

    /** @return list<Result> */
    private function departments(User $user, Brand $brand, SearchTerms $terms): array
    {
        if (! $user->isGlobalAdmin() && ! $user->isManagerIn($brand)) {
            return [];
        }

        // A Manager opens only the departments they lead.
        return $terms->apply(Department::query(), ['name'], null, null, true)
            ->when(! $user->isGlobalAdmin(), fn (Builder $q): Builder => $q->whereKey($user->managedDepartmentIds($brand)))
            ->limit(self::LIMITS['Departments'])
            ->get()
            ->map(fn (Department $department): array => [
                'kind' => 'department',
                'label' => $department->name,
                'detail' => $brand->name,
                'url' => $brand->url('departments/'.$department->getKey().'/edit'),
                'icon' => 'heroicon-o-rectangle-group',
            ])->values()->all();
    }

    /** @return list<Result> */
    private function screens(User $user, ?Brand $here, SearchTerms $terms): array
    {
        return array_slice(array_values(array_filter(
            $this->menuItems($user, $here),
            fn (array $item): bool => $terms->matchesText($item['label'].' '.$item['detail']),
        )), 0, self::LIMITS['Screens']);
    }

    /**
     * Every screen of the person's sidebar (the open brand's, and an Admin's
     * "All brands" area too), plus their own profile and security.
     *
     * @return list<Result>
     */
    private function menuItems(User $user, ?Brand $here): array
    {
        $menus = [];

        if ($here !== null) {
            $menus[$here->name] = app(CurrentBrand::class)->within($here, fn (): array => Menu::for($user, $here, ''));
        }

        if ($user->isGlobalAdmin() || $user->isIt() || $here === null) {
            $menus['All brands'] = Menu::for($user, null, '');
        }

        $items = [];

        foreach ($menus as $place => $groups) {
            foreach ($groups as $group) {
                foreach ($group['items'] as $item) {
                    foreach ([$item, ...($item['children'] ?? [])] as $entry) {
                        $url = (string) ($entry['url'] ?? '');

                        if ($url === '' || isset($items[$url])) {
                            continue;
                        }

                        $items[$url] = [
                            'kind' => 'screen',
                            'label' => (string) $entry['label'],
                            'detail' => $group['label'] === 'Main menu' ? $place : $group['label'].' · '.$place,
                            'url' => $url,
                            'icon' => (string) ($entry['icon'] ?? $item['icon']),
                        ];
                    }
                }
            }
        }

        foreach ([['Profile', route('profile'), 'heroicon-o-user-circle'], ['Password and two-step', route('profile.security'), 'heroicon-o-shield-check']] as [$label, $url, $icon]) {
            $items[$url] = ['kind' => 'screen', 'label' => $label, 'detail' => 'Your account', 'url' => $url, 'icon' => $icon];
        }

        return array_values($items);
    }

    /** @return array{name: string, src: ?string, color: ?string, tile: ?string} */
    private function brandMark(Brand $brand): array
    {
        return ['name' => $brand->name, 'src' => $brand->avatarUrl(), 'color' => $brand->primaryColor(), 'tile' => $brand->tileColor()];
    }
}
