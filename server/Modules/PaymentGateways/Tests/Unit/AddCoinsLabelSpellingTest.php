<?php

namespace Modules\PaymentGateways\Tests\Unit;

use Tests\TestCase;

/**
 * The "add coins" button of the charge agencies grid and the user charge actions
 * reads paymentgateways::dashboard.add_coins. The Arabic text was a misspelt
 * "أضافة رصبد" (hamza and a typo, and it says balance, not coins).
 */
class AddCoinsLabelSpellingTest extends TestCase
{
    public function test_arabic_label_is_spelt_right_and_says_coins(): void
    {
        $file = dirname(__DIR__, 2) . '/Resources/lang/ar/dashboard.php';
        $lang = require $file;

        $this->assertSame('إضافة كوينز', $lang['add_coins']);
    }
}
