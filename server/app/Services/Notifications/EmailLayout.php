<?php

namespace App\Services\Notifications;

use App\Admin\Support\SafeUrl;
use App\Support\PanelTheme;

/**
 * The one HTML of a notification email, read by the mail that is sent and by the preview on the template's edit screen, so what the admin sees is
 * what arrives: the logo, a big header, the message and the app's name, painted with the colours of Settings > App colors (PanelTheme::mail(): an e-mail cannot read a CSS variable). Every text is escaped (a message is text, never markup) and there is no link
 * and no tracking pixel; the only picture is the logo, an address the panel itself built.
 */
final class EmailLayout
{
    public static function html(string $header, string $text, string $appName, ?string $logoUrl = null, ?string $language = null): string
    {
        $logo = SafeUrl::of($logoUrl);
        $rtl = $language !== null && \App\Models\Language::isRtl($language);
        $paint = PanelTheme::mail();
        $out = '<div dir="' . ($rtl ? 'rtl' : 'ltr') . '" style="text-align:' . ($rtl ? 'right' : 'left') . ';font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:' . $paint['text'] . ';background:' . $paint['card'] . ';max-width:560px;margin:0 auto;padding:24px">';
        if ($logo !== null && $logo !== '') {
            $out .= '<p style="margin:0 0 20px"><img src="' . e($logo) . '" alt="' . e($appName) . '" height="48" style="height:48px;max-width:200px;border:0"></p>';
        }
        if (trim($header) !== '') {
            $out .= '<h1 style="margin:0 0 16px;font-size:24px;line-height:1.3">' . e($header) . '</h1>';
        }
        $out .= '<p style="margin:0 0 24px">' . nl2br(e($text)) . '</p>'
            . '<p style="margin:0;color:' . $paint['muted'] . ';font-size:12px">' . e($appName) . '</p></div>';

        return $out;
    }
}
