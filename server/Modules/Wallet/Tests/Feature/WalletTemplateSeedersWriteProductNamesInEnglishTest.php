<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Support\I18n\Glossary;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Database\Seeders\WalletDatabaseSeeder;
use Modules\Wallet\Entities\WalletField;
use Modules\Wallet\Entities\WalletTemplate;
use Tests\TestCase;

/**
 * The payout methods the add-on seeds (Vodafone Cash, Etisalat Cash, Orange Cash, WE Pay, Instapay, Binance) are product names, and the owner's
 * rule (10-19, 11-02) is that the name of a product is written in English in every language: the Arabic title of each is the English one, never
 * «فودافون كاش», «انستا باي» or «باينانس». The seeders are run for real (inside a transaction) and each row they saved is read back from the
 * database, which is what the app's withdrawal form shows on an Arabic phone.
 */
final class WalletTemplateSeedersWriteProductNamesInEnglishTest extends TestCase
{
    use DatabaseTransactions;

    /** the English titles of the six methods that are product names, and the field that carries one */
    private const METHODS = ['Vodafone Cash', 'Etisalat Cash', 'Orange Cash', 'WE Pay', 'Instapay', 'Binance'];

    private const FIELD = 'Instapay ID';

    /** the six names as people write them in Arabic letters */
    private const IN_ARABIC_LETTERS = ['فودافون', 'اتصالات كاش', 'اورنج', 'أورنج', 'وي باي', 'انستا باي', 'إنستا باي', 'باينانس', 'بينانس'];

    /** @var list<WalletTemplate|WalletField> every row the seeders saved, as the database holds it */
    private array $written = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue(Schema::hasTable('wallet_templates') && Schema::hasTable('wallet_fields'), 'the add-on tables are missing: the guard cannot run');

        $saved = function (WalletTemplate|WalletField $row): void {
            $this->written[] = $row;
        };
        Event::listen('eloquent.saved: ' . WalletTemplate::class, $saved);
        Event::listen('eloquent.saved: ' . WalletField::class, $saved);
        $this->seed(WalletDatabaseSeeder::class);
        $this->written = array_map(static fn (WalletTemplate|WalletField $row): WalletTemplate|WalletField => $row->fresh(), $this->written);
    }

    public function test_the_arabic_title_of_each_payout_method_that_is_a_product_name_is_the_english_one(): void
    {
        $titles = [];
        foreach ($this->written as $row) {
            $titles[$row::class][$row->getTranslation('title', 'en')] = $row->getTranslation('title', 'ar', false);
        }

        foreach (self::METHODS as $english) {
            $this->assertArrayHasKey($english, $titles[WalletTemplate::class] ?? [], "the seeders write the method {$english}");
            $this->assertSame($english, $titles[WalletTemplate::class][$english], "the Arabic title of the method {$english}");
        }
        $this->assertArrayHasKey(self::FIELD, $titles[WalletField::class] ?? [], 'the seeders write the Instapay field');
        $this->assertSame(self::FIELD, $titles[WalletField::class][self::FIELD], 'the Arabic label of the Instapay field');
    }

    public function test_no_text_the_seeders_wrote_has_a_name_in_arabic_letters_or_drops_a_name_of_its_english_text(): void
    {
        $texts = [];
        foreach ($this->written as $row) {
            foreach ($row->translatable as $attribute) {
                $texts[] = [$row::class . '.' . $attribute, $row->getTranslation($attribute, 'en'), $row->getTranslation($attribute, 'ar', false)];
            }
        }
        $this->assertGreaterThan(8, count($texts), 'the seeded rows were read');

        $problems = [];
        foreach ($texts as [$what, $english, $arabic]) {
            foreach (Glossary::termsLost($english, $arabic, self::METHODS) as $term) {
                $problems[] = "{$what} \"{$english}\" holds {$term} and \"{$arabic}\" does not";
            }
            foreach (self::IN_ARABIC_LETTERS as $letters) {
                if (str_contains($arabic, $letters)) {
                    $problems[] = "{$what} \"{$english}\" is written \"{$arabic}\" (a name in Arabic letters: {$letters})";
                }
            }
        }

        $this->assertSame([], $problems, "Seeded payout texts that write a product name in Arabic:\n" . implode("\n", $problems));
    }

    public function test_the_check_sees_the_names_as_the_seeders_used_to_write_them(): void
    {
        $this->assertSame(['Vodafone Cash'], Glossary::termsLost('Vodafone Cash', 'فودافون كاش', self::METHODS));
        $this->assertSame(['Binance'], Glossary::termsLost('Binance', 'باينانس', self::METHODS));
        $this->assertEqualsCanonicalizing(['ID', 'Instapay'], Glossary::termsLost('Instapay ID', 'معرف انستا باي', self::METHODS));
        $this->assertSame([], Glossary::termsLost('Vodafone Cash', 'Vodafone Cash', self::METHODS));
    }
}
