<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use Carbon\CarbonImmutable;

/**
 * One Gmail message (users.messages.get) read into what LiquifyCRM keeps: its headers, the addresses, the text
 * and HTML bodies and the attachments' names and ids (the attachments themselves stay in Gmail).
 */
final class GmailMessage
{
    /** Longest body kept, in characters. */
    private const MAX_BODY = 200000;

    /**
     * @param  array<string, string>  $headers  lower-case names
     * @param  list<string>  $labels
     * @param  list<array{name: string, size: int, type: string, id: string}>  $attachments
     */
    private function __construct(
        public readonly string $id,
        public readonly string $threadId,
        public readonly array $headers,
        public readonly array $labels,
        public readonly ?CarbonImmutable $sentAt,
        public readonly string $text,
        public readonly string $html,
        public readonly array $attachments,
    ) {}

    /** @param  array<string, mixed>  $message */
    public static function from(array $message): self
    {
        $payload = is_array($message['payload'] ?? null) ? $message['payload'] : [];
        $headers = [];

        foreach ((array) ($payload['headers'] ?? []) as $header) {
            if (is_array($header) && is_string($header['name'] ?? null)) {
                $headers[mb_strtolower($header['name'])] = self::header((string) ($header['value'] ?? ''));
            }
        }

        $text = '';
        $html = '';
        $attachments = [];
        self::walk($payload, $text, $html, $attachments);

        $millis = (int) ($message['internalDate'] ?? 0);

        return new self(
            (string) ($message['id'] ?? ''),
            (string) ($message['threadId'] ?? ''),
            $headers,
            array_values(array_filter((array) ($message['labelIds'] ?? []), 'is_string')),
            $millis > 0 ? CarbonImmutable::createFromTimestampMs($millis, 'UTC') : null,
            mb_substr($text, 0, self::MAX_BODY),
            mb_substr($html, 0, self::MAX_BODY),
            $attachments,
        );
    }

    /** Every address of a header ("Sara <sara@x.com>, bob@y.com"), lower case. @return list<string> */
    public static function addresses(string $header): array
    {
        preg_match_all('/[A-Za-z0-9._%+\'-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/u', $header, $found);

        return array_values(array_unique(array_map('mb_strtolower', $found[0])));
    }

    public function sender(): string
    {
        return self::addresses($this->headers['from'] ?? '')[0] ?? '';
    }

    /** @return list<string> */
    public function to(): array
    {
        return self::addresses($this->headers['to'] ?? '');
    }

    /** @return list<string> */
    public function cc(): array
    {
        return self::addresses($this->headers['cc'] ?? '');
    }

    /** @return list<string> */
    public function everyone(): array
    {
        return array_values(array_unique([$this->sender(), ...$this->to(), ...$this->cc()]));
    }

    public function subject(): string
    {
        return mb_substr(trim($this->headers['subject'] ?? ''), 0, 255);
    }

    public function messageIdHeader(): ?string
    {
        $id = trim($this->headers['message-id'] ?? '');

        return $id !== '' ? mb_substr($id, 0, 255) : null;
    }

    /** Spam, rubbish and drafts are never kept. */
    public function isJunk(): bool
    {
        return array_intersect($this->labels, ['SPAM', 'TRASH', 'DRAFT']) !== [];
    }

    /** The words to show: the text part, else the HTML part as text. */
    public function bodyText(): string
    {
        $text = trim($this->text) !== '' ? $this->text : SafeEmailHtml::toText($this->html);

        return trim((string) preg_replace("/\r\n?/", "\n", $text));
    }

    /** The first words, one line, for lists. */
    public function snippet(): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', self::withoutQuote($this->bodyText()))), 0, 200);
    }

    /**
     * The new words of a reply, without the quoted email under "On … wrote:" or "> " lines.
     */
    public static function withoutQuote(string $text): string
    {
        $lines = preg_split('/\n/', $text) ?: [];
        $kept = [];

        foreach ($lines as $line) {
            if (preg_match('/^\s*(On .{4,200} wrote:|-{2,}\s*Original Message\s*-{2,}|From: .+|Sent from my )/iu', $line) === 1 && $kept !== []) {
                break;
            }

            if (str_starts_with(ltrim($line), '>')) {
                continue;
            }

            $kept[] = $line;
        }

        return trim(implode("\n", $kept));
    }

    /** Gmail's base64url. */
    public static function decode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }

    /**
     * @param  array<string, mixed>  $part
     * @param  list<array{name: string, size: int, type: string, id: string}>  $attachments
     */
    private static function walk(array $part, string &$text, string &$html, array &$attachments, int $depth = 0): void
    {
        if ($depth > 12) {
            return;
        }

        $type = mb_strtolower((string) ($part['mimeType'] ?? ''));
        $name = trim((string) ($part['filename'] ?? ''));
        $body = is_array($part['body'] ?? null) ? $part['body'] : [];

        if ($name !== '' && is_string($body['attachmentId'] ?? null)) {
            if (count($attachments) < 20) {
                $attachments[] = ['name' => mb_substr($name, 0, 190), 'size' => (int) ($body['size'] ?? 0), 'type' => $type !== '' ? $type : 'application/octet-stream', 'id' => (string) $body['attachmentId']];
            }

            return;
        }

        if (is_string($body['data'] ?? null) && ($type === 'text/plain' || $type === 'text/html')) {
            $words = self::charset(self::decode($body['data']), self::charsetOf($part));

            if ($type === 'text/plain' && $text === '') {
                $text = $words;
            } elseif ($type === 'text/html' && $html === '') {
                $html = $words;
            }
        }

        foreach ((array) ($part['parts'] ?? []) as $child) {
            if (is_array($child)) {
                self::walk($child, $text, $html, $attachments, $depth + 1);
            }
        }
    }

    /** @param  array<string, mixed>  $part */
    private static function charsetOf(array $part): string
    {
        foreach ((array) ($part['headers'] ?? []) as $header) {
            if (is_array($header) && mb_strtolower((string) ($header['name'] ?? '')) === 'content-type'
                && preg_match('/charset="?([A-Za-z0-9_-]+)/i', (string) ($header['value'] ?? ''), $match) === 1) {
                return mb_strtoupper($match[1]);
            }
        }

        return 'UTF-8';
    }

    private static function charset(string $words, string $charset): string
    {
        if ($charset === 'UTF-8' || $charset === 'US-ASCII' || mb_check_encoding($words, 'UTF-8')) {
            return mb_scrub($words, 'UTF-8');
        }

        $converted = @mb_convert_encoding($words, 'UTF-8', $charset);

        return mb_scrub(is_string($converted) ? $converted : $words, 'UTF-8');
    }

    /** An encoded header ("=?UTF-8?B?…?=") as plain words. */
    private static function header(string $value): string
    {
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return mb_scrub(is_string($decoded) ? $decoded : $value, 'UTF-8');
    }
}
