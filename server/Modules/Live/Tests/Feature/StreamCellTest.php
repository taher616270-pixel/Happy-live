<?php

namespace Modules\Live\Tests\Feature;

use Modules\Live\Admin\Support\StreamCell;
use Tests\TestCase;

/**
 * The stream cell of the live-streams grids is drawn with the kit (the avatar and the plain link), escapes what it is given, and keeps no
 * hand-written style.
 */
class StreamCellTest extends TestCase
{
    use \Modules\Live\Tests\Support\RequiresFeatures;

    /** @var list<string> */
    protected array $needsFeatures = ['Live'];

    public function test_it_draws_the_cover_as_the_kit_avatar_with_the_title_and_the_id(): void
    {
        $html = StreamCell::card('Night show', 'https://example.test/c.jpg', 42, '/admin/rooms/42');

        $this->assertStringContainsString('pnl-av', $html);
        $this->assertStringContainsString('src="https://example.test/c.jpg"', $html);
        $this->assertStringContainsString('Night show', $html);
        $this->assertStringContainsString('ID: 42', $html);
        $this->assertStringContainsString('href="/admin/rooms/42"', $html);
        $this->assertStringNotContainsString('style=', $html);
    }

    public function test_the_admin_list_links_a_stream_to_the_live_rooms_resource_not_the_rooms_one(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../Admin/Controllers/LiveStreamController.php')
            . (string) file_get_contents(__DIR__ . '/../../Admin/Controllers/Concerns/LiveStreamsPortalTrait.php')
            . (string) file_get_contents(__DIR__ . '/../../Resources/views/streams/index.blade.php')
            . (string) file_get_contents(__DIR__ . '/../../Resources/views/streams/show.blade.php');

        $this->assertStringContainsString("url('admin/live-rooms')", $src);
        $this->assertStringNotContainsString('admin/rooms/', $src);
        $this->assertStringNotContainsString("/rooms/'", $src);
    }

    public function test_it_escapes_the_title(): void
    {
        $html = StreamCell::card('<script>alert(1)</script>', null, 7, null);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_a_link_that_is_not_safe_is_not_drawn_as_a_link(): void
    {
        $html = StreamCell::card('x', null, 7, 'javascript:alert(1)');

        $this->assertStringNotContainsString('javascript:', $html);
    }
}
