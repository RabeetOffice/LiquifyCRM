<?php

declare(strict_types=1);

use App\Modules\Core\Livewire\GlobalSearch;
use App\Modules\Core\Support\SearchTerms;
use App\Modules\Leads\Models\Lead;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * Ctrl K over everything a person may open (user request, 18 Dec 2026): leads
 * and clients of every brand they work in, numbers whatever their spaces,
 * people, brands and screens by role.
 */

beforeEach(function (): void {
    Notification::fake();

    $this->uk = brand(['name' => 'UK Publishing House', 'slug' => 'ukph']);
    $this->ie = brand(['name' => 'Ireland Publishing House', 'slug' => 'ieph']);
    $this->ukSales = department($this->uk, ['name' => 'UK Front Sales']);
    $this->ieSales = department($this->ie, ['name' => 'IE Front Sales']);
    $this->agent = agentOf($this->ukSales);
    $this->manager = managerOf($this->ukSales);

    inBrand($this->uk);
    $this->ukLead = Lead::factory()->create(['brand_id' => $this->uk->getKey(), 'department_id' => $this->ukSales->getKey(), 'assigned_to' => $this->agent->getKey(), 'name' => 'Harriet Quill', 'email' => 'harriet@example.com', 'phone' => '+447700973169']);

    inBrand($this->ie);
    $this->ieLead = Lead::factory()->create(['brand_id' => $this->ie->getKey(), 'department_id' => $this->ieSales->getKey(), 'name' => 'John Balfe', 'email' => 'john.balfe@setu.ie', 'phone' => '+353868363652']);

    inBrand($this->uk);
});

function found(GlobalSearch $search): array
{
    return array_map(fn (array $items): array => array_column($items, 'label'), $search->results());
}

it('reads a number whatever its spaces, country code or leading 0', function (): void {
    $terms = SearchTerms::from('+44 77 00 973169');

    expect($terms->phoneLike)->toBeTrue()
        ->and($terms->phoneKey())->toBe('700973169')
        ->and(SearchTerms::from('07700 973169')->phoneKey())->toBe('700973169')
        ->and(SearchTerms::from('9731')->phoneKey())->toBe('9731')
        ->and(SearchTerms::from('John 2')->phoneLike)->toBeFalse();
});

it('lets an Admin find a lead of any brand from inside another brand', function (): void {
    $search = Livewire::actingAs(admin())->test(GlobalSearch::class)->set('open', true);

    foreach (['+44 77 00 973169', '07700 973169', '973169', 'quill harriet', 'harriet@exa'] as $typed) {
        expect(found($search->set('query', $typed)->instance())['Leads'] ?? [])->toContain('Harriet Quill');
    }

    // Ireland's lead from inside the UK brand, by number with spaces and by name.
    expect(found($search->set('query', '+353 86 836 3652')->instance())['Leads'] ?? [])->toContain('John Balfe')
        ->and(found($search->set('query', 'balfe')->instance())['Leads'] ?? [])->toContain('John Balfe');

    $search->set('query', 'balfe')->assertSee('Ireland Publishing House')->assertSee('john.balfe@setu.ie');
});

it('keeps an Agent to their own brands and to whole numbers when contacts are masked', function (): void {
    $search = Livewire::actingAs($this->agent)->test(GlobalSearch::class)->set('open', true);

    // Another brand's lead never shows.
    expect(found($search->set('query', 'balfe')->instance()))->not->toHaveKey('Leads')
        ->and(found($search->set('query', '+353 86 836 3652')->instance()))->not->toHaveKey('Leads');

    // Their own lead by name, and by the whole number however it is written, shown masked.
    expect(found($search->set('query', 'harriet')->instance())['Leads'])->toContain('Harriet Quill');
    $search->set('query', '+44 7700 973 169')->assertSee('Harriet Quill')->assertDontSee('+447700973169');

    // A piece of a masked number or email finds nothing (and never everything).
    expect(found($search->set('query', '973169')->instance()))->toBe([])
        ->and(found($search->set('query', 'harriet@exa')->instance()))->not->toHaveKey('Leads');
});

it('offers people and screens by role', function (): void {
    // An Agent: no people, no admin screens; their own brand's screens.
    $agent = Livewire::actingAs($this->agent)->test(GlobalSearch::class)->set('open', true);
    expect(found($agent->set('query', 'manager')->instance()))->not->toHaveKey('People')
        ->and(found($agent->set('query', 'sign-in security')->instance()))->not->toHaveKey('Screens')
        ->and(found($agent->set('query', 'pipeline')->instance())['Screens'] ?? [])->toContain('Pipeline');

    // An Admin: every person, the admin area's screens.
    $admin = Livewire::actingAs(admin())->test(GlobalSearch::class)->set('open', true);
    expect(found($admin->set('query', $this->agent->name)->instance())['People'] ?? [])->toContain($this->agent->name)
        ->and(found($admin->set('query', 'sign-in')->instance())['Screens'] ?? [])->toContain('Sign-in security')
        ->and(found($admin->set('query', 'ireland')->instance())['Brands'] ?? [])->toContain('Ireland Publishing House');
});

it('gives an empty box the person\'s screens to jump to', function (): void {
    Livewire::actingAs($this->agent)->test(GlobalSearch::class)
        ->set('open', true)
        ->assertSee('Jump to')
        ->assertSee('Leads');
});
