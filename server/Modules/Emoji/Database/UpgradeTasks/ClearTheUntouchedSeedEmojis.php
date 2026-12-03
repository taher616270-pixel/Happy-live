<?php

namespace Modules\Emoji\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-10: the emojis are not seeded any more (their 631 pictures were never in a repository). An install that got them from the old
 * seed (data/emojis.json, data/cats.json) keeps only what an admin made or changed:
 *
 *  - an emoji is removed when it is one of the seeded rows (same id) and EVERY column still holds what the seed put there (the timestamps are not
 *    compared); a row the admin edited, or added (an id the seed never had), is not touched;
 *  - a seeded category is removed when it still equals its seed row and no emoji is left in it. The category of type "default" stays (the rooms
 *    put an emoji with no category in it).
 *
 * What is removed is first copied to f_emoji__emojis_seed_backup and f_emoji__emoji_categories_seed_backup (made by 2026_11_10_100000). A second
 * run finds nothing left to remove.
 */
class ClearTheUntouchedSeedEmojis implements FeatureUpgradeTask
{
    private const EMOJI_COLUMNS = ['pid', 'name', 'emoji', 't_length', 'enable', 'sort', 'name_en', 'emoji_category_id', 'image_type', 'addtime'];

    /** @param ?string $seedDir where the old seed files are (null: the ones that ship with the feature); a test points it at its own */
    public function __construct(private readonly ?string $seedDir = null)
    {
    }

    public function run(): int
    {
        foreach (['emojis', 'emoji_categories', 'f_emoji__emojis_seed_backup', 'f_emoji__emoji_categories_seed_backup'] as $table) {
            if (! Schema::hasTable($table)) {
                return 0;
            }
        }

        return DB::transaction(function (): int {
            $removed = 0;

            $removed += $this->clearEmojis();
            $removed += $this->clearCategories();

            return $removed;
        });
    }

    private function seed(string $file): array
    {
        $rows = [];
        foreach (json_decode((string) file_get_contents(($this->seedDir ?? __DIR__ . '/../Seeders/data') . '/' . $file), true, 512, JSON_THROW_ON_ERROR) as $row) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    private function same(mixed $a, mixed $b): bool
    {
        return ($a === null || $a === '' ? null : (string) $a) === ($b === null || $b === '' ? null : (string) $b);
    }

    private function clearEmojis(): int
    {
        $seed = $this->seed('emojis.json');
        $ids = [];
        foreach (DB::table('emojis')->whereIn('id', array_keys($seed))->get() as $row) {
            $row = (array) $row;
            foreach (self::EMOJI_COLUMNS as $column) {
                if (! $this->same($row[$column] ?? null, $seed[(int) $row['id']][$column] ?? null)) {
                    continue 2;
                }
            }
            $ids[] = (int) $row['id'];
        }

        return $this->remove('emojis', 'f_emoji__emojis_seed_backup', $ids);
    }

    private function clearCategories(): int
    {
        $seed = $this->seed('cats.json');
        $ids = [];
        foreach (DB::table('emoji_categories')->whereIn('id', array_keys($seed))->where('type', '!=', 'default')->get() as $row) {
            $row = (array) $row;
            $wanted = $seed[(int) $row['id']];
            $titleSame = json_decode((string) $row['title'], true) == json_decode((string) $wanted['title'], true);
            if ($titleSame && $row['type'] === $wanted['type'] && (int) $row['sort'] === (int) $wanted['sort']
                && DB::table('emojis')->where('emoji_category_id', $row['id'])->doesntExist()) {
                $ids[] = (int) $row['id'];
            }
        }

        return $this->remove('emoji_categories', 'f_emoji__emoji_categories_seed_backup', $ids);
    }

    /** @param list<int> $ids */
    private function remove(string $table, string $backup, array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            $list = implode(',', array_map('intval', $chunk));
            DB::statement("INSERT IGNORE INTO `{$backup}` SELECT * FROM `{$table}` WHERE `id` IN ({$list})");
            DB::table($table)->whereIn('id', $chunk)->delete();
        }

        return count($ids);
    }
}
