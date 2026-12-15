<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Auth\Models\User;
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

    private static bool $ready = false;

    public static function ready(): bool
    {
        return self::$ready = self::$ready || KnownSchema::table('email_messages');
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
     * The Workspace's domains (GOOGLE_WORKSPACE_DOMAINS, comma separated).
     *
     * @return list<string>
     */
    public static function domains(): array
    {
        return array_values(array_filter(array_map(
            fn (string $domain): string => mb_strtolower(trim($domain, " \t\n\r\0\x0B@")),
            explode(',', (string) config('services.google.workspace_domains')),
        )));
    }

    /** Only an address of the company's Workspace may be connected; with no list, any Workspace (Google's `hd`). */
    public static function allows(string $address, ?string $hostedDomain): bool
    {
        $domain = mb_strtolower((string) substr(strrchr($address, '@') ?: '', 1));
        $domains = self::domains();

        return $domains === [] ? filled($hostedDomain) : in_array($domain, $domains, true);
    }

    public static function accountOf(User $user): ?MailAccount
    {
        return self::ready() ? MailAccount::query()->where('user_id', $user->getKey())->first() : null;
    }
}
