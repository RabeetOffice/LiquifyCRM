<?php

declare(strict_types=1);

use App\Modules\Leads\Actions\AddLeadNote;
use App\Modules\Leads\Actions\ChangeLeadStatus;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Models\LeadStatus;
use App\Modules\Sales\Actions\HandOverClient;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RecordUpsell;
use App\Modules\Sales\Actions\SaveClientNote;
use App\Modules\Sales\Livewire\App\ClientShow;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Support\ClientSummary;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    Notification::fake();
    Cache::flush();

    $this->brand = brand(['name' => 'UK Publishing House', 'slug' => 'ukph', 'currency' => 'GBP']);
    $this->front = department($this->brand, ['name' => 'Front Sales']);
    $this->upsell = department($this->brand, ['name' => 'Upsell', 'kind' => 'upsell']);
    $this->manager = managerOf($this->front, ['name' => 'Farah Front']);
    $this->agent = agentOf($this->front, ['name' => 'Sami Seller']);
    $this->upseller = agentOf($this->upsell, ['name' => 'Usman Upseller']);

    inBrand($this->brand);

    $this->lead = Lead::factory()->create([
        'brand_id' => $this->brand->getKey(), 'department_id' => $this->front->getKey(), 'assigned_to' => $this->agent->getKey(),
        'name' => 'Sarah Lee', 'email' => 'sarah@example.com', 'phone' => '+447700900123', 'message' => 'I want my memoir published.',
        'created_at' => now()->subDays(20),
    ]);

    $this->travelTo(now()->subDays(19));
    app(ChangeLeadStatus::class)->handle($this->lead, LeadStatus::query()->where('is_default', false)->where('is_won', false)->where('is_lost', false)->ordered()->firstOrFail(), $this->agent);
    $this->travelBack();

    app(AddLeadNote::class)->handle($this->lead->fresh(), 'Called Sarah, she wants a hardback and 200 copies.', $this->agent);
    app(RecordSale::class)->handle($this->lead->fresh(), 1500, 'Publishing package', now()->subDays(10), $this->agent, 500);
    $this->client = Client::query()->sole();
    $this->client->forceFill(['email' => 'sarah@example.com', 'phone' => '+447700900123'])->save();

    config(['liquify.ai.groq_key' => 'gsk_test_key', 'liquify.ai.groq_models' => 'big-model']);
});

function clientAiAnswers(string $words): void
{
    Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => $words]]]])]);
}

it('shows the whole journey, the money and the team\'s work on the client page', function (): void {
    // The front Manager sees the client until the hand-over.
    Livewire::actingAs($this->manager)->test(ClientShow::class, ['brand' => $this->brand, 'client' => $this->client])
        ->assertSee('Summary')
        ->assertSee('Got in touch')
        ->assertSee('First contact')
        ->assertSee('1 day after getting in touch')
        ->assertSee('First sale')
        ->assertSee('Still with front sales')
        ->assertSee('£1,500')
        ->assertSee('£500')
        ->assertSee('£1,000')
        ->assertSee('33% paid')
        ->set('tab', 'timeline')
        ->assertSee('Called Sarah, she wants a hardback');
});

it('keeps front sales out of what Upsell sold, in the money and on the timeline', function (): void {
    app(HandOverClient::class)->handle($this->client->refresh(), $this->upsell, $this->upseller, $this->manager);
    app(RecordUpsell::class)->handle($this->client->refresh(), 900, 'Audiobook', now(), $this->upseller, $this->upseller, 900);
    app(SaveClientNote::class)->handle($this->client->refresh(), null, 'Hosting login', 'secret-password-123', true, $this->upseller);

    Livewire::actingAs($this->upseller)->test(ClientShow::class, ['brand' => $this->brand, 'client' => $this->client->refresh()])
        ->assertSee('£2,400')
        ->assertSee('1 more sale')
        ->set('tab', 'timeline')
        ->assertSee('Saved text added: Hosting login');

    // Front sales no longer opens the client once it is handed over: what Upsell sold never reaches it.
    Livewire::actingAs($this->manager)->test(ClientShow::class, ['brand' => $this->brand, 'client' => $this->client->refresh()])->assertForbidden();
});

it('summarises the client with AI, never sending money, contacts, names or saved text', function (): void {
    app(SaveClientNote::class)->handle($this->client->refresh(), null, 'Hosting login', 'secret-password-123', true, $this->manager);
    clientAiAnswers("[name1] is a memoir author who became a client after a quick first sale.\n- Got in touch 20 days ago\n- First sale 10 days ago\n- Next: chase the rest of the payment");

    $page = Livewire::actingAs($this->manager)->test(ClientShow::class, ['brand' => $this->brand, 'client' => $this->client])
        ->call('summarise')
        ->assertSet('aiError', null)
        ->assertSee('is a memoir author who became a client')->assertDontSee('[name1]')
        ->assertSee('Next: chase the rest of the payment')
        ->assertSee('Written by AI');

    $sent = '';
    Http::assertSent(function (Request $request) use (&$sent): bool {
        $sent = json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return true;
    });

    expect($sent)->toContain('memoir')->toContain('hardback')
        ->not->toContain('Sarah')->not->toContain('sarah@example.com')->not->toContain('7700900123')
        ->not->toContain('1,500')->not->toContain('1500')->not->toContain('£')
        ->not->toContain('secret-password')->not->toContain('Hosting login');

    // Asked again with nothing new: answered from the cache, no second call.
    $page->call('summarise');
    Http::assertSentCount(1);
});

it('has no AI button without a key, and refuses the call', function (): void {
    config(['liquify.ai.groq_key' => '']);

    Livewire::actingAs($this->manager)->test(ClientShow::class, ['brand' => $this->brand, 'client' => $this->client])
        ->assertDontSee('Summarise with AI')
        ->call('summarise')
        ->assertNotFound();
});

it('splits the answer into its sentence and points', function (): void {
    expect(ClientSummary::split("One line about them.\n\n- First\n* Second\n• Third"))
        ->toBe(['intro' => 'One line about them.', 'points' => ['First', 'Second', 'Third']]);
});
