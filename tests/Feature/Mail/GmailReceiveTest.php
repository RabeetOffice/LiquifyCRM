<?php

declare(strict_types=1);

use App\Modules\Activity\Models\Activity;
use App\Modules\Auth\Livewire\Admin\PeopleIndex;
use App\Modules\Core\Enums\MembershipStatus;
use App\Modules\Core\Notifications\AppNotification;
use App\Modules\Leads\Livewire\App\LeadPanel;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Models\LeadNote;
use App\Modules\Leads\Support\ContactVisibility;
use App\Modules\Leads\Support\ReachOut;
use App\Modules\Mail\Actions\SyncMailbox;
use App\Modules\Mail\Livewire\App\EmailsInbox;
use App\Modules\Mail\Livewire\App\TemplatesPage;
use App\Modules\Mail\Models\EmailMessage;
use App\Modules\Mail\Models\EmailTemplate;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\SafeEmailHtml;
use App\Modules\Sales\Actions\HandOverClient;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\StoreClientFile;
use App\Modules\Sales\Models\Client;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Cache::flush();
    Storage::fake('local');

    $this->brand = brand(['name' => 'UK Publishing House', 'slug' => 'ukph', 'currency' => 'GBP', 'website' => 'https://ukpublishinghouse.co.uk']);
    $this->front = department($this->brand, ['name' => 'Front Sales']);
    $this->manager = managerOf($this->front, ['name' => 'Farah Front', 'email' => 'farah@ukpublishinghouse.co.uk']);
    $this->agent = agentOf($this->front, ['name' => 'Sami Seller', 'email' => 'sami@ukpublishinghouse.co.uk']);
    $this->colleague = agentOf($this->front, ['name' => 'Cara Colleague', 'email' => 'cara@ukpublishinghouse.co.uk']);

    inBrand($this->brand);

    $this->lead = Lead::factory()->create([
        'brand_id' => $this->brand->getKey(), 'department_id' => $this->front->getKey(), 'assigned_to' => $this->agent->getKey(),
        'name' => 'Sarah Lee', 'email' => 'sarah@example.com', 'phone' => '+447700900123', 'created_at' => now()->subDays(10),
    ]);

    $this->account = MailAccount::query()->create([
        'user_id' => $this->agent->getKey(), 'address' => 'sami@ukpublishinghouse.co.uk', 'refresh_token' => '1//r', 'access_token' => 'ya29.a', 'access_expires_at' => now()->addHour(),
        'scopes' => 'openid email https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/gmail.readonly', 'connected_at' => now(),
    ]);

    config([
        'services.google.client_id' => 'client-123.apps.googleusercontent.com',
        'services.google.client_secret' => 'secret-xyz',
        'services.google.workspace_domains' => '',
    ]);

    // A pretend Gmail: messages by id, the list for the first read, the history after it, and what was sent.
    app()->instance('test.gmail', $gmail = (object) ['messages' => [], 'list' => [], 'history' => [], 'historyId' => '500', 'sent' => [], 'attachment' => 'aGVsbG8gZmlsZQ']);
    Http::fake(function (Request $request) use ($gmail) {
        $url = $request->url();

        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return Http::response(['access_token' => 'ya29.fresh', 'expires_in' => 3599]);
        }

        if (str_contains($url, '/users/me/profile')) {
            return Http::response(['emailAddress' => 'sami@ukpublishinghouse.co.uk', 'historyId' => $gmail->historyId]);
        }

        if (str_contains($url, '/users/me/history')) {
            return Http::response(['history' => array_map(fn (string $id): array => ['messagesAdded' => [['message' => ['id' => $id]]]], $gmail->history), 'historyId' => '600']);
        }

        if (str_contains($url, '/attachments/')) {
            return Http::response(['data' => $gmail->attachment, 'size' => 10]);
        }

        if (preg_match('#/users/me/messages/([^/?]+)#', $url, $match) === 1 && $request->method() === 'GET') {
            return isset($gmail->messages[$match[1]]) ? Http::response($gmail->messages[$match[1]]) : Http::response([], 404);
        }

        if (str_contains($url, '/users/me/messages') && $request->method() === 'GET') {
            return Http::response(['messages' => array_map(fn (string $id): array => ['id' => $id, 'threadId' => $gmail->messages[$id]['threadId'] ?? 't'], $gmail->list)]);
        }

        if (str_contains($url, '/messages/send')) {
            $gmail->sent[] = $request->body();

            $thread = preg_match('/"threadId":"([^"]+)"/', $request->body(), $found) === 1 ? $found[1] : 'new-thread';

            return Http::response(['id' => 'sent-'.count($gmail->sent), 'threadId' => $thread]);
        }

        if (str_contains($url, 'oauth2.googleapis.com/revoke')) {
            return Http::response([]);
        }

        return Http::response([], 404);
    });
});

