<?php

declare(strict_types=1);

namespace App\Modules\Leads\Livewire\App;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Livewire\Concerns\WithToasts;
use App\Modules\Leads\Livewire\Concerns\PreviewsLead;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Support\ReachOut;
use App\Modules\Mail\Livewire\Concerns\SendsEmails;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Sales\Models\Client;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Reach out (user request, 16 Dec 2026): the leads and clients this person works that should hear from us now:
 * they wrote and nobody answered, nobody contacted them yet, a follow-up is overdue, days without contact, a
 * month gone quiet, a client nobody spoke to in weeks or with money still to come (`ReachOut`). Each row opens
 * the lead or client, and Email (with "Write with AI") drafts a follow-up from the row itself.
 */
#[Layout('components.layouts.app')]
#[Title('Reach out')]
final class ReachOutList extends Component
{
    use AuthorizesRequests;
    use PreviewsLead;
    use SendsEmails;
    use WithFileUploads;
    use WithToasts;

    public Brand $brand;

    /** leads or clients */
    #[Url(except: 'leads')]
    public string $tab = 'leads';

    /** The row the email sheet is for: "lead:12" or "client:3". */
    #[Locked]
    public string $emailFor = '';

    public function mount(Brand $brand): void
    {
        abort_unless(ReachOut::enabled(), 404);
        $this->brand = $brand;
    }

    public function emailLead(int $leadId): void
    {
        $this->emailFor = 'lead:'.Lead::query()->visibleTo($this->user())->findOrFail($leadId)->getKey();
        $this->reset('emailCc', 'emailSubject', 'emailBody');
        $this->openEmail();
    }

    public function emailClient(int $clientId): void
    {
        $this->emailFor = 'client:'.Client::query()->visibleTo($this->user())->findOrFail($clientId)->getKey();
        $this->reset('emailCc', 'emailSubject', 'emailBody');
        $this->openEmail();
    }

    protected function emailAbout(): Lead|Client
    {
        [$type, $id] = array_pad(explode(':', $this->emailFor, 2), 2, '0');

        return match ($type) {
            'lead' => Lead::query()->visibleTo($this->user())->findOrFail((int) $id),
            'client' => Client::query()->visibleTo($this->user())->findOrFail((int) $id),
            default => abort(404),
        };
    }

    protected function emailSent(): void
    {
        $this->emailFor = '';
    }

    public function render(): View
    {
        $user = $this->user();
        $leads = collect(ReachOut::leads($user));
        $clients = collect(ReachOut::clients($user));
        $tab = $this->tab === 'clients' ? 'clients' : 'leads';
        $about = $this->emailFor !== '' && $this->showEmail ? $this->emailAbout() : null;
        $account = $about !== null ? Gmail::accountOf($user) : null;

        return view('leads::livewire.app.reach-out', [
            'shownTab' => $tab,
            'leadRows' => $leads,
            'clientRows' => $clients,
            'canEmail' => fn (Lead|Client $record): bool => $this->canEmail($record),
            'previewLead' => $this->previewLead($user),
            'manager' => $user->isGlobalAdmin() || $user->isManagerIn($this->brand),
            'email' => $about === null ? null : [
                'from' => $account?->address,
                'reconnect' => $account !== null && $account->status === MailAccount::RECONNECT,
                'to' => (string) $about->email,
                'name' => $about->name,
                'draftKey' => 'email:'.$user->getKey().':'.$this->emailFor,
                'extras' => $this->emailExtras($about),
            ],
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
