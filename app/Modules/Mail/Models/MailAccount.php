<?php

declare(strict_types=1);

namespace App\Modules\Mail\Models;

use App\Modules\Auth\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person's own Gmail, connected on Profile › Email. The keys Google gave are
 * encrypted and hidden: they never reach a view, a log or a response.
 *
 * @property int $id
 * @property int $user_id
 * @property string $provider
 * @property string $address
 * @property string|null $google_sub
 * @property string $refresh_token
 * @property string|null $access_token
 * @property CarbonImmutable|null $access_expires_at
 * @property string|null $scopes
 * @property string $status
 * @property string|null $last_error
 * @property string|null $history_id
 * @property CarbonImmutable|null $watch_expires_at
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $connected_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
class MailAccount extends Model
{
    public const ACTIVE = 'active';

    /** Google stopped accepting the key (revoked, password changed, admin): the person connects again. */
    public const RECONNECT = 'reconnect';

    protected $fillable = ['user_id', 'provider', 'address', 'google_sub', 'refresh_token', 'access_token', 'access_expires_at', 'scopes', 'status', 'last_error', 'connected_at', 'history_id', 'synced_at'];

    protected $hidden = ['refresh_token', 'access_token'];

    protected $attributes = [
        'provider' => 'google',
        'status' => self::ACTIVE,
        'access_token' => null,
        'access_expires_at' => null,
        'scopes' => null,
        'last_error' => null,
        'history_id' => null,
        'watch_expires_at' => null,
        'google_sub' => null,
    ];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'access_expires_at' => 'immutable_datetime',
            'watch_expires_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
            'connected_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, explode(' ', (string) $this->scopes), true);
    }
}
