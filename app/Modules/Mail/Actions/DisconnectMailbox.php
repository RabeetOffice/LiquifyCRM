<?php

declare(strict_types=1);

namespace App\Modules\Mail\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Core\Notifications\AppNotification;
use App\Modules\Core\Support\Audit;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\GoogleOAuth;

/**
 * Disconnect: the key goes back to Google and is deleted here. The emails
 * already sent stay on their leads and clients: they are part of the record.
 */
final class DisconnectMailbox
{
    /** $by: an Admin disconnecting somebody else's Gmail from People (16 Dec 2026); they are told on the bell. */
    public function handle(User $user, ?User $by = null): void
    {
        $account = MailAccount::query()->where('user_id', $user->getKey())->first();

        if ($account === null) {
            return;
        }

        GoogleOAuth::revoke($account);
        $account->delete();

        $by ??= $user;
        Audit::log('mail.disconnected', $user, ['address' => $account->address], $by->is($user) ? 'Gmail disconnected' : 'Gmail disconnected by '.$by->name, causer: $by, logName: 'members');

        if (! $by->is($user)) {
            $user->notify(new AppNotification('Your Gmail was disconnected', $by->name.' disconnected '.$account->address.' from LiquifyCRM. Emails already sent stay on their leads; connect again on Profile › Email.', 'warning', route('profile').'#email', icon: 'heroicon-o-envelope'));
        }
    }
}
