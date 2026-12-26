<?php

namespace App\Support\Access;

use App\Models\User;

/**
 * Marks the links and buttons on an admin page that would only answer "403" for this user
 * (attribute data-no-access; resources/css/app.css hides or flattens them). It works from the
 * page's own HTML and the PermissionCatalog, so every page is covered without a permission
 * check around each button. This is only for show: AdminAccess is what blocks the request.
 *
 *  - a form the user may not send: a bare button (Delete, Approve) disappears; a form with
 *    fields or a table keeps them readable and loses its submit buttons
 *  - a link that is an action (Edit, Add…) disappears; any other link stays as plain text
 */
class HideForbidden
{
    /** A tag's attributes, where a value may itself contain ">" (Alpine expressions). */
    private const ATTRS = '(?:"[^"]*"|\'[^\']*\'|[^\'">])*+';

    private const ACTION_WORD = '/^\W*(edit|delete|remove|add|new|create|export|download|import|upload|manage|approve|reject|settings|print|invoice|refund|adjust|duplicate|bulk|configure|access)\b/i';

    public static function apply(string $html, User $user): string
    {
        $base = parse_url(route('admin.dashboard'), PHP_URL_PATH);
        $memo = [];
        $may = function (string $url, string $method) use ($user, $base, &$memo): bool {
            $url = html_entity_decode($url, ENT_QUOTES);
            $path = (string) parse_url($url, PHP_URL_PATH);
            $host = parse_url($url, PHP_URL_HOST);
            if (($path !== $base && ! str_starts_with($path, $base . '/')) || ($host && $host !== request()->getHost())) {
                return true; // not an admin address
            }

            return $memo["{$method} {$path}"] ??= Access::canUrl($user, $path, $method);
        };

        $out = preg_replace_callback('~(<form\b' . self::ATTRS . ')>(.*?)</form>~is', function ($m) use ($may) {
            if (! preg_match('~\saction="([^"]+)"~i', $m[1], $a)) {
                return $m[0];
            }
            $method = preg_match('~\smethod="(\w+)"~i', $m[1], $x) ? strtoupper($x[1]) : 'GET';
            if (preg_match('~name="_method"\s+value="(\w+)"~i', $m[2], $x)) {
                $method = strtoupper($x[1]);
            }
            if ($may($a[1], $method)) {
                return $m[0];
            }
            if (! preg_match('~<(?:select|textarea|table)\b|<input\b(?![^>]*\stype="(?:hidden|submit)")~i', $m[2])) {
                return $m[1] . ' data-no-access>' . $m[2] . '</form>';
            }

            return $m[1] . '>' . preg_replace_callback('~<button\b' . self::ATTRS . '(?=>)~i',
                fn ($b) => preg_match('~\stype="(?:button|reset)"~i', $b[0]) ? $b[0] : $b[0] . ' data-no-access', $m[2]) . '</form>';
        }, $html) ?? $html;

        return preg_replace_callback('~(<a\b' . self::ATTRS . ')>(.*?)</a>~is', function ($m) use ($may) {
            if (! preg_match('~\shref="([^"]+)"~i', $m[1], $a) || $may($a[1], 'GET')) {
                return $m[0];
            }
            $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES));
            $action = $text === '' ? ! str_contains($m[2], '<img') : (bool) preg_match(self::ACTION_WORD, $text);

            return $m[1] . ($action ? ' data-no-access' : ' data-no-access=text tabindex=-1') . '>' . $m[2] . '</a>';
        }, $out) ?? $out;
    }
}
