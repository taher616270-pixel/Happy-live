<?php

namespace App\Support\I18n;

use App\Features\FeatureRegistry;
use Closure;
use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The admin-written text the translation screen offers as "admin content": the base's own tables below, plus whatever each
 * installed feature declares in feature.json (`slots.translatable: [{table, column, label, ...}]`, checked by TranslatableSpec).
 *
 * backfill() gives every row of those columns its translation key (ContentKeys), so the rows appear in the screen the moment a
 * feature is installed, including rows written by a seeder or a bulk update that fired no model event. Idempotent, and a table or
 * column that is not there yet is skipped, never an error.
 */
final class TranslatableRegistry
{
    /** label is a translations_screen key; a feature's label is its own string */
    private const BASE = [
        ['table' => 'notification_templates', 'column' => 'title', 'label' => 'translations_screen.src_notification_title', 'max_length' => 255],
        ['table' => 'notification_templates', 'column' => 'body', 'label' => 'translations_screen.src_notification_body', 'max_length' => 5000],
        ['table' => 'notification_templates', 'column' => 'email_subject', 'label' => 'translations_screen.src_notification_email_subject', 'max_length' => 190],
        ['table' => 'notification_templates', 'column' => 'email_header', 'label' => 'translations_screen.src_notification_email_header', 'max_length' => 190],
        ['table' => 'notification_templates', 'column' => 'email_body', 'label' => 'translations_screen.src_notification_email_body', 'max_length' => 5000],
        ['table' => 'pages', 'column' => 'content_en', 'label' => 'translations_screen.src_pages', 'max_length' => 65535],
        ['table' => 'ban_types', 'column' => 'name_en', 'label' => 'translations_screen.src_ban_types', 'max_length' => 255],
        ['table' => 'delete_accounts', 'column' => 'title', 'label' => 'translations_screen.src_delete_reasons', 'max_length' => 255],
    ];

    /** @return list<array{table:string, column:string, label:string, feature:?string, max_length:int, json:bool}> */
    public static function declared(): array
    {
        $out = [];
        foreach (self::BASE as $d) {
            $out[] = ['table' => $d['table'], 'column' => $d['column'], 'label' => (string) __($d['label']), 'feature' => null, 'max_length' => $d['max_length'], 'json' => (bool) ($d['json'] ?? false)];
        }
        try {
            $features = FeatureRegistry::make()->all();
        } catch (\Throwable) {
            $features = [];
        }
        foreach ($features as $slug => $manifest) {
            foreach ((array) ($manifest['slots']['translatable'] ?? []) as $item) {
                if (! is_array($item) || ! is_string($item['table'] ?? null) || ! is_string($item['column'] ?? null)) {
                    continue;
                }
                $label = isset($item['label']) && is_string($item['label']) && $item['label'] !== '' ? $item['label'] : $item['table'] . '.' . $item['column'];
                $out[] = ['table' => $item['table'], 'column' => $item['column'], 'label' => $label, 'feature' => (string) $slug, 'max_length' => (int) ($item['max_length'] ?? 255), 'json' => (bool) ($item['json'] ?? false)];
            }
        }

        return $out;
    }

    /** @return int how many keys were created or brought up to date */
    public static function backfill(): int
    {
        if (! Schema::hasTable('translation_keys')) {
            return 0;
        }

        $touched = 0;
        foreach (self::declared() as $d) {
            if (! Schema::hasTable($d['table']) || ! Schema::hasColumn($d['table'], $d['column']) || ! Schema::hasColumn($d['table'], 'id')) {
                continue;
            }

            if ($d['json']) {
                $touched += self::backfillJson($d);

                continue;
            }

            DB::table($d['table'])->whereNotNull($d['column'])->where($d['column'], '!=', '')->orderBy('id')
                ->chunkById(500, function ($rows) use ($d, &$touched) {
                    $texts = [];
                    foreach ($rows as $r) {
                        $texts[ContentKeys::hash($d['table'], $r->id, $d['column'])] = [$r->id, (string) $r->{$d['column']}];
                    }
                    $have = DB::table('translation_keys')->where('kind', 2)->whereIn('key_hash', array_keys($texts))->get(['key_hash', 'source_hash', 'status'])->keyBy('key_hash');
                    foreach ($texts as $hash => [$id, $text]) {
                        $row = $have[$hash] ?? null;
                        if ($row !== null && $row->source_hash === TranslationText::sourceHash($text) && (int) $row->status === 1) {
                            continue;
                        }
                        DB::transaction(fn () => ContentKeys::ensure($d['table'], $id, $d['column'], $text, $d['feature']));
                        $touched++;
                    }
                }, 'id');

            DB::table('translation_keys')->where('kind', 2)->where('ref_table', $d['table'])->where('ref_field', $d['column'])
                ->update(['context' => mb_substr($d['label'], 0, 255), 'feature_slug' => $d['feature']]);
        }

        return $touched;
    }

    /**
     * A JSON column that holds one text per language (<table>.translations). The key's source is the source language's entry; the other
     * languages' entries become values so they can be corrected on the screen; writeThrough() puts a correction back.
     *
     * @param array{table:string, column:string, label:string, feature:?string} $d
     */
    private static function backfillJson(array $d): int
    {
        $touched = 0;
        $codes = DB::table('languages')->whereNull('deleted_at')->pluck('code')->all();
        $source = TranslationText::SOURCE_LANGUAGE;

        DB::table($d['table'])->whereNotNull($d['column'])->orderBy('id')->chunkById(200, function ($rows) use ($d, $codes, $source, &$touched) {
            foreach ($rows as $r) {
                $names = json_decode((string) $r->{$d['column']}, true);
                $text = is_array($names) ? trim((string) ($names[$source] ?? '')) : '';
                if ($text === '') {
                    continue;
                }
                $key = DB::transaction(fn () => ContentKeys::ensure($d['table'], $r->id, $d['column'], $text, $d['feature']));
                foreach ($codes as $code) {
                    $value = is_string($names[$code] ?? null) ? trim($names[$code]) : '';
                    if ($code === $source || $value === '') {
                        continue;
                    }
                    $row = ['key_id' => $key->id, 'language_code' => $code, 'text' => $value, 'origin' => TranslationValue::ORIGIN_FILE, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now()];
                    if (DB::table('translation_values')->insertOrIgnore([$row]) > 0) {
                        $touched++;
                    }
                }
            }
        }, 'id');

        return $touched;
    }

    /** @var array<string,Closure> "table.column" => fn (int $id, string $language, string $text): void, the feature that owns a JSON column writes a correction through it */
    private static array $writers = [];

    /** The owner of a JSON translatable column says how a correction of one language is stored (its model keeps its caches and side columns in step). */
    public static function writer(string $table, string $column, Closure $write): void
    {
        self::$writers["{$table}.{$column}"] = $write;
    }

    /** A person corrected a text of a JSON-column key on the screen: the column is what the readers use, so it takes the same text. */
    public static function writeThrough(TranslationKey $key, string $language, string $text): void
    {
        if ((int) $key->kind !== TranslationKey::KIND_CONTENT) {
            return;
        }
        $write = self::$writers["{$key->ref_table}.{$key->ref_field}"] ?? null;
        if ($write !== null) {
            $write((int) $key->ref_id, $language, $text);
        }
    }
}