/** A Gmail message as users.messages.get gives it. */
function gmailMessage(string $id, string $thread, string $from, string $to, string $subject, string $text, array $extra = []): array
{
    $b64 = fn (string $words): string => rtrim(strtr(base64_encode($words), '+/', '-_'), '=');

    $parts = [
        ['mimeType' => 'text/plain', 'body' => ['data' => $b64($text)]],
        ['mimeType' => 'text/html', 'body' => ['data' => $b64($extra['html'] ?? '<p>'.e($text).'</p>')]],
    ];

    foreach ($extra['files'] ?? [] as $name) {
        $parts[] = ['mimeType' => 'application/pdf', 'filename' => $name, 'body' => ['attachmentId' => 'att-'.$name, 'size' => 2048]];
    }

    return [
        'id' => $id,
        'threadId' => $thread,
        'labelIds' => $extra['labels'] ?? ['INBOX'],
        'internalDate' => (string) (($extra['at'] ?? now())->getTimestamp() * 1000),
        'payload' => [
            'mimeType' => 'multipart/mixed',
            'headers' => [
                ['name' => 'From', 'value' => $from],
                ['name' => 'To', 'value' => $to],
                ['name' => 'Subject', 'value' => $subject],
                ['name' => 'Message-ID', 'value' => '<'.$id.'@mail.example.com>'],
            ],
            'parts' => $parts,
        ],
    ];
}

function gmailHas(array ...$messages): void
{
    $gmail = app('test.gmail');

    foreach ($messages as $message) {
        $gmail->messages[$message['id']] = $message;
    }
}

it('reads the last 30 days the first time: only emails with a lead or client, never spam, no bell', function (): void {
    Notification::fake();
    gmailHas(
        gmailMessage('m1', 't1', 'Sarah Lee <sarah@example.com>', 'sami@ukpublishinghouse.co.uk', 'My manuscript', "Hello Sami,\nHere is my book.\n\nOn Mon, Sami wrote:\n> earlier words", ['files' => ['book.pdf']]),
        gmailMessage('m2', 't2', 'Newsletter <news@shop.com>', 'sami@ukpublishinghouse.co.uk', 'Sale!', 'Buy now'),
        gmailMessage('m3', 't3', 'sarah@example.com', 'sami@ukpublishinghouse.co.uk', 'Spam copy', 'x', ['labels' => ['SPAM']]),
        gmailMessage('m4', 't4', 'cara@ukpublishinghouse.co.uk', 'sami@ukpublishinghouse.co.uk', 'Team lunch', 'Pizza?'),
    );
    app('test.gmail')->list = ['m1', 'm2', 'm3', 'm4'];

    expect(app(SyncMailbox::class)->handle($this->account->fresh()))->toBe(1);

    $message = EmailMessage::query()->sole();
    $thread = $message->thread;

    expect($thread->lead_id)->toBe($this->lead->getKey())
        ->and($thread->user_id)->toBe($this->agent->getKey())
        ->and($thread->unread)->toBeTrue()
        ->and($message->direction)->toBe(EmailMessage::IN)
        ->and($message->body_text)->toContain('Here is my book.')
        ->and($message->snippet)->toBe('Hello Sami, Here is my book.')
        ->and($message->attachments[0]['name'])->toBe('book.pdf')
        ->and($this->account->fresh()->history_id)->toBe('500')
        ->and(Activity::query()->where('event', 'mail.received')->where('subject_id', $this->lead->getKey())->exists())->toBeTrue();

    Notification::assertNothingSent();
});

