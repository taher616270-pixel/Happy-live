<?php

declare(strict_types=1);

namespace Modules\Live\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * One-time: copies the live broadcasts that are rows of `rooms` (type 'live') into `f_live__streams`, with the SAME id.
 *
 *   php artisan live:copy-streams            dry run: what would be copied, what would collide
 *   php artisan live:copy-streams --apply    copies; writes the ids it inserted to storage/app/live-copy/<time>.json
 *   php artisan live:copy-streams --undo     deletes exactly the ids of the last copy file (or --file=...), nothing else
 *
 * The rooms are not touched (the voice rooms' clean-up removes the live rows afterwards, in its own step). A stream whose id is already in
 * f_live__streams is left as it is and not counted as copied, so a second --apply copies only what is new and an --undo never removes a stream
 * the new routes created. After the copy the next id is set a million above both tables' highest, so a stream created later never takes an id
 * a room has.
 */
class CopyLiveStreams extends Command
{
    protected $signature = 'live:copy-streams {--apply : write the copy} {--undo : remove what the last copy inserted} {--file= : the copy file --undo reads} {--chunk=500}';

    protected $description = 'One-time: copy the live rows of rooms into f_live__streams with the same id (dry run unless --apply; --undo reverses the last copy)';

    public const GAP = 1000000;

    public function handle(): int
    {
        if (! Schema::hasTable('f_live__streams') || ! Schema::hasTable('rooms')) {
            $this->error('f_live__streams or rooms is missing: run the migrations first.');

            return self::FAILURE;
        }

        return $this->option('undo') ? $this->undo() : $this->copy();
    }

    private function copy(): int
    {
        $apply = (bool) $this->option('apply');
        $chunk = max(1, (int) $this->option('chunk'));
        $total = (int) DB::table('rooms')->where('type', 'live')->count();
        $already = (int) DB::table('f_live__streams')->whereIn('id', DB::table('rooms')->where('type', 'live')->select('id'))->count();

        $this->line(sprintf('%s: %d live rows in rooms, %d already in f_live__streams, %d to copy.', $apply ? 'APPLY' : 'DRY RUN', $total, $already, $total - $already));

        $copied = [];
        DB::table('rooms')->where('type', 'live')->orderBy('id')->chunkById($chunk, function ($rooms) use ($apply, &$copied) {
            $ids = $rooms->pluck('id')->all();
            $present = DB::table('f_live__streams')->whereIn('id', $ids)->pluck('id')->flip();
            $rows = [];
            foreach ($rooms as $room) {
                if (isset($present[$room->id])) {
                    continue;
                }
                $rows[] = self::map($room);
            }
            if ($rows !== [] && $apply) {
                DB::table('f_live__streams')->insert($rows);
                $this->copyAdmins(array_column($rows, 'id'));
                $this->copySeats(array_column($rows, 'id'));
            }
            foreach ($rows as $row) {
                $copied[] = $row['id'];
            }
        });

        if (! $apply) {
            $this->info('Nothing written. Run with --apply to copy ' . count($copied) . ' stream(s).');

            return self::SUCCESS;
        }

        $next = self::nextId();
        // ALTER TABLE commits: never inside a caller's transaction (a test wraps its rows in one)
        if (DB::transactionLevel() === 0) {
            DB::statement('ALTER TABLE f_live__streams AUTO_INCREMENT = ' . $next);
        }

        $dir = storage_path('app/live-copy');
        File::ensureDirectoryExists($dir);
        $file = $dir . '/' . now()->format('Ymd-His') . '.json';
        File::put($file, json_encode(['copied_at' => now()->toIso8601String(), 'ids' => $copied], JSON_PRETTY_PRINT));
        $this->info(sprintf('Copied %d stream(s); next stream id %d. Undo file: %s', count($copied), $next, $file));

        return self::SUCCESS;
    }

    /** the admins of the streams just copied (room_administrators => f_live__stream_admins), same user, powers and dates; undo removes them with their stream (cascade) */
    private function copyAdmins(array $streamIds): void
    {
        if (! Schema::hasTable('f_live__stream_admins') || ! Schema::hasTable('room_administrators')) {
            return;
        }
        $rows = [];
        foreach (DB::table('room_administrators')->whereIn('room_id', $streamIds)->orderBy('id')->get() as $a) {
            $rows[] = [
                'stream_id' => (int) $a->room_id,
                'user_id' => (int) $a->user_id,
                'permissions' => $a->permissions ?? null,
                'assigned_by' => $a->assigned_by,
                'assigned_at' => $a->assigned_at,
                'created_at' => $a->created_at,
                'updated_at' => $a->updated_at,
            ];
        }
        foreach (array_chunk($rows, 500) as $part) {
            DB::table('f_live__stream_admins')->insertOrIgnore($part);
        }
    }

    /** the guest seats of the streams just copied (room_microphones => f_live__stream_seats); two old rows on one position keep the first; undo removes them with their stream (cascade) */
    private function copySeats(array $streamIds): void
    {
        if (! Schema::hasTable('f_live__stream_seats') || ! Schema::hasTable('room_microphones')) {
            return;
        }
        $rows = [];
        foreach (DB::table('room_microphones')->whereIn('room_id', $streamIds)->orderBy('id')->get() as $m) {
            $rows[] = [
                'stream_id' => (int) $m->room_id,
                'position' => (int) $m->position,
                'user_id' => $m->user_id !== null && (int) $m->user_id > 0 ? (int) $m->user_id : null,
                'status' => (string) ($m->status ?? '0'),
                'created_at' => $m->created_at,
                'updated_at' => $m->updated_at,
            ];
        }
        foreach (array_chunk($rows, 500) as $part) {
            DB::table('f_live__stream_seats')->insertOrIgnore($part);
        }
    }

    private function undo(): int
    {
        $file = (string) $this->option('file');
        if ($file === '') {
            $files = glob(storage_path('app/live-copy/*.json')) ?: [];
            sort($files);
            $file = (string) end($files);
        }
        if ($file === '' || ! is_file($file)) {
            $this->error('No copy file to undo (give --file=...).');

            return self::FAILURE;
        }

        $ids = json_decode((string) file_get_contents($file), true)['ids'] ?? null;
        if (! is_array($ids)) {
            $this->error("{$file} is not a copy file.");

            return self::FAILURE;
        }

        $removed = 0;
        foreach (array_chunk($ids, 1000) as $part) {
            $removed += DB::table('f_live__streams')->whereIn('id', $part)->delete();
        }
        File::move($file, $file . '.undone');
        $this->info("Removed {$removed} of " . count($ids) . ' stream(s) the copy inserted.');

        return self::SUCCESS;
    }

    /** the id the next stream gets: a million above the highest id of both tables */
    public static function nextId(): int
    {
        return max((int) DB::table('rooms')->max('id'), (int) DB::table('f_live__streams')->max('id')) + self::GAP;
    }

    /** a live row of rooms as a f_live__streams row (the id and the dates are the room's) */
    public static function map(object $room): array
    {
        return [
            'id' => (int) $room->id,
            'owner_id' => (int) $room->uid,
            'numid' => $room->numid,
            'title' => (string) $room->room_name,
            'cover' => $room->room_cover,
            'intro' => $room->room_description,
            'status' => (int) ($room->room_status ?? 1),
            'is_live' => (bool) $room->is_live,
            'is_broadcasting' => (bool) $room->is_broadcasting,
            'live_viewers_total' => (int) ($room->live_viewers_total ?? 0),
            'session' => max(0, (int) ($room->session ?? 0)),
            'diamonds' => max(0, (int) ($room->target_lifetime_diamonds ?? 0)),
            'pin' => (bool) ($room->pin ?? 0),
            'is_top' => (int) ($room->is_top ?? 2),
            'hot' => (int) ($room->hot ?? 0),
            'hour_hot' => (int) ($room->hour_hot ?? 0),
            'is_comment_closed' => (bool) ($room->is_comment_closed ?? 0),
            'chat_tabs_enabled' => (bool) ($room->chat_tabs_enabled ?? 0),
            'created_at' => $room->created_at,
            'updated_at' => $room->updated_at,
        ];
    }
}
