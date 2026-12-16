<?php

declare(strict_types=1);

namespace App\Modules\Mail\Livewire\App;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Livewire\Concerns\WithToasts;
use App\Modules\Core\Support\Audit;
use App\Modules\Mail\Models\EmailTemplate;
use App\Modules\Mail\Support\EmailTemplates;
use App\Modules\Mail\Support\Gmail;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Settings › Email templates (Gmail phase 3, 16 Dec 2026): the brand's ready-made emails (a welcome, a quote, a
 * follow-up) with {name} and the rest, picked in every email sheet. Admins and the brand's Managers write them;
 * everybody in the brand uses them.
 */
#[Layout('components.layouts.app')]
#[Title('Email templates')]
final class TemplatesPage extends Component
{
    use WithToasts;

    public Brand $brand;

    public bool $showForm = false;

    #[Locked]
    public ?int $editing = null;

    public string $name = '';

    public string $subject = '';

    public string $body = '';

    public function mount(Brand $brand): void
    {
        abort_unless(Gmail::templatesReady(), 404);
        $this->brand = $brand;
        abort_unless($this->canManage(), 403);
    }

    public function add(): void
    {
        abort_unless($this->canManage(), 403);
        $this->reset('editing', 'name', 'subject', 'body');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $templateId): void
    {
        abort_unless($this->canManage(), 403);
        $template = EmailTemplate::query()->findOrFail($templateId);
        $this->editing = (int) $template->getKey();
        $this->name = $template->name;
        $this->subject = $template->subject;
        $this->body = $template->body;
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(): void
    {
        abort_unless($this->canManage(), 403);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
        ]);

        $template = $this->editing !== null ? EmailTemplate::query()->findOrFail($this->editing) : new EmailTemplate(['created_by' => $this->user()->getKey()]);
        $template->fill(['name' => trim($data['name']), 'subject' => trim($data['subject']), 'body' => rtrim($data['body'])])->save();

        Audit::log($this->editing !== null ? 'mail.template_updated' : 'mail.template_added', $template, ['name' => $template->name], 'Email template '.($this->editing !== null ? 'changed' : 'added').': '.$template->name, brand: $this->brand, causer: $this->user());

        $this->showForm = false;
        $this->toastSuccess($this->editing !== null ? 'Template saved' : 'Template added', $template->name);
        $this->reset('editing', 'name', 'subject', 'body');
    }

    public function remove(int $templateId): void
    {
        abort_unless($this->canManage(), 403);
        $template = EmailTemplate::query()->findOrFail($templateId);
        $template->delete();

        Audit::log('mail.template_removed', $this->brand, ['name' => $template->name], 'Email template removed: '.$template->name, brand: $this->brand, causer: $this->user());
        $this->toastSuccess('Template removed', $template->name);
    }

    public function render(): View
    {
        return view('gmail::livewire.app.templates-page', [
            'templates' => EmailTemplate::query()->with('author')->orderBy('name')->get(),
            'placeholders' => EmailTemplates::PLACEHOLDERS,
        ]);
    }

    private function canManage(): bool
    {
        $user = $this->user();

        return $user->isGlobalAdmin() || $user->isManagerIn($this->brand);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