it('takes new email from the history after that, rings the owner and brings an archived lead back', function (): void {
    $this->account->forceFill(['history_id' => '400'])->save();
    $this->lead->forceFill(['archived_at' => now()->subDay(), 'archived_by' => $this->manager->getKey()])->save();
    gmailHas(gmailMessage('m9', 't9', 'Sarah Lee <sarah@example.com>', 'sami@ukpublishinghouse.co.uk', 'Any news?', 'Just checking in.'));
    app('test.gmail')->history = ['m9'];

    expect(app(SyncMailbox::class)->handle($this->account->fresh()))->toBe(1)
        ->and($this->account->fresh()->history_id)->toBe('600')
        ->and($this->lead->fresh()->archived_at)->toBeNull();

    $bell = DatabaseNotification::query()->where('notifiable_id', $this->agent->getKey())->latest()->first();
    expect($bell?->data['title'] ?? null)->toBe('New email from Sarah Lee');

    // The same message again is never kept twice.
    expect(app(SyncMailbox::class)->handle($this->account->fresh()))->toBe(0)
        ->and(EmailMessage::query()->count())->toBe(1);
});

it('keeps an email written in Gmail itself as one of ours, and skips a suspended person\'s mailbox', function (): void {
    $this->account->forceFill(['history_id' => '400'])->save();
    gmailHas(gmailMessage('o1', 'to1', 'Sami <sami@ukpublishinghouse.co.uk>', 'sarah@example.com', 'Your quote', 'Here it is.'));
    app('test.gmail')->history = ['o1'];

    app(SyncMailbox::class)->handle($this->account->fresh());

    $message = EmailMessage::query()->sole();
    expect($message->direction)->toBe(EmailMessage::OUT)
        ->and($message->sent_by)->toBe($this->agent->getKey())
        ->and($message->thread->unread)->toBeFalse()
        ->and(Activity::query()->where('event', 'mail.sent')->value('description'))->toBe('Email sent from Gmail');

    $this->agent->forceFill(['status' => MembershipStatus::Suspended])->save();
    gmailHas(gmailMessage('o2', 'to1', 'sarah@example.com', 'sami@ukpublishinghouse.co.uk', 'Thanks', 'Thanks!'));
    app('test.gmail')->history = ['o2'];
    expect(app(SyncMailbox::class)->handle($this->account->fresh()))->toBe(0);
});

it('answers in the same Gmail conversation, and reads what they wrote when AI drafts the answer', function (): void {
    app(ContactVisibility::class)->markRevealed($this->lead);
    $this->account->forceFill(['history_id' => '400'])->save();
    gmailHas(gmailMessage('m9', 't9', 'Sarah Lee <sarah@example.com>', 'sami@ukpublishinghouse.co.uk', 'Cover question', 'Can the cover be blue?'));
    app('test.gmail')->history = ['m9'];
    app(SyncMailbox::class)->handle($this->account->fresh());
    $thread = EmailThread::query()->sole();

    $panel = Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->set('tab', 'emails')
        ->assertSee('Can the cover be blue?')
        ->assertSee('Reply');

    // Opening the tab read it.
    expect($thread->fresh()->unread)->toBeFalse();

    $panel->call('replyEmail', $thread->getKey())
        ->assertSet('emailSubject', 'Re: Cover question')
        ->set('emailBody', 'Yes, blue is fine.')
        ->call('sendEmail')
        ->assertHasNoErrors();

    $sent = app('test.gmail')->sent[0];
    expect($sent)->toContain('"threadId":"t9"')->toContain('In-Reply-To: <m9@mail.example.com>');
    expect(EmailMessage::query()->where('direction', 'out')->sole()->email_thread_id)->toBe($thread->getKey());

    // A colleague cannot answer in somebody else's conversation.
    Livewire::actingAs($this->colleague)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])->call('replyEmail', $thread->getKey())->assertForbidden();
});

