<?php

declare(strict_types=1);

use App\Modules\Activity\Models\Activity;
use App\Modules\Auth\Livewire\Profile;
use App\Modules\Core\Livewire\BrandDashboard;
use App\Modules\Leads\Actions\DeleteLeadForever;
use App\Modules\Leads\Actions\MergeLeads;
use App\Modules\Leads\Livewire\App\LeadPanel;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Support\ContactVisibility;
use App\Modules\Mail\Models\EmailMessage;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\EmailHistory;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Mail\Support\GoogleOAuth;
use App\Modules\Sales\Actions\HandOverClient;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Livewire\App\ClientShow;
use App\Modules\Sales\Models\Client;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * Gmail for the team (user request, 15 Dec 2026; docs/GMAIL_PLAN.md, phase 1): every person connects their own
 * Workspace Gmail, emails leads and clients from it, and the emails stay on the lead or client.
 */

beforeEach(function (): void {
    Notification::fake();

    $this->brand = brand(['name' => 'UK Publishing House', 'slug' => 'ukph', 'currency' => 'GBP']);
    $this->front = department($this->brand, ['name' => 'Front Sales']);
    $this->upsell = department($this->brand, ['name' => 'Upsell', 'kind' => 'upsell']);
    $this->manager = managerOf($this->front, ['name' => 'Farah Front', 'email' => 'farah@ukpublishinghouse.co.uk']);
    $this->agent = agentOf($this->front, ['name' => 'Sami Seller', 'email' => 'sami@ukpublishinghouse.co.uk']);
    $this->colleague = agentOf($this->front, ['name' => 'Cara Colleague']);
    $this->upseller = agentOf($this->upsell, ['name' => 'Usman Upseller']);

    inBrand($this->brand);

    $this->lead = Lead::factory()->create([
        'brand_id' => $this->brand->getKey(), 'department_id' => $this->front->getKey(), 'assigned_to' => $this->manager->getKey(),
        'name' => 'Sarah Lee', 'email' => 'sarah@example.com', 'phone' => '+447700900123',
    ]);

    // One stand-in for Google for the whole test: what it answers is set by the helpers below.
    app()->instance('test.google', $google = (object) ['email' => '', 'extra' => [], 'scope' => '', 'thread' => 't1', 'refresh' => 'ok', 'sent' => 0]);
    Http::fake([
        'oauth2.googleapis.com/token' => function (Request $request) use ($google) {
            if ($request['grant_type'] === 'refresh_token') {
                return $google->refresh === 'ok' ? Http::response(['access_token' => 'ya29.fresh', 'expires_in' => 3599]) : Http::response(['error' => 'invalid_grant'], 400);
            }

            return Http::response([
                'access_token' => 'ya29.access', 'refresh_token' => '1//refresh-key', 'expires_in' => 3599, 'scope' => $google->scope,
                'id_token' => googleIdToken(['email' => $google->email, 'email_verified' => true, 'hd' => substr((string) strrchr($google->email, '@'), 1), 'sub' => '1098', ...$google->extra]),
            ]);
        },
        'oauth2.googleapis.com/revoke' => Http::response([]),
        'gmail.googleapis.com/*' => fn () => Http::response(['id' => 'msg-'.(++$google->sent), 'threadId' => $google->thread, 'labelIds' => ['SENT']]),
    ]);

    config([
        'services.google.client_id' => 'client-123.apps.googleusercontent.com',
        'services.google.client_secret' => 'secret-xyz',
        'services.google.workspace_domains' => 'ukpublishinghouse.co.uk, irelandpublishinghouse.ie',
    ]);
});

/** A Google ID token as the token address hands it over (only its middle part is read). */
function googleIdToken(array $claims): string
{
    return 'eyJhbGciOiJSUzI1NiJ9.'.rtrim(strtr(base64_encode((string) json_encode($claims)), '+/', '-_'), '=').'.signature';
}

/** Google answering the code swap for this address. */
function googleSignsIn(string $email, array $extra = [], ?string $scope = null): void
{
    $google = app('test.google');
    $google->email = $email;
    $google->extra = $extra;
    $google->scope = $scope ?? 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/gmail.readonly';
}

function connectedGmail(object $user, string $address): MailAccount
{
    return MailAccount::query()->create([
        'user_id' => $user->getKey(), 'address' => $address, 'refresh_token' => '1//refresh-key',
        'access_token' => 'ya29.access', 'access_expires_at' => now()->addHour(), 'scopes' => 'openid email https://www.googleapis.com/auth/gmail.send', 'connected_at' => now(),
    ]);
}

