<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the week was on this server BEFORE it became Sunday to Saturday for everyone. The reader of the one-off scripts that freeze the
 * week that is open when the change ships (RetireWeekSettings and deploy/oneoff). The migration 2026_12_03_100000_freeze_the_open_week_once_for_the_fixed_sunday_week
 * carries its own copy, because a migration names no application code (FreezeMigrationCopiesAgreeWithTheOriginalsTest keeps the two the same): nothing else may read it.
 *
 * Order: the backup that RetireWeekSettings (run by hand after the upgrade) made, FIRST when it exists (a row planted in `settings` afterwards must not change what the week was), then the live `settings` row (a server the retiring has not reached yet),
 * (table `retired_week_settings_backup_20261023`: source = the table the row came from, `settings` before `configs`; name; value kept verbatim;
 * the newest row of a name wins), then the old default: Monday to Sunday.
 *
 * `source` says where the START came from ('settings' | 'backup' | 'default'): the start is the anchor, the end is a day name read the same way.
 */
final class LegacyWeekSetting
{
    public const BACKUP = 'retired_week_settings_backup_20261023';

    private const DAYS = ['SUNDAY', 'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];

    /** @return array{start: string, end: string, source: string} start and end are upper-case day names (Carbon constant names) */
    public static function read(): array
    {
        [$start, $source] = self::find('week_start', 'MONDAY');
        [$end] = self::find('week_end', 'SUNDAY');

        return ['start' => $start, 'end' => $end, 'source' => $source];
    }

    /** @return array{0: string, 1: string} the day and where it came from */
    private static function find(string $name, string $default): array
    {
        if (Schema::hasTable(self::BACKUP)) {
            foreach (['settings', 'configs'] as $source) {
                $day = self::day(DB::table(self::BACKUP)->where('source', $source)->where('name', $name)->orderByDesc('id')->value('value'));
                if ($day !== null) {
                    return [$day, 'backup'];
                }
            }
        }

        if (Schema::hasTable('settings')) {
            $day = self::day(DB::table('settings')->where('key', $name)->value('value'));
            if ($day !== null) {
                return [$day, 'settings'];
            }
        }

        return [$default, 'default'];
    }

    /** a stored value is a day name in any case, or it is not a value at all */
    private static function day(mixed $value): ?string
    {
        $day = strtoupper(trim((string) $value));

        return in_array($day, self::DAYS, true) ? $day : null;
    }
}
