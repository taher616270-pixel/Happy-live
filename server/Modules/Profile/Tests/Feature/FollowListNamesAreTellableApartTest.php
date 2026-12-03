<?php

namespace Modules\Profile\Tests\Feature;

use App\Support\I18n\AppBundle;
use App\Support\I18n\TranslationImporter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * "المتابَعون" and "المتابعون" were one vowel apart, so nobody could tell the two lists apart. My page names the lists from my side
 * («أتابعهم» the people I follow, «يتابعوني» the people who follow me) and his page from his side («يتابعهم»); in English both pages
 * read Following and Followers. The app asks the server's bundle for the English key its screens use, so this reads that key out of
 * the app's own strings file and looks it up in the bundle the importer builds, not in the raw file.
 */
class FollowListNamesAreTellableApartTest extends TestCase
{
    use DatabaseTransactions;

    private function appKey(string $constant): string
    {
        foreach ([getenv('APP_REPO_PATH') ?: null, dirname(__DIR__, 5) . '/app', dirname(__DIR__, 6) . '/app'] as $root) {
            $file = $root === null ? null : $root . '/lib/src/features/profile/social/social_strings.dart';
            if ($file !== null && is_file($file)) {
                preg_match('/static const String ' . preg_quote($constant, '/') . '\s*=\s*"([^"]+)"/', (string) file_get_contents($file), $m);
                $this->assertNotEmpty($m, "{$constant} is not a literal of the app's social_strings.dart");

                return $m[1];
            }
        }
        $this->markTestSkipped('no app checkout next to the backend (set APP_REPO_PATH)');
    }

    /** @return array{0: array<string,string>, 1: array<string,string>} the Arabic and the English app bundle after the import */
    private function bundles(): array
    {
        TranslationImporter::forApp()->importOwnedAppAssets(false, refresh: true);

        return [AppBundle::build('ar'), AppBundle::build('en')];
    }

    private function bare(string $text): string
    {
        return preg_replace('/\p{Mn}/u', '', $text);
    }

    public function test_my_page_and_his_page_name_the_follow_lists_from_their_own_side(): void
    {
        [$mine, $myFans, $his] = [$this->appKey('myFollowing'), $this->appKey('myFollowers'), $this->appKey('theirFollowing')];
        [$ar, $en] = $this->bundles();

        $this->assertSame('أتابعهم', $ar[$mine] ?? null, 'my page: the people I follow');
        $this->assertSame('يتابعوني', $ar[$myFans] ?? null, 'my page: the people who follow me');
        $this->assertSame('يتابعهم', $ar[$his] ?? null, 'his page: the people he follows');
        $this->assertSame('Following', $en[$mine] ?? null);
        $this->assertSame('Followers', $en[$myFans] ?? null);
        $this->assertSame('Following', $en[$his] ?? null);
    }

    public function test_no_two_names_differ_by_a_vowel_only(): void
    {
        [$ar] = $this->bundles();
        $names = array_map(fn (string $c): string => $ar[$this->appKey($c)] ?? '', ['myFollowing', 'myFollowers', 'theirFollowing']);

        $this->assertCount(3, array_unique(array_map($this->bare(...), $names)), 'the three names stay apart with the vowel marks taken off');
        $this->assertNotContains('', $names);
    }

    public function test_the_country_has_no_personality_tag_heading(): void
    {
        $ar = json_decode(file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayNotHasKey('Personality Tags', $ar);
    }
}
