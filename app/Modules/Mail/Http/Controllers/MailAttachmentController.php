<?php

declare(strict_types=1);

namespace App\Modules\Mail\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Mail\Models\EmailMessage;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\EmailHistory;
use App\Modules\Mail\Support\GmailApi;
use App\Modules\Mail\Support\GmailUnavailable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /b/{brand}/emails/{message}/files/{index}: a file that came with a client's email (Gmail phase 2). The
 * file is not copied into LiquifyCRM: it is fetched from the mailbox it came to, for whoever may see that
 * conversation (EmailHistory::canSee), and always downloaded, never shown on this address.
 */
final class MailAttachmentController
{
    /** Gmail hands an attachment over whole, as text a third larger: anything bigger is opened in Gmail (shared hosting memory). */
    private const MAX_BYTES = 10 * 1024 * 1024;

    public function __invoke(Request $request, Brand $brand, int $message, int $index): Response
    {
        /** @var User $user */
        $user = $request->user();
        $email = EmailMessage::query()->with('thread')->findOrFail($message);
        abort_unless(EmailHistory::canSee($email->thread, $user), 404);

        $file = ($email->attachments ?? [])[$index] ?? null;
        abort_unless(is_array($file) && is_string($file['id'] ?? null), 404);
        abort_if((int) $file['size'] > self::MAX_BYTES, 413, 'This file is too large to open here: open the email in Gmail.');

        $account = MailAccount::query()->where('address', $email->thread->mailbox)->first();
        abort_if($account === null, 410, 'The mailbox this email came to is no longer connected, so its files cannot be opened here.');

        try {
            $bytes = GmailApi::attachment($account, $email->gmail_message_id, $file['id']);
        } catch (GmailUnavailable $refused) {
            abort(503, $refused->getMessage());
        }

        abort_if($bytes === null, 404, 'Gmail no longer has this file.');

        $name = str_replace(['"', "\r", "\n", '\\', '/'], '', (string) $file['name']) ?: 'file';

        return response($bytes, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.addcslashes($name, '"').'"; filename*=UTF-8\'\''.rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
