<?php

declare(strict_types=1);

namespace App\Modules\Core\Support;

/**
 * Makes the HTML of many repeated pieces (the Pipeline's cards) light without
 * changing how they look: every icon is drawn once in a sprite and each piece
 * points at it (`<use>`), the runs of indentation go, and Livewire's block
 * markers inside a piece are dropped (each piece is keyed, so Livewire still
 * matches it). On the live board this was about 70% of a card's bytes.
 *
 * One instance per render: pieces go through `piece()`, then `sprite()` is
 * printed once, anywhere in the same component.
 */
final class SlimHtml
{
    /** @var array<string, string> id => symbol markup */
    private array $symbols = [];

    public function piece(string $html): string
    {
        $slim = preg_replace_callback('#<svg\b([^>]*)>(.*?)</svg>#s', function (array $match): string {
            $inner = trim($match[2]);

            // An icon with ids of its own (gradients) or already a reference stays as it is.
            if ($inner === '' || str_contains($inner, ' id=') || str_contains($inner, '<use')) {
                return $match[0];
            }

            $id = 'lq-i-'.substr(md5($inner), 0, 10);

            if (! isset($this->symbols[$id])) {
                $viewBox = preg_match('/\bviewBox="([^"]*)"/', $match[1], $box) === 1 ? ' viewBox="'.$box[1].'"' : '';
                $this->symbols[$id] = '<symbol id="'.$id.'"'.$viewBox.'>'.$inner.'</symbol>';
            }

            return '<svg'.$match[1].'><use href="#'.$id.'"/></svg>';
        }, $html);

        $slim = $slim === null ? $html : $slim;
        $slim = str_replace(['<!--[if BLOCK]><![endif]-->', '<!--[if ENDBLOCK]><![endif]-->'], '', $slim);
        $squeezed = preg_replace('/\s{2,}/', ' ', $slim);

        return $squeezed === null ? $slim : trim($squeezed);
    }

    /** The icons the pieces point at, drawn nowhere. */
    public function sprite(): string
    {
        if ($this->symbols === []) {
            return '';
        }

        return '<svg aria-hidden="true" focusable="false" style="position:absolute;width:0;height:0;overflow:hidden">'.implode('', $this->symbols).'</svg>';
    }
}
