<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The agencies split, card 5: the target settings page (agency-target-settings), its menu row and its permission
 * (agencies.browse-target-settings, the same name: the roles' grants name it) are the Targets feature's now, and so is delete-target (card
 * 9b: the permission of a level's generic delete). On a server that already
 * has them recorded as the agencies', this moves the record to Targets in feature_panel_rows - so switching Targets off hides the row,
 * and removing it takes what is its own. It moves records and nothing else: nobody gains or loses a right.
 *
 * Guarded: a record of these keys owned by a third feature is not the agencies' to give - the migration stops and says so.
 */
return new class extends Migration {
    private const FROM = 'agencies';

    private const TO = 'targets';

    /** @var list<array{0: string, 1: string}> kind, ref_key */
    private const ROWS = [['permission', 'agencies.browse-target-settings'], ['menu', 'agency-target-settings'], ['permission', 'delete-target']];

    public function up(): void
    {
        $this->move(self::FROM, self::TO);
    }

    public function down(): void
    {
        $this->move(self::TO, self::FROM);
    }

    private function move(string $from, string $to): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        DB::transaction(function () use ($from, $to) {
            foreach (self::ROWS as [$kind, $key]) {
                $owners = DB::table('feature_panel_rows')->where('kind', $kind)->where('ref_key', $key)->lockForUpdate()->pluck('feature_slug')->all();
                $strangers = array_diff($owners, [$from, $to]);
                if ($strangers !== []) {
                    throw new RuntimeException("feature_panel_rows: {$kind} '{$key}' is recorded for " . implode(', ', $strangers) . " - not {$from}'s to give to {$to}; settle it by hand");
                }
                if (! in_array($from, $owners, true)) {
                    continue;
                }
                if (in_array($to, $owners, true)) {
                    DB::table('feature_panel_rows')->where(['feature_slug' => $from, 'kind' => $kind, 'ref_key' => $key])->delete();
                } else {
                    DB::table('feature_panel_rows')->where(['feature_slug' => $from, 'kind' => $kind, 'ref_key' => $key])->update(['feature_slug' => $to]);
                }
            }
        });
    }
};
