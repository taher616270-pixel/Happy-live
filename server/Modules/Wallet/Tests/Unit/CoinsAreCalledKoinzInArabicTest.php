<?php

namespace Modules\Wallet\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The owner's term for the coin is «الكوينز»: never «النقاط» (points) and never «العملات المعدنية» in the wallet's Arabic texts. Points that
 * really are points (the user's points balance, XP) keep their word.
 */
class CoinsAreCalledKoinzInArabicTest extends TestCase
{
    private const FILES = ['Resources/lang/ar.json', 'Resources/i18n/app/ar.json'];

    /** @return array<string,array<string,string>> file => key => text */
    private function texts(): array
    {
        $out = [];
        foreach (self::FILES as $file) {
            $out[$file] = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
        }

        return $out;
    }

    public function test_a_coin_key_is_never_called_points(): void
    {
        foreach ($this->texts() as $file => $texts) {
            foreach ($texts as $key => $text) {
                if (is_string($text) && stripos($key, 'coin') !== false) {
                    $this->assertStringNotContainsString('نقاط', $text, "{$file}: '{$key}'");
                    $this->assertStringNotContainsString('نقطة', $text, "{$file}: '{$key}'");
                }
            }
        }
    }

    public function test_no_text_calls_the_coin_metal_coins(): void
    {
        foreach ($this->texts() as $file => $texts) {
            foreach ($texts as $key => $text) {
                if (is_string($text)) {
                    $this->assertStringNotContainsString('العملات المعدنية', $text, "{$file}: '{$key}'");
                    $this->assertStringNotContainsString('عملات معدنية', $text, "{$file}: '{$key}'");
                }
            }
        }
    }

    public function test_the_coins_titles_say_koinz(): void
    {
        $lang = $this->texts()['Resources/lang/ar.json'];
        $app = $this->texts()['Resources/i18n/app/ar.json'];

        $this->assertSame('الكوينز', $lang['Coins']);
        $this->assertSame('الكوينز', $lang['coins']);
        $this->assertSame('الكوينز', $app['My Coins']);
    }

    /** @return array<string,string> "file: key" => text, of every Arabic text the wallet ships (the json files and the php lang files) */
    private function allArabicTexts(): array
    {
        $out = [];
        foreach ($this->texts() as $file => $texts) {
            foreach ($texts as $key => $text) {
                if (is_string($text)) {
                    $out["{$file}: {$key}"] = $text;
                }
            }
        }
        foreach (glob(dirname(__DIR__, 2) . '/Resources/lang/ar/*.php') as $file) {
            foreach ((array) require $file as $key => $text) {
                if (is_string($text)) {
                    $out[basename($file) . ": {$key}"] = $text;
                }
            }
        }

        return $out;
    }

    public function test_no_arabic_text_of_the_wallet_calls_the_coin_a_currency_word(): void
    {
        $words = ['عملة', 'عملات', 'عملتان'];
        foreach ($this->allArabicTexts() as $where => $text) {
            foreach ($words as $word) {
                $this->assertStringNotContainsString($word, $text, "{$where} says «{$word}»: the coin is «كوينز»");
            }
        }
    }

    public function test_the_unit_of_the_spend_sheet_is_koinz_in_every_plural_form(): void
    {
        $app = $this->texts()['Resources/i18n/app/ar.json'];

        foreach (['Coin', 'Coins', 'Coin unit', 'Coin unit.zero', 'Coin unit.one', 'Coin unit.two', 'Coin unit.few', 'Coin unit.many', 'Coin unit.other', 'Wallet coins'] as $key) {
            $this->assertSame('كوينز', $app[$key], $key);
        }
    }

    public function test_an_amount_and_its_unit_are_bound_by_a_no_break_space(): void
    {
        foreach ($this->allArabicTexts() as $where => $text) {
            $this->assertDoesNotMatchRegularExpression('/:(amount|coins) كوينز/u', $text, "{$where}: the amount and the unit can be split across lines");
        }
        $wallet = $this->allArabicTexts()['wallet.php: payment_description'];
        $this->assertStringContainsString(":amount\u{00A0}كوينز", $wallet);
    }
}
