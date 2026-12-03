<?php

namespace Modules\Wallet\Tests\Feature;

use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/** Points that really are points stay «النقاط» in the text the user finally sees (base + wallet files merged), never «الكوينز». */
class PointsStayPointsInArabicTest extends TestCase
{
    public function test_the_points_that_are_points_stay_points(): void
    {
        if (! (Module::has('Wallet') && Module::isEnabled('Wallet'))) {
            $this->markTestSkipped('needs the Wallet feature installed and open (Total points comes from it)');
        }

        app()->setLocale('ar');

        $this->assertSame('النقاط', __('Points'));
        $this->assertSame('إجمالي النقاط', __('Total points'));
    }
}
