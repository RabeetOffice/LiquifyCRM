<?php

declare(strict_types=1);

namespace App\Modules\Core\Navigation;

use App\Modules\Auth\Enums\DeviceStatus;
use App\Modules\Auth\Models\SignInDevice;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Support\SignInRules;
use App\Modules\Brands\Models\Brand;
use App\Modules\Chat\Support\ChatAccess;
use App\Modules\Chat\Support\LiveChat;
use App\Modules\Leads\Livewire\App\LeadsTaken;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Support\ReachOut;
use App\Modules\Leads\Support\WebsiteLeads;
use App\Modules\Mail\Support\EmailHistory;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Meta\Models\Conversation;
use App\Modules\Resources\Support\BrandResources;
use App\Modules\Sales\Enums\ClientStage;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Support\CareTeams;
use App\Modules\Sales\Support\ClientCare;
use App\Modules\System\Support\SystemUpdater;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sidebar menus by role, from the "Menus by role" table: nobody sees an item
 * they cannot use. Brand screens live under /b/{brand}; the admin area is
 * for Super Admins and Admins.
 *
 * @phpstan-type MenuItem array{label: string, icon: string, url: string, active: bool, badge: ?string, children?: list<array<string, mixed>>}
 * @phpstan-type MenuGroup array{label: string, items: list<MenuItem>}
 */
final class Menu
{
    /**
     * @return list<MenuGroup>
     */
    public static function for(User $user, ?Brand $brand, string $currentRoute): array
    {
        return match (true) {
            $brand !== null => self::brandMenu($user, $brand, $currentRoute),
            // The admin area's menu is for Admins only: a Manager or Agent never sees it, even without a brand.
            $user->isGlobalAdmin() => self::adminMenu($user, $currentRoute),
            $user->isIt() => self::itMenu($currentRoute),
            $user->isWebsiteLeads() && WebsiteLeads::ready() => [['label' => 'Main menu', 'items' => [
                self::item('Website leads', 'heroicon-o-globe-alt', route('website-leads'), $currentRoute === 'website-leads'),
            ]]],
            default => [],
        };
    }

    /**
     * The brand whose menu a Manager or Agent gets on a screen outside any
     * brand (their profile, security): the brand they were last in, else
     * their first one. Admins get the admin menu there instead (null).
     */
    public static function homeBrand(User $user): ?Brand
    {
        if ($user->isGlobalAdmin()) {
            return null;
        }

        $brands = $user->accessibleBrands();
        $last = session('last_brand_id');

        $brand = $brands->first(fn (Brand $brand): bool => (int) $brand->getKey() === (int) $last) ?? $brands->first();

        return $brand instanceof Brand ? $brand : null;
    }

