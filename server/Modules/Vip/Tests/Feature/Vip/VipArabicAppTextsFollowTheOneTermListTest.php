<?php

namespace Modules\Vip\Tests\Feature\Vip;

use PHPUnit\Framework\TestCase;

/**
 * One name per concept in the Arabic texts the VIP sends to the app: the owner's list (certificate i18n-one-term, 2026-11-04) fixes
 * «كن VIP», «عملات» (never «كوينز»), «يوم», and the two "no one with this ID" messages in the base's wording with ID in Latin letters.
 * The file is read as it is on disk: this test needs no booted application.
 */
final class VipArabicAppTextsFollowTheOneTermListTest extends TestCase
{
    /** @return array<string,string> */
    private function texts(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Resources/i18n/app/ar.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_terms_the_owner_fixed_are_written_his_way(): void
    {
        $texts = $this->texts();

        $this->assertSame('كن VIP', $texts['Become VIP']);
        // the unit of a count takes the form its count takes (3 to 10: «عملات» / «أيام», never «كوينز»; 11 to 99 and the plain text: the singular)
        $this->assertSame('عملات', trim(str_replace('{count}', '', $texts['{count} Coins few'])), 'coins are «عملات», never «كوينز»');
        $this->assertSame('يوم', trim(str_replace('{count}', '', $texts['{count} days'])));
        $this->assertSame('لا أحد لديه هذا ID !!', $texts['No one with this ID !!']);
        $this->assertSame('لا يوجد مستخدم بهذا ID', $texts['No one with this ID, now please try again later...']);
        $en = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Resources/i18n/app/en.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('No user with this ID', $en['No one with this ID, now please try again later...'], 'the ID does not exist: no «try again later»');
    }

    /** the Arabic forms of a count (Arabic: one and a hundred and more the singular, two the dual, 3 to 10 the plural, 11 to 99 the singular again) */
    public function test_a_price_and_a_length_have_every_form_of_their_count(): void
    {
        $texts = $this->texts();

        foreach (['{count} Coins' => '{count} عملة', '{count} Coins few' => '{count} عملات', '{count} Coins many' => '{count} عملة', 'two coins' => 'عملتان',
            '{count} days' => '{count} يوم', '{count} days few' => '{count} أيام', '{count} days many' => '{count} يومًا', 'two days' => 'يومان'] as $key => $text) {
            $this->assertSame($text, $texts[$key] ?? null, $key);
        }
        $this->assertArrayNotHasKey('Coins', $texts, 'the bare word is the base key of the other features; the VIP bar asks for the counted forms');
    }

    /** the one text of the app's own VIP file (lib/src/features/vip/translations/ar.json) the server did not carry: the app file's VIP lines go at the merge */
    public function test_the_word_vip_is_carried_by_the_server_as_well(): void
    {
        $texts = $this->texts();

        $this->assertArrayHasKey('VIP', $texts);
        $this->assertSame('VIP', $texts['VIP']);
    }
}
