<?php

declare(strict_types=1);

namespace App\Modules\Leads\Livewire\App;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Support\CurrentBrand;
use App\Modules\Leads\Livewire\Concerns\PreviewsLead;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The lead slide-over of the list, the pipeline, follow-ups and Reach out,
 * as a component of its own: opening a lead asks the server for the lead
 * alone, never for the screen behind it again (that was four times the work
 * and four times the bytes). A screen opens it with the browser event
 * `lq-open-lead` ({ id, name?, sub? }); the name and line come from the row
 * and fill the slide-over before the answer arrives.
 */
final class LeadSheet extends Component
{
    use PreviewsLead;

    public function mount(?int $open = null): void
    {
        $this->open = $open;
    }

    #[On('lead-deleted')]
    public function leadDeleted(): void
    {
        $this->open = null;
    }

    public function render(): View
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var Brand $brand */
        $brand = app(CurrentBrand::class)->get();

        return view('leads::livewire.app.partials.lead-sheet', [
            'previewLead' => $this->previewLead($user),
            'brand' => $brand,
        ]);
    }
}