    /** @return list<MenuGroup> */
    private static function brandMenu(User $user, Brand $brand, string $currentRoute): array
    {
        $agent = ! $user->isGlobalAdmin() && $user->isAgentIn($brand);
        // An Agent on a front sales team sees the team's leads, not only their own.
        $team = $agent && $user->frontDepartmentIds($brand) !== [];
        $isActive = fn (string ...$routes): bool => in_array($currentRoute, $routes, true);
        $params = ['brand' => $brand->slug];

        // Front sales counts the free leads waiting to be taken; another Agent their own open leads.
        $queueCount = function () use ($user, $agent, $team): ?string {
            $count = $agent && ! $team
                ? Lead::query()->workedBy($user)->open()->unarchived()->count()
                : Lead::query()->visibleTo($user)->unassigned()->count();

            return $count > 0 ? (string) $count : null;
        };

        $unread = function () use ($user, $agent): ?string {
            // The chats the Inbox lists (none of an archived lead), so the count always matches what is there.
            $count = (int) Conversation::query()->listedFor($user)
                // The website's chats are counted on Live chat › Chats, not here.
                ->where('channel', '!=', Conversation::CHANNEL_LIVECHAT)
                // An Agent counts their own chats and the free ones, not a colleague's.
                ->when($agent, fn (Builder $query): Builder => $query->whereHas('lead', fn (Builder $lead): Builder => $lead->where(fn (Builder $mine): Builder => $mine->where('assigned_to', $user->getKey())->orWhereNull('assigned_to'))))
                ->sum('unread_count');

            return $count > 0 ? (string) $count : null;
        };

        // Someone who only works on an Upsell team has clients, not leads: the lead
        // screens stay out of their way unless a lead was given to them all the same.
        $clientsOnly = CareTeams::worksClientsOnly($user, $brand);
        $clientRoutes = ['brand.clients.index', 'brand.clients.show', 'brand.dashboard'];

        // The clients an Upsell team received that nobody looks after yet.
        $waiting = function () use ($user): ?string {
            $count = ClientCare::ready() ? Client::query()->visibleTo($user)->inStage(ClientStage::Waiting)->count() : 0;

            return $count > 0 ? (string) $count : null;
        };

        $main = $clientsOnly
            ? [self::item($agent ? 'My clients' : 'Clients', 'heroicon-o-user-group', route('brand.clients.index', $params), $isActive(...$clientRoutes), $agent ? null : $waiting)]
            : [
                self::item('Dashboard', 'heroicon-o-home', route('brand.dashboard', $params), $isActive('brand.dashboard')),
                self::item($agent && ! $team ? 'My leads' : 'Leads', 'heroicon-o-inbox-arrow-down', route('brand.leads.index', $params), $isActive('brand.leads.index', 'brand.leads.create', 'brand.leads.show'), $queueCount),
                self::item('Pipeline', 'heroicon-o-view-columns', route('brand.leads.pipeline', $params), $isActive('brand.leads.pipeline')),
                self::item('Inbox', 'heroicon-o-chat-bubble-left-right', route('brand.inbox', $params), $isActive('brand.inbox'), $unread),
                self::item('Follow-ups', 'heroicon-o-calendar-days', route('brand.follow-ups', $params), $isActive('brand.follow-ups')),
                // Who should hear from us now (16 Dec 2026): unanswered, quiet for days, gone quiet, money still to come.
                ...(ReachOut::enabled() ? [self::item('Reach out', 'heroicon-o-bell-alert', route('brand.reach-out', $params), $isActive('brand.reach-out'), function () use ($user, $brand): ?string {
                    $count = ReachOut::count($user, (int) $brand->getKey());

                    return $count > 0 ? (string) $count : null;
                })] : []),
            ];

        // Emails with leads and clients (Gmail phase 2, 16 Dec 2026), with this person's unread.
        if (Gmail::enabled()) {
            $main[] = self::item('Emails', 'heroicon-o-envelope', route('brand.emails', $params), $isActive('brand.emails'), function () use ($user): ?string {
                $count = EmailHistory::unread($user);

                return $count > 0 ? (string) $count : null;
            });
        }

        // One tab for everything of the website chat (user request, 4 Nov 2026): who is on the website now, the saved
        // replies and the chat boxes' settings sit inside it, and what comes next goes there too.
        $chatTab = self::liveChatTab($user, $brand, $params, $isActive);

        if ($chatTab !== null) {
            $main[] = $chatTab;
        }

        // The brand's templates and material, for everyone in it (19 Oct 2026).
        if (BrandResources::ready()) {
            $main[] = self::item('Resources', 'heroicon-o-folder-open', route('brand.resources.index', $params), $isActive('brand.resources.index'));
        }

        $groups = [['label' => 'Main menu', 'items' => $main]];

        $sales = [self::item($agent ? 'My target' : 'Sales', 'heroicon-o-trophy', route('brand.sales', $params), $isActive('brand.sales'))];

        if ($user->isGlobalAdmin() || $user->isManagerIn($brand)) {
            $sales[] = self::item('Targets', 'heroicon-o-flag', route('brand.targets', $params), $isActive('brand.targets'));

            if (! $clientsOnly) {
                $sales[] = self::item('Clients', 'heroicon-o-user-group', route('brand.clients.index', $params), $isActive('brand.clients.index', 'brand.clients.show'), $waiting);
            }

            $sales[] = self::item($clientsOnly ? 'How clients are shared' : 'Distribute leads', 'heroicon-o-arrows-right-left', route('brand.leads.distribute', $params), $isActive('brand.leads.distribute'));
        } elseif (! $clientsOnly && (CareTeams::includes($user, $brand) || (ClientCare::ready() && Client::query()->inCareOf($user)->exists()))) {
            // Someone on an Upsell team works from their clients, not from leads.
            $sales[] = self::item('My clients', 'heroicon-o-user-group', route('brand.clients.index', $params), $isActive('brand.clients.index', 'brand.clients.show'));
        }

        $groups[] = ['label' => 'Sales', 'items' => $sales];

        if ($user->isGlobalAdmin() || $user->isManagerIn($brand)) {
            $groups[] = ['label' => 'Team', 'items' => [
                self::item('Departments', 'heroicon-o-rectangle-group', route('brand.departments.index', $params), $isActive('brand.departments.index', 'brand.departments.create', 'brand.departments.edit')),
                self::item('Members', 'heroicon-o-users', route('brand.members.index', $params), $isActive('brand.members.index', 'brand.members.create')),
                // How the team is doing (user request, 27 Nov 2026): one tab, new performance screens go inside it.
                ...($clientsOnly ? [] : [self::performanceTab($params, $isActive)]),
            ]];
        }

        if ($user->isGlobalAdmin() || $user->isManagerIn($brand)) {
            $settings = [
                self::item('Websites', 'heroicon-o-globe-alt', route('brand.sites.index', $params), $isActive('brand.sites.index', 'brand.sites.connect', 'brand.sites.show')),
                // The brand's own steps of the pipeline (12 Nov 2026).
                self::item('Pipeline stages', 'heroicon-o-queue-list', route('brand.leads.stages', $params), $isActive('brand.leads.stages')),
            ];

            // The brand's email templates (Gmail phase 3, 16 Dec 2026): Admins and Managers write them, everybody uses them.
            if (Gmail::enabled()) {
                $settings[] = self::item('Email templates', 'heroicon-o-document-duplicate', route('brand.email-templates', $params), $isActive('brand.email-templates'));
            }

            // Logs and the bin of deleted leads are for Admins only.
            if ($user->isGlobalAdmin()) {
                $settings[] = self::item('Logs', 'heroicon-o-clipboard-document-list', route('brand.logs', $params), $isActive('brand.logs'));
                $settings[] = self::item('Bin', 'heroicon-o-trash', route('brand.leads.bin', $params), $isActive('brand.leads.bin'));
                $settings[] = self::item('Email settings', 'heroicon-o-envelope', route('brand.email-settings', $params), $isActive('brand.email-settings'));
            }

            $groups[] = ['label' => 'Settings', 'items' => $settings];
        }

        // Moving to the admin area or another brand is done from the switcher at the top of the sidebar.
        return $groups;
    }

