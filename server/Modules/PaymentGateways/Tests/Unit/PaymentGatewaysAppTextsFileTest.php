<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Unit;

use App\Support\I18n\Glossary;
use PHPUnit\Framework\TestCase;

/**
 * The charge-agency screens of the app show these texts and the app asks the server for their Arabic: "Shipping Agents" and "The Amount Of
 * Coins" are labels, "Add Some Data" and "you can't charge to your agency" are toasts, "Loading..." is the toast after Save. A key missing
 * from Resources/i18n/app/ar.json reads English on an Arabic phone, and the app's i18n_coverage guard counts it.
 *
 * The feature carries its own Arabic for every text its screens read, also for the ones another feature ships with the same words (the
 * agencies, the chat, the profile): installed without them it still reads Arabic. The text is the one those features give the key, so no key
 * gets a second text (the one-value list of app keys). The keys after the first five are those.
 *
 * The gateways' company names (Stripe, OPay, PayPal, NowPayments, Google Pay) are not here on purpose: they are written one way in every
 * language, so the app draws them as they are and they are not keys of the translation system.
 *
 * This class reads the file only (no application, no database). PaymentGatewaysAppTextsBundleTest asks the importer for the bundle.
 */
final class PaymentGatewaysAppTextsFileTest extends TestCase
{
    /** @var list<string> */
    public const KEYS = [
        'Add Some Data', 'Loading...', 'Shipping Agents', 'The Amount Of Coins', "you can't charge to your agency",
        'Agency Owner', 'Available Balance', 'Transfer balance', 'Chat', 'Enter amount you want to transfer', 'No owner has been appointed yet',
        'Please Enter Quantity', 'Received', 'Transfer',
        'Transfer Successful!',
    ];

    /** @return array<string, string> */
    public static function file(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_every_app_text_of_the_feature_has_arabic_in_its_own_file(): void
    {
        $file = self::file();

        foreach (self::KEYS as $key) {
            $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', (string) ($file[$key] ?? ''), "no Arabic in the feature file for: {$key}");
        }
    }

    public function test_the_feature_file_uses_only_glossary_words_and_keeps_the_technical_terms(): void
    {
        $file = self::file();

        $this->assertSame([], Glossary::violations($file, 'ar'), 'a retired word is in the Arabic of the feature');
        $this->assertSame([], Glossary::translatedTerms($file), 'a technical term (ID, URL, Token...) was translated');
    }
}
