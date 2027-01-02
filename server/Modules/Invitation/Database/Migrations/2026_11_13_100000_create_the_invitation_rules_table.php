<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The invitation rules text was two settings rows, one per language (invitation_content_ar and invitation_content_en), with a box for each.
 * It is now ONE text in the panel's default language (this table's one row) and the other language is its translation.
 *
 * The two old settings rows are NOT deleted: they stay as the record of what was there (nothing reads them any more). The default
 * language's text becomes the column, the other one becomes the translation of that language; a translation somebody already wrote is kept.
 * Everything after the table is one transaction; running again completes a row that lacks its key or translation and changes nothing else.
 */
return new class extends Migration
{
    // written out: the translation system's values on the day of this migration (a migration must not call application code)
    private const KIND_CONTENT = 2;
    private const SOURCE_CONTENT = 4;
    private const STATUS_ACTIVE = 1;
    private const ORIGIN_MANUAL = 2;

    public function up(): void
    {
        if (! Schema::hasTable('f_invite_code__rules')) {
            Schema::create('f_invite_code__rules', function (Blueprint $table) {
                $table->id();
                $table->mediumText('content')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('settings')) {
            return;
        }

        $old = [];
        foreach (['ar', 'en'] as $code) {
            $old[$code] = trim((string) DB::table('settings')->where('key', 'invitation_content_' . $code)->value('value'));
        }
        if ($old['ar'] === '' && $old['en'] === '') {
            return;
        }

        $default = $this->defaultCode();
        $other = $default === 'ar' ? 'en' : 'ar';
        // the default language's text is the column; when it was never written the other language's text stands in, so the page is never blank
        $text = $old[$default] !== '' ? $old[$default] : $old[$other];

        // the row, its key and its translation are ONE unit: a failure in the middle leaves none of them, and a run that finds the row
        // without its key or translation (an older half-done run) completes it
        DB::transaction(function () use ($old, $default, $other, $text) {
            $row = DB::table('f_invite_code__rules')->orderBy('id')->first();

            if ($row === null) {
                $id = DB::table('f_invite_code__rules')->insertGetId(['content' => $text, 'created_at' => now(), 'updated_at' => now()]);
            } elseif ((string) $row->content === $text) {
                $id = (int) $row->id;
            } else {
                return; // the row was edited since: not ours to touch
            }

            if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
                return;
            }

            $key = $this->ensureKey($id, $text);

            if ($old[$default] === '' || $old[$other] === '' || ! DB::table('languages')->where('code', $other)->exists()) {
                return;
            }

            DB::table('translation_values')->insertOrIgnore([[
                'key_id' => $key->id, 'language_code' => $other, 'text' => $this->normalize($old[$other]), 'origin' => self::ORIGIN_MANUAL,
                'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
            ]]);
        });
    }

    public function down(): void
    {
        // nothing: the old settings rows were never touched, so the text is where it was
    }

    private function defaultCode(): string
    {
        $code = Schema::hasTable('languages') ? DB::table('languages')->where('is_default', 1)->whereNull('deleted_at')->value('code') : null;

        return $code === 'en' ? 'en' : 'ar';
    }

    private function normalize(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        return $text;
    }

    private function ensureKey(int $id, string $sourceText): object
    {
        $keyText = "content.f_invite_code__rules.{$id}.content";
        $hash = sha1('||' . $keyText);

        DB::table('translation_keys')->insertOrIgnore([[
            'kind' => self::KIND_CONTENT, 'source' => self::SOURCE_CONTENT,
            'key_text' => $keyText, 'key_hash' => $hash,
            'ref_table' => 'f_invite_code__rules', 'ref_id' => $id, 'ref_field' => 'content',
            'source_text' => $sourceText, 'source_hash' => sha1($this->normalize($sourceText)),
            'feature_slug' => 'invite_code', 'status' => self::STATUS_ACTIVE,
            'created_at' => now(), 'updated_at' => now(),
        ]]);

        return DB::table('translation_keys')->where('kind', self::KIND_CONTENT)->where('key_hash', $hash)->first();
    }
};