    /** @return list<MenuGroup> */
    private static function adminMenu(User $user, string $currentRoute): array
    {
        $isActive = fn (string ...$routes): bool => in_array($currentRoute, $routes, true);

        $settings = [self::item('Integrations', 'heroicon-o-puzzle-piece', route('admin.integrations'), $isActive('admin.integrations'))];

        if (SignInRules::ready()) {
            $settings[] = self::signInItem($isActive);
        }

        $main = [
            self::item('Overview', 'heroicon-o-home', route('admin.dashboard'), $isActive('admin.dashboard')),
            self::item('Sales dashboard', 'heroicon-o-trophy', route('admin.sales'), $isActive('admin.sales')),
        ];

        // The website leads of every brand on one screen, as a Website leads person sees theirs.
        if (WebsiteLeads::ready()) {
            $main[] = self::item('Website leads', 'heroicon-o-globe-alt', route('website-leads'), $isActive('website-leads'));
        }

        // Admins and Super Admins see the same menu: the only difference between
        // them is that a Super Admin cannot be edited or removed by anyone else.
        return [
            ['label' => 'Main menu', 'items' => [
                ...$main,
                self::item('Brands', 'heroicon-o-building-storefront', route('admin.brands.index'), $isActive('admin.brands.index', 'admin.brands.create', 'admin.brands.edit')),
                self::item('People', 'heroicon-o-users', route('admin.people.index'), $isActive('admin.people.index', 'admin.people.create', 'admin.people.edit')),
            ]],
            ['label' => 'Settings', 'items' => [
                ...$settings,
                ...self::systemItems($isActive),
            ]],
        ];
    }