it('opens a file of an email through LiquifyCRM, only for whoever may read the conversation', function (): void {
    $this->account->forceFill(['history_id' => '400'])->save();
    gmailHas(gmailMessage('m9', 't9', 'sarah@example.com', 'sami@ukpublishinghouse.co.uk', 'Files', 'See attached', ['files' => ['contract.pdf']]));
    app('test.gmail')->history = ['m9'];
    app(SyncMailbox::class)->handle($this->account->fresh());
    $message = EmailMessage::query()->sole();
    $url = route('brand.emails.file', ['brand' => $this->brand->slug, 'message' => $message->getKey(), 'index' => 0]);

    $this->actingAs($this->agent)->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertDownload('contract.pdf');

    $this->actingAs($this->colleague)->get($url)->assertNotFound();
    $this->actingAs($this->manager)->get($url)->assertOk();
});

it('makes an email safe to show: no scripts, styles, frames or remote pictures, links only to the web', function (): void {
    $clean = SafeEmailHtml::clean('<div style="color:red" onclick="x()"><script>alert(1)</script><p>Hi <b>there</b></p><img src="https://track.example/p.gif" alt="logo"><a href="javascript:alert(1)">bad</a><a href="https://brand.com">good</a><iframe src="x"></iframe><form><input></form></div>');

    expect($clean)->not->toContain('script')->not->toContain('style')->not->toContain('onclick')->not->toContain('track.example')
        ->not->toContain('iframe')->not->toContain('javascript')->not->toContain('<form')
        ->toContain('<b>there</b>')->toContain('[logo]')
        ->toContain('<a href="https://brand.com" target="_blank" rel="noopener noreferrer nofollow">good</a>');
});

it('lets Admins and Managers keep templates that fill in the name, for everybody to use', function (): void {
    Livewire::actingAs($this->agent)->test(TemplatesPage::class, ['brand' => $this->brand])->assertForbidden();

    Livewire::actingAs($this->manager)->test(TemplatesPage::class, ['brand' => $this->brand])
        ->call('add')
        ->set('name', 'After the call')
        ->set('subject', 'Lovely to speak, {first_name}')
        ->set('body', "Hi {first_name},\n\nThanks from {brand}.\n\n{my_first_name}")
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('After the call');

    app(ContactVisibility::class)->markRevealed($this->lead);
    $template = EmailTemplate::query()->sole();

    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->call('openEmail')
        ->assertSee('After the call')
        ->call('useTemplate', $template->getKey())
        ->assertSet('emailSubject', 'Lovely to speak, Sarah')
        ->assertSet('emailBody', "Hi Sarah,\n\nThanks from UK Publishing House.\n\nSami");
});

it('attaches a file kept on the client, and only one the sender may open', function (): void {
    app(ContactVisibility::class)->markRevealed($this->lead);
    app(RecordSale::class)->handle($this->lead->fresh(), 900, 'Editing', now(), $this->agent);
    $client = Client::query()->sole();
    $client->forceFill(['email' => 'sarah@example.com'])->save();
    $mine = app(StoreClientFile::class)->handle($client, UploadedFile::fake()->create('proposal.pdf', 20, 'application/pdf'), 'document', $this->agent, $this->lead->fresh());
    $theirs = app(StoreClientFile::class)->handle($client, UploadedFile::fake()->create('secret-plan.pdf', 20, 'application/pdf'), 'document', $this->manager);

    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->call('emailFile', $mine->getKey())
        ->assertSet('emailStored', [$mine->getKey()])
        ->assertSee('proposal.pdf')
        ->set('emailStored', [$mine->getKey(), $theirs->getKey()])
        ->set('emailSubject', 'Your proposal')
        ->set('emailBody', 'Attached.')
        ->call('sendEmail')
        ->assertHasNoErrors();

    $sent = app('test.gmail')->sent[0];
    expect($sent)->toContain('proposal.pdf')->not->toContain('secret-plan.pdf')
        ->and(EmailMessage::query()->sole()->attachments)->toHaveCount(1);
});

