<?php

declare(strict_types=1);

namespace App\Modules\Mail\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Core\Support\Audit;
use App\Modules\Leads\Models\Lead;
use App\Modules\Mail\Models\EmailMessage;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Mail\Support\GmailApi;
use App\Modules\Mail\Support\GmailUnavailable;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\ClientFile;
use App\Modules\Sales\Support\ClientCare;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * An email to a lead or a client from the sender's own Gmail: it goes out
 * inside the request (the person waits for "Sent"), lands in their Gmail
 * Sent, and is kept on the lead or client with a line on the timeline.
 * Who may send is the caller's check (the lead's `update`, the client's
 * `update`, contact not masked).
 */
final class SendEmail
{
    /** Emails one person may send from LiquifyCRM in a minute. */
    public const PER_MINUTE = 20;

    /**
     * @param  list<string>  $cc
     * @param  list<UploadedFile>  $files
     * @param  list<ClientFile>  $stored  files already kept on the client or lead (an invoice, a proposal); the caller checks who may open them
     * @param  EmailThread|null  $replyTo  a conversation in the sender's own mailbox: the email stays in it
     */
    public function handle(User $by, Lead|Client $about, string $to, array $cc, string $subject, string $body, array $files = [], array $stored = [], ?EmailThread $replyTo = null): EmailMessage
    {
        $account = Gmail::accountOf($by);

        if ($account === null) {
            throw new GmailUnavailable('Connect your Gmail first: Profile › Email › Connect Gmail.');
        }

        $key = 'mail-send:'.$by->getKey();

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            throw new GmailUnavailable('You have sent a lot of emails in the last minute. Please wait a moment.');
        }

        RateLimiter::hit($key, 60);

        $subject = trim($subject);
        $body = rtrim($body);
        // Only a conversation of this person's own mailbox can be answered in place; any other starts a new one.
        $replyTo = $replyTo !== null && $replyTo->mailbox === $account->address ? $replyTo : null;
        $email = $this->message($account, $by, $to, $cc, $subject, $body, $files, $stored, $replyTo);
        $sent = GmailApi::send($account, $email->toString(), $replyTo?->gmail_thread_id);
        $named = [
            ...array_map(fn (UploadedFile $file): array => ['name' => $file->getClientOriginalName(), 'size' => (int) $file->getSize(), 'type' => (string) $file->getMimeType()], $files),
            ...array_map(fn (ClientFile $file): array => ['name' => $file->original_name, 'size' => (int) $file->size, 'type' => (string) ($file->mime ?? 'application/octet-stream')], $stored),
        ];

        return DB::transaction(function () use ($by, $about, $account, $to, $cc, $subject, $body, $named, $email, $sent): EmailMessage {
            [$leadId, $clientId] = $this->links($about);

            // The minute's read of the mailbox may have kept this conversation (or this very email) a moment ago.
            $thread = EmailThread::query()->acrossBrands()->where('mailbox', $account->address)->where('gmail_thread_id', $sent['threadId'])->first()
                ?? new EmailThread(['mailbox' => $account->address, 'gmail_thread_id' => $sent['threadId']]);
            $thread->fill([
                'brand_id' => $thread->exists ? $thread->brand_id : (int) $about->brand_id,
                'user_id' => $by->getKey(),
                'lead_id' => $thread->lead_id ?? $leadId,
                'client_id' => $thread->client_id ?? $clientId,
                'subject' => $thread->subject ?? $subject,
                'last_message_at' => now(),
            ])->save();

            $message = EmailMessage::query()->acrossBrands()->firstOrCreate([
                'email_thread_id' => $thread->getKey(),
                'gmail_message_id' => $sent['id'],
            ], [
                'brand_id' => (int) $about->brand_id,
                'message_id_header' => $email->getHeaders()->get('Message-ID')?->getBodyAsString(),
                'direction' => EmailMessage::OUT,
                'from_address' => $account->address,
                'to' => [$to],
                'cc' => $cc !== [] ? $cc : null,
                'subject' => $subject,
                'body_text' => $body,
                'attachments' => $named !== [] ? $named : null,
                ...(Gmail::syncReady() ? ['snippet' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $body)), 0, 200)] : []),
                'sent_by' => $by->getKey(),
                'sent_at' => now(),
            ]);

            if ($about instanceof Lead) {
                $about->touchActivity();
            }

            // The subject only: the words stay in the email itself.
            Audit::log('mail.sent', $about, ['thread_id' => $thread->getKey(), 'subject' => mb_substr($subject, 0, 140), 'files' => count($named)], 'Email sent', causer: $by, logName: $about instanceof Lead ? 'leads' : 'sales');

            return $message;
        });
    }

    /**
     * @param  list<string>  $cc
     * @param  list<UploadedFile>  $files
     * @param  list<ClientFile>  $stored
     */
    private function message(MailAccount $account, User $by, string $to, array $cc, string $subject, string $body, array $files, array $stored, ?EmailThread $replyTo): Email
    {
        $email = (new Email)
            ->from(new Address($account->address, $by->name))
            ->to($to)
            ->subject($subject)
            ->text($body)
            ->html('<div style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; line-height: 1.55; color: #1f2328;">'.nl2br(e($body), false).'</div>');

        if ($cc !== []) {
            $email->cc(...$cc);
        }

        foreach ($files as $file) {
            $email->attachFromPath((string) $file->getRealPath(), $file->getClientOriginalName(), $file->getMimeType() ?: 'application/octet-stream');
        }

        foreach ($stored as $file) {
            $bytes = Storage::disk($file->disk)->get($file->path);

            if (! is_string($bytes)) {
                throw new GmailUnavailable($file->original_name.' is no longer in the storage, so nothing was sent.');
            }

            $email->attach($bytes, $file->original_name, $file->mime ?: 'application/octet-stream');
        }

        // A reply names the emails it answers, so every mail program keeps them together.
        if ($replyTo !== null) {
            $ids = $replyTo->messages()->whereNotNull('message_id_header')->pluck('message_id_header')->map(fn ($id): string => trim((string) $id, '<> '))
                // Only well-formed ids: an outside sender's odd one is left out instead of stopping the reply.
                ->filter(fn (string $id): bool => preg_match('/^[A-Za-z0-9!#$%&\'*+\/=?^_`{|}~.-]+@[A-Za-z0-9.-]+$/', $id) === 1)
                ->values()->all();

            if ($ids !== []) {
                $email->getHeaders()->addIdHeader('In-Reply-To', $ids[count($ids) - 1]);
                $email->getHeaders()->addIdHeader('References', array_slice($ids, -10));
            }
        }

        // Our own Message-ID, kept, so a later reply can stay in the same Gmail conversation.
        $domain = substr((string) strrchr($account->address, '@'), 1) ?: 'liquifycrm.local';
        $email->getHeaders()->addIdHeader('Message-ID', bin2hex(random_bytes(16)).'@'.$domain);

        return $email;
    }

    /**
     * The lead and the client an email belongs to: a lead's email is also its client's once there is one.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function links(Lead|Client $about): array
    {
        if ($about instanceof Client) {
            return [null, (int) $about->getKey()];
        }

        $clientId = ClientCare::ready() ? $about->getAttribute('client_id') : null;

        return [(int) $about->getKey(), $clientId !== null ? (int) $clientId : null];
    }
}
