<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Support\KnownSchema;
use App\Modules\Mail\Models\MailAccount;

/**
 * Gmail for the team (docs/GMAIL_PLAN.md). The tables arrive with "Update
 * system" and the Google keys with the server's .env: until both are there
 * every button stays out of the way.
 */
final class Gmail
{
    public const SCOPE_SEND = 'https://www.googleapis.com/auth/gmail.send';

    public const SCOPE_READ = 'https://www.googleapis.com/auth/gmail.readonly';

    /** What is asked of Google: who the person is, sending, and reading (for new client email, phase 2). */
    public const SCOPES = ['openid', 'email', self::SCOPE_SEND, self::SCOPE_READ];

    /** Files on one email, and their size together (Gmail takes 35 MB once encoded). */
    public const MAX_FILES = 5;

    public const MAX_FILE_KB = 10240;

    public const MAX_TOTAL_KB = 20480;

    /** Free mail services: never a company's domain, even when a brand writes from one. */
    private const PUBLIC_MAIL = [
        'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'hotmail.co.uk', 'live.com', 'msn.com',
        'yahoo.com', 'yahoo.co.uk', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com',
        'gmx.com', 'yandex.com', 'zoho.com', 'mail.com',
    ];

    private static bool $ready = false;

    public static function ready(): bool
    {
        return self::$ready = self::$ready || KnownSchema::table('email_messages');
    }

    /** Phase 2 (16 Dec 2026): receiving and unread threads, after "Update system". */
    public static function syncReady(): bool
    {
        return self::ready() && KnownSchema::column('email_threads', 'unread');
    }

    public static function templatesReady(): bool
    {
        return self::ready() && KnownSchema::table('email_templates');
    }

    /** New email is read from a mailbox connected with the reading permission, whose owner still works here. */
    public static function reads(MailAccount $account): bool
    {
        return self::configured() && self::syncReady() && $account->isActive() && $account->hasScope(self::SCOPE_READ)
            && ! $account->user->isSuspended();
    }

    /** The keys of the Google Cloud project are in .env. */
    public static function configured(): bool
    {
        return self::clientId() !== '' && self::clientSecret() !== '';
    }

    public static function enabled(): bool
    {
        return self::configured() && self::ready();
    }

    public static function clientId(): string
    {
        return trim((string) config('services.google.client_id'));
    }

    public static function clientSecret(): string
    {
        return trim((string) config('services.google.client_secret'));
    }

    public static function redirectUri(): string
    {
        return route('mail.google.callback');
    }

    /**
     * The domains a mailbox may be on: every brand's website and company email
     * (so a new brand needs nothing here), plus GOOGLE_WORKSPACE_DOMAINS for any
     * other. Google itself refuses an account outside the Workspace, because the
     * app is Internal.
     *
     * @return list<string>
     */
    public static function domains(): array
    {
        $found = array_map(
            fn (string $domain): string => self::clean($domain),
            explode(',', (string) config('services.google.workspace_domains')),
        );

        foreach (Brand::query()->get(['id', 'website', 'settings']) as $brand) {
            $found[] = self::clean((string) parse_url((string) $brand->website, PHP_URL_HOST));
            $found[] = self::domainOf($brand->company()['email']);
        }

        $domains = array_values(array_unique(array_filter($found, fn (string $domain): bool => self::isCompanyDomain($domain))));
        sort($domains);

        return $domains;
    }

    /**
     * A Google Workspace address on one of `domains()` or on the domain of the
     * person's own LiquifyCRM email. A personal Gmail never passes: it has no
     * hosted domain.
     */
    public static function allows(string $address, ?string $hostedDomain, ?User $user = null): bool
    {
        if (blank($hostedDomain)) {
            return false;
        }

        $domain = self::domainOf($address);

        return self::isCompanyDomain($domain)
            && (($user !== null && $domain === self::domainOf((string) $user->email)) || in_array($domain, self::domains(), true));
    }

    private static function domainOf(string $address): string
    {
        return self::clean((string) substr(strrchr($address, '@') ?: '', 1));
    }

    private static function clean(string $domain): string
    {
        $domain = mb_strtolower(trim($domain, " \t\n\r\0\x0B@."));

        return str_starts_with($domain, 'www.') ? substr($domain, 4) : $domain;
    }

    private static function isCompanyDomain(string $domain): bool
    {
        return str_contains($domain, '.')
            && ! in_array($domain, self::PUBLIC_MAIL, true)
            && ! str_ends_with($domain, '.test')
            && ! str_ends_with($domain, '.localhost');
    }

    public static function accountOf(User $user): ?MailAccount
    {
        return self::ready() ? MailAccount::query()->where('user_id', $user->getKey())->first() : null;
    }
}
