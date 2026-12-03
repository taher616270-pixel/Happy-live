<?php

namespace Modules\Events\Tests\Feature;

use Modules\Events\Support\EventPrizes;
use PHPUnit\Framework\TestCase;

/**
 * The picture of a prize on an event page: the still one for an <img> (the VIP level's `badge` first, else the kind's own `image`) and, apart, the
 * raw `media` (maybe an animation) that only the app draws. A label with none gives empty strings, never null.
 */
class EventPrizesPicturesTest extends TestCase
{
    public function test_the_badge_of_a_level_comes_first_then_the_kinds_still_image(): void
    {
        $this->assertSame(['image' => 'b.png', 'still' => 'b.png', 'media' => 'm.svga'], EventPrizes::pictures(['badge' => 'b.png', 'image' => 'i.png', 'media' => 'm.svga']), 'the badge first');
        $this->assertSame(['image' => 'm.svga', 'still' => 'i.png', 'media' => 'm.svga'], EventPrizes::pictures(['image' => 'i.png', 'media' => 'm.svga']), 'no badge: the media; an <img> still gets the kind\'s image');
        $this->assertSame(['image' => 'i.png', 'still' => 'i.png', 'media' => ''], EventPrizes::pictures(['badge' => '  ', 'image' => 'i.png']), 'neither: the picture as it was');
    }

    public function test_a_label_with_no_picture_gives_empty_strings(): void
    {
        $this->assertSame(['image' => '', 'still' => '', 'media' => ''], EventPrizes::pictures(null));
        $this->assertSame(['image' => 'm.svga', 'still' => '', 'media' => 'm.svga'], EventPrizes::pictures(['image' => null, 'media' => 'm.svga']));
    }
}
