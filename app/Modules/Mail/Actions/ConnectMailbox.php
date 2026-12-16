<?php

declare(strict_types=1);

namespace App\Modules\Mail\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Core\Support\Audit;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Mail\Support\GmailUnavailable;
use App\Modules\Mail\Support\GoogleOAuth;

/**
 * Keeps a person's Gmail after Google's sign-in: only an address of the
 * company's Workspace, only with permission to send, and never a mailbox
 * somebody else already connected. Connecting again replaces the old keys.
 */
final class ConnectMailbox
{
    /** @param  array{refresh_token: string, access_token: string, expires_in: int, scope: string, email: string, email_verified: bool, hd: ?string, sub: string}  $google */
    public function handle(User $user, array $google): MailAccount
    {
        $address = $google['email'];

        if (! $google['email_verified'] || ! Gmail::allows($address, $google['hd'], $user)) {
            throw new GmailUnavailable($address.' is not on a domain of your brands. Sign in with your work Gmail, or ask an Admin to add its domain.');
        }

        if (! in_array(Gmail::SCOPE_SEND, explode(' ', $google['scope']), true)) {
            throw new GmailUnavailable('Google was not allowed to let LiquifyCRM send from your Gmail. Click Connect Gmail again and tick every box.');
        }

        $taken = MailAccount::query()->where('address', $address)->where('user_id', '!=', $user->getKey())->exists();

        if ($taken) {
            throw new GmailUnavailable($address.' is already connected by somebody else in LiquifyCRM.');
        }

        $previous = MailAccount::query()->where('user_id', $user->getKey())->first();

        // A different mailbox replaces the old one: the old key goes back to Google.
        if ($previous !== null && $previous->address !== $address) {
            GoogleOAuth::revoke($previous);
        }

        $account = MailAccount::query()->updateOrCreate(['user_id' => $user->getKey()], [
            'provider' => 'google',
            'address' => $address,
            'google_sub' => $google['sub'] !== '' ? $google['sub'] : null,
            'refresh_token' => $google['refresh_token'],
            'access_token' => $google['access_token'],
            'access_expires_at' => now()->addSeconds(max(60, $google['expires_in'])),
            'scopes' => mb_substr($google['scope'], 0, 1000),
            'status' => MailAccount::ACTIVE,
            'last_error' => null,
            'connected_at' => now(),
        ]);

        Audit::log('mail.connected', $user, ['address' => $address], 'Gmail connected', causer: $user, logName: 'members');

        return $account;
    }
}
