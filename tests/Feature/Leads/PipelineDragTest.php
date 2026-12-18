<?php

declare(strict_types=1);

use App\Modules\Leads\Livewire\App\LeadSheet;
use App\Modules\Leads\Livewire\App\Pipeline;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Models\LeadStatus;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * The Pipeline dragged like Trello (18 December): a card lands where it was
 * dropped, above the card under the pointer, at the bottom, or at the top when
 * that card has gone; and the lead slide-over is a component of its own.
 */

beforeEach(function (): void {
    Notification::fake();

    $this->brand = brand(['name' => 'UK Publishing House', 'slug' => 'ukph']);
    $this->department = department($this->brand, ['name' => 'Sales Team A']);
    $this->agent = agentOf($this->department);

    inBrand($this->brand);

    $this->status = fn (string $slug): LeadStatus => LeadStatus::query()->forBrand($this->brand)->where('slug', $slug)->firstOrFail();
    $this->lead = fn (string $name, string $status, int $minutesAgo): Lead => Lead::factory()->create([
        'brand_id' => $this->brand->getKey(),
        'department_id' => $this->department->getKey(),
        'assigned_to' => $this->agent->getKey(),
        'status_id' => ($this->status)($status)->getKey(),
        'name' => $name,
        'created_at' => now()->subMinutes($minutesAgo),
    ]);
});

it('puts a dropped card where it was dropped and keeps it there while the board is open', function (): void {
    $moving = ($this->lead)('Moving Card', 'new', 1);
    $first = ($this->lead)('First Contacted', 'contacted', 2);
    $second = ($this->lead)('Second Contacted', 'contacted', 3);
    $third = ($this->lead)('Third Contacted', 'contacted', 4);
    $contacted = ($this->status)('contacted')->getKey();

    // Between the second and the third card.
    Livewire::actingAs($this->agent)
        ->test(Pipeline::class, ['brand' => $this->brand])
        // A move that worked sends no board back: the card is already in place in the browser.
        ->call('move', $moving->getKey(), $contacted, $third->getKey())
        ->assertNoRedirect()
        ->assertSet('placed', [$moving->getKey() => $third->getKey()])
        // The next redraw puts it where it was dropped.
        ->call('$refresh')
        ->assertSeeInOrder(['First Contacted', 'Second Contacted', 'Moving Card', 'Third Contacted']);

    expect($moving->fresh()->status_id)->toBe($contacted);
    expect($first->fresh()->status_id)->toBe($contacted);
    expect($second->fresh()->status_id)->toBe($contacted);
});

it('puts a card dropped at the end at the bottom, and at the top when the card it was dropped above has gone', function (): void {
    $moving = ($this->lead)('Moving Card', 'new', 1);
    $other = ($this->lead)('Other Moving', 'new', 2);
    ($this->lead)('First Contacted', 'contacted', 3);
    $last = ($this->lead)('Last Contacted', 'contacted', 4);
    $contacted = ($this->status)('contacted')->getKey();

    $board = Livewire::actingAs($this->agent)
        ->test(Pipeline::class, ['brand' => $this->brand])
        ->call('move', $moving->getKey(), $contacted, null)
        ->call('$refresh')
        ->assertSeeInOrder(['First Contacted', 'Last Contacted', 'Moving Card']);

    // The card it was dropped above moves on: it goes to the top of the column.
    $board->call('move', $other->getKey(), $contacted, $last->getKey())
        ->call('move', $last->getKey(), ($this->status)('qualified')->getKey())
        ->call('$refresh')
        ->assertSeeInOrder(['Other Moving', 'First Contacted', 'Moving Card']);
});

it('keeps a card in place when the move is refused', function (): void {
    $lead = ($this->lead)('Wants A Sale', 'new', 1);

    Livewire::actingAs($this->agent)
        ->test(Pipeline::class, ['brand' => $this->brand])
        ->call('move', $lead->getKey(), ($this->status)('won')->getKey(), null)
        ->assertSet('placed', [])
        ->assertDispatched('lq-open-lead', id: $lead->getKey());

    expect($lead->fresh()->status->slug)->toBe('new');
});

it('opens only leads the person may see in the slide-over', function (): void {
    $mine = ($this->lead)('Mine', 'new', 1);
    $foreign = Lead::factory()->create(['brand_id' => $this->brand->getKey(), 'department_id' => department($this->brand, ['name' => 'Elsewhere'])->getKey(), 'name' => 'Foreign']);

    Livewire::actingAs($this->agent)
        ->test(LeadSheet::class, ['open' => $mine->getKey()])
        ->assertSee('sheet-lead-'.$mine->getKey(), false)
        ->call('openLead', $foreign->getKey())
        ->assertSet('open', null)
        ->call('openLead', $mine->getKey())
        ->dispatch('lead-deleted', id: $mine->getKey())
        ->assertSet('open', null);
});

it('shows the first cards of a long column, more on Show more, and every total', function (): void {
    foreach (range(1, Pipeline::PAGE + 5) as $n) {
        ($this->lead)('New Lead '.$n, 'new', $n);
    }
    foreach (range(1, 25) as $n) {
        ($this->lead)('Lost Lead '.$n, 'lost', $n);
    }
    $new = ($this->status)('new');
    $lost = ($this->status)('lost');

    $board = Livewire::actingAs($this->agent)
        ->test(Pipeline::class, ['brand' => $this->brand])
        ->assertSeeHtml('<span class="lq-column-count">'.(Pipeline::PAGE + 5).'</span>')
        ->assertSeeHtml('<span class="lq-column-count">25</span>')
        ->assertSee('New Lead 1')
        ->assertDontSee('New Lead '.(Pipeline::PAGE + 1))
        ->assertSee('Show 5 more')
        // Won and Lost start with half a page and point to the whole list.
        ->assertSee('Lost Lead 20')
        ->assertDontSee('Lost Lead 21')
        ->assertSee('All 25 in Leads');

    $board->call('showMore', $new->getKey())
        ->assertSee('New Lead '.(Pipeline::PAGE + 5))
        ->call('showMore', $lost->getKey())
        ->assertSee('Lost Lead 25')
        ->assertDontSee('Show 5 more')
        // Another search starts the columns again.
        ->set('search', 'Lead')
        ->assertSet('more', []);

    // The icons are drawn once and the cards point at them.
    expect(substr_count($board->html(), '<symbol '))->toBeLessThan(15)
        ->and($board->html())->toContain('<use href="#lq-i-');
});
