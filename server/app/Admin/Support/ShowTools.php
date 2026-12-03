<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * The buttons of a laravel-admin Show page (List / Edit / Delete) drawn with the panel kit. laravel-admin builds them as HTML strings with
 * its own button classes and a right-floated group, which is why they used to sit over the title; the show panel view (vendor/admin/show/panel)
 * puts them in the card's actions and this turns each into a kit button. Classes that other code hangs a click on (the delete button's
 * "<id>-delete") are kept as they are.
 */
final class ShowTools
{
    private const TONES = ['btn-danger' => 'pnl-btn--danger', 'btn-primary' => 'pnl-btn--primary', 'btn-default' => 'pnl-btn--secondary'];

    public static function kit(string $html): string
    {
        $html = preg_replace('~<div class="btn-group pull-right"[^>]*>\s*(.*?)\s*</div>~s', '$1', $html) ?? $html;

        return (string) preg_replace_callback('~class="([^"]*\bbtn\b[^"]*)"~', function (array $m): string {
            $kept = [];
            $tone = 'pnl-btn--secondary';
            foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $class) {
                if (isset(self::TONES[$class])) {
                    $tone = self::TONES[$class];
                } elseif (! in_array($class, ['btn', 'btn-sm', 'btn-xs'], true)) {
                    $kept[] = $class;
                }
            }

            return 'class="' . implode(' ', array_merge(['pnl-btn', 'pnl-btn--sm', $tone], $kept)) . '"';
        }, $html);
    }
}
