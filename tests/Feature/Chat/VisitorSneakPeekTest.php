<?php

declare(strict_types=1);

use App\Modules\Chat\Actions\ReplyToVisitor;
use App\Modules\Chat\Models\ChatWidget;
use App\Modules\Chat\Support\ChatTyping;
use App\Modules\Meta\Livewire\App\ConversationThread;
use App\Modules\Meta\Models\Conversation;
use App\Modules\Meta\Models\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * Sneak peek (user request, 7 Dec 2026): the team sees the words a website visitor is typing, before they press Send.
 * The words live only in the cache for a few seconds and are never saved; each chat box can switch it off.
 */

beforeEach(function (): void {
    Notification::fake();
    Cache::flush();
    $this->brand = brand(['name' => 'Australian Web Builders', 'slug' => 'awb']);
    $this->manager = managerOf(department($this->brand, ['name' => 'Front Sales']));
    $this->widget = ChatWidget::query()->create([
        'brand_id' => $this->brand->getKey(), 'name' => 'AWB site', 'widget_key' => ChatWidget::newKey(), 'allowed_domains' => ['australianwebbuilders.com.au'],
    ]);
    inBrand($this->brand);

    $creds = $this->postJson('/chat/api/init', [], ['X-Chat-Key' => $this->widget->widget_key])->assertOk();
    $this->headers = ['X-Chat-Key' => $this->widget->widget_key, 'X-Chat-Token' => $creds->json('token'), 'X-Chat-Sig' => $creds->json('sig')];
    $this->postJson('/chat/api/messages', ['body' => 'Hello'], $this->headers)->assertOk();
    $this->chat = Conversation::query()->sole();
    app(ReplyToVisitor::class)->reply($this->chat, $this->manager, 'Hi! How can I help?');
    $this->peekUrl = route('brand.conversations.peek', ['brand' => 'awb', 'conversation' => $this->chat->getKey()]);
});

it('shows the team the words a visitor is typing, before they are sent', function (): void {
    $this->postJson('/chat/api/typing', ['text' => '  I need a website for my bakery  '], $this->headers)->assertOk();

    expect(ChatTyping::visitorDraft((int) $this->chat->getKey()))->toBe('I need a website for my bakery');

    $this->actingAs($this->manager)->getJson($this->peekUrl)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJson(['typing' => true, 'text' => 'I need a website for my bakery']);

    Livewire::actingAs($this->manager)->test(ConversationThread::class, ['conversationId' => $this->chat->getKey(), 'inbox' => true])
        ->assertSee('I need a website for my bakery')
        ->assertSee('Typing… not sent yet');

    // Never written to the database as a message.
    expect(Message::query()->where('body', 'like', '%bakery%')->exists())->toBeFalse();
});

it('drops the words when the visitor sends them or empties the box', function (): void {
    $this->postJson('/chat/api/typing', ['text' => 'I need a web'], $this->headers)->assertOk();
    $this->postJson('/chat/api/messages', ['body' => 'I need a website'], $this->headers)->assertOk();

    expect(ChatTyping::visitorDraft((int) $this->chat->getKey()))->toBeNull()
        ->and(ChatTyping::visitorIsTyping((int) $this->chat->getKey()))->toBeFalse();

    $this->postJson('/chat/api/typing', ['text' => 'Also a logo'], $this->headers)->assertOk();
    $this->postJson('/chat/api/typing', ['stop' => true], $this->headers)->assertOk();

    $this->actingAs($this->manager)->getJson($this->peekUrl)->assertJson(['typing' => false, 'text' => null]);
});

it('keeps only the dots when the chat box has the sneak peek switched off', function (): void {
    $this->widget->update(['appearance' => ['peek' => '0']]);

    $this->postJson('/chat/api/init', [], $this->headers)->assertJsonPath('config.peek', false);
    $this->postJson('/chat/api/typing', ['text' => 'Secret words'], $this->headers)->assertOk();

    expect(ChatTyping::visitorIsTyping((int) $this->chat->getKey()))->toBeTrue()
        ->and(ChatTyping::visitorDraft((int) $this->chat->getKey()))->toBeNull();
});

it('keeps a long draft short', function (): void {
    $this->postJson('/chat/api/typing', ['text' => str_repeat('a', 5000)], $this->headers)->assertOk();

    expect(mb_strlen((string) ChatTyping::visitorDraft((int) $this->chat->getKey())))->toBe(ChatTyping::DRAFT_LIMIT);
});

it('never shows the words to somebody outside the brand', function (): void {
    $this->postJson('/chat/api/typing', ['text' => 'Private words'], $this->headers)->assertOk();
    $stranger = managerOf(department(brand(['name' => 'Other', 'slug' => 'other']), ['name' => 'Sales']));

    $status = $this->actingAs($stranger)->getJson($this->peekUrl)->status();

    expect($status)->toBeIn([403, 404]);
});
