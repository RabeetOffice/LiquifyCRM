<?php

declare(strict_types=1);

namespace App\Modules\Mail;

use App\Modules\Core\ModuleServiceProvider;

/**
 * Gmail for the team (docs/GMAIL_PLAN.md): each person's own Workspace Gmail,
 * emails to leads and clients sent from it and kept on them.
 */
final class MailServiceProvider extends ModuleServiceProvider
{
    protected string $module = 'Mail';

    /**
     * The views are `gmail::`: `mail::` is Laravel's own (the email templates), and rendering an email in a
     * request takes that name over, so a screen drawn after it could not find these views any more.
     */
    protected function viewNamespace(): string
    {
        return 'gmail';
    }

    protected array $commands = [
        Console\SyncMailboxesCommand::class,
    ];
}
