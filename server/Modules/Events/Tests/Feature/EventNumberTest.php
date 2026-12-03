<?php

namespace Modules\Events\Tests\Feature;

use Modules\Events\Support\EventNumber;
use Tests\TestCase;

/** The one figure rule of the event pages: small in full, from 100,000 short (the app's AppNum.adaptive says the same). */
class EventNumberTest extends TestCase
{
    public function test_a_small_number_is_written_in_full_and_from_a_hundred_thousand_it_is_short(): void
    {
        $this->assertSame('0', EventNumber::adaptive(0));
        $this->assertSame('1,250', EventNumber::adaptive(1250));
        $this->assertSame('99,999', EventNumber::adaptive(99999));
        $this->assertSame('100K', EventNumber::adaptive(100000));
        $this->assertSame('125K', EventNumber::adaptive('125000'));
        $this->assertSame('12.5M', EventNumber::adaptive(12500000));
        $this->assertSame('1B', EventNumber::adaptive(1000986508));
        $this->assertSame('50B', EventNumber::adaptive(50000000000.0));
        $this->assertSame('0', EventNumber::adaptive(null));
    }
}
