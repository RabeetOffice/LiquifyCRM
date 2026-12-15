<?php

declare(strict_types=1);

namespace App\Modules\Mail\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Mail\Actions\ConnectMailbox;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Mail\Support\GmailUnavailable;
use App\Modules\Mail\Support\GoogleOAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Profile › Email › Connect Gmail: off to Google's sign-in and back. The
 * state and the PKCE secret live in this person's session for ten minutes,
 * so a callback nobody here started is refused.
 */
final class GoogleConnectController
{
    private const SESSION = 'gmail_oauth';

    public function connect(Request $request): RedirectResponse
    {
        abort_unless(Gmail::enabled(), 404);

        /** @var User $user */
        $user = $request->user();
        $state = Str::random(40);
        $verifier = Str::random(64);

        $request->session()->put(self::SESSION, ['state' => $state, 'verifier' => $verifier, 'at' => now()->getTimestamp(), 'user' => $user->getKey(), 'back' => self::backPath($request->query('back'))]);

        return redirect()->away(GoogleOAuth::authUrl($state, $verifier, Gmail::accountOf($user)->address ?? $user->email));
    }

    public function callback(Request $request, ConnectMailbox $connect): RedirectResponse
    {
        abort_unless(Gmail::enabled(), 404);

        /** @var User $user */
        $user = $request->user();
        $started = $request->session()->pull(self::SESSION);
        $back = redirect()->to(is_array($started) && is_string($started['back'] ?? null) ? $started['back'] : route('profile').'#email');

        $fresh = is_array($started)
            && is_string($started['state'] ?? null)
            && hash_equals($started['state'], (string) $request->query('state'))
            && (int) ($started['user'] ?? 0) === (int) $user->getKey()
            && now()->getTimestamp() - (int) ($started['at'] ?? 0) <= 600;

        if (! $fresh) {
            return $back->with('gmail_notice', ['type' => 'danger', 'message' => 'That sign-in was not started here or took too long. Click Connect Gmail again.']);
        }

        if ($request->query('error') !== null) {
            return $back->with('gmail_notice', ['type' => 'warning', 'message' => $request->query('error') === 'access_denied' ? 'Nothing was connected: the Google sign-in was cancelled.' : 'Google did not connect your Gmail. Please try again.']);
        }

        try {
            $account = $connect->handle($user, GoogleOAuth::exchange((string) $request->query('code'), (string) $started['verifier']));
        } catch (GmailUnavailable $refused) {
            return $back->with('gmail_notice', ['type' => 'danger', 'message' => $refused->getMessage()]);
        }

        return $back->with('gmail_notice', ['type' => 'success', 'message' => $account->address.' is connected. Emails you send from LiquifyCRM go out from it.']);
    }

    /**
     * Where to come back to (the brand dashboard's banner): only a path of this
     * site, never another address.
     */
    private static function backPath(mixed $back): ?string
    {
        if (! is_string($back) || preg_match('#^/(?![/\\\\])[A-Za-z0-9/_\-]*$#', $back) !== 1) {
            return null;
        }

        return $back;
    }
}
