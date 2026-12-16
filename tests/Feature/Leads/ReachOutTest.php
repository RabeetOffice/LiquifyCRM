<?php

declare(strict_types=1);

use App\Modules\Leads\Actions\AddLeadNote;
use App\Modules\Leads\Actions\ScheduleFollowUp;
use App\Modules\Leads\Livewire\App\LeadPanel;
use App\Modules\Leads\Livewire\App\ReachOutList;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Models\LeadStatus;
use App\Modules\Leads\Support\ContactVisibility;
use App\Modules\Leads\Support\ReachOut;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\FollowUpDraft;
use App\Modules\Meta\Models\Conversation;
use App\Modules\Meta\Models\Message;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Models\Client;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    Notification::fake();
    Cache::flush();
    config(['liquify.reach_out' => true]);

    $this->brand = brand(['name' => 'UK Publishing House', 'slug' => 'ukph', 'currency' => 'GBP']);
    $this->front = department($this->brand, ['name' => 'Front Sales']);
    $this->manager = managerOf($this->front, ['name' => 'Farah Front']);
    $this->agent = agentOf($this->front, ['name' => 'Sami Seller']);
    $this->colleague = agentOf($this->front, ['name' => 'Cara Colleague']);

    inBrand($this->brand);

    $this->makeLead = fn (string $name, array $extra = []): Lead => Lead::factory()->create([
        'brand_id' => $this->brand->getKey(), 'department_id' => $this->front->getKey(), 'assigned_to' => $this->agent->getKey(),
        'name' => $name, 'email' => mb_strtolower(str_replace(' ', '.', $name)).'@example.com', 'created_at' => now()->subDays(10), ...$extra,
    ]);

    $this->noteAgo = function (Lead $lead, int $days): void {
        $this->travelTo(now()->subDays($days));
        app(AddLeadNote::class)->handle($lead->fresh(), 'Spoke to them about the book.', $this->agent);
        $this->travelBack();
    };
});

function chatSays(Lead $lead, string $direction, CarbonInterface $at): void
{
    $chat = Conversation::query()->firstOrCreate(['lead_id' => $lead->getKey()], ['brand_id' => $lead->brand_id, 'contact_external_id' => 'c'.$lead->getKey(), 'last_message_at' => $at]);
    Message::query()->create(['conversation_id' => $chat->getKey(), 'external_id' => 'm'.uniqid(), 'direction' => $direction, 'body' => 'Hello there', 'status' => 'delivered', 'created_at' => $at]);
}

it('finds who waits on us: unanswered, never contacted, overdue, quiet for days, gone quiet', function (): void {
    $unanswered = ($this->makeLead)('Una Answered');
    ($this->noteAgo)($unanswered, 2);
    chatSays($unanswered, Message::IN, now()->subHours(5));

    $never = ($this->makeLead)('Neve Contacted', ['created_at' => now()->subDay()]);
    $fresh = ($this->makeLead)('Fresh Lead', ['created_at' => now()->subMinutes(20)]);

    $quiet = ($this->makeLead)('Quinn Quiet');
    ($this->noteAgo)($quiet, 5);

    $planned = ($this->makeLead)('Pat Planned');
    ($this->noteAgo)($planned, 5);
    app(ScheduleFollowUp::class)->handle($planned->fresh(), now()->addDays(2), 'Call back', $this->agent);

    $gone = ($this->makeLead)('Gwen Gone', ['created_at' => now()->subDays(60)]);
    ($this->noteAgo)($gone, 40);

    $overdue = ($this->makeLead)('Otto Overdue');
    ($this->noteAgo)($overdue, 1);
    $this->travelTo(now()->subDays(3));
    app(ScheduleFollowUp::class)->handle($overdue->fresh(), now()->addDay(), 'Send the quote', $this->agent);
    $this->travelBack();

    $won = ($this->makeLead)('Wynn Won');
    $won->forceFill(['status_id' => LeadStatus::query()->where('is_won', true)->value('id')])->save();

    $rows = collect(ReachOut::leads($this->agent))->keyBy(fn (array $row): string => $row['lead']->name);
    $why = fn (string $name): string => collect($rows[$name]['reasons'] ?? [])->pluck('text')->implode(' | ');

    expect($rows->keys()->all())->not->toContain('Fresh Lead')->not->toContain('Pat Planned')->not->toContain('Wynn Won')
        ->and($why('Una Answered'))->toContain('nobody answered')
        ->and($rows['Una Answered']['level'])->toBe('urgent')
        ->and($why('Neve Contacted'))->toContain('Nobody has contacted them yet')
        ->and($why('Quinn Quiet'))->toContain('No contact for 5 days and nothing planned')
        ->and($rows['Quinn Quiet']['level'])->toBe('soon')
        ->and($why('Gwen Gone'))->toContain('Gone quiet: no contact for 40 days')
        ->and($why('Otto Overdue'))->toContain('Follow-up overdue');

    // A reply from us clears "nobody answered".
    chatSays($unanswered, Message::OUT, now()->subHour());
    expect(collect(ReachOut::leads($this->agent))->first(fn (array $row): bool => $row['lead']->is($unanswered)))->toBeNull();

    // Somebody else's leads stay theirs: a colleague sees none of these, the team's Manager all.
    expect(ReachOut::leads($this->colleague))->toBeEmpty()
        ->and(ReachOut::leads($this->manager))->toHaveCount(4);
});

