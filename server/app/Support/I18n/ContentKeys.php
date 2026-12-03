<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationKey;
use Illuminate\Support\Facades\DB;

/**
 * I18N-4: the translation key of one field of one admin-written row: `content.<table>.<id>.<field>`. The default language's text
 * stays in the column (that is the single source of truth); this key only carries what the other languages were translated from.
 */
final class ContentKeys
{
    public static function keyText(string $table, int|string $id, string $field): string
    {
        return "content.{$table}.{$id}.{$field}";
    }

    public static function hash(string $table, int|string $id, string $field): string
    {
        return TranslationText::keyHash(null, null, self::keyText($table, $id, $field));
    }

    /**
     * Create the key or bring its source up to date, atomically: one INSERT IGNORE (two saves racing both succeed), then the key row
     * is locked and rewritten. Call inside the transaction that read $sourceText under a lock, so the text written here is the
     * latest committed one and not whatever a stale in-memory model held.
     */
    public static function ensure(string $table, int|string $id, string $field, string $sourceText, ?string $featureSlug = null): TranslationKey
    {
        $hash = self::hash($table, $id, $field);
        $now = now();

        DB::table('translation_keys')->insertOrIgnore([[
            'kind' => TranslationKey::KIND_CONTENT, 'source' => TranslationKey::SOURCE_CONTENT,
            'key_text' => self::keyText($table, $id, $field), 'key_hash' => $hash,
            'ref_table' => $table, 'ref_id' => $id, 'ref_field' => $field,
            'source_text' => $sourceText, 'source_hash' => TranslationText::sourceHash($sourceText),
            'feature_slug' => $featureSlug, 'status' => TranslationKey::STATUS_ACTIVE,
            'created_at' => $now, 'updated_at' => $now,
        ]]);

        $row = DB::table('translation_keys')->where('kind', TranslationKey::KIND_CONTENT)->where('key_hash', $hash)->lockForUpdate()->first();
        $sourceHash = TranslationText::sourceHash($sourceText);

        if ($row->source_hash !== $sourceHash || (int) $row->status !== TranslationKey::STATUS_ACTIVE) {
            DB::table('translation_keys')->where('id', $row->id)->update([
                'source_text' => $sourceText, 'source_hash' => $sourceHash, 'status' => TranslationKey::STATUS_ACTIVE, 'updated_at' => $now,
            ]);
        }

        return TranslationKey::query()->findOrFail($row->id);
    }

    public static function retire(string $table, int|string $id): void
    {
        DB::table('translation_keys')
            ->where('kind', TranslationKey::KIND_CONTENT)->where('ref_table', $table)->where('ref_id', $id)
            ->update(['status' => TranslationKey::STATUS_ORPHAN, 'updated_at' => now()]);
    }

    public static function reactivate(string $table, int|string $id): void
    {
        DB::table('translation_keys')
            ->where('kind', TranslationKey::KIND_CONTENT)->where('ref_table', $table)->where('ref_id', $id)
            ->update(['status' => TranslationKey::STATUS_ACTIVE, 'updated_at' => now()]);
    }
}
