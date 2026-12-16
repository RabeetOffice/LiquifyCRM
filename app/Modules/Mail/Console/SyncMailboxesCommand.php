<?php

declare(strict_types=1);

namespace App\Modules\Mail\Console;

use App\Modules\Mail\Actions\SyncMailbox;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\Gmail;
use Illuminate\Console\Command;
use Throwable;

/**
 * Every minute (docs/GMAIL_PLAN.md, phase 2): what is new in each connected Gmail, the mailbox that waited
 * longest first, within a time budget so the next minute's run is never held up. No Pub/Sub to set up: a new
 * email from a lead shows within about a minute.
 */
final class SyncMailboxesCommand extends Command
{
    /** Seconds one run may take. */
    private const BUDGET = 45;

    protected $signature = 'mail:sync';

    protected $description = 'Read new email of leads and clients from every connected Gmail';

    public function handle(SyncMailbox $sync): int
    {
        if (! Gmail::configured() || ! Gmail::syncReady()) {
            return self::SUCCESS;
        }

        $started = microtime(true);
        $kept = 0;

        $accounts = MailAccount::query()
            ->with('user')
            ->where('status', MailAccount::ACTIVE)
            ->orderByRaw('synced_at is not null')
            ->orderBy('synced_at')
            ->get();

        foreach ($accounts as $account) {
            if (microtime(true) - $started > self::BUDGET) {
                break;
            }

            try {
                $kept += $sync->handle($account);
            } catch (Throwable $broken) {
                // One mailbox that breaks never holds up the others: it is reported and noted on the person's card.
                report($broken);
                $account->forceFill(['last_error' => 'Something went wrong reading this mailbox. It is tried again in a minute.'])->save();
            }
        }

        $this->info($kept.' new emails kept.');

        return self::SUCCESS;
    }
}