/** Gmail taking the next emails into this thread. */
function gmailSends(string $threadId = '18c2f0a1b2c3d4e5'): void
{
    app('test.google')->thread = $threadId;
}

it('stays out of sight until the Google keys are on the server', function (): void {
    config(['services.google.client_id' => null, 'services.google.client_secret' => null]);

    $this->actingAs($this->manager)->get('/mail/google/connect')->assertNotFound();

    Livewire::actingAs($this->manager)->test(Profile::class)->assertDontSee('Connect Gmail');
    Livewire::actingAs($this->manager)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->assertDontSee('Write an email')
        ->call('openEmail')
        ->assertForbidden();
});

it("connects a work Gmail through Google's sign-in, keeping the keys encrypted", function (): void {
    Livewire::actingAs($this->manager)->test(Profile::class)->assertSee('Connect Gmail');

    $redirect = $this->actingAs($this->manager)->get('/mail/google/connect')->assertRedirect();
    $url = (string) $redirect->headers->get('Location');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $started = session('gmail_oauth');

    expect($url)->toStartWith(GoogleOAuth::AUTH_URL)
        ->and($query['scope'])->toContain('gmail.send')->toContain('gmail.readonly')
        ->and($query['access_type'])->toBe('offline')
        ->and($query['code_challenge'])->toBe(GoogleOAuth::challenge($started['verifier']))
        ->and($query['state'])->toBe($started['state'])
        ->and($query['login_hint'])->toBe('farah@ukpublishinghouse.co.uk');

    googleSignsIn('farah@ukpublishinghouse.co.uk');

    $this->get('/mail/google/callback?state='.$started['state'].'&code=4/abc')->assertRedirect(route('profile').'#email');

    $account = MailAccount::query()->sole();
    $raw = DB::table('mail_accounts')->value('refresh_token');

    expect($account->address)->toBe('farah@ukpublishinghouse.co.uk')
        ->and($account->user_id)->toBe($this->manager->getKey())
        ->and($account->refresh_token)->toBe('1//refresh-key')
        ->and($raw)->not->toContain('refresh-key')
        ->and($account->toArray())->not->toHaveKey('refresh_token')
        ->and(Activity::query()->where('event', 'mail.connected')->exists())->toBeTrue();

    Http::assertSent(fn (Request $request): bool => $request->url() === GoogleOAuth::TOKEN_URL && $request['code_verifier'] === $started['verifier'] && $request['code'] === '4/abc');

    Livewire::actingAs($this->manager)->test(Profile::class)->assertSee('farah@ukpublishinghouse.co.uk')->assertSee('Disconnect');
});

it('refuses a sign-in nobody here started, an address outside the Workspace, one taken, and one without sending', function (): void {
    $this->actingAs($this->manager)->get('/mail/google/connect');
    $this->get('/mail/google/callback?state=forged&code=x')->assertSessionHas('gmail_notice', fn (array $notice): bool => $notice['type'] === 'danger');

    $connect = function (string $email, ?string $scope = null): void {
        $this->get('/mail/google/connect');
        googleSignsIn($email, [], $scope);
        $this->get('/mail/google/callback?state='.session('gmail_oauth')['state'].'&code=x');
    };

    $connect('farah@gmail.com');
    expect(session('gmail_notice')['message'])->toContain('not on a domain of your brands');

    connectedGmail($this->agent, 'shared@irelandpublishinghouse.ie');
    $connect('shared@irelandpublishinghouse.ie');
    expect(session('gmail_notice')['message'])->toContain('already connected by somebody else');

    $connect('farah@ukpublishinghouse.co.uk', 'openid email https://www.googleapis.com/auth/gmail.readonly');
    expect(session('gmail_notice')['message'])->toContain('tick every box')
        ->and(MailAccount::query()->where('user_id', $this->manager->getKey())->exists())->toBeFalse();

    // A second domain of the same Workspace is welcome.
    $connect('farah@irelandpublishinghouse.ie');
    expect(MailAccount::query()->where('user_id', $this->manager->getKey())->value('address'))->toBe('farah@irelandpublishinghouse.ie');
});

