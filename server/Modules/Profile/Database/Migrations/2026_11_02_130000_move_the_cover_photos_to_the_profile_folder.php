<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The profile photo is the base's and stays in avatars/. The cover photos (the gallery rows) are the profile's own files and live in the
 * folder its upload scope declares: profile/. A cover that was uploaded before sits in avatars/: its file is copied to profile/, the row
 * follows, and only then is the old file removed. A file that is not there (or cannot be copied) leaves its row and its old path alone, so a
 * cover never points at nothing. Running it again moves nothing more.
 */
return new class extends Migration
{
    private const FROM = 'avatars/';

    private const TO = 'profile/';

    public function up(): void
    {
        if (! Schema::hasTable('profile_gallaries')) {
            return;
        }
        $disk = Storage::disk($this->webDisk());

        DB::table('profile_gallaries')->where('img', 'like', self::FROM . '%')->orderBy('id')->chunkById(200, function ($rows) use ($disk) {
            foreach ($rows as $row) {
                $new = self::TO . substr((string) $row->img, strlen(self::FROM));
                try {
                    if (! $disk->exists($row->img)) {
                        continue;
                    }
                    if (! $disk->exists($new) && ! $disk->copy($row->img, $new)) {
                        Log::warning('cover move: copy failed', ['id' => $row->id, 'from' => $row->img]);

                        continue;
                    }
                    DB::table('profile_gallaries')->where('id', $row->id)->update(['img' => $new]);
                    $disk->delete($row->img);
                } catch (\Throwable $e) {
                    Log::warning('cover move: left as it was', ['id' => $row->id, 'error' => $e->getMessage()]);
                }
            }
        });
    }

    /** the disk the web files live on: the default one when it has a public url, else 'public' */
    private function webDisk(): string
    {
        $default = (string) config('filesystems.default', 'local');

        return config('filesystems.disks.' . $default . '.url') ? $default : 'public';
    }

    public function down(): void
    {
    }
};
