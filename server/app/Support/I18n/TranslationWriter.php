<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use Illuminate\Support\Facades\DB;

/**
 * I18N-4: the one door a translated text goes through to be stored - the panel editor and the sheet import call this, so the P1 rule
 * (TranslationGuard) cannot be skipped by picking a different writer. An EMPTY text is stored as empty: the key stays untranslated
 * and every reader shows the default language's text for it.
 *
 * The write is a single upsert on (key, language): two people saving the same text at the same moment end with one row, the
 * later one, never a duplicate or an error. "Stale" is not written anywhere: it is the difference between the value's
 * source_hash and its key's, so changing a source marks every translation of it stale without touching them.
 */
final class TranslationWriter
{
    /**
     * @param  bool  $publish  rebuild the language's bundle now; a batch passes false and calls publish() once at the end
     * @param  bool  $held  store it already held back from every reader (quarantined), so there is no moment when it is visible
     * @param  bool  $keepExisting  never replace a text that is already there (a seeder must not write over a person who got there first)
     *
     * @throws TranslationRejected
     */
    public static function save(TranslationKey $key, string $language, string $text, int $origin, ?int $userId = null, ?int $runId = null, ?int $maxLength = null, bool $publish = true, bool $held = false, bool $keepExisting = false): TranslationValue
    {
        if (preg_match(Language::CODE_PATTERN, $language) !== 1 || ! Language::query()->where('code', $language)->exists()) {
            throw new TranslationRejected(['language']);
        }
        // a content text's own language lives in the column of the row it describes, never as a value
        if ((int) $key->kind === TranslationKey::KIND_CONTENT && $language === Language::defaultCode()) {
            throw new TranslationRejected(['default_language']);
        }

        $text = TranslationText::normalize($text);
        $codes = $text === '' ? [] : TranslationGuard::violations((string) ($key->source_text ?? $key->key_text), $text, $maxLength);
        if ($codes !== []) {
            throw new TranslationRejected($codes);
        }

        // the default's app bundle as it is BEFORE this write: publish() compares it with the new one to see which other languages are touched
        if ($publish && (int) $key->kind === TranslationKey::KIND_UI && $language === Language::defaultCode()) {
            AppBundle::strings($language, \App\Models\I18n\TranslationVersion::current($language, \App\Models\I18n\TranslationVersion::SCOPE_APP));
        }

        $now = now();
        if ($keepExisting) {
            $row = [
                'key_id' => $key->id, 'language_code' => $language, 'text' => $text, 'origin' => $origin, 'reviewed' => 0, 'quarantined' => $held ? 1 : 0,
                'source_hash' => $key->source_hash, 'run_id' => $runId, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
            ];
            // INSERT IGNORE on the unique (key, language); a row that exists but is empty is the only thing it may fill
            if (DB::table('translation_values')->insertOrIgnore([$row]) === 0) {
                DB::table('translation_values')->where('key_id', $key->id)->where('language_code', $language)->where('text', '')
                    ->update(array_diff_key($row, ['key_id' => 1, 'language_code' => 1, 'created_at' => 1]));
            }

            return TranslationValue::query()->where('key_id', $key->id)->where('language_code', $language)->firstOrFail();
        }
        DB::table('translation_values')->upsert(
            [[
                'key_id' => $key->id, 'language_code' => $language, 'text' => $text, 'origin' => $origin,
                'reviewed' => $origin === TranslationValue::ORIGIN_MANUAL ? 1 : 0, 'quarantined' => $held ? 1 : 0,
                'source_hash' => $key->source_hash, 'run_id' => $runId, 'updated_by' => $userId,
                'created_at' => $now, 'updated_at' => $now,
            ]],
            ['key_id', 'language_code'],
            ['text', 'origin', 'reviewed', 'quarantined', 'source_hash', 'run_id', 'updated_by', 'updated_at']
        );

        if ($publish && (int) $key->kind === TranslationKey::KIND_UI) {
            TranslationBundle::publish($language);
        }

        return TranslationValue::query()->where('key_id', $key->id)->where('language_code', $language)->firstOrFail();
    }
}
