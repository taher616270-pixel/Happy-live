<?php

declare(strict_types=1);

namespace App\Admin\Grid;

use Illuminate\Support\Facades\Blade;

/**
 * The kit inside a laravel-admin grid or show cell (docs/PANEL-UI-KIT.md): a cell's display() closure answers markup, and this is where that
 * markup comes from - the kit's own components rendered, never a hand-written AdminLTE label, Bootstrap button or inline style. Every text is
 * escaped by the component.
 */
final class KitCell
{
    /** A kit badge (tone neutral | accent | success | warning | danger | info). */
    public static function badge(?string $text, string $tone = 'neutral', bool $dot = false): string
    {
        return Blade::render('<x-panel.badge :tone="$tone" :dot="$dot">{{ $text }}</x-panel.badge>', ['text' => (string) $text, 'tone' => $tone, 'dot' => $dot]);
    }

    /** @param iterable<string> $texts several badges of one tone, side by side */
    public static function badges(iterable $texts, string $tone = 'neutral'): string
    {
        $out = '';
        foreach ($texts as $text) {
            $out .= self::badge($text, $tone);
        }

        return $out === '' ? '' : '<span class="pnl-badges">' . $out . '</span>';
    }

    /** A long text cut at $chars characters with an ellipsis (one line, never a sideways scroll); the cell is empty (a dash) when there is no text. $ltr keeps a link or an id left-to-right. */
    public static function trunc(?string $text, int $chars = 60, bool $ltr = false): string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return '<span class="pnl-dash">—</span>';
        }
        $text = preg_replace('/\s+/u', ' ', $text);
        $cut = mb_strlen($text) > $chars ? rtrim(mb_substr($text, 0, max(1, $chars))) . '…' : $text;

        return '<span class="pnl-trunc"' . ($ltr ? ' dir="ltr"' : ' dir="auto"') . '>' . e($cut) . '</span>';
    }

    /** A moment in the panel's one format (KitDate), on one line. */
    public static function when(?\Carbon\CarbonInterface $moment): string
    {
        return \App\Admin\Support\KitDate::html($moment);
    }

    /**
     * Small counts side by side, each with its icon and a tooltip that says what it counts (the word is never only the icon): the cell of a send
     * ("1 sent, 0 failed") in one line. @param array<int, array{icon:string, count:int, tone:string, title:string}> $parts tone success | danger | neutral
     */
    public static function tally(array $parts): string
    {
        $out = '';
        foreach ($parts as $part) {
            $out .= sprintf(
                '<span class="pnl-tally__part pnl-tally__part--%s" title="%s"><i class="%s" aria-hidden="true"></i><bdi dir="ltr" class="pnl-num">%s</bdi><span class="pnl-sr">%s</span></span>',
                e($part['tone']), e($part['title']), e($part['icon']), e(number_format((int) $part['count'])), e($part['title'])
            );
        }

        return '<span class="pnl-tally">' . $out . '</span>';
    }

    /**
     * An amount: the number in Latin digits with thousands separators (left to right inside a right-to-left row) and, when $iconUrl is a safe address, a small
     * currency icon on the same line, centred on the digits. No icon (none given, or an address SafeUrl refuses) = the number alone. $alt is the icon's text for a screen
     * reader; leave it empty when a word beside the amount already says what it is (the icon is then decorative). A whole number shows no decimals, a fraction up to two
     * (trailing zeros dropped); something that is not a number shows a dash. $n, $iconUrl and $alt are escaped here.
     */
    public static function amount(mixed $n, ?string $iconUrl = null, string $alt = ''): string
    {
        if (! is_int($n) && ! is_float($n) && ! (is_string($n) && is_numeric($n))) {
            return '<span class="pnl-amount"><bdi dir="ltr" class="pnl-num">&mdash;</bdi></span>';
        }

        $value = (float) $n;
        $text = $value == floor($value) && abs($value) < 1e15
            ? number_format($value, 0, '.', ',')
            : rtrim(rtrim(number_format($value, 2, '.', ','), '0'), '.');

        $safe = $iconUrl === null ? null : \App\Admin\Support\SafeUrl::of($iconUrl);
        $icon = $safe === null ? '' : sprintf('<img class="pnl-amount__ic" src="%s" alt="%s" loading="lazy" decoding="async">', e($safe), e($alt));

        return '<span class="pnl-amount">' . $icon . '<bdi dir="ltr" class="pnl-num">' . e($text) . '</bdi></span>';
    }

    /** A key, an id, a url: kit inline code (monospace, LTR). */
    public static function code(?string $text): string
    {
        return Blade::render('<x-panel.code :text="$text" />', ['text' => (string) $text]);
    }

    /** Yes / No as a success / neutral badge with its word (the colour is never the only signal). */
    public static function yesNo(bool $value): string
    {
        return self::badge($value ? __('Yes') : __('No'), $value ? 'success' : 'neutral', true);
    }

    /**
     * A switch in a table cell that saves by itself (panel-kit.js, data-ajax-toggle): a change sends $field=1|0 and the panel's CSRF token to $url
     * with $method and answers with the reply's message as a toast; a failed request puts the switch back. $locked draws it disabled (it cannot be changed) with $hint as its tooltip. The reply is {status: bool, message: string}.
     */
    public static function toggle(bool $checked, string $url, string $label, string $field = 'enable', string $method = 'PUT', bool $locked = false, ?string $hint = null): string
    {
        $safe = \App\Admin\Support\SafeUrl::of($url);
        if ($safe === null) {
            return self::yesNo($checked);
        }

        return sprintf(
            '<label class="pnl-switch"%s><input type="checkbox" data-ajax-toggle data-url="%s" data-method="%s" data-field="%s" data-error="%s" aria-label="%s"%s%s><i></i></label>',
            $hint !== null ? ' title="' . e($hint) . '"' : '', e($safe), e(strtoupper($method)), e($field), e(__('Something went wrong')), e($label), $checked ? ' checked' : '', $locked ? ' disabled' : ''
        );
    }

    /** A link drawn as a small secondary kit button; $blank opens it in a new tab. */
    public static function link(string $url, string $text, ?string $icon = null, bool $blank = false): string
    {
        $safe = \App\Admin\Support\SafeUrl::of($url);
        if ($safe === null) {
            return '<span>' . e($text) . '</span>';
        }

        return sprintf(
            '<a class="pnl-btn pnl-btn--secondary pnl-btn--sm" href="%s"%s>%s<span>%s</span></a>',
            e($safe),
            $blank ? ' target="_blank" rel="noopener"' : '',
            $icon ? '<i class="' . e($icon) . '" aria-hidden="true"></i>' : '',
            e($text)
        );
    }

    /** @param array<string, mixed> $pairs label => value, as the kit's label/value list */
    public static function details(array $pairs): string
    {
        $items = [];
        foreach ($pairs as $label => $value) {
            $items[] = [(string) $label, is_scalar($value) || $value === null ? $value : json_encode($value, JSON_UNESCAPED_UNICODE)];
        }

        return Blade::render('<x-panel.detail-list :items="$items" />', ['items' => $items]);
    }
}