it("sends an email to a lead from the person's own Gmail and keeps it on the lead", function (): void {
    connectedGmail($this->manager, 'farah@ukpublishinghouse.co.uk');
    gmailSends();

    Livewire::actingAs($this->manager)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->call('openEmail')
        ->assertSet('showEmail', true)
        ->assertSee('farah@ukpublishinghouse.co.uk')
        ->set('emailSubject', 'Your publishing proposal')
        ->set('emailBody', "Hi Sarah,\n\nHere is the proposal we spoke about.")
        ->set('emailCc', 'boss@ukpublishinghouse.co.uk; not-an-email')
        ->call('sendEmail')
        ->assertHasErrors('emailCc')
        ->set('emailCc', 'boss@ukpublishinghouse.co.uk')
        ->set('emailFiles', [UploadedFile::fake()->create('proposal.pdf', 120, 'application/pdf')])
        ->call('sendEmail')
        ->assertHasNoErrors()
        ->assertSet('showEmail', false)
        ->assertSet('tab', 'emails')
        ->assertSee('Your publishing proposal')
        ->assertSee('Open in Gmail')
        ->assertSee('proposal.pdf');

    $message = EmailMessage::query()->sole();
    $thread = EmailThread::query()->sole();

    expect($thread->lead_id)->toBe($this->lead->getKey())
        ->and($thread->user_id)->toBe($this->manager->getKey())
        ->and($thread->gmailUrl())->toBe('https://mail.google.com/mail/u/?authuser=farah%40ukpublishinghouse.co.uk#all/18c2f0a1b2c3d4e5')
        ->and($message->to)->toBe(['sarah@example.com'])
        ->and($message->cc)->toBe(['boss@ukpublishinghouse.co.uk'])
        ->and($message->attachments[0]['name'])->toBe('proposal.pdf')
        ->and($message->message_id_header)->toEndWith('@ukpublishinghouse.co.uk>')
        ->and(DB::table('email_messages')->value('body_text'))->not->toContain('proposal we spoke');

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/upload/gmail/v1/users/me/messages/send')) {
            return false;
        }

        $mime = $request->body();

        return $request->hasHeader('Content-Type', 'message/rfc822')
            && $request->hasHeader('Authorization', 'Bearer ya29.access')
            && str_contains($mime, 'To: sarah@example.com')
            && str_contains($mime, 'From: Farah Front <farah@ukpublishinghouse.co.uk>')
            && str_contains($mime, 'Subject: Your publishing proposal')
            && str_contains($mime, 'proposal.pdf');
    });

    $line = Activity::query()->where('event', 'mail.sent')->sole();
    expect($line->subject_id)->toBe($this->lead->getKey())
        ->and($line->properties['subject'])->toBe('Your publishing proposal')
        ->and((string) json_encode($line->properties))->not->toContain('proposal we spoke');
});

it('offers Connect Gmail instead of the form to somebody who has not connected', function (): void {
    Livewire::actingAs($this->manager)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->call('openEmail')
        ->assertSee('Connect your Gmail first')
        ->set('emailSubject', 'Hello')
        ->set('emailBody', 'Hi')
        ->call('sendEmail')
        ->assertHasErrors('emailBody');

    expect(EmailMessage::query()->count())->toBe(0);
});

it("emails a masked lead only after the contact is revealed, and never a colleague's lead", function (): void {
    $mine = Lead::factory()->create(['brand_id' => $this->brand->getKey(), 'department_id' => $this->front->getKey(), 'assigned_to' => $this->agent->getKey(), 'email' => 'mine@example.com']);
    connectedGmail($this->agent, 'sami@ukpublishinghouse.co.uk');

    // An Agent sees the contact masked until it is revealed: the address would be in their Gmail's Sent.
    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $mine->getKey()])
        ->call('openEmail')
        ->assertForbidden();

    app(ContactVisibility::class)->markRevealed($mine);

    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $mine->getKey()])
        ->call('openEmail')
        ->assertSet('showEmail', true);

    // The Manager's lead, which the colleague can only read.
    app(ContactVisibility::class)->markRevealed($this->lead);
    connectedGmail($this->colleague, 'cara@ukpublishinghouse.co.uk');

    Livewire::actingAs($this->colleague)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->assertDontSee('Write an email')
        ->call('openEmail')
        ->assertForbidden();
});

it('gets a fresh access key when the old one ran out, and asks to connect again when Google takes access back', function (): void {
    $account = connectedGmail($this->manager, 'farah@ukpublishinghouse.co.uk');
    $account->forceFill(['access_expires_at' => now()->subMinute()])->save();
    gmailSends();

    Livewire::actingAs($this->manager)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->call('openEmail')->set('emailSubject', 'One')->set('emailBody', 'Hi')->call('sendEmail')->assertHasNoErrors();

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/upload/gmail/') && $request->hasHeader('Authorization', 'Bearer ya29.fresh'));
    expect($account->refresh()->access_token)->toBe('ya29.fresh');

    $account->forceFill(['access_expires_at' => now()->subMinute()])->save();
    app('test.google')->refresh = 'refused';

    Livewire::actingAs($this->manager)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->call('openEmail')->set('emailSubject', 'Two')->set('emailBody', 'Hi')->call('sendEmail')
        ->assertHasErrors('emailBody')
        ->assertSee('Connect your Gmail again');

    expect($account->refresh()->status)->toBe(MailAccount::RECONNECT)
        ->and(EmailMessage::query()->count())->toBe(1);

    Livewire::actingAs($this->manager)->test(Profile::class)->assertSee('Needs connecting again');
});

