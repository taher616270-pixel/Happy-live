<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use Modules\Vip\Support\Privileges\PrivilegeSwitches;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** PrivilegeSwitches over user_privilege_switches (unique user_id + type): one row per user and type, absent = ON. */
final class EloquentPrivilegeSwitches implements PrivilegeSwitches
{
    public function isOn(int $userId, int $type): bool
    {
        $row = DB::table('user_privilege_switches')->where('user_id', $userId)->where('type', $type)->value('is_on');

        return $row === null ? true : (bool) $row;
    }

    public function offTypes(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $out = [];
        try {
            $rows = DB::table('user_privilege_switches')->whereIn('user_id', $userIds)->whereIn('type', \Modules\Vip\Support\Privileges\PrivilegeKinds::enforced())->where('is_on', 0)->get(['user_id', 'type']);
        } catch (QueryException $e) {
            // code deployed before its migration: every behaviour path asks the Gate, so a missing table must answer 'nobody switched
            // anything off' (what every answer was before this table), never a 500. Anything else is a real failure.
            self::onlyMissingTable($e);
            Log::error('user_privilege_switches missing: every privilege answers ON', ['error' => $e->getMessage()]);

            return [];
        }
        foreach ($rows as $row) {
            $out[(int) $row->user_id][(int) $row->type] = true;
        }

        return $out;
    }

    public function set(int $userId, int $type, bool $on): void
    {
        // Phase 1: the record is NOT authoritative yet (the pack still is), so a missing table (code deployed before its migration) or a
        // lock timeout must never fail the user's tap. It is logged and the backfill script closes the gap.
        try {
            // one statement on the unique key: two taps at once end in one row with the last answer, never a duplicate or a failed tap
            DB::statement(
                'INSERT INTO user_privilege_switches (user_id, type, is_on, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE is_on = VALUES(is_on), updated_at = NOW()',
                [$userId, $type, $on ? 1 : 0]
            );
            // the icon and the coloured name of the identity follow his switch
            \App\Support\IdentityAttributes::changed($userId);
        } catch (QueryException $e) {
            self::onlyMissingTable($e);   // a deadlock (1213) rolled the whole transaction back: it must reach the caller, not look like a success
            Log::error('user_privilege_switches not written (phase 1, the pack stays authoritative)', ['user_id' => $userId, 'type' => $type, 'error' => $e->getMessage()]);
        }
    }

    /** only 'table does not exist' (1146) is tolerated; a deadlock, a lock wait or anything else is rethrown */
    private static function onlyMissingTable(QueryException $e): void
    {
        if ((int) ($e->errorInfo[1] ?? 0) !== 1146) {
            throw $e;
        }
    }
}
