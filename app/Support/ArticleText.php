<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Article text is plain text with three marks, so nothing the author types can become markup:
 * a blank line starts a paragraph, a line starting with "## " is a heading, lines starting with "- " are a list.
 */
class ArticleText
{
    public static function html(?string $text): HtmlString
    {
        $html = '';
        foreach (preg_split('/\R{2,}/u', trim(str_replace("\r\n", "\n", (string) $text))) as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn ($l) => $l !== ''));
            if (! $lines) {
                continue;
            }
            if (count($lines) === 1 && str_starts_with($lines[0], '## ')) {
                $html .= '<h2>'.e(substr($lines[0], 3)).'</h2>';
            } elseif (! array_filter($lines, fn ($l) => ! str_starts_with($l, '- '))) {
                $html .= '<ul>'.implode('', array_map(fn ($l) => '<li>'.e(substr($l, 2)).'</li>', $lines)).'</ul>';
            } else {
                $html .= '<p>'.implode('<br>', array_map('e', $lines)).'</p>';
            }
        }

        return new HtmlString($html);
    }
}