it("shows a client's emails to the people on it, and front sales only its own", function (): void {
    // The Agent sold to Sarah and emails her from the lead; their Manager sees it on the client until the hand-over.
    $this->lead->forceFill(['assigned_to' => $this->agent->getKey()])->save();
    app(ContactVisibility::class)->markRevealed($this->lead);
    connectedGmail($this->agent, 'sami@ukpublishinghouse.co.uk');
    connectedGmail($this->upseller, 'usman@ukpublishinghouse.co.uk');

    app(RecordSale::class)->handle($this->lead->fresh(), 1500, 'Publishing package', now(), $this->agent);
    $client = Client::query()->sole();
    $client->forceFill(['email' => 'sarah@example.com'])->save();

    gmailSends('thread-front');
    Livewire::actingAs($this->agent)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->call('openEmail')->set('emailSubject', 'Welcome aboard')->set('emailBody', 'Thanks!')->call('sendEmail')->assertHasNoErrors();

    expect(EmailThread::query()->where('gmail_thread_id', 'thread-front')->value('client_id'))->toBe($client->getKey());

    Livewire::actingAs($this->manager)->test(ClientShow::class, ['brand' => $this->brand, 'client' => $client->refresh()])
        ->set('tab', 'emails')
        ->assertSee('Welcome aboard')
        // Not their mailbox: no way into somebody else's Gmail.
        ->assertDontSee('Open in Gmail');

    app(HandOverClient::class)->handle($client->refresh(), $this->upsell, $this->upseller, $this->agent);

    gmailSends('thread-upsell');
    Livewire::actingAs($this->upseller)->test(ClientShow::class, ['brand' => $this->brand, 'client' => $client->refresh()])
        ->call('openEmail')->set('emailSubject', 'Your cover options')->set('emailBody', 'Three covers attached.')->call('sendEmail')
        ->assertHasNoErrors()
        ->assertSet('tab', 'emails')
        // The upsell side sees the whole story, the front seller's email included.
        ->assertSee('Your cover options')
        ->assertSee('Welcome aboard');

    // Front sales sees only its own mailbox and the enquiries it works, never what Upsell wrote.
    $front = EmailHistory::forClient($client->refresh(), $this->agent, false, [$this->lead->getKey()], [$this->lead->getKey()]);
    expect($front->pluck('subject')->all())->toBe(['Welcome aboard']);
});

it('disconnects: the key goes back to Google, the emails stay', function (): void {
    connectedGmail($this->manager, 'farah@ukpublishinghouse.co.uk');
    gmailSends();
    Livewire::actingAs($this->manager)->test(LeadPanel::class, ['leadId' => $this->lead->getKey()])
        ->call('openEmail')->set('emailSubject', 'Hello')->set('emailBody', 'Hi')->call('sendEmail');

    Livewire::actingAs($this->manager)->test(Profile::class)->call('disconnectGmail')->assertSee('Connect Gmail');

    Http::assertSent(fn (Request $request): bool => $request->url() === GoogleOAuth::REVOKE_URL && $request['token'] === '1//refresh-key');
    expect(MailAccount::query()->count())->toBe(0)
        ->and(EmailThread::query()->count())->toBe(1);
});

it('moves emails with a merged lead and deletes them with a lead deleted for good', function (): void {
    $twin = Lead::factory()->create(['brand_id' => $this->brand->getKey(), 'department_id' => $this->front->getKey(), 'name' => 'Sarah Lee', 'email' => 'sarah@example.com']);
    $thread = EmailThread::query()->create(['brand_id' => $this->brand->getKey(), 'user_id' => $this->manager->getKey(), 'mailbox' => 'farah@ukpublishinghouse.co.uk', 'gmail_thread_id' => 'abc', 'lead_id' => $twin->getKey(), 'subject' => 'Hello']);
    EmailMessage::query()->create(['brand_id' => $this->brand->getKey(), 'email_thread_id' => $thread->getKey(), 'gmail_message_id' => 'm1', 'direction' => 'out', 'from_address' => 'farah@ukpublishinghouse.co.uk', 'to' => ['sarah@example.com'], 'body_text' => 'Hi', 'sent_at' => now()]);

    app(MergeLeads::class)->handle($this->lead->fresh(), $twin->fresh(), $this->manager);
    expect($thread->refresh()->lead_id)->toBe($this->lead->getKey());

    $this->lead->delete();
    Activity::query()->forceCreate(['log_name' => 'leads', 'event' => 'leads.deleted', 'subject_type' => $this->lead->getMorphClass(), 'subject_id' => $this->lead->getKey(), 'description' => 'Deleted']);
    app(DeleteLeadForever::class)->handle(Lead::query()->onlyTrashed()->findOrFail($this->lead->getKey()), admin());

    expect(EmailThread::query()->count())->toBe(0)
        ->and(EmailMessage::query()->count())->toBe(0);
});