it('lists the conversations a person may read on Emails, their unread first', function (): void {
    $this->account->forceFill(['history_id' => '400'])->save();
    gmailHas(gmailMessage('m9', 't9', 'sarah@example.com', 'sami@ukpublishinghouse.co.uk', 'Unread one', 'Hi'));
    app('test.gmail')->history = ['m9'];
    app(SyncMailbox::class)->handle($this->account->fresh());

    Livewire::actingAs($this->agent)->test(EmailsInbox::class, ['brand' => $this->brand])->assertSee('Unread one')->assertSee('Sarah Lee');
    Livewire::actingAs($this->colleague)->test(EmailsInbox::class, ['brand' => $this->brand])->assertDontSee('Unread one');
    Livewire::actingAs($this->manager)->test(EmailsInbox::class, ['brand' => $this->brand])->assertSee('Unread one');

    $this->actingAs($this->agent)->get(route('brand.dashboard', ['brand' => $this->brand->slug]))->assertSee('Emails');
});

it('says on Reach out when our email got no answer', function (): void {
    $thread = EmailThread::query()->create(['brand_id' => $this->brand->getKey(), 'user_id' => $this->agent->getKey(), 'mailbox' => 'sami@ukpublishinghouse.co.uk', 'gmail_thread_id' => 'q1', 'lead_id' => $this->lead->getKey(), 'subject' => 'Quote', 'last_message_at' => now()->subDays(5)]);
    EmailMessage::query()->create(['brand_id' => $this->brand->getKey(), 'email_thread_id' => $thread->getKey(), 'gmail_message_id' => 'q1m', 'direction' => 'out', 'from_address' => 'sami@ukpublishinghouse.co.uk', 'to' => ['sarah@example.com'], 'body_text' => 'Here is the quote', 'sent_by' => $this->agent->getKey(), 'sent_at' => now()->subDays(5)]);

    $row = collect(ReachOut::leads($this->agent))->first(fn (array $row): bool => $row['lead']->is($this->lead));

    expect(collect($row['reasons'] ?? [])->pluck('text')->implode(' | '))->toContain('You emailed 5 days ago and they have not answered');
});

it('shows on People who connected Gmail, and lets an Admin disconnect it', function (): void {
    Notification::fake();
    $admin = admin(['name' => 'Ada Admin']);

    Livewire::actingAs($admin)->test(PeopleIndex::class)
        ->assertSee('sami@ukpublishinghouse.co.uk')
        ->assertSee('Not connected')
        ->set('tab', 'gmail')
        ->assertSee('Sami Seller')
        ->assertDontSee('Cara Colleague')
        ->call('confirmDisconnectGmail', $this->agent->getKey())
        ->call('runConfirmed');

    expect(MailAccount::query()->count())->toBe(0);
    Notification::assertSentTo($this->agent, AppNotification::class, fn ($note): bool => $note->title === 'Your Gmail was disconnected');

    // Not for a Manager.
    MailAccount::query()->create(['user_id' => $this->colleague->getKey(), 'address' => 'cara@ukpublishinghouse.co.uk', 'refresh_token' => 'r', 'scopes' => 'https://www.googleapis.com/auth/gmail.send', 'connected_at' => now()]);
    Livewire::actingAs($this->manager)->test(PeopleIndex::class)->call('disconnectGmail', $this->colleague->getKey())->assertForbidden();
});

