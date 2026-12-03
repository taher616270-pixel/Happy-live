<?php

namespace Modules\Profile\Tests\Feature;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Support\I18n\TranslationText;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The words of the folded add-ons (useruid::, social::, personaldata::) stayed on a server under their old namespaces: an admin's text moves
 * to profile::, a file text goes (the profile's own files bring it back), and nothing under another namespace is touched.
 */
class ProfileFoldedWordsMoveTest extends TestCase
{
    use DatabaseTransactions;

    private function key(string $ns, string $text, int $origin, string $ar): int
    {
        $id = DB::table('translation_keys')->insertGetId([
            'kind' => TranslationKey::KIND_UI, 'source' => TranslationKey::SOURCE_PHP_GROUP, 'namespace' => $ns, 'group_name' => 'feature',
            'key_text' => $text, 'key_hash' => TranslationText::keyHash($ns, 'feature', $text), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('translation_values')->insert(['key_id' => $id, 'language_code' => 'ar', 'text' => $ar, 'origin' => $origin, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function migrate(): void
    {
        (require base_path('Modules/Profile/Database/Migrations/2026_11_01_110000_move_the_folded_addons_words_to_the_profile.php'))->up();
    }

    private function arOf(string $ns, string $text): ?string
    {
        $id = DB::table('translation_keys')->where('key_hash', TranslationText::keyHash($ns, 'feature', $text))->value('id');

        return $id ? DB::table('translation_values')->where('key_id', $id)->where('language_code', 'ar')->value('text') : null;
    }

    public function test_an_admin_text_moves_a_file_text_goes_and_others_stay(): void
    {
        $old = [
            $this->key('useruid', 'uid.title', TranslationValue::ORIGIN_FILE, 'file text'),
            $this->key('social', 'follow.title', 3, 'admin text'),
            $this->key('personaldata', 'dup.title', 3, 'old admin'),
        ];
        $this->key('profile', 'dup.title', TranslationValue::ORIGIN_FILE, 'file');
        $this->key('chat', 'uid.title', 3, 'chat stays');

        $this->migrate();

        $this->assertNull($this->arOf('useruid', 'uid.title'));
        $this->assertNull($this->arOf('profile', 'uid.title'));
        $this->assertNull($this->arOf('social', 'follow.title'));
        $this->assertSame('admin text', $this->arOf('profile', 'follow.title'));
        $this->assertSame('old admin', $this->arOf('profile', 'dup.title'));
        $this->assertSame('chat stays', $this->arOf('chat', 'uid.title'));
        $this->assertSame(0, DB::table('translation_keys')->whereIn('namespace', ['useruid', 'social', 'personaldata'])->count());
        $this->assertSame('profile', DB::table('translation_keys')->where('key_hash', TranslationText::keyHash('profile', 'feature', 'follow.title'))->value('feature_slug'), 'the moved row belongs to the profile');
        $this->assertSame(0, DB::table('translation_values')->whereIn('key_id', $old)->count(), 'no value of an old key is left');

        $this->migrate();
        $this->assertSame('admin text', $this->arOf('profile', 'follow.title'));
    }

    public function test_a_text_the_admin_wrote_under_profile_wins(): void
    {
        $this->key('social', 'x.title', 3, 'old admin');
        $this->key('profile', 'x.title', 3, 'new admin');

        $this->migrate();

        $this->assertSame('new admin', $this->arOf('profile', 'x.title'));
    }
}
