<?php

declare(strict_types=1);

namespace Modules\Banners\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puts back what migration 2026_11_09_100000 changed, from the two tables it copied first. It touches a row only while that row is still exactly
 * as the migration left it (the same banner, the place it was moved to, and the end, duration, unit and status of the backup): a row that was
 * changed since (lengthened by a payment, switched off, moved by hand) is counted in `skipped` and left alone, and so is a row that was deleted
 * since. A row the migration itself removed when it merged two places of one banner comes back only while the row it was merged into is still
 * as the migration left it. A request's notes go back only while they are still what the migration wrote. The backups are never deleted; a
 * second run changes nothing. Run it with Modules/Banners/Database/Scripts/restore_places_20261109.php (a dry run unless --apply).
 */
final class PlacesRestore
{
    public const DISPLAYS_BACKUP = 'home_carousel_displays_backup_20261109';

    public const REQUESTS_BACKUP = 'superadmin_banner_requests_backup_20261109';

    private const TIME_FIELDS = ['end_at', 'duration', 'duration_unit', 'status'];

    /** @return array{displays: int, inserted: int, skipped: int, requests: int} what was (or, with $apply false, would be) put back, and what was left alone */
    public static function run(bool $apply): array
    {
        $out = ['displays' => 0, 'inserted' => 0, 'skipped' => 0, 'requests' => 0];

        if (Schema::hasTable(self::DISPLAYS_BACKUP)) {
            DB::transaction(function () use ($apply, &$out) {
                $backups = DB::table(self::DISPLAYS_BACKUP)->orderBy('id')->get()->keyBy('id');
                // by id too: an id a row of another banner took since is a row that is there, not a row that is gone
                $rows = DB::table('home_carousel_displays')->whereIn('id', $backups->keys()->all())->orWhereIn('home_carousel_id', $backups->pluck('home_carousel_id')->unique()->all())->lockForUpdate()->get()->keyBy('id');
                $updates = [];
                $inserts = [];

                foreach ($backups as $id => $backup) {
                    $now = $rows->get($id);
                    if ($now !== null) {
                        if ($now->display_type === $backup->display_type && self::asBacked($now, $backup)) {
                            continue;
                        }
                        if ((int) $now->home_carousel_id === (int) $backup->home_carousel_id && $now->display_type === $backup->moved_to && self::asBacked($now, $backup)) {
                            $updates[] = $backup;
                        } else {
                            $out['skipped']++;
                        }

                        continue;
                    }
                    // a row the merge removed: back only while the row it was merged into is still as the migration left it
                    $into = $rows->first(fn ($row) => (int) $row->home_carousel_id === (int) $backup->home_carousel_id && $row->display_type === $backup->moved_to
                        && $backups->has($row->id) && self::asBacked($row, $backups->get($row->id)));
                    if ($into === null) {
                        $out['skipped']++;

                        continue;
                    }
                    $inserts[] = $backup;
                }

                $out['displays'] = count($updates);
                $out['inserted'] = count($inserts);
                if ($apply) {
                    foreach ($updates as $backup) {
                        DB::table('home_carousel_displays')->where('id', $backup->id)->update(['display_type' => $backup->display_type]);
                    }
                    foreach ($inserts as $backup) {
                        DB::table('home_carousel_displays')->insert([
                            'id' => $backup->id, 'home_carousel_id' => $backup->home_carousel_id, 'display_type' => $backup->display_type,
                            'created_at' => $backup->created_at, 'updated_at' => $backup->updated_at,
                        ] + array_intersect_key((array) $backup, array_flip(self::TIME_FIELDS)));
                    }
                }
            });
        }

        if (Schema::hasTable(self::REQUESTS_BACKUP)) {
            foreach (DB::table(self::REQUESTS_BACKUP)->orderBy('id')->get() as $backup) {
                $current = DB::table('superadmin_banner_requests')->where('id', $backup->id)->value('notes');
                if ($current === null || $current === $backup->notes) {
                    continue;
                }
                if ($current !== $backup->notes_to) {
                    $out['skipped']++;

                    continue;
                }
                $out['requests']++;
                $apply && DB::table('superadmin_banner_requests')->where('id', $backup->id)->update(['notes' => $backup->notes]);
            }
        }

        return $out;
    }

    /** whether the end, the duration, the unit and the status are those of the backup (the values are compared as text: the database hands decimals and dates back in its own shape) */
    private static function asBacked(object $row, object $backup): bool
    {
        foreach (self::TIME_FIELDS as $field) {
            if ((string) $row->{$field} !== (string) $backup->{$field}) {
                return false;
            }
        }

        return true;
    }
}
