<?php

declare(strict_types=1);

use App\Modules\Chat\Actions\ReplyToVisitor;
use App\Modules\Chat\Models\ChatWidget;
use App\Modules\Core\Support\Live;
use App\Modules\Meta\Enums\MessageStatus;
use App\Modules\Meta\Livewire\App\ConversationThread;
use App\Modules\Meta\Models\Conversation;
use App\Modules\Meta\Models\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * Ticks under the team's messages (user request, 11 Dec 2026): one tick sent, two ticks it reached the visitor's browser,
 * two blue ticks seen. "Seen" comes only from a chat box that is open and in front of the visitor. Team side only.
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

    $this->visitor = function (): array {
        $creds = $this->postJson('/chat/api/init', [], ['X-Chat-Key' => $this->widget->widget_key])->assertOk();
        $headers = ['X-Chat-Key' => $this->widget->widget_key, 'X-Chat-Token' => $creds->json('token'), 'X-Chat-Sig' => $creds->json('sig')];
        $this->postJson('/chat/api/messages', ['body' => 'Hello'], $headers)->assertOk();

        return [$headers, Conversation::query()->latest('id')->firstOrFail()];
    };
    [$this->headers, $this->chat] = ($this->visitor)();
    $this->reply = fn (string $text, ?Conversation $chat = null): Message => app(ReplyToVisitor::class)->reply($chat ?? $this->chat, $this->manager, $text);
    $this->ask = fn (int $after, ?int $seen = null) => $this->getJson('/chat/api/messages?after='.$after.($seen !== null ? '&seen='.$seen : ''), $this->headers)->assertOk();
});

it('goes from sent to delivered to seen, and keeps the moment it was seen', function (): void {
    ($this->reply)('Hi! How can I help?');
    $message = Message::query()->where('direction', 'out')->where('kind', 'text')->sole();

    // Asking for news is not yet having it.
    ($this->ask)(0);
    expect($message->refresh()->status)->toBe(MessageStatus::Sent);

    ($this->ask)($message->id);
    expect($message->refresh()->status)->toBe(MessageStatus::Delivered)->and($message->seen_at)->toBeNull();

    $this->travelTo(now()->addMinutes(5)->startOfSecond());
    $seenAt = now();
    ($this->ask)($message->id, $message->id);
    expect($message->refresh()->status)->toBe(MessageStatus::Read)->and($message->seen_at->equalTo($seenAt))->toBeTrue();

    // Later asks never move it back or change the moment.
    $this->travel(5)->minutes();
    ($this->ask)($message->id);
    ($this->ask)($message->id, $message->id);
    expect($message->refresh()->status)->toBe(MessageStatus::Read)->and($message->seen_at->equalTo($seenAt))->toBeTrue();
});

it('marks only the messages up to the one that was seen', function (): void {
    ($this->reply)('First');
    ($this->reply)('Second');
    [$first, $second] = Message::query()->where('direction', 'out')->where('kind', 'text')->orderBy('id')->get()->all();

    ($this->ask)($second->id, $first->id);

    expect($first->refresh()->status)->toBe(MessageStatus::Read)->and($second->refresh()->status)->toBe(MessageStatus::Delivered);
});

it('never touches another visitor’s chat, a failed message, a note or what the visitor wrote', function (): void {
    ($this->reply)('Mine');
    [, $other] = ($this->visitor)();
    ($this->reply)('Theirs', $other);
    $theirs = Message::query()->where('conversation_id', $other->getKey())->where('direction', 'out')->where('kind', 'text')->sole();
    $failed = Message::query()->create(['conversation_id' => $this->chat->getKey(), 'direction' => 'out', 'kind' => 'text', 'body' => 'Lost', 'status' => 'failed']);
    $note = Message::query()->create(['conversation_id' => $this->chat->getKey(), 'direction' => 'out', 'kind' => 'note', 'body' => 'Internal', 'status' => 'sent']);

    ($this->ask)(999999, 999999);

    expect($theirs->refresh()->status)->toBe(MessageStatus::Sent)
        ->and($failed->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($note->refresh()->status)->toBe(MessageStatus::Sent)
        ->and(Message::query()->where('conversation_id', $this->chat->getKey())->where('direction', 'in')->sole()->status)->toBe(MessageStatus::Sent)
        ->and(Message::query()->where('body', 'Mine')->sole()->status)->toBe(MessageStatus::Read);
});

it('moves the chat stamp when something changed and leaves it alone otherwise', function (): void {
    ($this->reply)('Hi!');
    $id = (int) Message::query()->where('direction', 'out')->where('kind', 'text')->sole()->id;
    $brand = (int) $this->brand->getKey();
    $stamp = function () use ($brand): int {
        Live::flush();

        return Live::stamps($brand, 1)['c'];
    };

    $before = $stamp();
    usleep(5000);
    ($this->ask)($id, $id);
    $after = $stamp();
    expect($after)->toBeGreaterThan($before);

    usleep(5000);
    ($this->ask)($id, $id);
    expect($stamp())->toBe($after);
});

it('draws the ticks for the team', function (): void {
    ($this->reply)('Hi!');
    $id = (int) Message::query()->where('direction', 'out')->where('kind', 'text')->sole()->id;
    $thread = fn () => Livewire::actingAs($this->manager)->test(ConversationThread::class, ['conversationId' => $this->chat->getKey(), 'inbox' => true]);

    $thread()->assertSeeHtml('data-receipt="sent"');
    ($this->ask)($id);
    $thread()->assertSeeHtml('data-receipt="delivered"');
    // Shown in the viewer's own time, five hours ahead of the stored one.
    $this->manager->forceFill(['timezone' => 'Asia/Karachi'])->save();
    $this->travelTo(now()->setTime(9, 32));
    ($this->ask)($id, $id);
    $thread()->assertSeeHtml('data-receipt="read"')->assertSee('Seen 14:32');
});

it('tells the visitor nothing about receipts', function (): void {
    expect(array_keys(($this->ask)(0)->json('messages.0')))->not->toContain('status', 'seen_at');
});
