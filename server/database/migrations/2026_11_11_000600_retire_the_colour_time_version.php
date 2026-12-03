<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * color_setting_updated_at was a second version of the colours, "the colour time": app-check compared a phone's color_time with it, and the page
     * of the app's settings moved it on every save of the page, a colour in the save or not, so a changed support number made every phone fetch the
     * colours again. color_time is answered from the colours version (colors_updated_at) now. Nothing reads or writes the colour time any more, and
     * a copy nobody moves only goes stale, so this takes it out of the settings FILE (storage/app/settings.json; the table's two rows went with
     * remove_the_last_unread_colour_rows). colors_updated_at is not touched, so no phone is told to fetch anything.
     *
     * A migration runs with nothing but the database (it reads no application class), so the file is written the way the application writes it:
     * under the lock file beside it, through a temp file in the same folder and a rename. A request that saves another key meanwhile loses
     * nothing. A file that does not hold the key is not written at all, one that is not a JSON object is left as it is, and the old
     * public/settings.json (which the application reads only while the file is not there) is never written. It does not stay quiet when it cannot
     * write the file it found the key in: the application cannot save a setting there either.
     */
    private const KEY = 'color_setting_updated_at';

    public function up(): void
    {
        $path = (string) (config('app.settings_path') ?: storage_path('app/settings.json'));

        // the common case, and every new install: nothing to take out, so nothing is locked or written
        if ($this->without($this->read($path)) === null) {
            return;
        }

        $lock = @fopen($path . '.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException("The settings file cannot be locked ({$path}.lock): the colour time cannot be taken out of it.");
        }

        try {
            // read again under the lock: a request may have written the file since
            $kept = $this->without($this->read($path));
            if ($kept !== null) {
                $this->write($path, $kept);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function down(): void
    {
    }

    /**
     * @param  array<string, mixed>|null  $file
     * @return array<string, mixed>|null the file without the key; null when there is nothing to take out
     */
    private function without(?array $file): ?array
    {
        if ($file === null || ! array_key_exists(self::KEY, $file)) {
            return null;
        }
        unset($file[self::KEY]);

        return $file;
    }

    /** @return array<string, mixed>|null the file's content; null when there is no file or it is not a JSON object */
    private function read(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) @file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function write(string $path, array $data): void
    {
        $encoded = json_encode($data);
        $temp = tempnam(dirname($path), 'set');
        if ($encoded === false || $temp === false || @file_put_contents($temp, $encoded) === false) {
            is_string($temp) && @unlink($temp);

            throw new RuntimeException("The settings file ({$path}) cannot be written: the colour time cannot be taken out of it.");
        }
        // the temp file is created private; the file it replaces keeps the mode it had, so the process that serves the app can still read it
        @chmod($temp, is_file($path) ? fileperms($path) & 0777 : 0644);
        if (! @rename($temp, $path)) {
            @unlink($temp);

            throw new RuntimeException("The settings file ({$path}) cannot be replaced: the colour time cannot be taken out of it.");
        }
    }
};
