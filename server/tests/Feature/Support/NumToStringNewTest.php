<?php

namespace Tests\Feature\Support;

use Tests\TestCase;

/**
 * numToStringNew() writes a big number short (a wallet report, the landing page's counters). The size letter used to be a Latin K/M/B in
 * every language, so an Arabic page read "4.2M". The size is now a text of the language; English is unchanged.
 */
class NumToStringNewTest extends TestCase
{
    public function test_english_keeps_the_letters_it_always_had(): void
    {
        app()->setLocale('en');

        $this->assertSame('999', numToStringNew(999));
        $this->assertSame('1K', numToStringNew(1000));
        $this->assertSame('1.5K', numToStringNew('1500'));
        $this->assertSame('1.2K', numToStringNew('1233'));
        $this->assertSame('4.2M', numToStringNew(4250000));
        $this->assertSame('2B', numToStringNew(2000000000));
        $this->assertSame('3T', numToStringNew(3000000000000));
        $this->assertSame('0', numToStringNew(null));
        $this->assertSame('2K', numToStringNew('2K'), 'a figure already written short passes through');
    }

    public function test_arabic_writes_the_size_in_arabic(): void
    {
        app()->setLocale('ar');

        $this->assertSame('999', numToStringNew(999));
        $this->assertSame('1 ألف', numToStringNew(1000));
        $this->assertSame('1.5 ألف', numToStringNew(1500));
        $this->assertSame('4.2 مليون', numToStringNew(4250000));
        $this->assertSame('2 مليار', numToStringNew(2000000000));
        $this->assertSame('3 تريليون', numToStringNew(3000000000000));
    }

    public function test_no_size_of_the_arabic_page_keeps_a_latin_letter(): void
    {
        app()->setLocale('ar');

        foreach ([1000, 25000, 4250000, 7000000000, 5000000000000, 6000000000000000, 8000000000000000000] as $number) {
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', numToStringNew($number), "numToStringNew({$number})");
        }
    }

    public function test_the_sextillion_starts_at_1e21_and_the_figures_below_it_keep_their_size(): void
    {
        app()->setLocale('en');

        // the powers of ten up to 1e22 and 999e18 are exact in a float, so these figures are exact too
        $this->assertSame('999E', numToStringNew(999e18), 'the last number that is still a quintillion');
        $this->assertSame('1F', numToStringNew(1e21), 'the first sextillion');
        $this->assertSame('10F', numToStringNew(1e22));
        $this->assertSame('1F', numToStringNew('1e21'), 'a numeric string is read as a number');
        $this->assertSame('1F', numToStringNew('1000000000000000000000'));
    }

    public function test_the_sextillion_is_the_last_size_so_a_bigger_number_grows_the_figure_not_the_size(): void
    {
        app()->setLocale('en');

        // beyond 1e21 the loop stops at the sextillion, which is the last size the language has a word for: the figure grows, the size stays, and
        // a figure is never written without its size (the loop used to be able to run past the last size and print 1e24 as "1")
        foreach ([[1e24, 1000.0], [1e27, 1e6], [1e30, 1e9]] as [$number, $figure]) {
            $short = numToStringNew($number);

            $this->assertStringEndsWith('F', $short, "numToStringNew({$number})");
            $this->assertEqualsWithDelta($figure, (float) $short, 0.2, "the figure of {$number}: {$short}");
        }
    }

    public function test_arabic_names_the_sextillion_and_keeps_it_for_every_bigger_number(): void
    {
        app()->setLocale('ar');

        $this->assertSame('1 سكستيليون', numToStringNew(1e21));
        $this->assertSame('10 سكستيليون', numToStringNew(1e22));
        foreach ([1e21, 1e22, 1e24, 1e27, 1e30] as $number) {
            $short = numToStringNew($number);

            $this->assertStringEndsWith(' سكستيليون', $short, "numToStringNew({$number})");
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', $short, "numToStringNew({$number})");
        }
    }

    public function test_every_size_has_a_line_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $lines = (array) include resource_path("lang/{$locale}/numbers.php");

            foreach (['thousand', 'million', 'billion', 'trillion', 'quadrillion', 'quintillion', 'sextillion'] as $size) {
                $this->assertStringContainsString('%s', (string) ($lines[$size] ?? ''), "{$locale}: {$size}");
            }
        }
    }

    public function test_a_percent_sign_in_an_edited_size_text_does_not_break_the_page(): void
    {
        app()->setLocale('en');
        // a text edited in the panel may carry a % of its own: it must print as written, never be read as a format
        app('translator')->addLines(['numbers.thousand' => '100% %s K', 'numbers.million' => '%d%s M'], 'en');

        $this->assertSame('100% 1.5 K', numToStringNew(1500));
        $this->assertSame('%d4.2 M', numToStringNew(4250000));
    }
}
