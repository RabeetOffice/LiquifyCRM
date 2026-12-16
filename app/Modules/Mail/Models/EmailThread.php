<?php

declare(strict_types=1);

namespace App\Modules\Mail\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Core\Concerns\BelongsToBrand;
use App\Modules\Leads\Models\Lead;
use App\Modules\Sales\Models\Client;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One Gmail conversation in one person's mailbox, about a lead or a client.
 *
 * @property int $id
 * @property int $brand_id
 * @property int|null $user_id
 * @property string $mailbox
 * @property string $gmail_thread_id
 * @property int|null $lead_id
 * @property int|null $client_id
 * @property string|null $subject
 * @property CarbonImmutable|null $last_message_at
 * @property bool $unread a new email from them its owner has not opened (phase 2, Gmail::syncReady())
 * @property CarbonImmutable|null $last_inbound_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read Collection<int, EmailMessage> $messages
 */
class EmailThread extends Model
{
    use BelongsToBrand;

    /** A new email reloads only the screens that show conversations (see Live). */
    public const LIVE_CHAT = true;

    protected $fillable = ['brand_id', 'user_id', 'mailbox', 'gmail_thread_id', 'lead_id', 'client_id', 'subject', 'last_message_at', 'unread', 'last_inbound_at'];

    protected $attributes = ['lead_id' => null, 'client_id' => null, 'subject' => null, 'last_message_at' => null];

    protected function casts(): array
    {
        return ['last_message_at' => 'immutable_datetime', 'last_inbound_at' => 'immutable_datetime', 'unread' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return HasMany<EmailMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class)->orderBy('sent_at')->orderBy('id');
    }

    /** The thread in its owner's Gmail tab (only its owner can open it). */
    public function gmailUrl(): string
    {
        return 'https://mail.google.com/mail/u/?authuser='.rawurlencode($this->mailbox).'#all/'.rawurlencode($this->gmail_thread_id);
    }
}
