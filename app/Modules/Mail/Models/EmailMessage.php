<?php

declare(strict_types=1);

namespace App\Modules\Mail\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Core\Concerns\BelongsToBrand;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One email of a thread. The words are encrypted in the database; the
 * attachments are only named (the files stay in Gmail).
 *
 * @property int $id
 * @property int $brand_id
 * @property int $email_thread_id
 * @property string $gmail_message_id
 * @property string|null $message_id_header
 * @property string $direction
 * @property string $from_address
 * @property list<string>|null $to
 * @property list<string>|null $cc
 * @property string|null $subject
 * @property string|null $body_text
 * @property string|null $body_html
 * @property string|null $snippet the first words, for lists (phase 2)
 * @property list<array{name: string, size: int, type: string, id?: string}>|null $attachments
 * @property int|null $sent_by
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EmailThread $thread
 * @property-read User|null $sender
 */
class EmailMessage extends Model
{
    use BelongsToBrand;

    public const LIVE_CHAT = true;

    public const IN = 'in';

    public const OUT = 'out';

    protected $fillable = ['brand_id', 'email_thread_id', 'gmail_message_id', 'message_id_header', 'direction', 'from_address', 'to', 'cc', 'subject', 'snippet', 'body_text', 'body_html', 'attachments', 'sent_by', 'sent_at'];

    protected $hidden = ['body_text', 'body_html'];

    protected $attributes = ['message_id_header' => null, 'cc' => null, 'body_html' => null, 'attachments' => null, 'sent_by' => null];

    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'attachments' => 'array',
            'body_text' => 'encrypted',
            'body_html' => 'encrypted',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<EmailThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(EmailThread::class, 'email_thread_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function isOutgoing(): bool
    {
        return $this->direction === self::OUT;
    }
}