it("files the Upsell team's emails with a won client on the client, never on front sales' lead", function (): void {
    $upsell = department($this->brand, ['name' => 'Upsell', 'kind' => 'upsell']);
    $upseller = agentOf($upsell, ['name' => 'Usman Upseller', 'email' => 'usman@ukpublishinghouse.co.uk']);
    app(RecordSale::class)->handle($this->lead->fresh(), 900, 'Editing', now(), $this->agent);
    $client = Client::query()->sole();
    $client->forceFill(['email' => 'sarah@example.com'])->save();
    app(HandOverClient::class)->handle($client->refresh(), $upsell, $upseller, $this->manager);

    $mailbox = MailAccount::query()->create(['user_id' => $upseller->getKey(), 'address' => 'usman@ukpublishinghouse.co.uk', 'refresh_token' => 'r', 'access_token' => 'a', 'access_expires_at' => now()->addHour(), 'scopes' => 'https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/gmail.readonly', 'connected_at' => now(), 'history_id' => '400']);
    gmailHas(gmailMessage('u1', 'tu1', 'sarah@example.com', 'usman@ukpublishinghouse.co.uk', 'Audiobook price', 'How much is the audiobook?'));
    app('test.gmail')->history = ['u1'];

    app(SyncMailbox::class)->handle($mailbox->fresh());

    $thread = EmailThread::query()->sole();
    expect($thread->lead_id)->toBeNull()->and($thread->client_id)->toBe($client->getKey());

    app(ContactVisibility::class)->markRevealed($this->lead);
    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])->set('tab', 'emails')->assertDontSee('Audiobook price');
    expect(Activity::query()->where('event', 'mail.received')->where('subject_type', (new Lead)->getMorphClass())->exists())->toBeFalse();
});

it('works through a busy mailbox over several minutes without losing an email', function (): void {
    $this->account->forceFill(['history_id' => '400'])->save();
    $ids = array_map(fn (int $n): string => 'n'.$n, range(1, 170));
    gmailHas(gmailMessage('n170', 't170', 'sarah@example.com', 'sami@ukpublishinghouse.co.uk', 'The last one', 'Here at the end'));
    app('test.gmail')->history = $ids;

    // First minute: 150 looked at, the place in the history kept.
    app(SyncMailbox::class)->handle($this->account->fresh());
    expect($this->account->fresh()->history_id)->toBe('400')->and(EmailMessage::query()->count())->toBe(0);

    // Next minute: the rest, the lead's email among them, and only then onwards.
    app(SyncMailbox::class)->handle($this->account->fresh());
    expect(EmailMessage::query()->sole()->subject)->toBe('The last one')
        ->and($this->account->fresh()->history_id)->toBe('600');
});

it("keeps a lead's emails out of a colleague's AI summary", function (): void {
    config(['liquify.ai.groq_key' => 'gsk_test_key', 'liquify.ai.groq_models' => 'big-model']);
    $thread = EmailThread::query()->create(['brand_id' => $this->brand->getKey(), 'user_id' => $this->agent->getKey(), 'mailbox' => 'sami@ukpublishinghouse.co.uk', 'gmail_thread_id' => 'q1', 'lead_id' => $this->lead->getKey(), 'subject' => 'Private', 'last_message_at' => now()]);
    EmailMessage::query()->create(['brand_id' => $this->brand->getKey(), 'email_thread_id' => $thread->getKey(), 'gmail_message_id' => 'q1m', 'direction' => 'in', 'from_address' => 'sarah@example.com', 'to' => ['sami@ukpublishinghouse.co.uk'], 'body_text' => 'My budget is secret words', 'sent_at' => now()]);
    LeadNote::query()->create(['brand_id' => $this->brand->getKey(), 'lead_id' => $this->lead->getKey(), 'user_id' => $this->agent->getKey(), 'body' => 'Wants a memoir edited']);

    $said = [];
    Http::swap(new Factory);
    Http::fake(['api.groq.com/*' => function (Request $request) use (&$said) {
        $said[] = json_encode($request->data());

        return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '- Wants a memoir edited']]]]);
    }]);

    Livewire::actingAs($this->colleague)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])->call('summarise');
    expect(implode(' ', $said))->toContain('memoir')->not->toContain('secret words');

    app(ContactVisibility::class)->markRevealed($this->lead);
    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])->call('summarise');
    expect(end($said))->toContain('secret words');
});

