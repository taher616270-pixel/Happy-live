<?php

namespace Modules\GamesUtd\Support;

use Illuminate\Support\Facades\Cache;
use Modules\GamesUtd\Entities\AllGame;
use App\Support\I18n\Translated;

/**
 * The enabled games as pictures for another feature's page (games.enabled_icons): id, name in the reader's language,
 * icon url and order. A game is listed when it is enabled and has a link and a picture.
 *
 * The list is cached per language and size. Saving or deleting a game drops every cached list; a changed translation
 * shows within TTL.
 */
final class EnabledIcons
{
    public const DEFAULT_LIMIT = 8;
    public const MAX_LIMIT = 50;
    private const TTL = 600;
    private const VERSION = 'games.enabled_icons.version';

    /** @return list<array{id: int, name: string, icon: string, order: int}> */
    public function list(int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $version = (string) Cache::rememberForever(self::VERSION, fn (): string => (string) hrtime(true));
        $key = 'games.enabled_icons.' . $version . '.' . app()->getLocale() . '.' . $limit;

        return Cache::remember($key, self::TTL, fn (): array => $this->read($limit));
    }

    /** Makes every cached list stale: the next read builds a new version. */
    public static function forget(): void
    {
        Cache::forget(self::VERSION);
    }

    /** @return list<array{id: int, name: string, icon: string, order: int}> */
    private function read(int $limit): array
    {
        $games = AllGame::query()
            ->select(['id', 'name', 'image'])
            ->where('is_enable', true)
            ->where(fn ($q) => $q->whereNotNull('url')->where('url', '!=', ''))
            ->where(fn ($q) => $q->whereNotNull('image')->where('image', '!=', ''))
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $names = Translated::many($games, 'name');

        $out = [];
        foreach ($games as $i => $game) {
            $out[] = [
                'id' => (int) $game->id,
                'name' => $names[$game->id] ?? '',
                'icon' => (string) getImagePath($game->image),
                'order' => $i + 1,
            ];
        }

        return $out;
    }
}
