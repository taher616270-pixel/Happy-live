<?php

namespace Modules\Invitation\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The feature's texts are the ones the code reads, and every language holds the same set.
 *
 * The group files (lang/<locale>/invitation.php, api.php, dashboard.php, feature.php) are what the code reads: `__('invitation::invitation.stopped')`.
 * lang/<locale>.json carried a second, flat copy of nineteen of the invitation group's texts under `invitation.*` ("invitation.stopped",
 * "invitation.host_reward_help"...): nothing read them (the code always asks for the namespaced key), so they were texts that could be edited and
 * translated into other languages and changed nothing a person reads, and in English they said "Referrer" where the live texts say "Inviter".
 *
 * @group i18n
 */
class InvitationLangIsCompleteAndHasNothingDeadTest extends TestCase
{
    private static function lang(): string
    {
        return dirname(__DIR__, 2) . '/Resources/lang';
    }

    /** @return list<string> the keys of lang/<locale>.json, sorted */
    private static function flatKeys(string $locale): array
    {
        $keys = array_keys((array) json_decode((string) file_get_contents(self::lang() . "/{$locale}.json"), true));
        sort($keys);

        return $keys;
    }

    public function test_the_flat_json_files_hold_no_copy_of_the_group_files(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $copies = array_values(array_filter(self::flatKeys($locale), fn (string $key) => str_starts_with($key, 'invitation.')));

            $this->assertGreaterThan(30, count(self::flatKeys($locale)), 'the file was read');
            $this->assertSame([], $copies, "lang/{$locale}.json holds flat copies of the invitation group's texts (the code reads invitation::invitation.*): " . implode(', ', $copies));
        }
    }

    public function test_arabic_and_english_hold_the_same_keys(): void
    {
        $this->assertSame(self::flatKeys('en'), self::flatKeys('ar'), 'lang/ar.json and lang/en.json hold different keys');

        $groups = array_map(fn (string $file) => basename($file, '.php'), glob(self::lang() . '/en/*.php') ?: []);
        $this->assertContains('invitation', $groups);
        foreach ($groups as $group) {
            $this->assertFileExists(self::lang() . "/ar/{$group}.php", "the Arabic of the group {$group}");
            $en = array_keys(include self::lang() . "/en/{$group}.php");
            $ar = array_keys(include self::lang() . "/ar/{$group}.php");
            sort($en);
            sort($ar);
            $this->assertSame($en, $ar, "the group {$group} holds different keys in Arabic and in English");
        }
    }
}
