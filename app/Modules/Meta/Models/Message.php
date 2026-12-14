<?php

declare(strict_types=1);

namespace App\Modules\Meta\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Chat\Models\ChatAttachment;
use App\Modules\Core\Support\Live;
use App\Modules\Core\Support\ViewerTime;
use App\Modules\Meta\Enums\MessageStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One message in a conversation, in ("in") from the person or out ("out")
 * from the team.
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $direction
 * @property string $kind text, file, note or event (a website chat's; Messenger and Instagram messages are text)
 * @property string|null $sender_type visitor, agent, ai or system, for a website chat
 * @property string|null $body
 * @property string|null $external_id
 * @property MessageStatus $status
 * @property string|null $error
 * @property int|null $sent_by
 * @property array<string, mixed>|null $raw
 * @property CarbonImmutable|null $seen_at when the person saw it (MessageReceipts)
 * @property CarbonImmutable|null $created_at
 * @property-read Conversation $conversation
 */
class Message extends Model
{
    public const IN = 'in';

    public const OUT = 'out';

    protected $fillable = ['conversation_id', 'direction', 'kind', 'sender_type', 'body', 'external_id', 'status', 'error', 'sent_by', 'raw', 'created_at'];

    protected $attributes = ['status' => 'sent', 'external_id' => null, 'error' => null, 'sent_by' => null, 'raw' => null];

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'raw' => 'array',
            'seen_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // A message that arrives, is sent, delivered, read or fails shows in the open chat at once (see Live).
        // Only the screens that show chats reload for it: receipts alone come several a second on a busy Page.
        static::saved(function (self $message): void {
            $brandId = $message->relationLoaded('conversation')
                ? $message->conversation->brand_id
                : Conversation::query()->withoutGlobalScopes()->whereKey($message->conversation_id)->value('brand_id');

            Live::touchChat($brandId !== null ? (int) $brandId : null);
        });
    }

    /** @return HasMany<ChatAttachment, $this> */
    public function chatFiles(): HasMany
    {
        return $this->hasMany(ChatAttachment::class);
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function isOutbound(): bool
    {
        return $this->direction === self::OUT;
    }

    /** text, file, note or event. Read from the raw attributes: the column comes with the live chat update. */
    public function kindOf(): string
    {
        return (string) ($this->getAttributes()['kind'] ?? 'text');
    }

    /** "Seen 14:32" in the viewer's own time, with the day when that was another one; only "Seen" while the moment is not known. */
    public function seenLabel(): string
    {
        // The column comes with the update of 1.67.0.
        if (! isset($this->getAttributes()['seen_at']) || $this->seen_at === null) {
            return 'Seen';
        }

        $at = ViewerTime::local($this->seen_at);

        return 'Seen '.$at->format($this->created_at !== null && $at->toDateString() === ViewerTime::local($this->created_at)->toDateString() ? 'H:i' : 'j M, H:i');
    }

    /** A reply the team wrote on Facebook or Instagram itself, not in LiquifyCRM: it arrived as an echo, so nobody here sent it. */
    public function isFromFacebook(): bool
    {
        return $this->isOutbound() && $this->sent_by === null && ! empty($this->raw['message']['is_echo']) && ($this->getAttributes()['sender_type'] ?? null) === null;
    }

    /**
     * Pictures, videos, voice notes, files and shared links of the message,
     * as Facebook or Instagram sent them. They are shown from Meta's own
     * address and never copied here, so one may stop loading after a long
     * time. Instagram also sends shared posts and reels, a mention in the
     * person's story, and the story a reply answers: those open as links.
     *
     * @return list<array{type: string, url: string, name: string}>
     */
    public function attachments(): array
    {
        $found = [];
        $shared = ['share' => 'A shared post', 'ig_reel' => 'A shared reel', 'reel' => 'A shared reel', 'story_mention' => 'Mentioned you in their story', 'ig_story' => 'A shared story'];

        foreach ((array) ($this->raw['message']['attachments'] ?? []) as $item) {
            $type = (string) ($item['type'] ?? 'file');
            $url = (string) ($item['payload']['url'] ?? $item['url'] ?? '');

            if (! str_starts_with($url, 'https://')) {
                continue;
            }

            $path = (string) parse_url($url, PHP_URL_PATH);
            $title = (string) ($item['title'] ?? $item['payload']['title'] ?? '');

            $found[] = [
                'type' => in_array($type, ['image', 'video', 'audio'], true) ? $type : ($type === 'fallback' || isset($shared[$type]) ? 'link' : 'file'),
                'url' => $url,
                'name' => $title !== '' ? $title : ($shared[$type] ?? (basename($path) !== '' ? urldecode(basename($path)) : 'Attachment')),
            ];
        }

        // An Instagram reply to the business's story names the story it answers.
        $story = (string) ($this->raw['message']['reply_to']['story']['url'] ?? '');

        if (str_starts_with($story, 'https://')) {
            $found[] = ['type' => 'link', 'url' => $story, 'name' => 'Replied to your story'];
        }

        return $found;
    }

    /** True when the text is only the "[2 attachments]" stand-in and the attachments themselves can be shown. */
    public function isOnlyAttachments(): bool
    {
        return $this->attachments() !== [] && preg_match('/^\[\d+ attachments?\]$/', (string) $this->body) === 1;
    }
}
