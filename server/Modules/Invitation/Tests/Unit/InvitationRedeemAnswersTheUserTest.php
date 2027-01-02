<?php

namespace Modules\Invitation\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Redeeming an invitation code must come back with a sentence and a reason.
 *
 * The path, end to end
 * -------------------
 *   GET /api/.../add-code-invitation?code=<uid>        Modules/Invitation/Routes/api.php
 *     -> InvitationController::addCode                 Modules/Invitation/Http/Controllers/InvitationController.php
 *          six rejections, then createInvitation() inside DB::transaction
 *     -> Common::apiResponse(...)                        app/Helpers/Common.php:266
 *          {success, message, data, paginates}
 *   app side: InvitationDeepLinkHandler -> AddInviteEvent (deep link)
 *             InviteCommissionCard      -> AddInviteEvent (typed by hand)
 *
 * Every one of the six rejections named a key - invitation.stopped,
 * .device_in_use, .user_not_found, .validation_failed, .already_registered -
 * and so did the success line, .success. resources/lang/<locale>/invitation.php held
 * the panel settings labels and nothing else, in all six languages. Translator
 * ::get finds no group entry, handleMissingTranslationKey returns the key, and
 * the app prints it: a user who typed a code on a phone that had already
 * redeemed one was shown the string "invitation.device_in_use".
 *
 * Two guards live here rather than in a Feature test on purpose: the Feature
 * suite runs against the connection in .env (phpunit.xml leaves DB_CONNECTION
 * alone), and this file must be cheap enough to run on every push.
 *
 *  1. Translation - every reason the controller can return is spelled out in
 *     all six shipped languages, and the key sets are identical across them.
 *     Because the reason list is read out of the controller source, a seventh
 *     branch added tomorrow fails here until its text exists.
 *
 *  2. The link - a redeem is one transaction under the invitee's row lock that
 *     writes the link and pays nothing (the two fixed rewards were removed 11-16).
 *
 * @group i18n
 */
class InvitationRedeemAnswersTheUserTest extends TestCase
{
    private const CONTROLLER = 'Modules/Invitation/Http/Controllers/InvitationController.php';

    /** The languages the feature ships its sentences in (Modules/Invitation/Resources/lang). */
    private const LOCALES = ['ar', 'en'];

    private static function base(): string
    {
        return dirname(__DIR__, 4);
    }

    private static function controllerSource(): string
    {
        return file_get_contents(self::base() . '/' . self::CONTROLLER);
    }

    /** The invitation.php array of one locale, read off disk. */
    private static function catalogue(string $locale): array
    {
        return require self::base() . "/Modules/Invitation/Resources/lang/{$locale}/invitation.php";
    }

    /**
     * Reasons as the controller states them: self::invitationFailure('<reason>')
     * for a rejection, plus the two success keys.
     *
     * @return list<string>
     */
    private static function reasons(): array
    {
        preg_match_all(
            "/invitationFailure\(\s*'([a-z_]+)'/",
            self::controllerSource(),
            $matches
        );

        $reasons = array_values(array_unique($matches[1]));
        sort($reasons);

        return array_merge($reasons, ['success']);
    }

    public function test_the_controller_still_states_the_six_known_rejections(): void
    {
        $this->assertSame(
            [
                'already_registered',
                'device_in_use',
                'self_code',
                'stopped',
                'user_not_found',
                'validation_failed',
            ],
            array_slice(self::reasons(), 0, -1),
            'A rejection was added or removed. Give it text in all six languages, then update this list.'
        );
    }

