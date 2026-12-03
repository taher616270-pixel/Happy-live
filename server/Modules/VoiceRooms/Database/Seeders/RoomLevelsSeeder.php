<?php

namespace Modules\VoiceRooms\Database\Seeders;

use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\TranslationRejected;
use App\Support\I18n\TranslationWriter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\VoiceRooms\Entities\RoomLevelTier;

/**
 * The room ladder the voice rooms own in the shared `level_tiers` table (type 4): the 10 levels of the Meow Live demo, from
 * data/room_level_tiers.json (level, exp threshold, badge image, the name in English and Arabic). Fills only an empty ladder; a type that already has rows is
 * left exactly as it is, the ladder is edited on the room-levels screen and an install's own curve must survive every re-seed.
 * (The demo has no room reward interval, so none is seeded.)
 */
class RoomLevelsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('level_tiers') || DB::table('level_tiers')->where('type', RoomLevelTier::TYPE)->exists()) {
            return;
        }

        $now = now();
        $named = Schema::hasColumn('level_tiers', 'name');
        $default = Language::defaultCode();
        $data = json_decode(file_get_contents(__DIR__ . '/data/room_level_tiers.json'), true, 512, JSON_THROW_ON_ERROR);

        // `name` is the one column of the DEFAULT language (Levels 2.16); the other languages of the file are translations of it.
        // A database that has not run that migration yet has no such column.
        $rows = array_map(function (array $r) use ($named, $default, $now): array {
            $names = $r['names'] ?? [];
            unset($r['names']);
            if ($named) {
                $r['name'] = (string) ($names[$default] ?? $names['en'] ?? '');
            }

            return $r + ['type' => RoomLevelTier::TYPE, 'created_at' => $now, 'updated_at' => $now];
        }, $data);
        DB::table('level_tiers')->insert($rows);

        if ($named) {
            // the insert above writes no model event, so the translation key of each name is made here, and the file's other languages are its values
            $known = Language::query()->whereIn('code', array_keys($data[0]['names'] ?? []))->pluck('code')->all();
            $byLevel = array_column($data, 'names', 'level');
            foreach (DB::table('level_tiers')->where('type', RoomLevelTier::TYPE)->get(['id', 'level', 'name']) as $row) {
                if (trim((string) $row->name) === '') {
                    continue;
                }
                $key = ContentKeys::ensure('level_tiers', $row->id, 'name', (string) $row->name);
                foreach ($known as $code) {
                    $text = (string) ($byLevel[$row->level][$code] ?? '');
                    if ($code === $default || $text === '') {
                        continue;
                    }
                    try {
                        TranslationWriter::save($key, $code, $text, TranslationValue::ORIGIN_FILE, null, null, null, false, false, true);
                    } catch (TranslationRejected) {
                        // a text the guard refuses stays a gap the translations page shows
                    }
                }
            }
        }

        RoomLevelTier::flushCaches();
    }
}
