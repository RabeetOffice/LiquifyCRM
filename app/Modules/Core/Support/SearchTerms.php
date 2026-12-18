<?php

declare(strict_types=1);

namespace App\Modules\Core\Support;

use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * What a person typed into Ctrl K, read loosely (user request, 18 Dec 2026:
 * "+44 77 00 973169" found nothing because of the spaces). A name matches
 * when every word is in it, in any order; a phone number matches by its
 * digits alone, so spaces, dashes, brackets, "+44" or a leading 0 do not
 * matter (the last nine digits decide once there are that many).
 *
 * Whoever sees contacts masked keeps the old rule: an email or a number
 * matches only as a whole, so typed fragments cannot uncover them.
 */
final class SearchTerms
{
    /** Digits that make a number "whole" for somebody who sees it masked. */
    public const WHOLE_DIGITS = 9;

    /** @var list<string> */
    public readonly array $words;

    public readonly string $digits;

    public readonly bool $phoneLike;

    private function __construct(public readonly string $text)
    {
        $this->words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower($text)) ?: [], fn (string $word): bool => $word !== ''));
        $this->digits = preg_replace('/\D+/', '', $text) ?? '';
        $this->phoneLike = strlen($this->digits) >= 4 && preg_match('/^[\d\s()+.\-\/]+$/', $text) === 1;
    }

    public static function from(string $text): self
    {
        return new self(trim(preg_replace('/\s+/u', ' ', $text) ?? $text));
    }

    public function isEmail(): bool
    {
        return str_contains($this->text, '@');
    }

    /** The digits a stored number must contain: its last nine, or what was typed without leading zeros. */
    public function phoneKey(): string
    {
        return strlen($this->digits) >= self::WHOLE_DIGITS ? substr($this->digits, -self::WHOLE_DIGITS) : ltrim($this->digits, '0');
    }

    /** "%…%" with the LIKE wildcards in the text escaped. */
    public static function like(string $value): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value).'%';
    }

    /** A column's digits alone, in SQL. */
    public static function digitsOf(string $column): string
    {
        $sql = $column;

        foreach ([' ', '-', '(', ')', '.', '+', '/'] as $mark) {
            $sql = "REPLACE({$sql}, '{$mark}', '')";
        }

        return $sql;
    }

    /**
     * Rows whose name (and other name-like columns) holds every word, or whose
     * email or phone is the one typed. $full: the viewer sees contacts in full
     * and may find them by any part.
     *
     * @template TBuilder of \Illuminate\Database\Eloquent\Builder<*>|QueryBuilder
     *
     * @param  TBuilder  $query
     * @param  list<string>  $names
     * @return TBuilder
     */
    public function apply($query, array $names, ?string $email, ?string $phone, bool $full)
    {
        return $query->where(function ($match) use ($names, $email, $phone, $full): void {
            // Nothing to look in (a fragment of a masked number): nothing matches, never everything.
            $match->whereRaw('1 = 0');

            if (! $this->phoneLike) {
                foreach ($names as $column) {
                    $match->orWhere(function ($name) use ($column): void {
                        foreach ($this->words as $word) {
                            $name->where($column, 'like', self::like($word));
                        }
                    });
                }
            }

            if ($email !== null && ! $this->phoneLike) {
                $full
                    ? $match->orWhere($email, 'like', self::like($this->text))
                    : $match->orWhere($email, mb_strtolower($this->text));
            }

            if ($phone !== null && $this->phoneLike) {
                if ($full) {
                    $match->orWhereRaw(self::digitsOf($phone).' like ?', [self::like($this->phoneKey())]);
                } elseif (strlen($this->digits) >= self::WHOLE_DIGITS) {
                    // Masked: the whole number only (its last nine digits end the stored one).
                    $match->orWhereRaw(self::digitsOf($phone).' like ?', ['%'.$this->phoneKey()]);
                }
            }
        });
    }

    /** Whether a plain text (a menu item, a brand) holds every word. */
    public function matchesText(string $text): bool
    {
        $text = mb_strtolower($text);

        foreach ($this->words as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return $this->words !== [];
    }
}
