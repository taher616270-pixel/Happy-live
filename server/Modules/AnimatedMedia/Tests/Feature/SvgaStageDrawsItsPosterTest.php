<?php

declare(strict_types=1);

namespace Modules\AnimatedMedia\Tests\Feature;

use App\Admin\Support\GridImage;
use Modules\AnimatedMedia\Providers\AnimatedMediaServiceProvider;
use Tests\TestCase;

/** A product picture of a svga is drawn with its poster inside the stage (the web player keeps it while the picture waits for one of the 12 places). */
final class SvgaStageDrawsItsPosterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        GridImage::flush();
        (new AnimatedMediaServiceProvider($this->app))->boot();
    }

    public function test_the_poster_is_drawn_in_the_stage_escaped(): void
    {
        $html = GridImage::product('https://m.test/a.svga', 1, GridImage::KIND_AUTO, GridImage::SIZE_MD, 'https://m.test/p.png?x=1&y="2"');

        $this->assertStringContainsString('<span class="pnl-anim__stage"><img class="pnl-anim__poster" src="https://m.test/p.png?x=1&amp;y=&quot;2&quot;"', $html);
    }

    public function test_without_a_poster_the_stage_is_empty_for_the_player_to_fill(): void
    {
        $this->assertStringContainsString('<span class="pnl-anim__stage"></span>', GridImage::product('https://m.test/a.svga', 1));
        $this->assertStringContainsString('<span class="pnl-anim__stage"></span>', GridImage::product('https://m.test/a.svga', 1, GridImage::KIND_AUTO, GridImage::SIZE_MD, '  '));
    }
}
