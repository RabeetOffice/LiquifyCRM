<?php

declare(strict_types=1);

namespace App\Modules\Mail\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Core\Support\Audit;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\GoogleOAuth;

/**
 * Disconnect: the key goes back to Google and is deleted here. The emails
 * already sent stay on their leads and clients: they are part of the record.
 */
final class DisconnectMailbox
{
    public function handle(User $user): void
    {
        $account = MailAccount::query()->where('user_id', $user->getKey())->first();

        if ($account === null) {
            return;
        }

        GoogleOAuth::revoke($account);
        $account->delete();

        Audit::log('mail.disconnected', $user, ['address' => $account->address], 'Gmail disconnected', causer: $user, logName: 'members');
    }
}
