<?php

declare(strict_types=1);

namespace App\Modules\Mail\Livewire\Concerns;

use App\Modules\Core\Support\Ai\Ai;
use App\Modules\Core\Support\Ai\AiUnavailable;
use App\Modules\Core\Support\CurrentBrand;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Support\ContactVisibility;
use App\Modules\Mail\Actions\SendEmail;
use App\Modules\Mail\Models\EmailTemplate;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Mail\Support\EmailFiles;
use App\Modules\Mail\Support\EmailTemplates;
use App\Modules\Mail\Support\FollowUpDraft;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Mail\Support\GmailUnavailable;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\ClientFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * "Email" on a lead and on a client (docs/GMAIL_PLAN.md): a sheet that sends
 * from the person's own Gmail. Only whoever may `update` the lead or client,
 * and on a lead only with its contact open to them: the address would be in
 * their Gmail's Sent, so a masked contact is never emailed (reveal it first).
 * The component also uses WithFileUploads.
 *
 * Phases 2 and 3 (16 Dec 2026): Reply answers a conversation of the person's
 * own mailbox in place; files kept on the client (an invoice, a proposal) are
 * attached from the storage, only those the person may open; a brand's
 * templates fill the subject and words; AI drafts a follow-up or a reply.
 */
trait SendsEmails
{
    public bool $showEmail = false;

    public string $emailCc = '';

    public string $emailSubject = '';

    public string $emailBody = '';

    /** @var array<int, mixed> */
    public array $emailFiles = [];

    /** @var list<int> client files chosen from the storage */
    public array $emailStored = [];

    /** The conversation answered (EmailThread id), or none for a new email. */
    #[Locked]
    public ?int $emailReplyTo = null;

    public function openEmail(): void
    {
        $this->emailable();
        $this->resetErrorBag();
        $this->emailFiles = [];
        $this->emailStored = [];
        $this->emailReplyTo = null;
        $this->showEmail = true;
    }

    /** Reply in a conversation of this person's own mailbox: it stays one conversation in Gmail. */
    public function replyEmail(int $threadId): void
    {
        $about = $this->emailable();
        $thread = $this->ownThread($about, $threadId);

        $this->resetErrorBag();
        $this->emailFiles = [];
        $this->emailStored = [];
        $this->emailReplyTo = $thread->getKey();
        $subject = (string) ($thread->subject ?? '');
        $this->emailSubject = $subject === '' || preg_match('/^re:/i', $subject) === 1 ? $subject : 'Re: '.$subject;
        $this->emailBody = '';
        $this->showEmail = true;
    }

    /** Email an invoice (or any kept file) straight away: the sheet opens with it attached. */
    public function emailFile(int $fileId): void
    {
        $about = $this->emailable();
        $file = collect(EmailFiles::for($about, $this->user()))->first(fn (ClientFile $file): bool => (int) $file->getKey() === $fileId) ?? abort(404);

        $this->openEmail();
        $this->emailStored = [(int) $file->getKey()];

        if ($file->category === 'invoice' && trim($this->emailSubject) === '') {
            $this->emailSubject = 'Your invoice '.pathinfo($file->original_name, PATHINFO_FILENAME);
        }
    }

    public function sendEmail(SendEmail $send): void
    {
        $about = $this->emailable();

        $data = $this->validate([
            'emailCc' => ['nullable', 'string', 'max:1000'],
            'emailSubject' => ['required', 'string', 'max:200'],
            'emailBody' => ['required', 'string', 'max:50000'],
            'emailFiles' => ['array', 'max:'.Gmail::MAX_FILES],
            'emailFiles.*' => ['file', 'max:'.Gmail::MAX_FILE_KB],
            'emailStored' => ['array', 'max:'.Gmail::MAX_FILES],
            'emailStored.*' => ['integer'],
        ], [
            'emailFiles.max' => 'Attach at most '.Gmail::MAX_FILES.' files.',
            'emailFiles.*.max' => 'Each file can be at most '.(Gmail::MAX_FILE_KB / 1024).' MB.',
            'emailStored.max' => 'Attach at most '.Gmail::MAX_FILES.' kept files.',
        ], ['emailCc' => 'Cc', 'emailSubject' => 'subject', 'emailBody' => 'message']);

        $cc = $this->ccAddresses((string) $data['emailCc']);
        /** @var list<UploadedFile> $files */
        $files = array_values(array_filter($this->emailFiles, fn (mixed $file): bool => $file instanceof UploadedFile));
        // Only files this person may open, whatever the browser sent.
        $chosen = array_map('intval', $this->emailStored);
        $stored = array_values(array_filter(EmailFiles::for($about, $this->user()), fn (ClientFile $file): bool => in_array((int) $file->getKey(), $chosen, true)));
        $total = array_sum(array_map(fn (UploadedFile $file): int => (int) $file->getSize(), $files)) + array_sum(array_map(fn (ClientFile $file): int => (int) $file->size, $stored));

        if ($total > Gmail::MAX_TOTAL_KB * 1024) {
            throw ValidationException::withMessages(['emailFiles' => 'The files together can be at most '.(Gmail::MAX_TOTAL_KB / 1024).' MB.']);
        }

        $replyTo = $this->emailReplyTo !== null ? $this->ownThread($about, $this->emailReplyTo) : null;

        try {
            $send->handle($this->user(), $about, (string) $about->email, $cc, (string) $data['emailSubject'], (string) $data['emailBody'], $files, $stored, $replyTo);
        } catch (GmailUnavailable $refused) {
            $this->addError('emailBody', $refused->getMessage());

            return;
        }

        $this->showEmail = false;
        $this->reset('emailCc', 'emailSubject', 'emailBody', 'emailFiles', 'emailStored', 'emailReplyTo');
        $this->emailSent();
        $this->toastSuccess('Email sent', 'It went out from your Gmail and is in its Sent folder.');
    }