it('opens a conversation on Emails like Gmail: read once opened, answered right under it', function (): void {
    app(ContactVisibility::class)->markRevealed($this->lead);
    $this->account->forceFill(['history_id' => '400'])->save();
    gmailHas(gmailMessage('m9', 't9', 'Sarah Lee <sarah@example.com>', 'sami@ukpublishinghouse.co.uk', 'Cover question', 'Can the cover be blue?'));
    app('test.gmail')->history = ['m9'];
    app(SyncMailbox::class)->handle($this->account->fresh());
    $thread = EmailThread::query()->sole();

    Livewire::actingAs($this->agent)->test(EmailsInbox::class, ['brand' => $this->brand])
        ->assertSee('They wrote')
        ->assertSee('Pick a conversation')
        ->call('openThread', $thread->getKey())
        ->assertSee('Can the cover be blue?')
        ->assertSee('Reply to Sarah Lee')
        ->call('startReply')
        ->assertSet('emailReplyTo', $thread->getKey())
        ->set('emailBody', 'Yes, blue it is.')
        ->call('sendEmail')
        ->assertHasNoErrors()
        ->assertSet('emailReplyTo', null)
        ->assertSee('Yes, blue it is.');

    expect($thread->fresh()->unread)->toBeFalse()
        ->and(app('test.gmail')->sent[0])->toContain('"threadId":"t9"');

    // Somebody who may not read it cannot open it.
    Livewire::actingAs($this->colleague)->test(EmailsInbox::class, ['brand' => $this->brand])->call('openThread', $thread->getKey())->assertNotFound();
});

it('writes a new email from Emails to any lead or client picked from the CRM', function (): void {
    app(ContactVisibility::class)->markRevealed($this->lead);
    $masked = Lead::factory()->create(['brand_id' => $this->brand->getKey(), 'department_id' => $this->front->getKey(), 'assigned_to' => $this->agent->getKey(), 'name' => 'Masked Mona', 'email' => 'mona@example.com']);
    $theirs = Lead::factory()->create(['brand_id' => $this->brand->getKey(), 'department_id' => $this->front->getKey(), 'assigned_to' => $this->colleague->getKey(), 'name' => 'Colleague Carl', 'email' => 'carl@example.com']);

    $page = Livewire::actingAs($this->agent)->test(EmailsInbox::class, ['brand' => $this->brand])
        ->call('openCompose')
        ->assertSee('Sarah Lee')
        ->assertSee('reveal their contact on the lead first')
        ->assertDontSee('Colleague Carl')
        ->set('pickSearch', 'sarah')
        ->assertSee('Sarah Lee')
        ->assertDontSee('Masked Mona');

    // Neither a masked contact nor a colleague's lead can be picked, whatever the browser sends.
    Livewire::actingAs($this->agent)->test(EmailsInbox::class, ['brand' => $this->brand])->call('pickRecipient', 'lead', $masked->getKey())->assertForbidden();
    Livewire::actingAs($this->agent)->test(EmailsInbox::class, ['brand' => $this->brand])->call('pickRecipient', 'lead', $theirs->getKey())->assertNotFound();

    $page->call('pickRecipient', 'lead', $this->lead->getKey())
        ->assertSet('showEmail', true)
        ->assertSee('sarah@example.com')
        ->set('emailSubject', 'Hello again')
        ->set('emailBody', 'How is the book going?')
        ->call('sendEmail')
        ->assertHasNoErrors()
        ->assertSet('composeFor', '');

    $thread = EmailThread::query()->sole();
    expect($thread->lead_id)->toBe($this->lead->getKey())->and($thread->subject)->toBe('Hello again');
});
