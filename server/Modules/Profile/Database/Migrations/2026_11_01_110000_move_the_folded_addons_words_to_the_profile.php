<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The words of the three folded add-ons (social::, useruid::, personaldata::) are the profile's now (profile::). A server that had them
 * installed holds their rows in translation_keys under the old namespaces. A text an admin wrote moves to the same key under `profile`
 * (a text already written under `profile` wins; nothing of the admin is lost); the old row, with its values, then goes: the next sync
 * reads every file text from the profile's own files. Running it again changes nothing.
 */
return new class extends Migration {
    private const OLD = ['social', 'useruid', 'personaldata'];

    // written out (a migration runs with nothing but the database): translation_keys.kind UI, translation_values.origin FILE
    private const KIND_UI = 1;

    private const ORIGIN_FILE = 1;

    public function up(): void
    {
        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
            return;
        }

        $touched = false;
        DB::table('translation_keys')->where('kind', self::KIND_UI)->whereIn('namespace', self::OLD)->orderBy('id')->chunkById(200, function ($rows) use (&$touched) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row) {
                    $this->move($row);
                });
                $touched = true;
            }
        });

        // the app's words changed: raise both versions of the two languages so the next request builds the bundle again (what a publish does)
        if ($touched && Schema::hasTable('translation_versions')) {
            foreach (['ar', 'en'] as $code) {
                foreach ([1, 2] as $scope) {
                    DB::table('translation_versions')->upsert(
                        [['language_code' => $code, 'scope' => $scope, 'version' => 1, 'updated_at' => now()]],
                        ['language_code', 'scope'],
                        ['version' => DB::raw('version + 1'), 'updated_at' => now()]
                    );
                    Cache::forget("i18n.ver.{$code}.{$scope}");
                }
            }
        }
    }

    public function down(): void
    {
        // nothing to undo: the old namespaces do not exist any more
    }

    private function move(object $row): void
    {
        $edited = DB::table('translation_values')->where('key_id', $row->id)->where('origin', '<>', self::ORIGIN_FILE)->get();

        if ($edited->isNotEmpty()) {
            $newHash = sha1('profile|' . ($row->group_name ?? '') . '|' . $row->key_text);
            $newId = DB::table('translation_keys')->where('kind', self::KIND_UI)->where('key_hash', $newHash)->value('id');
            if ($newId === null) {
                $copy = (array) $row;
                unset($copy['id']);
                $newId = DB::table('translation_keys')->insertGetId(array_merge($copy, [
                    'namespace' => 'profile', 'key_hash' => $newHash, 'feature_slug' => 'profile', 'created_at' => now(), 'updated_at' => now(),
                ]));
            }
            $have = DB::table('translation_values')->where('key_id', $newId)->get()->keyBy('language_code');
            foreach ($edited as $value) {
                $current = $have->get($value->language_code);
                if ($current !== null && (int) $current->origin !== self::ORIGIN_FILE) {
                    continue;
                }
                $fields = [
                    'text' => $value->text, 'origin' => $value->origin, 'reviewed' => $value->reviewed, 'quarantined' => $value->quarantined,
                    'source_hash' => $value->source_hash, 'run_id' => $value->run_id, 'updated_by' => $value->updated_by, 'updated_at' => now(),
                ];
                if ($current === null) {
                    DB::table('translation_values')->insert($fields + ['key_id' => $newId, 'language_code' => $value->language_code, 'created_at' => now()]);
                } else {
                    DB::table('translation_values')->where('id', $current->id)->update($fields);
                }
            }
        }

        DB::table('translation_values')->where('key_id', $row->id)->delete();
        DB::table('translation_keys')->where('id', $row->id)->delete();
    }
};
