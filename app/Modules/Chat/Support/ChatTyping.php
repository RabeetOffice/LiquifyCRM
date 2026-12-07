<?php

declare(strict_types=1);

namespace App\Modules\Chat\Support;

use App\Modules\Core\Support\Live;
use Illuminate\Support\Facades\Cache;

/**
 * "Typing…" in both directions, kept a few seconds in the cache: the side that types says so now and then, and
 * the other side shows the dots while the note is fresh. The agent's open chat is told through the brand's chat
 * stamp (at most once every few seconds, so a long message does not flood every open Inbox).
 *
 * Sneak peek (1.66.0): when the chat box allows it (`ChatWidget::peeks()`), the visitor's chat box also sends the words in
 * its message box. They live only in the cache, a short while (`DRAFT_SECONDS`), are never written to the database and
 * go the moment the message is sent or the box is emptied. The team's open chat reads them through `visitorDraft()`.
 */
final class ChatTyping
{
    private const SECONDS = 5;

    private const TELL_EVERY = 3;

    /** How long words that were typed but not sent stay readable for the team after the visitor's last keystroke. */
    public const DRAFT_SECONDS = 20;

    /** The most of a draft that is kept. */
    public const DRAFT_LIMIT = 1000;

    public static function visitorTypes(int $brandId, int $conversationId, ?string $draft = null): void
    {
        Cache::put('chat:typing:visitor:'.$conversationId, true, self::SECONDS);

        if ($draft !== null) {
            $draft = trim(mb_substr(str_replace("\0", '', $draft), 0, self::DRAFT_LIMIT));
            $draft === ''
                ? Cache::forget(self::draftKey($conversationId))
                : Cache::put(self::draftKey($conversationId), $draft, self::DRAFT_SECONDS);
        }

        // The team's open chat is told now and then while the visitor keeps typing; its dots hide by themselves soon
        // after the last word (conversation-thread), so they never outlive the typing.
        if (Cache::add('chat:typing:told:'.$conversationId, true, self::TELL_EVERY)) {
            Live::touchChat($brandId);
        }
    }

    public static function agentTypes(int $conversationId): void
    {
        $key = 'chat:typing:agent:'.$conversationId;
        $fresh = ! Cache::has($key);

        Cache::put($key, true, self::SECONDS);

        // The visitor's chat box shows the dots at once, instead of at its next ask.
        if ($fresh) {
            Realtime::notifyVisitor($conversationId);
        }
    }

    public static function visitorIsTyping(int $conversationId): bool
    {
        return Cache::has('chat:typing:visitor:'.$conversationId);
    }

    /** The words in the visitor's message box, not sent yet (null when there are none, or the chat box keeps them). */
    public static function visitorDraft(int $conversationId): ?string
    {
        $draft = Cache::get(self::draftKey($conversationId));

        return is_string($draft) && $draft !== '' ? $draft : null;
    }

    public static function agentIsTyping(int $conversationId): bool
    {
        return Cache::has('chat:typing:agent:'.$conversationId);
    }

    /** The visitor emptied their box: the team's dots go at once. */
    public static function visitorStops(int $brandId, int $conversationId): void
    {
        $hadDraft = Cache::pull(self::draftKey($conversationId)) !== null;

        if (Cache::pull('chat:typing:visitor:'.$conversationId) !== null || $hadDraft) {
            Cache::forget('chat:typing:told:'.$conversationId);
            Live::touchChat($brandId);
        }
    }

    /** The team member emptied their box: the visitor's dots go at once. */
    public static function agentStops(int $conversationId): void
    {
        if (Cache::pull('chat:typing:agent:'.$conversationId) !== null) {
            Realtime::notifyVisitor($conversationId);
        }
    }

    /** A message was sent: the dots stop (and the visitor's draft is gone: it is a message now). */
    public static function stop(int $conversationId, bool $visitor): void
    {
        Cache::forget('chat:typing:'.($visitor ? 'visitor' : 'agent').':'.$conversationId);

        if ($visitor) {
            Cache::forget(self::draftKey($conversationId));
        }
    }

    private static function draftKey(int $conversationId): string
    {
        return 'chat:typing:draft:'.$conversationId;
    }
}