it('names Google on the privacy page and lists the connected people for Admins', function (): void {
    connectedGmail($this->manager, 'farah@ukpublishinghouse.co.uk');

    $this->get('/privacy')->assertOk()->assertSee('Emails with the team')->assertSee("Google's user data policy", false);

    $this->actingAs(admin())->get('/admin/integrations?tab=gmail')->assertOk()
        ->assertSee('Gmail for the team')
        ->assertSee(route('mail.google.callback'))
        ->assertSee('farah@ukpublishinghouse.co.uk');
});

it('asks everybody on the brand dashboard to connect, and comes back there after Google', function (): void {
    $dashboard = '/b/'.$this->brand->slug;

    Livewire::actingAs($this->agent)->test(BrandDashboard::class, ['brand' => $this->brand])
        ->assertSee('Email your leads and clients from your own Gmail')->assertSee('Connect Gmail');

    $this->actingAs($this->agent)->get('/mail/google/connect?back='.urlencode($dashboard))->assertRedirect();
    $started = session('gmail_oauth');
    expect($started['back'])->toBe($dashboard);

    googleSignsIn('sami@ukpublishinghouse.co.uk');
    $this->get('/mail/google/callback?state='.$started['state'].'&code=4/abc')->assertRedirect($dashboard);

    // Connected: the banner is gone for good.
    Livewire::actingAs($this->agent)->test(BrandDashboard::class, ['brand' => $this->brand])
        ->assertDontSee('Email your leads and clients from your own Gmail');

    // Google took access back: the banner asks again.
    MailAccount::query()->update(['status' => MailAccount::RECONNECT]);
    Livewire::actingAs($this->agent)->test(BrandDashboard::class, ['brand' => $this->brand])->assertSee('Connect your Gmail again');
});

it('never sends anybody back to another website after Google', function (string $back): void {
    $this->actingAs($this->agent)->get('/mail/google/connect?back='.urlencode($back))->assertRedirect();

    expect(session('gmail_oauth')['back'])->toBeNull();
})->with(['https://evil.example/b/x', '//evil.example/b', '/\\evil.example', 'javascript:alert(1)', '/b/x?next=https://evil.example']);

it("takes the domains from the brands, so a new brand's people connect with nothing in .env", function (): void {
    config(['services.google.workspace_domains' => '']);
    $this->brand->update(['website' => 'https://www.ukpublishinghouse.co.uk/about']);
    $dublin = brand(['name' => 'Dublin Publishing Press', 'slug' => 'dpp', 'website' => 'https://dublinpublishingpress.ie', 'settings' => ['company' => ['email' => 'hello@dpp-books.com']]]);
    brand(['name' => 'Free mail brand', 'slug' => 'fmb', 'website' => null, 'settings' => ['company' => ['email' => 'brand@gmail.com']]]);

    expect(Gmail::domains())->toBe(['dpp-books.com', 'dublinpublishingpress.ie', 'ukpublishinghouse.co.uk'])
        ->and(Gmail::allows('sara@dublinpublishingpress.ie', 'dublinpublishingpress.ie'))->toBeTrue()
        ->and(Gmail::allows('sara@dpp-books.com', 'dpp-books.com'))->toBeTrue()
        ->and(Gmail::allows('sara@gmail.com', null))->toBeFalse()
        ->and(Gmail::allows('sara@elsewhere.com', 'elsewhere.com'))->toBeFalse()
        // A person's own work domain, even when no brand names it.
        ->and(Gmail::allows('farah@luminodigital.co', 'luminodigital.co', $this->manager->forceFill(['email' => 'farah@luminodigital.co'])))->toBeTrue()
        // No hosted domain: not a Workspace account, whatever the address says.
        ->and(Gmail::allows('sara@dublinpublishingpress.ie', null))->toBeFalse();

    $dublin->delete();
    expect(Gmail::domains())->not->toContain('dublinpublishingpress.ie');
});
