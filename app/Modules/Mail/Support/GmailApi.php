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
    public static function send(MailAccount $account, string $mime, ?string $threadId = null): array
    {
        $token = GoogleOAuth::accessToken($account);

        try {
            if ($threadId === null) {
                $response = Http::withToken($token)
                    ->withBody($mime, 'message/rfc822')
                    ->acceptJson()
                    ->timeout(40)
                    ->post(self::BASE.'/upload/gmail/v1/users/me/messages/send?uploadType=media');
            } else {
                // A reply: Gmail keeps it in the same conversation only when told the thread, so the message goes
                // up as two parts, the thread first and the email second.
                $boundary = 'lq'.bin2hex(random_bytes(12));
                $body = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n".json_encode(['threadId' => $threadId])
                    ."\r\n--{$boundary}\r\nContent-Type: message/rfc822\r\n\r\n".$mime."\r\n--{$boundary}--";

                $response = Http::withToken($token)
                    ->withBody($body, 'multipart/related; boundary='.$boundary)
                    ->acceptJson()
                    ->timeout(40)
                    ->post(self::BASE.'/upload/gmail/v1/users/me/messages/send?uploadType=multipart');
            }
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

    /** @return array{emailAddress?: string, historyId?: string} */
    public static function profile(MailAccount $account): array
    {
        return self::get($account, '/gmail/v1/users/me/profile') ?? [];
    }

    /**
     * What changed in the mailbox since a history id. Null: the id is too old (Gmail keeps about a week), start
     * again from the profile.
     *
     * @return array{history?: list<array<string, mixed>>, historyId?: string, nextPageToken?: string}|null
     */
    public static function history(MailAccount $account, string $startId, ?string $pageToken = null): ?array
    {
        return self::get($account, '/gmail/v1/users/me/history', array_filter([
            'startHistoryId' => $startId,
            'historyTypes' => 'messageAdded',
            'maxResults' => 200,
            'pageToken' => $pageToken,
        ]));
    }

    /** @return array{messages?: list<array{id: string, threadId: string}>, nextPageToken?: string} */
    public static function messages(MailAccount $account, string $query, int $max = 100): array
    {
        return self::get($account, '/gmail/v1/users/me/messages', ['q' => $query, 'maxResults' => $max]) ?? [];
    }

    /**
     * One message: `metadata` (headers and labels only) to decide, `full` to keep it. Null: it is gone.
     *
     * @param  list<string>  $headers
     * @return array<string, mixed>|null
     */
    public static function message(MailAccount $account, string $id, string $format = 'full', array $headers = []): ?array
    {
        $query = 'format='.$format;

        foreach ($headers as $header) {
            $query .= '&metadataHeaders='.rawurlencode($header);
        }

        return self::get($account, '/gmail/v1/users/me/messages/'.rawurlencode($id).'?'.$query);
    }

    /** An attachment's bytes (Gmail gives them base64url). Null: it is gone. */
    public static function attachment(MailAccount $account, string $messageId, string $attachmentId): ?string
    {
        $part = self::get($account, '/gmail/v1/users/me/messages/'.rawurlencode($messageId).'/attachments/'.rawurlencode($attachmentId));
        $data = is_array($part) ? ($part['data'] ?? null) : null;

        return is_string($data) ? GmailMessage::decode($data) : null;
    }

    /**
     * A read from the mailbox. Null for 404 (gone, or a history id too old).
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    private static function get(MailAccount $account, string $path, array $query = []): ?array
    {
        $token = GoogleOAuth::accessToken($account);

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(25)->get(self::BASE.$path, $query);
        } catch (ConnectionException) {
            throw new GmailUnavailable('Gmail could not be reached. It is tried again in a minute.');
        }

        if ($response->status() === 404) {
            return null;
        }

        $body = $response->json();

        if ($response->successful() && is_array($body)) {
            return $body;
        }

        if ($response->status() === 401) {
            $account->forceFill(['access_token' => null, 'access_expires_at' => null])->save();
        }

        $reason = (string) data_get($body, 'error.errors.0.reason', data_get($body, 'error.status', ''));

        throw new GmailUnavailable(match (true) {
            $response->status() === 403 && str_contains($reason, 'insufficient') => 'Your Gmail was connected without permission to read. Connect it again on Profile › Email and tick every box.',
            $response->status() === 403 => 'Your Google Workspace does not let LiquifyCRM read this mailbox. Ask your Workspace admin to trust the app.',
            $response->status() === 429 => 'Gmail asked LiquifyCRM to slow down. It is tried again in a minute.',
            default => 'Gmail did not answer ('.$response->status().'). It is tried again in a minute.',
        });
    }
}
