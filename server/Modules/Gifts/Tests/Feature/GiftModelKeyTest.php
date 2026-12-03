<?php

namespace Modules\Gifts\Tests\Feature;

use App\Support\FeatureModels;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Providers\GiftsServiceProvider;
use Tests\TestCase;

/** Other features ask for the gift class by the key 'gift' (FeatureModels::of('gift')); the gifts provider answers it. */
class GiftModelKeyTest extends TestCase
{
    public function test_the_gift_key_answers_the_gift_class_after_the_provider_registers(): void
    {
        FeatureModels::flush();
        $this->assertFalse(FeatureModels::has('gift'));

        (new GiftsServiceProvider($this->app))->register();

        $this->assertTrue(FeatureModels::has('gift'));
        $this->assertSame(Gift::class, FeatureModels::of('gift'));
    }
}
