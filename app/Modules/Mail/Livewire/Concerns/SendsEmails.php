<?php

declare(strict_types=1);

namespace App\Modules\Mail\Livewire\Concerns;

use App\Modules\Core\Support\Ai\Ai;
use App\Modules\Core\Support\Ai\AiUnavailable;
use App\Modules\Core\Support\CurrentBrand;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Support\ContactVisibility;
use App\Modules\Mail\Actions\SendEmail;
use App\Modules\Mail\Support\FollowUpDraft;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Mail\Support\GmailUnavailable;
use App\Modules\Sales\Models\Client;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * "Email" on a lead and on a client (docs/GMAIL_PLAN.md): a sheet that sends
 * from the person's own Gmail. Only whoever may `update` the lead or client,
 * and on a lead only with its contact open to them: the address would be in
 * their Gmail's Sent, so a masked contact is never emailed (reveal it first).
 * The component also uses WithFileUploads.
 */
trait SendsEmails
{
    public bool $showEmail = false;

    public string $emailCc = '';

    public string $emailSubject = '';

    public string $emailBody = '';

    /** @var array<int, mixed> */
    public array $emailFiles = [];

    public function openEmail(): void
    {
        $this->emailable();
        $this->resetErrorBag();
        $this->emailFiles = [];
        $this->showEmail = true;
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
        ], [
            'emailFiles.max' => 'Attach at most '.Gmail::MAX_FILES.' files.',
            'emailFiles.*.max' => 'Each file can be at most '.(Gmail::MAX_FILE_KB / 1024).' MB.',
        ], ['emailCc' => 'Cc', 'emailSubject' => 'subject', 'emailBody' => 'message']);

        $cc = $this->ccAddresses((string) $data['emailCc']);
        /** @var list<UploadedFile> $files */
        $files = array_values(array_filter($this->emailFiles, fn (mixed $file): bool => $file instanceof UploadedFile));
        $total = array_sum(array_map(fn (UploadedFile $file): int => (int) $file->getSize(), $files));

        if ($total > Gmail::MAX_TOTAL_KB * 1024) {
            throw ValidationException::withMessages(['emailFiles' => 'The files together can be at most '.(Gmail::MAX_TOTAL_KB / 1024).' MB.']);
        }

        try {
            $send->handle($this->user(), $about, (string) $about->email, $cc, (string) $data['emailSubject'], (string) $data['emailBody'], $files);
        } catch (GmailUnavailable $refused) {
            $this->addError('emailBody', $refused->getMessage());

            return;
        }

        $this->showEmail = false;
        $this->reset('emailCc', 'emailSubject', 'emailBody', 'emailFiles');
        $this->emailSent();
        $this->toastSuccess('Email sent', 'It went out from your Gmail and is in its Sent folder.');
    }

    /**
     * "Write with AI": a follow-up drafted from what is known of them, put in the
     * sheet for the person to read and change. Never over words already typed.
     */
    public function draftEmail(): void
    {
        $about = $this->emailable();
        abort_unless(Ai::enabled(), 404);

        if (trim($this->emailBody) !== '') {
            $this->addError('emailBody', 'Empty the message first and AI writes one for you.');

            return;
        }

        try {
            $draft = FollowUpDraft::for($about, $this->user(), app(CurrentBrand::class)->get() ?? abort(404));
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
