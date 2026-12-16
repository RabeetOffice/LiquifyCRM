<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * An email's HTML made safe to show (docs/GMAIL_PLAN.md): an allowlist of plain text tags, links only to http,
 * https and mailto (opening a new tab, no referrer), no styles, scripts, forms or frames, and no remote pictures
 * (a picture would tell the sender the email was opened). It is shown inside a sandboxed frame as well.
 */
final class SafeEmailHtml
{
    private const TAGS = [
        'a', 'b', 'strong', 'i', 'em', 'u', 's', 'p', 'br', 'div', 'span', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'small', 'sub', 'sup',
    ];

    /** Dropped with everything inside them. */
    private const DROP = ['script', 'style', 'head', 'title', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'template', 'noscript', 'link', 'meta', 'base', 'frame', 'frameset', 'audio', 'video', 'canvas'];

    private const MAX = 300000;

    public static function clean(string $html): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body>'.mb_substr($html, 0, self::MAX).'</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);

        if ($body === null) {
            return '';
        }

        self::tidy($body, $document);

        $out = '';

        foreach (iterator_to_array($body->childNodes) as $child) {
            $out .= (string) $document->saveHTML($child);
        }

        return trim($out);
    }

    /** The HTML as plain text, for when an email has no text part. */
    public static function toText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $html = (string) preg_replace('#<(script|style|head)[^>]*>.*?</\1>#is', '', $html);
        $html = (string) preg_replace('#<br\s*/?>|</(p|div|li|tr|h[1-6]|blockquote)>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/u', ' ', $text)));
    }

    private static function tidy(DOMNode $node, DOMDocument $document): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = mb_strtolower($child->tagName);

                if (in_array($tag, self::DROP, true)) {
                    $node->removeChild($child);

                    continue;
                }

                if ($tag === 'img') {
                    // No remote pictures: say there was one.
                    $alt = trim($child->getAttribute('alt'));
                    $node->replaceChild($document->createTextNode('['.($alt !== '' ? mb_substr($alt, 0, 60) : 'picture').']'), $child);

                    continue;
                }

                self::tidy($child, $document);

                if (! in_array($tag, self::TAGS, true)) {
                    // An unknown tag goes, its words stay.
                    while ($child->firstChild !== null) {
                        $node->insertBefore($child->firstChild, $child);
                    }

                    $node->removeChild($child);

                    continue;
                }

                self::attributes($child, $tag);
            } elseif ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);
            }
        }
    }

    private static function attributes(DOMElement $element, string $tag): void
    {
        $href = $tag === 'a' ? trim($element->getAttribute('href')) : '';
        $span = in_array($tag, ['td', 'th'], true) ? [$element->getAttribute('colspan'), $element->getAttribute('rowspan')] : null;

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $element->removeAttribute($attribute->nodeName);
        }

        if ($tag === 'a') {
            if (preg_match('#^(https?://|mailto:)#i', $href) === 1) {
                $element->setAttribute('href', $href);
                $element->setAttribute('target', '_blank');
                $element->setAttribute('rel', 'noopener noreferrer nofollow');
            }
        }

        if ($span !== null) {
            foreach (['colspan' => $span[0], 'rowspan' => $span[1]] as $name => $value) {
                if (ctype_digit($value) && (int) $value > 1 && (int) $value < 50) {
                    $element->setAttribute($name, $value);
                }
            }
        }
    }
}
