<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Mail\Models\MailAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google's sign-in for a person's Gmail, with plain HTTP (no Google package):
 * the address to send them to, the code swapped for keys, a fresh access key
 * when the last one runs out, and giving the key back on Disconnect.
 */
final class GoogleOAuth
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    /** Google's own sign-in page; `prompt=consent` makes it always hand over a refresh key. */
    public static function authUrl(string $state, string $verifier, ?string $loginHint = null): string
    {
        $query = [
            'client_id' => Gmail::clientId(),
            'redirect_uri' => Gmail::redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', Gmail::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
            'code_challenge' => self::challenge($verifier),
            'code_challenge_method' => 'S256',
        ];

        if (filled($loginHint)) {
            $query['login_hint'] = $loginHint;
        }

        // One domain: Google shows only accounts of it.
        if (count(Gmail::domains()) === 1) {
            $query['hd'] = Gmail::domains()[0];
        }

        return self::AUTH_URL.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * The code from the callback swapped for the keys and who signed in.
     *
     * @return array{refresh_token: string, access_token: string, expires_in: int, scope: string, email: string, email_verified: bool, hd: ?string, sub: string}
     */
    public static function exchange(string $code, string $verifier): array
    {
        $response = self::post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => Gmail::clientId(),
            'client_secret' => Gmail::clientSecret(),
            'redirect_uri' => Gmail::redirectUri(),
            'grant_type' => 'authorization_code',
            'code_verifier' => $verifier,
        ]);

        $claims = self::claims((string) ($response['id_token'] ?? ''));

        if (! is_string($response['access_token'] ?? null) || ! is_string($claims['email'] ?? null)) {
            throw new GmailUnavailable('Google did not say which account signed in. Please try again.');
        }

        if (! is_string($response['refresh_token'] ?? null) || $response['refresh_token'] === '') {
            throw new GmailUnavailable('Google did not give LiquifyCRM lasting access. Please try again.');
        }

        return [
            'refresh_token' => $response['refresh_token'],
            'access_token' => $response['access_token'],
            'expires_in' => (int) ($response['expires_in'] ?? 3600),
            'scope' => (string) ($response['scope'] ?? ''),
            'email' => mb_strtolower($claims['email']),
            'email_verified' => ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? null) === 'true',
            'hd' => is_string($claims['hd'] ?? null) ? $claims['hd'] : null,
            'sub' => (string) ($claims['sub'] ?? ''),
        ];
    }

    /** A working access key for this mailbox, a new one from the refresh key when the last runs out within a minute. */
    public static function accessToken(MailAccount $account): string
    {
        if (! $account->isActive()) {
            throw new GmailUnavailable('Your Gmail needs connecting again: Profile › Email › Connect Gmail.');
        }

        if (filled($account->access_token) && $account->access_expires_at !== null && $account->access_expires_at->isAfter(now()->addMinute())) {
            return (string) $account->access_token;
        }

        try {
            $response = self::post(self::TOKEN_URL, [
                'client_id' => Gmail::clientId(),
                'client_secret' => Gmail::clientSecret(),
                'refresh_token' => $account->refresh_token,
                'grant_type' => 'refresh_token',
            ], refreshing: true);
        } catch (GoogleRefused $refused) {
            // invalid_grant: the person or their admin took the access back, or the password changed.
            $account->forceFill(['status' => MailAccount::RECONNECT, 'last_error' => mb_substr($refused->getMessage(), 0, 300), 'access_token' => null])->save();

            throw new GmailUnavailable('Google no longer accepts LiquifyCRM for '.$account->address.'. Connect your Gmail again on Profile › Email.');
        }

        $token = (string) ($response['access_token'] ?? '');

        if ($token === '') {
            throw new GmailUnavailable('Google did not answer as expected. Please try again in a minute.');
        }

        $account->forceFill([
            'access_token' => $token,
            'access_expires_at' => now()->addSeconds(max(60, (int) ($response['expires_in'] ?? 3600))),
            'last_error' => null,
        ])->save();

        return $token;
    }

    /** Gives the key back to Google. A failure is no reason to keep the mailbox connected here. */
    public static function revoke(MailAccount $account): void
    {
        try {
            Http::asForm()->timeout(10)->post(self::REVOKE_URL, ['token' => $account->refresh_token]);
        } catch (ConnectionException) {
            // Google unreachable: the key is deleted here anyway, and the person can remove access in their Google account.
        }
    }

    /**
     * What the ID token says about the person. It comes straight from Google's token address over TLS,
     * so its signature need not be checked again (OpenID Connect Core 3.1.3.7).
     *
     * @return array<string, mixed>
     */
    public static function claims(string $idToken): array
    {
        $parts = explode('.', $idToken);

        if (count($parts) !== 3) {
            return [];
        }

        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = is_string($json) ? json_decode($json, true) : null;

        return is_array($claims) ? $claims : [];
    }

    /**
     * @param  array<string, string>  $form
     * @return array<string, mixed>
     */
    private static function post(string $url, array $form, bool $refreshing = false): array
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(15)->post($url, $form);
        } catch (ConnectionException) {
            throw new GmailUnavailable('Google could not be reached. Please try again in a minute.');
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];

        if ($response->successful()) {
            return $body;
        }

        $error = (string) ($body['error'] ?? 'http_'.$response->status());
        Log::warning('Google sign-in refused', ['error' => $error, 'status' => $response->status()]);

        if ($refreshing && $error === 'invalid_grant') {
            throw new GoogleRefused($error);
        }

        throw new GmailUnavailable(match ($error) {
            'invalid_grant' => 'That sign-in ran out. Please click Connect Gmail again.',
            'invalid_client', 'unauthorized_client' => 'The Google keys on the server are not right. Ask an Admin to check Integrations › Gmail.',
            default => 'Google refused the sign-in. Please try again.',
        });
    }
}
