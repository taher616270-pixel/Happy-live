<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The version a phone compares ("did the colours change since I fetched them?") lives in the settings FILE (storage/app/settings.json):
     * app-check's cache_update.colors and color_time and the palette.version of the colours answer are read from it, and a save in the panel
     * moves it there. reduce_panel_colors_to_six moved it in the settings TABLE, which nothing reads, so a phone that had fetched the old
     * colours was never told to fetch the six. This moves both of its keys (colors_updated_at, color_setting_updated_at) to one new number in
     * the file, strictly past what the file and the table hold, and gives the table's two rows the same number.
     *
     * A migration runs with nothing but the database (it reads no application class), so the file is written the way the application writes
     * it: under the lock file beside it, through a temp file in the same folder and a rename. A request that saves another key meanwhile
     * loses nothing. It does not stay quiet when the file cannot be written: a migration that publishes nothing is the fault it repairs.
     */
    private const KEYS = ['colors_updated_at', 'color_setting_updated_at'];

    public function up(): void
    {
        $next = $this->moveTheFile($this->heldByTheTable());

        if (Schema::hasTable('settings')) {
            DB::transaction(function () use ($next): void {
                $now = now();
                foreach (self::KEYS as $key) {
                    if (DB::table('settings')->where('key', $key)->exists()) {
                        DB::table('settings')->where('key', $key)->update(['value' => (string) $next, 'updated_at' => $now]);
                    } else {
                        DB::table('settings')->insert(['key' => $key, 'value' => (string) $next, 'created_at' => $now, 'updated_at' => $now]);
                    }
                }
            });
        }
        Cache::forget('all_settings');
    }

    public function down(): void
    {
    }

    /** the highest version the table's two rows hold (0 when it has none) */
    private function heldByTheTable(): int
    {
        if (! Schema::hasTable('settings')) {
            return 0;
        }

        return (int) DB::table('settings')->whereIn('key', self::KEYS)->pluck('value')->map(fn ($value) => (int) $value)->max();
    }

    /** @return int the version the file holds now */
    private function moveTheFile(int $held): int
    {
        $path = (string) (config('app.settings_path') ?: storage_path('app/settings.json'));
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        if (! is_dir($dir) || ! is_writable($dir)) {
            throw new RuntimeException("The settings file's folder ({$dir}) is missing or not writable: the colours version cannot reach the apps.");
        }

        $lock = @fopen($path . '.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException("The settings file cannot be locked ({$path}.lock): the colours version cannot reach the apps.");
        }

        try {
            $current = $this->read($path);
            $previous = max($held, ...array_map(fn (string $key): int => (int) ($current[$key] ?? 0), self::KEYS));
            $next = max(time(), $previous + 1);
            foreach (self::KEYS as $key) {
                $current[$key] = $next;
            }
            $this->write($path, $current);

            return $next;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** the file as the application reads it: the old public/settings.json answers while the file is not there yet */
    private function read(string $path): array
    {
        $source = is_file($path) ? $path : public_path('settings.json');
        if (! is_file($source)) {
            return [];
        }
        $decoded = json_decode((string) @file_get_contents($source), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function write(string $path, array $data): void
    {
        $encoded = json_encode($data);
        $temp = tempnam(dirname($path), 'set');
        if ($encoded === false || $temp === false || @file_put_contents($temp, $encoded) === false) {
            is_string($temp) && @unlink($temp);

            throw new RuntimeException("The settings file ({$path}) cannot be written: the colours version cannot reach the apps.");
        }
        // the temp file is created private; the file it replaces keeps the mode it had, so the process that serves the app can still read it
        is_file($path) && @chmod($temp, fileperms($path) & 0777);
        if (! @rename($temp, $path)) {
            @unlink($temp);

            throw new RuntimeException("The settings file ({$path}) cannot be replaced: the colours version cannot reach the apps.");
        }
    }
};
