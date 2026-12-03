<?php

namespace Modules\Moment\Admin;

use App\Admin\Grid\KitCell;
use Illuminate\Support\Facades\Blade;

/**
 * The description of a moment in a panel list: a short text stays as the kit's cut text; a longer one is a kit fold (a native details) whose
 * summary is the cut text and whose body is the whole text, so the admin can always read all of what a user posted.
 */
final class DescriptionCell
{
    public const CUT = 40;

    public static function html(?string $text): string
    {
        $text = trim((string) $text);
        if (mb_strlen($text) <= self::CUT) {
            return KitCell::trunc($text, self::CUT);
        }

        return Blade::render(
            '<x-panel.fold :title="$short"><x-panel.detail-list :items="$items" /></x-panel.fold>',
            ['short' => mb_substr(preg_replace('/\s+/u', ' ', $text), 0, self::CUT) . '…', 'items' => [[__('Description'), $text, 'text']]]
        );
    }
}
