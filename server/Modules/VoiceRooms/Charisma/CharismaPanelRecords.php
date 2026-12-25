<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Charisma;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;

/**
 * Who owns the panel rows of the parts the rooms took in (feature_panel_rows). The panel hides a page that a feature which is off recorded, even when
 * the rooms recorded the same page: a record of an old add-on that is not on takes the page out of the menu, so it becomes the rooms'.
 */
final class CharismaPanelRecords
{
    /**
     * Hourly. The old charisma cannot be installed beside the rooms, but its migrations run before the install is refused and record the levels page
     * as its own. While the old add-on is on, its records are its own and stay.
     */
    public static function takeBack(): void
    {
        if (! CharismaRegistrar::oldAddonActive()) {
            self::take(['charizma']);
        }
    }

    /**
     * A record only: no menu row, permission or role link is created, changed or removed. The section an add-on recorded ("Other") is the base's: that
     * record goes.
     *
     * @param list<string> $slugs
     */
    public static function take(array $slugs): void
    {
        $moved = DB::transaction(function () use ($slugs): int {
            $rows = DB::table('feature_panel_rows')->whereIn('feature_slug', $slugs)->get(['id', 'kind', 'ref_key']);
            foreach ($rows as $row) {
                $drop = str_starts_with((string) $row->ref_key, 'section:')
                    || DB::table('feature_panel_rows')->where(['feature_slug' => 'voice_rooms', 'kind' => $row->kind, 'ref_key' => $row->ref_key])->exists();
                $drop
                    ? DB::table('feature_panel_rows')->where('id', $row->id)->delete()
                    : DB::table('feature_panel_rows')->where('id', $row->id)->update(['feature_slug' => 'voice_rooms']);
            }

            return $rows->count();
        });
        if ($moved > 0) {
            PanelMenuGate::forget();
        }
    }
}