    /**
     * IT (user request, 27 Oct 2026): the people, their passwords and two-step,
     * and the System screens. No brand, lead or sale.
     *
     * @return list<MenuGroup>
     */
    private static function itMenu(string $currentRoute): array
    {
        $isActive = fn (string ...$routes): bool => in_array($currentRoute, $routes, true);
        $settings = SignInRules::ready() ? [self::signInItem($isActive)] : [];

        return [
            ['label' => 'Main menu', 'items' => [
                self::item('People', 'heroicon-o-users', route('admin.people.index'), $isActive('admin.people.index')),
            ]],
            ['label' => 'Settings', 'items' => [
                ...$settings,
                ...self::systemItems($isActive),
            ]],
        ];
    }

    /**
     * Two-step, Logs, Updates and System: the same for Admins and IT.
     *
     * @param  Closure(string ...): bool  $isActive
     * @return list<MenuItem>
     */
    private static function systemItems(Closure $isActive): array
    {
        return [
            self::item('Two-step codes', 'heroicon-o-key', route('admin.two-step'), $isActive('admin.two-step')),
            self::item('Logs', 'heroicon-o-clipboard-document-list', route('admin.logs'), $isActive('admin.logs')),
            self::item('Updates', 'heroicon-o-arrow-up-circle', route('admin.updates'), $isActive('admin.updates'), fn (): ?string => SystemUpdater::flag()['available'] ? 'New' : null),
            self::item('System', 'heroicon-o-server-stack', route('admin.system'), $isActive('admin.system')),
        ];
    }

    /**
     * Where people may sign in from; the count is the phones waiting for an Admin's approval.
     *
     * @param  Closure(string ...): bool  $isActive
     * @return MenuItem
     */
    private static function signInItem(Closure $isActive): array
    {
        return self::item('Sign-in security', 'heroicon-o-finger-print', route('admin.sign-in'), $isActive('admin.sign-in'), function (): ?string {
            $waiting = SignInDevice::query()->withStatus(DeviceStatus::Waiting)->count();

            return $waiting > 0 ? (string) $waiting : null;
        });
    }

