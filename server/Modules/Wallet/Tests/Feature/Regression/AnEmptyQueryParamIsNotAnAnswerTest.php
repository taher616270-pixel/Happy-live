<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * `request('class', 'user')` does not fall back when the key is present and
 * empty - a present key holds '', and '' is what you get.
 *
 * The app sends `class=` with nothing after it from every caller of the coin
 * report except the agency shipping screen, because BillParam.shippingType
 * defaults to ''. So the controller's match fell through both arms into the
 * else, and the endpoint answered [] - to everyone, on every client, since the
 * screen shipped. The live diamond record read "no transactions" for every
 * user and nobody could tell it from an empty wallet.
 *
 * Two things are held here. The framework behaviour, because the fix only
 * makes sense if that is true. And the controller reading it correctly,
 * because it is the thing that broke.
 */
class AnEmptyQueryParamIsNotAnAnswerTest extends TestCase
{
    public function test_a_present_but_empty_param_does_not_reach_the_default(): void
    {
        app()->instance('request', Request::create('/x', 'GET', ['class' => '']));

        $this->assertSame('', request('class', 'user'),
            'لو ده اتغيّر، الإصلاح في CoinReportController بقى بلا لزوم — راجعه');

        app()->instance('request', Request::create('/x', 'GET', []));

        $this->assertSame('user', request('class', 'user'),
            'الغياب التام هو الحالة الوحيدة اللي بتوصل للقيمة الافتراضية');
    }

    public function test_the_coin_report_reads_an_empty_class_as_user(): void
    {
        $source = file_get_contents(
            base_path('Modules/Wallet/Http/Controllers/Api/CoinReportController.php')
        );

        $this->assertStringNotContainsString("request('class', 'user')", $source,
            'رجع للقيمة الافتراضية بتاعة request() — دي مش بتشتغل مع باراميتر موجود وفاضي');

        $this->assertStringContainsString("request('class') ?: 'user'", $source,
            'الفاضي لازم يتقرا user، وإلا التقرير بيرجع [] لكل المستخدمين');
    }
}