it('lists clients nobody spoke to for weeks or with money still to come', function (): void {
    $lead = ($this->makeLead)('Clara Client');
    $this->travelTo(now()->subDays(40));
    app(RecordSale::class)->handle($lead->fresh(), 1200, 'Publishing', now(), $this->agent, 200);
    $this->travelBack();
    Client::query()->sole()->forceFill(['last_sale_at' => now()->subDays(40)])->save();

    $rows = ReachOut::clients($this->manager);

    expect($rows)->toHaveCount(1)
        ->and(collect($rows[0]['reasons'])->pluck('text')->implode(' | '))->toContain('Nobody spoke to them for 40 days')->toContain('Money still to come');
});

it('shows Reach out in the menu and on its screen, and a lead\'s own reasons on the lead', function (): void {
    $lead = ($this->makeLead)('Quinn Quiet');
    ($this->noteAgo)($lead, 5);

    $this->actingAs($this->agent)->get(route('brand.dashboard', ['brand' => $this->brand->slug]))->assertOk()->assertSee('Reach out');

    Livewire::actingAs($this->agent)->test(ReachOutList::class, ['brand' => $this->brand])
        ->assertSee('Quinn Quiet')
        ->assertSee('No contact for 5 days and nothing planned');

    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $lead->getKey()])
        ->assertSee('At a glance')
        ->assertSee('No contact for 5 days and nothing planned')
        ->assertSee('Last contact from us');
});

it('drafts a follow-up email with AI from the list, for the person to send', function (): void {
    config(['liquify.ai.groq_key' => 'gsk_test_key', 'liquify.ai.groq_models' => 'big-model', 'services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    $lead = ($this->makeLead)('Quinn Quiet', ['phone' => '+447700900999', 'message' => 'I need an editor for my thriller.']);
    ($this->noteAgo)($lead, 5);
    app(ContactVisibility::class)->markRevealed($lead);
    MailAccount::query()->create(['user_id' => $this->agent->getKey(), 'address' => 'sami@ukph.co.uk', 'refresh_token' => 'r', 'access_token' => 'a', 'access_expires_at' => now()->addHour(), 'scopes' => 'https://www.googleapis.com/auth/gmail.send', 'connected_at' => now()]);

    Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => "Subject: Your thriller\n\nHi [name1],\n\nJust checking in about your thriller.\n\nSami"]]]])]);

    Livewire::actingAs($this->agent)->test(ReachOutList::class, ['brand' => $this->brand])
        ->call('emailLead', $lead->getKey())
        ->assertSet('showEmail', true)
        ->call('draftEmail')
        ->assertHasNoErrors()
        ->assertSet('emailSubject', 'Your thriller')
        ->assertSet('emailBody', "Hi Quinn Quiet,\n\nJust checking in about your thriller.\n\nSami");

    Http::assertSent(function (Request $request): bool {
        $sent = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

        return str_contains($sent, 'thriller') && ! str_contains($sent, 'Quinn') && ! str_contains($sent, 'quinn.quiet@example.com') && ! str_contains($sent, '7700900999');
    });

    // Words already typed are never written over.
    Livewire::actingAs($this->agent)->test(ReachOutList::class, ['brand' => $this->brand])
        ->call('emailLead', $lead->getKey())
        ->set('emailBody', 'My own words')
        ->call('draftEmail')
        ->assertHasErrors('emailBody')
        ->assertSet('emailBody', 'My own words');
});

it('splits an answer into its subject and body', function (): void {
    expect(FollowUpDraft::split("Subject: Hello\n\nBody here"))->toBe(['subject' => 'Hello', 'body' => 'Body here'])
        ->and(FollowUpDraft::split('Just a body'))->toBe(['subject' => '', 'body' => 'Just a body']);
});

it('stays out of sight while it is switched off: no menu item, no screen, no warning on the lead', function (): void {
    config(['liquify.reach_out' => false]);
    $lead = ($this->makeLead)('Quinn Quiet');
    ($this->noteAgo)($lead, 5);

    $this->actingAs($this->agent)->get(route('brand.dashboard', ['brand' => $this->brand->slug]))->assertOk()->assertDontSee('Reach out');
    Livewire::actingAs($this->agent)->test(ReachOutList::class, ['brand' => $this->brand])->assertNotFound();
    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $lead->getKey()])
        ->assertSee('At a glance')
        ->assertSee('Last contact from us')
        ->assertDontSee('No contact for 5 days');
});
