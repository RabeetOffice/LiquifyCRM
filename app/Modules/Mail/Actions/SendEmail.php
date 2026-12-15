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
use App\Modules\Sales\Support\ClientCare;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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
     */
    public function handle(User $by, Lead|Client $about, string $to, array $cc, string $subject, string $body, array $files = []): EmailMessage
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
        $email = $this->message($account, $by, $to, $cc, $subject, $body, $files);
        $sent = GmailApi::send($account, $email->toString());

        return DB::transaction(function () use ($by, $about, $account, $to, $cc, $subject, $body, $files, $email, $sent): EmailMessage {
            [$leadId, $clientId] = $this->links($about);

            $thread = EmailThread::query()->firstOrNew(['mailbox' => $account->address, 'gmail_thread_id' => $sent['threadId']]);
            $thread->fill([
                'brand_id' => (int) $about->brand_id,
                'user_id' => $by->getKey(),
                'lead_id' => $thread->lead_id ?? $leadId,
                'client_id' => $thread->client_id ?? $clientId,
                'subject' => $thread->subject ?? $subject,
                'last_message_at' => now(),
            ])->save();

            $message = EmailMessage::query()->create([
                'brand_id' => (int) $about->brand_id,
                'email_thread_id' => $thread->getKey(),
                'gmail_message_id' => $sent['id'],
                'message_id_header' => $email->getHeaders()->get('Message-ID')?->getBodyAsString(),
                'direction' => EmailMessage::OUT,
                'from_address' => $account->address,
                'to' => [$to],
                'cc' => $cc !== [] ? $cc : null,
                'subject' => $subject,
                'body_text' => $body,
                'attachments' => $files !== [] ? array_map(fn (UploadedFile $file): array => ['name' => $file->getClientOriginalName(), 'size' => (int) $file->getSize(), 'type' => (string) $file->getMimeType()], $files) : null,
                'sent_by' => $by->getKey(),
                'sent_at' => now(),
            ]);

            if ($about instanceof Lead) {
                $about->touchActivity();
            }

            // The subject only: the words stay in the email itself.
            Audit::log('mail.sent', $about, ['thread_id' => $thread->getKey(), 'subject' => mb_substr($subject, 0, 140), 'files' => count($files)], 'Email sent', causer: $by, logName: $about instanceof Lead ? 'leads' : 'sales');

            return $message;
        });
    }

    /**
     * @param  list<string>  $cc
     * @param  list<UploadedFile>  $files
     */
    private function message(MailAccount $account, User $by, string $to, array $cc, string $subject, string $body, array $files): Email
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