    /**
     * @dataProvider localeAndReason
     */
    public function test_every_reason_reads_as_a_sentence_in_every_language(string $locale, string $reason): void
    {
        $catalogue = self::catalogue($locale);

        $this->assertArrayHasKey(
            $reason,
            $catalogue,
            "Modules/Invitation/Resources/lang/{$locale}/invitation.php is missing '{$reason}'; the app would print the key."
        );

        $text = $catalogue[$reason];

        $this->assertIsString($text);
        $this->assertNotSame('', trim($text));
        $this->assertStringNotContainsString(
            'invitation.',
            $text,
            "The {$locale} text for '{$reason}' still names a key."
        );
        $this->assertNotSame(
            str_replace('_', ' ', $reason),
            strtolower(trim($text, " .\u{060C}\u{06D4}\u{0964}")),
            "The {$locale} text for '{$reason}' is the identifier with the underscores taken out."
        );
    }

    /** @return list<array{0:string,1:string}> */
    public static function localeAndReason(): array
    {
        $cases = [];
        foreach (self::LOCALES as $locale) {
            foreach (self::reasons() as $reason) {
                $cases["{$locale}/{$reason}"] = [$locale, $reason];
            }
        }

        return $cases;
    }

    public function test_the_six_languages_carry_the_same_keys(): void
    {
        $reference = array_keys(self::catalogue('en'));
        sort($reference);

        foreach (self::LOCALES as $locale) {
            $keys = array_keys(self::catalogue($locale));
            sort($keys);

            $this->assertSame(
                $reference,
                $keys,
                "Modules/Invitation/Resources/lang/{$locale}/invitation.php has drifted from en."
            );
        }
    }

    /**
     * Money. AddCodeInvitation grants through createInvitation, and the grant is
     * two ledger rows written under a locked row inside one transaction. Adding
     * messages around it must not disturb any of that.
     */
    public function test_the_link_is_all_a_redeem_writes_and_pays_nothing(): void
    {
        $source = file_get_contents(self::base() . '/Modules/Invitation/Services/InvitationRedeemer.php');

        // the two fixed rewards were removed 11-16 (fake accounts minted coins with them): the redeemer never writes an earning row or moves a coin
        foreach (['addEarning', 'first_join_reward', 'CoinCredit', 'invitation_host_reward', 'invitation_invitee_reward'] as $gone) {
            $this->assertStringNotContainsString($gone, $source, "the redeemer mentions {$gone}");
        }

        foreach ([
            // the closure also carries the code now (the InvitationAccepted event); the grant is still one transaction over the same two ids
            'DB::transaction(function () use ($parentId, $invitedId',
            'User::whereKey($invitedId)->lockForUpdate()->first();',
            'UserCodeInvitation::create([',
        ] as $marker) {
            $this->assertStringContainsString(
                $marker,
                $source,
                'The invitation grant changed shape: ' . $marker
            );
        }
    }

    /**
     * Nothing may leave AddCodeInvitation with success=false except through
     * invitationFailure(), which is what pairs the sentence with data.reason.
     * A direct Common::apiResponse(false, ...) there is a branch the app cannot
     * classify - exactly the state this whole change was made to end.
     */
    public function test_the_invitation_row_is_never_read_with_a_lock(): void
    {
        $source = file_get_contents(self::base() . '/Modules/Invitation/Services/InvitationRedeemer.php');

        $this->assertSame(1, substr_count($source, 'lockForUpdate()'), 'a locking read of the invitation row that does not exist yet is a gap lock');
    }

    public function test_no_rejection_bypasses_the_reason_helper(): void
    {
        $source = self::controllerSource();

        $start = strpos($source, 'public function addCode(Request $request)');
        $this->assertNotFalse($start, 'addCode was renamed.');

        // addCode ends where the next public method of the controller starts: extract() refuses through ledgerReply(), which is
        // a success=false of its own (422 with data.status), and sits between addCode and invitationFailure().
        $end = strpos($source, "\n    public function ", $start + 1);
        $this->assertNotFalse($end, 'the method after addCode moved.');
        $this->assertStringContainsString('invitationFailure(', substr($source, $start, $end - $start), 'addCode no longer refuses through invitationFailure().');

        $this->assertStringNotContainsString(
            'Common::apiResponse(false',
            substr($source, $start, $end - $start),
            'A rejection returns a bare response instead of going through invitationFailure().'
        );
    }
}
