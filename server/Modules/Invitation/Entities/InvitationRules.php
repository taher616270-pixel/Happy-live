<?php

namespace Modules\Invitation\Entities;

use App\Models\Concerns\TranslatableContent;
use App\Support\I18n\Translated;
use Illuminate\Database\Eloquent\Model;

/**
 * The rules text of the invitation screen: ONE row, one text, written in the panel's default language. The other languages are
 * translations of that text (the translation page), read back in the reader's language with a fallback.
 */
class InvitationRules extends Model
{
    use TranslatableContent;

    protected $table = 'f_invite_code__rules';

    protected $guarded = [];

    protected function translatableFields(): array
    {
        return ['content' => ['max_length' => 65535]];
    }

    /** the one row, created empty when the server has none */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? static::query()->create(['content' => '']);
    }

    /** the rules in the reader's language: their language, then the default language, then English, then nothing */
    public static function textFor(?string $locale = null): string
    {
        $row = static::query()->orderBy('id')->first();

        return $row === null ? '' : Translated::of($row, 'content', $locale);
    }
}
