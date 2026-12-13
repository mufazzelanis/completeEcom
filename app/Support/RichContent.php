<?php

namespace App\Support;

/**
 * Sanitizes rich-editor HTML (pages, blog posts, product descriptions, landing pages, SEO
 * collections) and repairs the two ways a paste into the editor breaks a page:
 *
 * 1. HTML pasted as text. Pasting HTML source into the visual mode (not the code view) stores
 *    it as text, `&lt;h2&gt;Title&lt;/h2&gt;`, and the page shows the raw tags (live: Terms &
 *    Conditions). Escaped tags are turned back into real ones BEFORE the purifier runs, so the
 *    result is still sanitized exactly like anything typed in the code view.
 *
 * 2. A copied page's theme carried along. Copying from another web page brings its colours and
 *    fonts as inline styles on every paragraph, e.g. `<p style="color:rgba(255,255,255,.8);
 *    background-color:rgb(16,28,44);font-size:13px">` (live: Privacy Policy showed dark bars with
 *    its headings invisible). Those properties are dropped from block elements (p, div); the
 *    editor's own colour/size tools style a <span>, which is left alone, so deliberate
 *    highlights survive. text-align / padding / margin on blocks stay too.
 */
class RichContent
{
    private const TAGS = 'h[1-6]|p|div|span|br|hr|b|strong|i|em|u|s|strike|sub|sup|a|ul|ol|li|blockquote|pre|code|img|table|thead|tbody|tr|td|th';

    private const BLOCK_THEME_PROPS = ['color', 'background-color', 'background', 'font-family', 'font-size'];

    public static function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        return self::stripBlockTheme(clean(self::unescapeTypedHtml($html), 'rich_content'));
    }

    /** `&lt;h2&gt;` → `<h2>` when the content is clearly HTML that was pasted as text. */
    public static function unescapeTypedHtml(string $html): string
    {
        $pattern = '/&lt;(\/?(?:' . self::TAGS . ')\b(?:(?!&gt;).){0,500}?)&gt;/is';
        // two or more escaped tags: real prose that merely mentions "<p>" once is left alone
        if (preg_match_all($pattern, $html) < 2) {
            return $html;
        }
        // the editor wrapped every typed line in its own <div>/<p> (and blank lines in <br>):
        // drop those real wrappers first, or a typed <ul> and its <li>s end up in separate
        // blocks and the purifier throws the list structure away
        $html = preg_replace('#</?(?:div|p)\b[^>]*>|<br\s*/?>#i', "\n", $html) ?? $html;
        $html = preg_replace_callback($pattern, fn ($m) => '<' . html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '>', $html) ?? $html;

        // the text around those tags was escaped once more on the way in ("Terms &amp;amp; Conditions")
        return preg_replace('/&amp;(amp|lt|gt|quot|apos|nbsp|#\d+|#x[0-9a-f]+);/i', '&$1;', $html) ?? $html;
    }

    /** Drop pasted colour / background / font from block elements' style attributes. */
    public static function stripBlockTheme(string $html): string
    {
        return preg_replace_callback('/<(p|div)\b([^>]*?)\sstyle="([^"]*)"/i', function ($m) {
            $kept = [];
            foreach (explode(';', html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8')) as $decl) {
                $prop = strtolower(trim(strstr($decl, ':', true) ?: ''));
                if ($prop !== '' && !in_array($prop, self::BLOCK_THEME_PROPS, true)) {
                    $kept[] = trim($decl);
                }
            }
            $style = $kept ? ' style="' . htmlspecialchars(implode(';', $kept) . ';', ENT_QUOTES, 'UTF-8') . '"' : '';

            return '<' . $m[1] . $m[2] . $style;
        }, $html) ?? $html;
    }
}
