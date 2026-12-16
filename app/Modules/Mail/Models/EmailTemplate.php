<?php

declare(strict_types=1);

namespace App\Modules\Mail\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Core\Concerns\BelongsToBrand;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A brand's email template (Gmail phase 3, 16 Dec 2026): a subject and words with {name}, {first_name},
 * {service}, {brand}, {my_name} and {my_first_name}, filled in by EmailTemplates::fill() in the email sheet.
 *
 * @property int $id
 * @property int $brand_id
 * @property string $name
 * @property string $subject
 * @property string $body
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $author
 */
class EmailTemplate extends Model
{
    use BelongsToBrand;

    protected $fillable = ['brand_id', 'name', 'subject', 'body', 'created_by'];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