    /**
     * "Write with AI": a follow-up (or, in a reply, an answer to their last email) drafted from what is known of
     * them, put in the sheet for the person to read and change. Never over words already typed.
     */
    public function draftEmail(): void
    {
        $about = $this->emailable();
        abort_unless(Ai::enabled(), 404);

        if (trim($this->emailBody) !== '') {
            $this->addError('emailBody', 'Empty the message first and AI writes one for you.');

            return;
        }

        $replyTo = $this->emailReplyTo !== null ? $this->ownThread($about, $this->emailReplyTo) : null;

        try {
            $draft = FollowUpDraft::for($about, $this->user(), app(CurrentBrand::class)->get() ?? abort(404), $replyTo);
        } catch (AiUnavailable $refused) {
            $this->addError('emailBody', $refused->getMessage());

            return;
        }

        $this->resetErrorBag('emailBody');
        $this->emailBody = $draft['body'];

        if (trim($this->emailSubject) === '') {
            $this->emailSubject = $draft['subject'];
        }
    }

    /** A brand's template, with {name} and the rest filled in. Never over words already typed. */
    public function useTemplate(int $templateId): void
    {
        $about = $this->emailable();
        abort_unless(Gmail::templatesReady(), 404);
        $template = EmailTemplate::query()->findOrFail($templateId);

        if (trim($this->emailBody) !== '') {
            $this->addError('emailBody', 'Empty the message first to use a template.');

            return;
        }

        $filled = EmailTemplates::fill($template, $about, $this->user());
        $this->resetErrorBag('emailBody');
        $this->emailBody = $filled['body'];

        // A reply keeps its "Re:" subject.
        if (trim($this->emailSubject) === '') {
            $this->emailSubject = $filled['subject'];
        }
    }

    /**
     * What the sheet offers besides typing: the kept files and the brand's templates.
     *
     * @return array{files: list<ClientFile>, templates: list<array{id: int, name: string}>, replying: ?string}
     */
    protected function emailExtras(Lead|Client $about): array
    {
        if (! $this->showEmail) {
            return ['files' => [], 'templates' => [], 'replying' => null];
        }

        $thread = $this->emailReplyTo !== null ? EmailThread::query()->find($this->emailReplyTo) : null;

        return [
            'files' => EmailFiles::for($about, $this->user()),
            'templates' => Gmail::templatesReady() ? EmailTemplate::query()->orderBy('name')->get(['id', 'name'])->map(fn (EmailTemplate $template): array => ['id' => (int) $template->getKey(), 'name' => $template->name])->all() : [],
            'replying' => $thread === null ? null : ($thread->subject ?? '(no subject)'),
        ];
    }

    /** After an email: the screen shows it in its Emails tab. */
    protected function emailSent(): void {}

    /** The lead or client of this screen. */
    abstract protected function emailAbout(): Lead|Client;

    /** Whether this person may email it from here: the screens ask before they show the button. */
    protected function canEmail(Lead|Client $about): bool
    {
        if (! Gmail::enabled() || blank($about->email) || ! $this->user()->can('update', $about)) {
            return false;
        }

        return ! $about instanceof Lead || app(ContactVisibility::class)->canSeeFull($this->user(), $about);
    }

    private function emailable(): Lead|Client
    {
        $about = $this->emailAbout();
        abort_unless($this->canEmail($about), 403);

        return $about;
    }

    /** A conversation of this person's own mailbox about this lead or client (its client, for a lead). */
    private function ownThread(Lead|Client $about, int $threadId): EmailThread
    {
        $thread = EmailThread::query()->where('user_id', $this->user()->getKey())->findOrFail($threadId);

        $belongs = $about instanceof Lead
            ? $thread->lead_id === (int) $about->getKey()
            : $thread->client_id === (int) $about->getKey();

        abort_unless($belongs, 404);

        return $thread;
    }

    /**
     * Cc as typed (commas, semicolons or spaces), each a real address.
     *
     * @return list<string>
     */
    private function ccAddresses(string $typed): array
    {
        $addresses = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', mb_strtolower($typed)) ?: []))));

        if (count($addresses) > 5) {
            throw ValidationException::withMessages(['emailCc' => 'Copy in at most 5 people.']);
        }

        foreach ($addresses as $address) {
            if (Validator::make(['email' => $address], ['email' => 'email:rfc'])->fails()) {
                throw ValidationException::withMessages(['emailCc' => '"'.$address.'" is not an email address.']);
            }
        }

        return $addresses;
    }
}
