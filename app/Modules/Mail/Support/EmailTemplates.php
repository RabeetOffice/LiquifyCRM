<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Leads\Models\Lead;
use App\Modules\Mail\Models\EmailTemplate;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\Sale;

/**
 * The words a template may hold and what they become for one lead or client.
 */
final class EmailTemplates
{
    /** @var array<string, string> what each placeholder is, for the templates screen */
    public const PLACEHOLDERS = [
        '{name}' => 'Their full name',
        '{first_name}' => 'Their first name',
        '{service}' => 'What they asked for or bought',
        '{brand}' => 'The brand\'s name',
        '{my_name}' => 'Your full name',
        '{my_first_name}' => 'Your first name',
    ];

    /** @return array{subject: string, body: string} */
    public static function fill(EmailTemplate $template, Lead|Client $about, User $by): array
    {
        $words = self::words($about, $by);

        return [
            'subject' => mb_substr(strtr($template->subject, $words), 0, 200),
            'body' => strtr($template->body, $words),
        ];
    }

    /** @return array<string, string> */
    public static function words(Lead|Client $about, User $by): array
    {
        $brand = Brand::query()->find($about->brand_id);

        return [
            '{name}' => (string) $about->name,
            // A lead named by their address (a chat) has no first name to greet: "Hi there".
            '{first_name}' => str_contains((string) $about->name, '@') || trim((string) $about->name) === '' ? 'there' : self::first((string) $about->name),
            '{service}' => self::service($about),
            '{brand}' => (string) ($brand->name ?? ''),
            '{my_name}' => (string) $by->name,
            '{my_first_name}' => self::first((string) $by->name),
        ];
    }

    private static function service(Lead|Client $about): string
    {
        if ($about instanceof Lead) {
            $fields = (array) ($about->fields ?? []);

            return is_scalar($fields['service'] ?? null) ? (string) $fields['service'] : '';
        }

        return (string) (Sale::query()->where('client_id', $about->getKey())->whereNotNull('service')->latest('closed_at')->value('service') ?? '');
    }

    private static function first(string $name): string
    {
        return (string) strtok(trim($name), ' ');
    }
}
