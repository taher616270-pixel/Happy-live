<?php

namespace Modules\PaymentGateways\Support;

use Illuminate\Support\HtmlString;

/**
 * A translated sentence that names English things (Webhook, Dashboard, Stripe, Developers) inside right-to-left text: each English run is wrapped
 * in its own left-to-right <bdi>, so the browser never shuffles the words around it, and the sentences go on separate lines (a short line reads
 * better than one long mixed one). A left-to-right language gets the text as it is. Everything is escaped.
 */
final class IsolatedText
{
    private const RTL = ['ar', 'he', 'fa', 'ur'];

    public static function of(string $text): HtmlString
    {
        $sentences = preg_split('/(?<=\.)\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
        $rtl = in_array(app()->getLocale(), self::RTL, true);

        $lines = array_map(function (string $sentence) use ($rtl): string {
            if (! $rtl) {
                return e($sentence);
            }

            return implode('', array_map(
                fn (string $part): string => preg_match('/^[A-Za-z0-9]/', $part) ? '<bdi dir="ltr">' . e($part) . '</bdi>' : e($part),
                preg_split('/([A-Za-z0-9][A-Za-z0-9 ._:\/-]*[A-Za-z0-9]|[A-Za-z0-9])/', $sentence, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY)
            ));
        }, $sentences);

        return new HtmlString(implode('<br>', $lines));
    }
}
