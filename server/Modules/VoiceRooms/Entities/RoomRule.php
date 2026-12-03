<?php

namespace Modules\VoiceRooms\Entities;

use App\Models\Concerns\TranslatableContent;
use App\Support\I18n\Translated;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * The rules text the app shows when a room opens: ONE row (id 1), the text in the default language, the other languages in the translation
 * system (the translations page). It replaced the two config rows room_rule / room_rule_en.
 */
class RoomRule extends Model
{
    use TranslatableContent;

    public const ROW_ID = 1;

    /** the line of a room whose admin never wrote one, by language (English for every other); kept here, not in the translator, which a mid-request refresh can leave without the module's texts */
    public const DEFAULT_TEXTS = [
        'en' => 'Please keep to the room etiquette: be respectful, no insults, no spam and no harassment.',
        'ar' => "\u{0627}\u{0644}\u{0631}\u{062C}\u{0627}\u{0621} \u{0627}\u{0644}\u{0627}\u{0644}\u{062A}\u{0632}\u{0627}\u{0645} \u{0628}\u{0622}\u{062F}\u{0627}\u{0628} \u{0627}\u{0644}\u{063A}\u{0631}\u{0641}\u{0629}: \u{0627}\u{0644}\u{0627}\u{062D}\u{062A}\u{0631}\u{0627}\u{0645} \u{0627}\u{0644}\u{0645}\u{062A}\u{0628}\u{0627}\u{062F}\u{0644}\u{060C} \u{0648}\u{0628}\u{062F}\u{0648}\u{0646} \u{0633}\u{0628} \u{0623}\u{0648} \u{0625}\u{0632}\u{0639}\u{0627}\u{062C} \u{0623}\u{0648} \u{0625}\u{0639}\u{0644}\u{0627}\u{0646}\u{0627}\u{062A}.",
    ];

    protected $table = 'f_voice_rooms__room_rules';

    /** the row's id is 1, set by hand: the table has no auto-increment, and an incrementing model would read the id back as 0 */
    public $incrementing = false;

    protected $guarded = [];

    protected function translatableFields(): array
    {
        return ['rule' => ['max_length' => 2000]];
    }

    /** the text in the default language (what the panel form shows and edits) */
    public static function text(): string
    {
        return (string) static::query()->whereKey(self::ROW_ID)->value('rule');
    }

    public static function write(string $text): void
    {
        $row = static::query()->find(self::ROW_ID) ?? (new static())->forceFill(['id' => self::ROW_ID]);
        $row->rule = $text;
        $row->save();
        Cache::forget('voice_rooms:room_rule:' . app()->getLocale());
    }

    /** the text in the reader's language: his own translation, else the default language's text, else English; the built-in etiquette line when nothing is written, so the first line of a room is never empty */
    public static function forReader(?string $locale = null): string
    {
        $locale = $locale ?: app()->getLocale();

        // 60 s: a correction made in the translations page reaches the app within the minute
        return (string) Cache::remember('voice_rooms:room_rule:' . $locale, 60, function () use ($locale): string {
            $row = static::query()->find(self::ROW_ID);

            $text = $row === null ? '' : trim(Translated::of($row, 'rule', $locale));

            return $text !== '' ? $text : self::DEFAULT_TEXTS[strtolower(substr($locale, 0, 2))] ?? self::DEFAULT_TEXTS['en'];
        });
    }
}
