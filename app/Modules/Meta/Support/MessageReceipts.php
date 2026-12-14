<?php

declare(strict_types=1);

namespace App\Modules\Meta\Support;

use App\Modules\Core\Support\KnownSchema;
use App\Modules\Core\Support\Live;
use App\Modules\Meta\Enums\MessageStatus;
use App\Modules\Meta\Models\Conversation;
use App\Modules\Meta\Models\Message;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The ticks of a chat: which messages of the team reached the person, and which they saw. Facebook and Instagram tell it
 * through their webhook (UpdateMessageReceipts), a website's chat box when it asks for news (WidgetController::messages).
 * A message only moves forward (sent, delivered, seen); one that failed or is still going out is left alone.
 */
final class MessageReceipts
{
    /** The moment a message was seen (messages.seen_at): 1.67.0, after "Update system". The ticks work without it. */
    public static function ready(): bool
    {
        return KnownSchema::column('messages', 'seen_at');
    }

    /** Everything up to this message is in the visitor's browser, or was seen there. Notes and event lines never are. */
    public static function upTo(Conversation $conversation, MessageStatus $status, int $messageId): void
    {
        self::mark($conversation, $status, fn (Builder $query) => $query->where('id', '<=', $messageId)->whereIn('kind', ['text', 'file']), CarbonImmutable::now());
    }

    /** Everything sent until this moment was delivered or seen, as Meta tells it. */
    public static function until(Conversation $conversation, MessageStatus $status, CarbonInterface $sentBefore, CarbonInterface $seenAt): void
    {
        self::mark($conversation, $status, fn (Builder $query) => $query->where('created_at', '<=', $sentBefore), $seenAt);
    }

    /** @param  callable(Builder<Message>): mixed  $which */
    private static function mark(Conversation $conversation, MessageStatus $status, callable $which, CarbonInterface $seenAt): void
    {
        $from = match ($status) {
            MessageStatus::Delivered => [MessageStatus::Sent->value],
            MessageStatus::Read => [MessageStatus::Sent->value, MessageStatus::Delivered->value],
            default => [],
        };

        if ($from === []) {
            return;
        }

        $changed = Message::query()
            ->where('conversation_id', $conversation->getKey())
            ->where('direction', Message::OUT)
            ->whereIn('status', $from)
            ->tap($which)
            ->update([
                'status' => $status->value,
                ...($status === MessageStatus::Read && self::ready() ? ['seen_at' => $seenAt] : []),
            ]);

        // An update of many rows at once fires no model event: the open chats hear of it here, and only when a tick moved.
        if ($changed > 0) {
            Live::touchChat((int) $conversation->brand_id);
        }
    }
}
