<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\RoomRule;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner, 2026-11-13: the room rules are written once, in the default language, and the other languages come from the translation system
 * (two boxes, "Room Rule" and "Room Rule en", were the pattern the translation system removes). The old English text must not be lost.
 */
class RoomRuleIsOneTranslatableTextTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const AR = "\u{0627}\u{0644}\u{0646}\u{0635} \u{0627}\u{0644}\u{0639}\u{0631}\u{0628}\u{064A}";

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('f_voice_rooms__room_rules')->delete();
    }

    private function save(array $data)
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'rr_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'rr', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();

        return $this->actingAs(Admin::findOrFail($id), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/room-settings', $data + ['_token' => csrf_token()]);
    }

    private function migrate(): void
    {
        (require base_path('Modules/VoiceRooms/Database/Migrations/2026_11_13_110000_make_the_room_rules_one_translatable_text.php'))->up();
    }

    private function translationOf(string $code): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.key_hash', ContentKeys::hash('f_voice_rooms__room_rules', 1, 'rule'))->where('v.language_code', $code)->value('v.text');
    }

    public function test_the_panel_saves_one_text_and_the_key_for_the_other_languages_is_made(): void
    {
        $this->assertLessThan(400, $this->save(['room_rule' => 'be kind'])->getStatusCode());

        $this->assertSame('be kind', RoomRule::text());
        $this->assertTrue(DB::table('translation_keys')->where('key_hash', ContentKeys::hash('f_voice_rooms__room_rules', 1, 'rule'))->where('source_text', 'be kind')->exists(), 'the translations page can offer the text');
        $this->assertSame(0, DB::table('configs')->where('name', 'room_rule')->count(), 'nothing is written to configs any more');
    }

    public function test_the_english_box_is_gone_a_request_that_still_sends_it_is_refused(): void
    {
        $response = $this->save(['room_rule' => 'x', 'room_rule_en' => 'y']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('', RoomRule::text(), 'the refused request wrote nothing');
        $this->assertFalse(DB::table('configs')->where('name', 'room_rule_en')->exists());
    }

    public function test_the_reader_gets_his_languages_translation_else_the_default_text(): void
    {
        $other = Language::defaultCode() === 'en' ? 'ar' : 'en';
        RoomRule::write('default text');
        $key = ContentKeys::ensure('f_voice_rooms__room_rules', 1, 'rule', 'default text');
        DB::table('translation_values')->insert(['key_id' => $key->id, 'language_code' => $other, 'text' => 'texto', 'origin' => 2, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        $this->assertSame('texto', RoomRule::forReader($other));
        $this->assertSame('default text', RoomRule::forReader(Language::defaultCode()));
        $this->assertSame('default text', RoomRule::forReader('xx'), 'a language with no translation reads the default text');
    }

    public function test_the_fields_that_are_not_needed_can_be_left_blank_and_the_reader_default_applies(): void
    {
        foreach (['private_comment_price' => '15', 'special_message_coin' => '9'] as $k => $v) {
            DB::table('configs')->updateOrInsert(['name' => $k], ['value' => $v]);
        }

        $response = $this->save(['private_comment_price' => '', 'special_message_coin' => '']);

        $this->assertLessThan(400, $response->getStatusCode());
        foreach (['private_comment_price', 'special_message_coin'] as $k) {
            $this->assertFalse(DB::table('configs')->where('name', $k)->exists(), "{$k} blank removes the row, so the reader's own default (not a price of nothing) applies");
        }
    }

    public function test_the_gift_banner_threshold_is_no_longer_a_field_of_the_rooms_screen(): void
    {
        // it moved to the gifts' settings ("Gift banner" section); a page that still posts it is refused and nothing is stored anywhere
        DB::table('settings')->where('key', 'total_gift_price')->delete();
        DB::table('configs')->where('name', 'total_gift_price')->delete();

        $this->assertSame(422, $this->save(['total_gift_price' => '777'])->getStatusCode());

        $this->assertFalse(DB::table('settings')->where('key', 'total_gift_price')->exists());
        $this->assertFalse(DB::table('configs')->where('name', 'total_gift_price')->exists());
        $this->assertNotContains('total_gift_price', \Modules\VoiceRooms\Admin\Controllers\RoomSettingsController::OWNED_KEYS);
    }

    public function test_a_rule_written_after_a_read_is_what_the_next_read_returns(): void
    {
        RoomRule::write('first text');
        $this->assertSame('first text', RoomRule::forReader(), 'this read fills the 60 s cache');

        RoomRule::write('second text');

        $this->assertSame('second text', RoomRule::forReader(), 'a save drops the cached text of the current language');
    }

    public function test_the_pk_background_box_is_gone_and_a_request_that_still_sends_it_is_refused(): void
    {
        $this->assertSame(422, $this->save(['pk_background' => 'x.png'])->getStatusCode());
        $this->assertFalse(DB::table('configs')->where('name', 'pk_background')->where('value', 'x.png')->exists());
    }

    public function test_the_migration_deletes_the_configs_threshold_and_never_moves_it_so_the_value_in_force_stays(): void
    {
        $run = fn () => (require base_path('Modules/VoiceRooms/Database/Migrations/2026_11_14_100000_move_the_gift_banner_threshold_to_where_it_is_read.php'))->up();

        // no settings row: the reader's default (2000) is in force; a configs number (even 0, which would put the banner on every gift) must not become the value
        DB::table('settings')->where('key', 'total_gift_price')->delete();
        DB::table('configs')->updateOrInsert(['name' => 'total_gift_price'], ['value' => '0']);
        $run();
        $this->assertFalse(DB::table('settings')->where('key', 'total_gift_price')->exists(), 'nothing is moved into settings');
        $this->assertFalse(DB::table('configs')->where('name', 'total_gift_price')->exists(), 'the configs row is gone');

        // a settings value that is in force stays as it is
        DB::table('settings')->insert(['key' => 'total_gift_price', 'value' => '321', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('configs')->updateOrInsert(['name' => 'total_gift_price'], ['value' => '999']);
        $run();
        $this->assertSame('321', DB::table('settings')->where('key', 'total_gift_price')->value('value'));
        $this->assertFalse(DB::table('configs')->where('name', 'total_gift_price')->exists());
    }

    public function test_the_migration_keeps_both_old_texts_default_language_in_the_column_the_other_as_a_translation(): void
    {
        DB::table('configs')->whereIn('name', ['room_rule', 'room_rule_en'])->delete();
        DB::table('configs')->insert([['name' => 'room_rule', 'value' => self::AR], ['name' => 'room_rule_en', 'value' => 'The English text']]);
        $default = Language::defaultCode();

        $this->migrate();

        $this->assertSame($default === 'en' ? 'The English text' : self::AR, RoomRule::text(), 'the default language text is the column');
        $other = $default === 'en' ? 'ar' : 'en';
        $this->assertSame($default === 'en' ? self::AR : 'The English text', $this->translationOf($other), 'the other text is kept as its translation');
        $this->assertSame(0, DB::table('configs')->whereIn('name', ['room_rule', 'room_rule_en'])->count());

        $text = RoomRule::text();
        $this->migrate();
        $this->assertSame($text, RoomRule::text(), 'run again, nothing changes');
    }

    public function test_an_empty_english_text_makes_no_translation(): void
    {
        DB::table('configs')->whereIn('name', ['room_rule', 'room_rule_en'])->delete();
        DB::table('configs')->insert([['name' => 'room_rule', 'value' => self::AR], ['name' => 'room_rule_en', 'value' => '']]);

        $this->migrate();

        $this->assertSame(self::AR, RoomRule::text());
        $this->assertNull($this->translationOf('en'));
        $this->assertNull($this->translationOf('ar'));
    }

    /** Owner, 2026-11-29: the first line of every room is the admin's public message; it was an empty bubble when nothing had been written. */
    public function test_a_room_with_no_written_rule_still_opens_with_the_etiquette_line_in_the_readers_language(): void
    {
        $this->assertSame('', RoomRule::text(), 'nothing written');

        $en = RoomRule::forReader('en');
        $ar = RoomRule::forReader('ar');

        $this->assertSame('Please keep to the room etiquette: be respectful, no insults, no spam and no harassment.', $en);
        $this->assertNotSame('', $ar);
        $this->assertNotSame($en, $ar, 'the Arabic reader gets the Arabic line');
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar);
    }

    public function test_a_written_rule_replaces_the_etiquette_line_and_a_blank_one_does_not(): void
    {
        RoomRule::write('the admin wrote this');
        $this->assertSame('the admin wrote this', RoomRule::forReader('en'));

        RoomRule::write('   ');
        Cache::flush();
        $this->assertSame('Please keep to the room etiquette: be respectful, no insults, no spam and no harassment.', RoomRule::forReader('en'), 'a text of spaces is no text');
    }

    public function test_room_entry_hands_the_app_the_rule_of_the_reader(): void
    {
        $source = (string) file_get_contents((new \ReflectionClass(\Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection::class))->getFileName());

        $this->assertStringContainsString('"room_rule"           => \Modules\VoiceRooms\Entities\RoomRule::forReader()', $source);
    }
}
