<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * A failed recharge must tell the user what happened, not name a lang key.
 *
 * The path, end to end
 * --------------------
 *   POST /api/.../charge-agency                       routes/api.php:643
 *     -> ChargeController::chargeFromAgencyToAnother   Modules/PaymentGateways/Http/Controllers/Api/V1/ChargeController.php:575
 *          try { $this->chargeService->chargeAgencyToAnother($from, $request); }
 *          catch (Exception $e) { return Common::apiResponse(0, $e->getMessage()); }   :614-616
 *     -> ChargeRepoService::chargeAgencyToAnother      Modules/PaymentGateways/Services/ChargeRepoService.php:479
 *          throw new Exception(__('api.notHaveAmount'));                               :502
 *
 * getMessage() is forwarded verbatim into the API `message` field, so whatever
 * __() returns is what the app prints. Six of the keys thrown along that path -
 * api.notAgency, api.notHaveAmount, api.invalidType, api.notAgencyFound,
 * api.notActive, api.notUser - existed in no locale at all. resources/lang/en/
 * api.php defines notCharge and yorSelf but never these, so Illuminate's
 * Translator::get fell through to handleMissingTranslationKey and returned the
 * key itself. A shipping agency short on coins was told "api.notHaveAmount".
 *
 * Note that a missing JSON key is not the same as a missing group key.
 * Translator::get looks the raw key up in the JSON bundle for the CURRENT
 * locale only, with no fallback-locale pass, and only then parses it as
 * group.item. So a dotted key that no group file defines can never resolve, in
 * any locale, which is why this was broken in en and ar alike.
 *
 * The repair uses full-sentence keys - the pattern already used by
 * CashFreeController, AdminRbacGuard, EntityWalletService and ~60 other sites.
 * A sentence that no translator has picked up yet still renders as itself, so
 * the failure mode of an untranslated string is readable English rather than an
 * identifier. Language files were not touched by this change.
 *
 * The guard below is written against the whole service rather than the six
 * repaired lines, so the next message added there is covered too. It reads
 * commented-out throws as well, and that is deliberate: the self-charge check
 * at :568 is parked behind comment markers and was still holding
 * api.notYourself, so re-enabling it would have shipped the same defect back.
 */
class ChargeFailureMessageIsReadableTest extends TestCase
{
    private const SERVICE = 'Modules/PaymentGateways/Services/ChargeRepoService.php';

    /** The six that were returning their own key. */
    private const REPAIRED = [
        'You do not own a shipping agency.',
        'Your agency does not have enough coins for this transfer.',
        'Unsupported transfer type. Choose either a user or an agency.',
        'The receiving agency was not found.',
        'The receiving agency is not active.',
        'The receiving user was not found.',
    ];

    public function test_no_message_the_charge_service_throws_resolves_to_its_own_key(): void
    {
        $source = file_get_contents(base_path(self::SERVICE));

        preg_match_all(
            "~throw new \\\\?Exception\(__\('([^']+)'\)~",
            $source,
            $matches
        );

        $keys = array_unique($matches[1]);

        $this->assertNotEmpty($keys, 'Extracted no messages - the regex no longer matches the source.');

        $broken = [];

        foreach ($keys as $key) {
            foreach (['en', 'ar'] as $locale) {
                Lang::setLocale($locale);

                $rendered = __($key);

                if ($this->looksLikeARawKey($key, $rendered)) {
                    $broken[] = "[{$locale}] {$key}";
                }
            }
        }

        $this->assertSame(
            [],
            $broken,
            'ChargeController forwards these straight into the API `message` field, so a key '
            . "that resolves to itself is printed to the user as-is. Either define the key in "
            . "resources/lang/<locale>/<group>.php, or - the pattern this codebase uses - pass "
            . "the English sentence itself to __(), which reads correctly even before it is "
            . "translated.\nUnresolved:\n  " . implode("\n  ", $broken)
        );
    }

    public function test_the_repaired_messages_render_as_sentences(): void
    {
        foreach (['en', 'ar'] as $locale) {
            Lang::setLocale($locale);

            foreach (self::REPAIRED as $message) {
                $rendered = __($message);

                $this->assertIsString($rendered);

                $this->assertMatchesRegularExpression(
                    '~\s~',
                    $rendered,
                    "[{$locale}] '{$message}' rendered as '{$rendered}', which has no whitespace "
                    . 'and so cannot be a sentence.'
                );

                $this->assertDoesNotMatchRegularExpression(
                    '~^[A-Za-z_]+(::|\.)[A-Za-z_.]+$~',
                    $rendered,
                    "[{$locale}] '{$message}' rendered as the identifier '{$rendered}'."
                );
            }
        }
    }

    /**
     * The wiring that makes the above matter. If the controller ever stops
     * forwarding getMessage() this guard is guarding nothing, and silently
     * passing would be worse than failing.
     */
    public function test_the_controller_still_forwards_the_exception_message_to_the_user(): void
    {
        $controller = file_get_contents(
            base_path('Modules/PaymentGateways/Http/Controllers/Api/V1/ChargeController.php')
        );

        $this->assertStringContainsString(
            'Common::apiResponse(0, $e->getMessage())',
            $controller,
            'ChargeController no longer hands the exception message to the caller, so this '
            . 'test is asserting against a path that no longer reaches a user. Re-point it.'
        );
    }

    /**
     * "Raw key" means the translator handed back exactly what it was given AND
     * that input is identifier-shaped. `__('balance not enough')` also returns
     * itself, but it is a sentence a user can read, which is the whole point.
     */
    private function looksLikeARawKey(string $key, mixed $rendered): bool
    {
        return is_string($rendered)
            && $rendered === $key
            && preg_match('~^[A-Za-z_]+(::|\.)[A-Za-z_.]+$~', $key) === 1;
    }
}
