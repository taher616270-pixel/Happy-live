<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uploaded files that must survive a redeploy.
 *
 * The live host's container disk is replaced on every deploy and is not
 * writable by the web user, so a picture uploaded in the panel (or a file
 * uploaded from the app) vanished from the panel and the app alike after
 * the next publish. The database is the one store that survives, so the
 * public/admin/image/video disks write here (see DatabaseFilesystemAdapter
 * and config/filesystems.php) and /storage/... is served from here when
 * the file is not on disk.
 */
final class DurableUploads
{
    private static bool $ready = false;

    public static function ensureTable(): bool
    {
        if (self::$ready) {
            return true;
        }
        try {
            if (! Schema::hasTable('durable_uploads')) {
                Schema::create('durable_uploads', function (Blueprint $table) {
                    $table->id();
                    $table->string('path')->unique();
                    $table->string('mime')->nullable();
                    $table->unsignedBigInteger('size')->default(0);
                    $table->longText('data');
                    $table->timestamps();
                });
            }
            self::$ready = true;
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#/+#', '/', $path) ?? $path;

        return trim($path, '/');
    }

    public static function put(string $path, string $contents): void
    {
        if (! self::ensureTable()) {
            throw new \RuntimeException('durable uploads table unavailable');
        }
        $path = self::normalize($path);
        $mime = null;
        if (class_exists(\finfo::class)) {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: null;
        }
        DB::table('durable_uploads')->updateOrInsert(
            ['path' => $path],
            [
                'mime' => $mime,
                'size' => strlen($contents),
                'data' => base64_encode($contents),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    /** @return array{data:string,mime:?string,size:int,updated_at:?string}|null */
    public static function get(string $path): ?array
    {
        if (! self::ensureTable()) {
            return null;
        }
        $row = DB::table('durable_uploads')->where('path', self::normalize($path))->first();
        if ($row === null) {
            return null;
        }
        $data = base64_decode((string) $row->data, true);

        return [
            'data' => $data === false ? '' : $data,
            'mime' => $row->mime,
            'size' => (int) $row->size,
            'updated_at' => $row->updated_at,
        ];
    }

    public static function exists(string $path): bool
    {
        return self::ensureTable()
            && DB::table('durable_uploads')->where('path', self::normalize($path))->exists();
    }

    public static function delete(string $path): void
    {
        if (self::ensureTable()) {
            DB::table('durable_uploads')->where('path', self::normalize($path))->delete();
        }
    }

    public static function deletePrefix(string $prefix): void
    {
        if (! self::ensureTable()) {
            return;
        }
        $prefix = self::normalize($prefix);
        DB::table('durable_uploads')
            ->where('path', $prefix)
            ->orWhere('path', 'like', $prefix . '/%')
            ->delete();
    }

    /** @return list<array{path:string,size:int,mime:?string,updated_at:?string}> */
    public static function listPrefix(string $prefix): array
    {
        if (! self::ensureTable()) {
            return [];
        }
        $prefix = self::normalize($prefix);
        $query = DB::table('durable_uploads')->orderBy('path');
        if ($prefix !== '') {
            $query->where(fn ($q) => $q->where('path', $prefix)->orWhere('path', 'like', $prefix . '/%'));
        }

        return $query->get(['path', 'size', 'mime', 'updated_at'])
            ->map(fn ($r) => [
                'path' => (string) $r->path,
                'size' => (int) $r->size,
                'mime' => $r->mime,
                'updated_at' => $r->updated_at,
            ])
            ->all();
    }
}
