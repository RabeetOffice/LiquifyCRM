<?php

declare(strict_types=1);

namespace App\Modules\Meta\Jobs;

use App\Modules\Meta\Enums\MessageStatus;
use App\Modules\Meta\Models\Conversation;
use App\Modules\Meta\Models\MetaSource;
use App\Modules\Meta\Support\Instagram;
use App\Modules\Meta\Support\MessageReceipts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Messenger "delivered" and "seen" receipts, and Instagram's "seen": every
 * reply sent up to the watermark (Instagram: the moment it was seen) moves to
 * that state. Not kept in the event log (they carry no lead).
 */
final class UpdateMessageReceipts implements ShouldQueue
{
    use Queueable;

    /** On Instagram the first id is the Instagram account linked to the Page, the second the person's IGSID. */
    public function __construct(
        public readonly string $pageId,
        public readonly string $psid,
        public readonly string $state,
        public readonly int $watermarkMs,
        public readonly bool $instagram = false,
        public readonly ?int $seenAtMs = null,
    ) {}

    public function handle(): void
    {
        $status = MessageStatus::tryFrom($this->state);

        if ($this->instagram && ! Instagram::ready()) {
            return;
        }

        $pageKey = MetaSource::query()->where($this->instagram ? 'instagram_id' : 'external_id', $this->pageId)->value('id');

        if ($pageKey === null || ! in_array($status, [MessageStatus::Delivered, MessageStatus::Read], true)) {
            return;
        }

        $conversation = Conversation::query()->acrossBrands()
            ->where('meta_source_id', $pageKey)
            ->where('channel', $this->instagram ? Conversation::CHANNEL_INSTAGRAM : Conversation::CHANNEL_MESSENGER)
            ->where('contact_external_id', $this->psid)
            ->first();

        if ($conversation === null) {
            return;
        }

        // The watermark is the last message that was read; when it was read is the event's own time.
        MessageReceipts::until(
            $conversation,
            $status,
            CarbonImmutable::createFromTimestampMs($this->watermarkMs)->addSeconds(5),
            CarbonImmutable::createFromTimestampMs($this->seenAtMs ?? $this->watermarkMs),
        );
    }
}