    /**
     * @param  (Closure(): ?string)|null  $badge
     * @return MenuItem
     */
    /**
     * The "Live chat" tab with its screens inside: Live visitors (for whoever sees visitors), Saved replies (everybody
     * in the brand) and the chat boxes' settings (Admins and Managers). Null when there is nothing to put in it yet.
     *
     * @param  array<string, string>  $params
     * @return array<string, mixed>|null
     */
    private static function liveChatTab(User $user, Brand $brand, array $params, Closure $isActive): ?array
    {
        if (! LiveChat::ready()) {
            return null;
        }

        // Every chat of the website, with or without the visitor's details (user request, 4 Nov 2026: "I should not have to
        // open the Inbox"). Everybody in the brand: what each one sees is decided by Conversation::listedFor().
        $agent = ! $user->isGlobalAdmin() && $user->isAgentIn($brand);
        $unread = function () use ($user, $agent): ?string {
            $count = (int) Conversation::query()->listedFor($user)
                ->where('channel', Conversation::CHANNEL_LIVECHAT)
                ->when(LiveChat::workReady(), fn (Builder $query): Builder => $query->where('chat_status', '!=', 'closed'))
                // An Agent counts their own chats, the free ones and the visitors', not a colleague's.
                ->when($agent, fn (Builder $query): Builder => $query->where(fn (Builder $own): Builder => $own->whereNull('lead_id')->orWhereHas('lead', fn (Builder $lead): Builder => $lead->where(fn (Builder $mine): Builder => $mine->where('assigned_to', $user->getKey())->orWhereNull('assigned_to')))))
                ->sum('unread_count');

            return $count > 0 ? (string) $count : null;
        };

        // Not for somebody who works only on Upsell teams: website visitors are front sales' (ChatAccess).
        $children = CareTeams::onlyHome($user, $brand) ? [] : [self::item('Chats', 'heroicon-o-chat-bubble-left-ellipsis', route('brand.live-chat.chats', $params), $isActive('brand.live-chat.chats'), $unread)];

        if (LiveChat::trackingReady() && ChatAccess::canSeeVisitors($user, (int) $brand->getKey())) {
            $children[] = self::item('Live visitors', 'heroicon-o-eye', route('brand.live-chat.visitors', $params), $isActive('brand.live-chat.visitors'));
        }

        if (LiveChat::extrasReady()) {
            $children[] = self::item('Saved replies', 'heroicon-o-bolt', route('brand.saved-replies', $params), $isActive('brand.saved-replies'));
        }

        // Setting up the chat on the websites is for Admins only (user decision, 12 Nov 2026); Managers and Agents chat.
        if ($user->isGlobalAdmin()) {
            $children[] = self::item('Chat boxes', 'heroicon-o-cog-6-tooth', route('brand.live-chat', $params), $isActive('brand.live-chat'));
        }

        if ($children === []) {
            return null;
        }

        return [
            'label' => 'Live chat',
            'icon' => 'heroicon-o-chat-bubble-oval-left-ellipsis',
            'url' => $children[0]['url'],
            'active' => in_array(true, array_column($children, 'active'), true),
            // The unread chats show on the tab itself too, while it is closed (the sidebar draws it).
            'badge' => $children[0]['label'] === 'Chats' ? $children[0]['badge'] : null,
            'children' => $children,
        ];
    }

    /**
     * Performance: everything about how people are doing, for Admins and the brand's Managers (the Team group is
     * theirs). The screens are PerformancePage::screens(); add a new performance screen as a child here, never as a top-level item.
     *
     * @param  array<string, string>  $params
     * @return array<string, mixed>
     */
    private static function performanceTab(array $params, Closure $isActive): array
    {
        $icons = [
            'brand.performance.leaderboard' => 'heroicon-o-trophy',
            'brand.leads.taken' => 'heroicon-o-hand-raised',
            'brand.performance.speed' => 'heroicon-o-bolt',
            'brand.performance.activity' => 'heroicon-o-pencil-square',
            'brand.performance.conversion' => 'heroicon-o-arrow-trending-up',
            'brand.performance.lost' => 'heroicon-o-x-circle',
        ];
        $children = [];

        foreach (LeadsTaken::screens() as $route => $label) {
            $children[] = self::item($label, $icons[$route] ?? 'heroicon-o-chart-bar', route($route, $params), $isActive($route));
        }

        return [
            'label' => 'Performance',
            'icon' => 'heroicon-o-chart-bar',
            'url' => $children[0]['url'],
            'active' => in_array(true, array_column($children, 'active'), true),
            'badge' => null,
            'children' => $children,
        ];
    }

    private static function item(string $label, string $icon, string $url, bool $active, ?Closure $badge = null): array
    {
        return [
            'label' => $label,
            'icon' => $icon,
            'url' => $url,
            'active' => $active,
            'badge' => $badge !== null ? $badge() : null,
        ];
    }
}
