<?php

use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The room rules were two config rows (room_rule, room_rule_en): the panel asked for the same text twice, one box per language, which the
 * translation system replaces (owner, 2026-11-13). They are ONE row of f_voice_rooms__room_rules now: the text in the default language, the
 * other language's text a translation of it. Nothing is lost: the old Arabic and English texts become the default text and its translation, and
 * the config rows are deleted only when both are in place. Run again, it changes nothing (a text already there is never overwritten).
 */
return new class extends Migration
{
    private const TABLE = 'f_voice_rooms__room_rules';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->text('rule')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('configs')) {
            return;
        }

        $legacy = DB::table('configs')->whereIn('name', ['room_rule', 'room_rule_en'])->pluck('value', 'name')->map(fn ($v) => trim((string) $v))->all();
        $ar = $legacy['room_rule'] ?? '';
        $en = $legacy['room_rule_en'] ?? '';
        if ($ar === '' && $en === '') {
            $this->dropConfigRows();

            return;
        }

        $default = Schema::hasTable('languages') ? Language::defaultCode() : 'ar';
        $byLang = ['ar' => $ar, 'en' => $en];
        // the default language's text is the column; when the default is neither language, or its text is empty, the first text there is
        $text = ($byLang[$default] ?? '') !== '' ? $byLang[$default] : ($ar !== '' ? $ar : $en);

        $row = DB::table(self::TABLE)->where('id', 1)->first();
        if ($row === null) {
            DB::table(self::TABLE)->insert(['id' => 1, 'rule' => $text, 'created_at' => now(), 'updated_at' => now()]);
        } elseif (trim((string) $row->rule) === '') {
            DB::table(self::TABLE)->where('id', 1)->update(['rule' => $text, 'updated_at' => now()]);
        } else {
            $text = trim((string) $row->rule);
        }

        $moved = true;
        $others = array_filter($byLang, fn ($v, $code) => $v !== '' && $v !== $text && $code !== $default, ARRAY_FILTER_USE_BOTH);
        if ($others !== []) {
            if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
                $moved = false;
            } else {
                DB::transaction(function () use ($text, $others) {
                    $key = ContentKeys::ensure(self::TABLE, 1, 'rule', $text, 'voice_rooms');
                    foreach ($others as $code => $value) {
                        DB::table('translation_values')->insertOrIgnore([[
                            'key_id' => $key->id, 'language_code' => $code, 'text' => $value, 'origin' => TranslationValue::ORIGIN_MANUAL,
                            'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
                        ]]);
                    }
                });
            }
        }

        if ($moved) {
            $this->dropConfigRows();
        }
    }

    private function dropConfigRows(): void
    {
        DB::table('configs')->whereIn('name', ['room_rule', 'room_rule_en'])->delete();
        Cache::forget('all_configs');
    }

    public function down(): void
    {
        // nothing: the text stays in its table, the two config rows are not recreated (nothing reads them)
    }
};
