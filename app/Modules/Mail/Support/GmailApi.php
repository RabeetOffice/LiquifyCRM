<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Mail\Models\MailAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The few Gmail API calls LiquifyCRM makes, with plain HTTP.
 */
final class GmailApi
{
    public const BASE = 'https://gmail.googleapis.com';

    /**
     * Sends a whole MIME message from this mailbox. The upload address takes
     * up to 35 MB, so attachments fit; Gmail keeps a copy in Sent.
     *
     * @return array{id: string, threadId: string}
     */
    public static function send(MailAccount $account, string $mime): array
    {
        $token = GoogleOAuth::accessToken($account);

        try {
            $response = Http::withToken($token)
                ->withBody($mime, 'message/rfc822')
                ->acceptJson()
                ->timeout(40)
                ->post(self::BASE.'/upload/gmail/v1/users/me/messages/send?uploadType=media');
        } catch (ConnectionException) {
            throw new GmailUnavailable('Gmail could not be reached, so nothing was sent. Please try again.');
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];

        if ($response->successful() && is_string($body['id'] ?? null) && is_string($body['threadId'] ?? null)) {
            return ['id' => $body['id'], 'threadId' => $body['threadId']];
        }

        $status = $response->status();
        $reason = (string) data_get($body, 'error.errors.0.reason', data_get($body, 'error.status', ''));
        Log::warning('Gmail refused an email', ['status' => $status, 'reason' => $reason, 'account' => $account->getKey()]);

        if ($status === 401) {
            // The access key was refused: the next try asks for a new one.
            $account->forceFill(['access_token' => null, 'access_expires_at' => null])->save();
        }

        throw new GmailUnavailable(match (true) {
            $status === 401 => 'Gmail did not accept the sign-in. Please try again; if it keeps happening, connect your Gmail again.',
            $status === 403 && str_contains($reason, 'insufficient') => 'Your Gmail was connected without permission to send. Connect it again on Profile › Email and tick every box.',
            $status === 403 => 'Your Google Workspace does not let LiquifyCRM send from this mailbox. Ask your Workspace admin to trust the app.',
            $status === 429 || str_contains($reason, 'RateLimit') || str_contains($reason, 'rateLimit') => 'Gmail says you have sent too many emails for now. Please try again later.',
            $status === 413 => 'The email with its files is too large for Gmail.',
            $status === 400 => 'Gmail could not read this email. Check the addresses and try again.',
            default => 'Gmail did not send it. Please try again in a minute.',
        });
    }
}
