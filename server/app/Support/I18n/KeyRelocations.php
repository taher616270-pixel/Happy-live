<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use Illuminate\Support\Facades\DB;

/**
 * A feature's words that used to sit in a base language group (resources/lang/<code>/api.php, dashboard.php ...) live in the
 * feature's own namespace now (Modules/<X>/Resources/lang/<code>/api.php, asked for as `<x>::api.key`). A translation an admin
 * edited is stored under the key's identity (namespace, group, key), so on a server that already holds such rows the edit would be
 * left behind under the old identity and the text would fall back to the file.
 *
 * A feature lists what it took over in Resources/lang-moves.json: {"<group>": ["<key>", ...]} (the same group name, the same dotted
 * key). Every sync copies the texts nobody wrote by file from the old identity to the new one: a text already written under the new
 * identity wins, the old row is never touched (a key two features took over is copied to both), and a second run changes nothing.
 */
final class KeyRelocations
{
    public const FILE = 'lang-moves.json';

    private const CHUNK = 500;

    /**
     * @param  array<string, string>  $moduleLangDirs  namespace => absolute Resources/lang directory
     * @return list<string> the languages whose texts changed
     */
    public static function run(array $moduleLangDirs): array
    {
        $changed = [];
        foreach ($moduleLangDirs as $namespace => $langDir) {
            $file = dirname($langDir) . '/' . self::FILE;
            if (! is_file($file)) {
                continue;
            }
            $map = json_decode((string) file_get_contents($file), true);
            if (! is_array($map)) {
                continue;
            }
            foreach ($map as $group => $keys) {
                if (! is_string($group) || ! is_array($keys)) {
                    continue;
                }
                foreach (array_chunk(array_values(array_filter($keys, 'is_string')), self::CHUNK) as $chunk) {
                    foreach (self::copyChunk((string) $namespace, $group, $chunk) as $code) {
                        $changed[$code] = true;
                    }
                }
            }
        }

        $codes = array_keys($changed);
        foreach ($codes as $code) {
            TranslationBundle::publish($code);
        }

        return $codes;
    }

    /** @return list<string> */
    private static function copyChunk(string $namespace, string $group, array $keys): array
    {
        $oldHashes = [];
        foreach ($keys as $key) {
            $oldHashes[TranslationText::keyHash(null, $group, $key)] = $key;
        }

        $old = DB::table('translation_keys')->where('kind', TranslationKey::KIND_UI)->whereIn('key_hash', array_keys($oldHashes))->get()->keyBy('key_hash');
        if ($old->isEmpty()) {
            return [];
        }

        $edited = DB::table('translation_values')->whereIn('key_id', $old->pluck('id')->all())->where('origin', '<>', TranslationValue::ORIGIN_FILE)->get()->groupBy('key_id');
        if ($edited->isEmpty()) {
            return [];
        }

        $changed = [];
        $now = now();
        foreach ($old as $oldHash => $row) {
            $values = $edited->get($row->id);
            if ($values === null || $values->isEmpty()) {
                continue;
            }

            $newHash = TranslationText::keyHash($namespace, $group, $oldHashes[$oldHash]);
            $newId = DB::table('translation_keys')->where('kind', TranslationKey::KIND_UI)->where('key_hash', $newHash)->value('id');
            if ($newId === null) {
                $copy = (array) $row;
                unset($copy['id']);
                $newId = DB::table('translation_keys')->insertGetId(array_merge($copy, [
                    'namespace' => $namespace, 'key_hash' => $newHash, 'created_at' => $now, 'updated_at' => $now,
                ]));
            }

            $have = DB::table('translation_values')->where('key_id', $newId)->get()->keyBy('language_code');
            foreach ($values as $value) {
                $current = $have->get($value->language_code);
                if ($current !== null && (int) $current->origin !== TranslationValue::ORIGIN_FILE) {
                    continue;
                }
                $fields = [
                    'text' => $value->text, 'origin' => $value->origin, 'reviewed' => $value->reviewed, 'quarantined' => $value->quarantined,
                    'source_hash' => $value->source_hash, 'run_id' => $value->run_id, 'updated_by' => $value->updated_by, 'updated_at' => $now,
                ];
                if ($current === null) {
                    DB::table('translation_values')->insert($fields + ['key_id' => $newId, 'language_code' => $value->language_code, 'created_at' => $now]);
                } else {
                    DB::table('translation_values')->where('id', $current->id)->update($fields);
                }
                $changed[$value->language_code] = true;
            }
        }

        return array_keys($changed);
    }
}
