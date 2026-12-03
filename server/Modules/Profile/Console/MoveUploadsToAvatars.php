<?php

namespace Modules\Profile\Console;

use App\Helpers\Common;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The upload folder of the profile pictures is `avatars`: this moves what is already
 * on the disk and rewrites the paths that name it. Run once per server, by hand, in a maintenance window; without --apply it only counts.
 *
 *  - files: the folder on the web-served disk, and the same folder stranded on the private local disk, move to `avatars/` (a name that
 *    is already taken stops the whole run before anything moves);
 *  - paths: every text column that holds the old folder as the start of a stored file path (`<old>/x.jpg`), inside a JSON/text value
 *    (`"<old>/x.jpg"`), or in a storage URL (`/storage/<old>/x.jpg`) is rewritten.
 * Re-running after a stop finishes the rest and reports zero when nothing is left.
 */
class MoveUploadsToAvatars extends Command
{
    protected $signature = 'profile:move-uploads-to-avatars {--apply : Move the files and rewrite the paths (without it nothing is changed)}';

    protected $description = 'Move the old users upload folder to storage/app/public/avatars and rewrite the stored paths that name it';

    private const OLD = 'profile';

    private const NEW = 'avatars';

    /** Tables whose text is configuration or framework state, never an uploaded file path. */
    private const SKIP_TABLES = ['migrations', 'jobs', 'failed_jobs', 'cache', 'cache_locks', 'sessions', 'password_resets', 'password_reset_tokens'];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $web = Common::webDisk();

        $plan = $this->plan($web);
        if ($plan['conflicts'] !== []) {
            $this->error(count($plan['conflicts']) . ' file(s) already exist under ' . self::NEW . '/; nothing was moved. First:');
            foreach (array_slice($plan['conflicts'], 0, 20) as $c) {
                $this->line('  ' . $c);
            }

            return self::FAILURE;
        }
        $this->info(count($plan['moves']) . ' file(s) to move' . ($apply ? '' : ' (dry run)'));

        if ($apply) {
            foreach ($plan['moves'] as [$fromDisk, $from, $to]) {
                $this->moveFile($fromDisk, $from, $web, $to);
            }
            foreach (array_unique(array_column($plan['moves'], 0)) as $fromDisk) {
                if (Storage::disk($fromDisk)->allFiles(self::OLD) === []) {
                    Storage::disk($fromDisk)->deleteDirectory(self::OLD);
                }
            }
        }

        $total = 0;
        foreach ($this->columns() as [$table, $column, $type]) {
            $count = $this->rewrite($table, $column, $type, $apply);
            if ($count > 0) {
                $this->line(sprintf('  %s.%s: %d row(s)', $table, $column, $count));
                $total += $count;
            }
        }
        $this->info($total . ' stored path(s) ' . ($apply ? 'rewritten' : 'to rewrite (dry run)'));

        return self::SUCCESS;
    }

    /** @return array{moves: list<array{0:string,1:string,2:string}>, conflicts: list<string>} */
    private function plan(string $web): array
    {
        $moves = [];
        $conflicts = [];
        $taken = [];
        $disks = array_values(array_unique([$web, 'local']));
        foreach ($disks as $diskName) {
            $disk = Storage::disk($diskName);
            foreach ($disk->allFiles(self::OLD) as $path) {
                $to = self::NEW . '/' . substr($path, strlen(self::OLD) + 1);
                if (isset($taken[$to]) || Storage::disk($web)->exists($to)) {
                    $conflicts[] = "{$diskName}:{$path} -> {$to}";

                    continue;
                }
                $taken[$to] = true;
                $moves[] = [$diskName, $path, $to];
            }
        }

        return ['moves' => $moves, 'conflicts' => $conflicts];
    }

    private function moveFile(string $fromDisk, string $from, string $toDisk, string $to): void
    {
        if ($fromDisk === $toDisk) {
            Storage::disk($fromDisk)->move($from, $to);

            return;
        }
        $stream = Storage::disk($fromDisk)->readStream($from);
        Storage::disk($toDisk)->writeStream($to, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        Storage::disk($fromDisk)->delete($from);
    }

    /** @return list<array{0:string,1:string,2:string}> table, column, data type */
    private function columns(): array
    {
        $rows = DB::select(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND (DATA_TYPE IN (\'text\', \'mediumtext\', \'longtext\', \'json\')
                OR (DATA_TYPE IN (\'varchar\', \'char\') AND CHARACTER_MAXIMUM_LENGTH >= 12))
             ORDER BY TABLE_NAME, ORDINAL_POSITION',
            [DB::getDatabaseName()]
        );
        $out = [];
        foreach ($rows as $r) {
            if (in_array($r->t, self::SKIP_TABLES, true) || str_starts_with($r->t, 'admin_') || str_starts_with($r->t, 'telescope_')) {
                continue;
            }
            $out[] = [$r->t, $r->c, $r->d];
        }

        return $out;
    }

    private function rewrite(string $table, string $column, string $type, bool $apply): int
    {
        $t = '`' . str_replace('`', '``', $table) . '`';
        $c = '`' . str_replace('`', '``', $column) . '`';
        $old = self::OLD;
        $new = self::NEW;
        $count = 0;

        // 1) the whole value is a stored file path of the old folder
        $file = '^' . $old . '/([^/]+/)*[^/ ]+\.[A-Za-z0-9]{2,5}$';
        $count += $this->countThenUpdate($apply, "SELECT COUNT(*) FROM {$t} WHERE {$c} LIKE ? AND {$c} REGEXP ?", "UPDATE {$t} SET {$c} = CONCAT(?, SUBSTRING({$c}, ?)) WHERE {$c} LIKE ? AND {$c} REGEXP ?", [$old . '/%', $file], [$new . '/', strlen($old) + 2, $old . '/%', $file]);

        // 2) the path inside a longer text or JSON value ("<old>/x.jpg" quoted, plain or with the slash escaped) and storage URLs
        foreach ([['"' . $old . '/', '"' . $new . '/'], ['"' . $old . '\\/', '"' . $new . '\\/'], ['/storage/' . $old . '/', '/storage/' . $new . '/']] as [$from, $to]) {
            $count += $this->countThenUpdate($apply, "SELECT COUNT(*) FROM {$t} WHERE INSTR({$c}, ?) > 0", "UPDATE {$t} SET {$c} = REPLACE({$c}, ?, ?) WHERE INSTR({$c}, ?) > 0", [$from], [$from, $to, $from]);
        }

        return $count;
    }

    /** @param list<string> $countBindings @param list<string|int> $updateBindings */
    private function countThenUpdate(bool $apply, string $countSql, string $updateSql, array $countBindings, array $updateBindings): int
    {
        $n = (int) (array_values((array) DB::selectOne($countSql, $countBindings))[0] ?? 0);
        if ($apply && $n > 0) {
            DB::update($updateSql, $updateBindings);
        }

        return $n;
    }
}
