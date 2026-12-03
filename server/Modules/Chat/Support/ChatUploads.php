<?php

namespace Modules\Chat\Support;

use App\Services\Media\MediaFileService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChatUploads
{
    private const TABLE = 'f_chat__uploads';

    private const EXTENSIONS = [
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
        'video' => ['mp4', 'mov', 'm4v', 'webm'],
        'audio' => ['mp3', 'wav', 'm4a', 'aac', 'ogg'],
    ];

    public static function kindOfType(?string $type): string
    {
        return $type === 'video' ? 'video' : (in_array($type, ['image', 'img', 'gif'], true) ? 'image' : 'audio');
    }

    public static function record(int $userId, string $objectName): void
    {
        DB::table(self::TABLE)->updateOrInsert(
            ['object_name' => $objectName],
            ['user_id' => $userId, 'created_at' => now()],
        );
    }

    public static function candidates(string $ref): array
    {
        $ref = trim($ref);
        if ($ref === '') {
            return [];
        }
        $disk = Storage::disk(MediaFileService::webDisk());
        $paths = [];
        if (preg_match('#^https?://#i', $ref)) {
            $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
            $own = array_filter([
                strtolower((string) parse_url((string) $disk->url(''), PHP_URL_HOST)),
                strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
            ]);
            if ($host === '' || ! in_array($host, $own, true)) {
                return [];
            }
            $path = ltrim((string) parse_url($ref, PHP_URL_PATH), '/');
            $paths[] = $path;
            $prefix = trim((string) parse_url((string) $disk->url(''), PHP_URL_PATH), '/');
            if ($prefix !== '' && str_starts_with($path, $prefix . '/')) {
                $paths[] = substr($path, strlen($prefix) + 1);
            }
        } else {
            $paths[] = ltrim($ref, '/');
        }

        return array_values(array_filter($paths, fn ($p) => $p !== ''
            && ! str_contains($p, '..')
            && ! preg_match('#[^A-Za-z0-9_\-./]#', $p)));
    }

    public static function registered(array $paths): array
    {
        return $paths === [] ? [] : DB::table(self::TABLE)->whereIn('object_name', $paths)->pluck('object_name')->all();
    }

    public static function ownedPath(int $userId, string $ref, string $kind): ?string
    {
        $paths = array_values(array_filter(
            self::candidates($ref),
            fn ($p) => in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), self::EXTENSIONS[$kind] ?? [], true),
        ));
        if ($paths === []) {
            return null;
        }

        return DB::table(self::TABLE)->where('user_id', $userId)->whereIn('object_name', $paths)->value('object_name');
    }

    public static function deletable(array $refs, array $exceptMessageIds): array
    {
        $names = [];
        foreach (array_unique(array_filter(array_map('strval', $refs))) as $ref) {
            foreach (self::candidates($ref) as $path) {
                $names[$path] = true;
            }
        }
        $registered = $names === [] ? [] : DB::table(self::TABLE)->whereIn('object_name', array_keys($names))->pluck('object_name')->all();

        return array_values(array_filter($registered, fn ($name) => ! self::usedElsewhere($name, $exceptMessageIds)));
    }

    private static function usedElsewhere(string $name, array $exceptMessageIds): bool
    {
        $in = fn ($q, $col) => $q->where(fn ($w) => $w->where($col, $name)->orWhereRaw('RIGHT(' . $col . ', ?) = ?', [strlen($name) + 1, '/' . $name]));

        $messages = DB::table('chat_messages')->tap(fn ($q) => $in($q, 'file'));
        $albums = DB::table('message_albums')->tap(fn ($q) => $in($q, 'file'));
        if ($exceptMessageIds !== []) {
            $messages->whereNotIn('id', $exceptMessageIds);
            $albums->whereNotIn('chat_message_id', $exceptMessageIds);
        }

        return $messages->exists() || $albums->exists();
    }
}
