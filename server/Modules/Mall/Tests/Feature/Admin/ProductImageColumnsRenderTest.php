<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\FillsRows;
use Tests\Support\WalksPanelPages;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#709: the pages the owner pointed at really answer with the product-picture component
 * (class pnl-pi, the fixed box), for a PNG and for an SVGA, and no longer with an <img> sized by the grid.
 */
class ProductImageColumnsRenderTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Mall', 'Vip', 'Gifts'];

    use DatabaseTransactions, FillsRows, WalksPanelPages;

    private const PNG = 'files/p709_item.png';

    private const SVGA = 'files/p709_item.svga';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        $this->seedPerfWorld(2);
    }

    private function page(string $uri): string
    {
        ResetLaravelAdminStateBeforeOctaneRequest::reset($this->app);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->perfActors['admin'], 'admin');

        return $this->get($uri)->assertOk()->getContent();
    }

    private function row(string $html, string $needle): string
    {
        $this->assertStringContainsString($needle, $html, 'the row of the test item is not on the page');

        return $html;
    }

    public function test_the_vip_wares_grid_draws_both_pictures_in_the_component(): void
    {
        $this->fillRow('wares', ['get_type' => 1, 'type' => 4, 'level' => 1, 'show_img' => self::PNG, 'img2' => self::SVGA, 'name' => 'p709 vip ware']);

        $html = $this->row($this->page('/admin/wares-vips'), self::PNG);

        $this->assertMatchesRegularExpression('#<span class="pnl-pi" data-preview-src="[^"]*' . preg_quote(self::PNG, '#') . '"[^>]*><img src="[^"]*' . preg_quote(self::PNG, '#') . '"#', $html);
        $this->assertDoesNotMatchRegularExpression('#<img[^>]*' . preg_quote(self::PNG, '#') . '[^>]*style=#', $html, 'the picture is sized by the grid again');
    }

    public function test_the_products_screen_draws_the_png_and_the_svga_in_the_component(): void
    {
        $this->fillRow('wares', ['get_type' => 2, 'type' => 1, 'level' => 1, 'show_img' => self::PNG, 'img2' => self::SVGA, 'name' => 'p709 product']);

        $html = $this->row($this->page('/admin/wares?type=1'), self::PNG);

        $this->assertMatchesRegularExpression('#<span class="pnl-pi" data-preview-src="[^"]*' . preg_quote(self::PNG, '#') . '"#', $html);
        $this->assertMatchesRegularExpression('#<span class="pnl-pi pnl-pi--svga" data-preview-svga="[^"]*' . preg_quote(self::SVGA, '#') . '"#', $html);
    }

    public function test_the_level_gift_grid_draws_the_png_and_the_svga_in_the_component(): void
    {
        $ovip = $this->fillRow('o_vips', ['level' => 7]);
        $this->fillRow('wares', ['get_type' => 1, 'type' => 4, 'level' => 7, 'is_active_for_vip' => 1, 'show_img' => self::PNG, 'img2' => self::SVGA, 'name' => 'p709 frame']);

        $html = $this->row($this->page('/admin/ovip-gift/' . $ovip . '?type=4'), self::PNG);

        $this->assertMatchesRegularExpression('#<span class="pnl-pi" data-preview-src="[^"]*' . preg_quote(self::PNG, '#') . '"#', $html);
        $this->assertMatchesRegularExpression('#<span class="pnl-pi pnl-pi--svga" data-preview-svga="[^"]*' . preg_quote(self::SVGA, '#') . '"#', $html);
        $this->assertStringContainsString('data-anim="svga" data-autoplay="1"', $html);
        $this->assertStringNotContainsString('pnl-pi__tag', $html, 'the grey SVGA square is gone (#754)');
    }

    public function test_the_gifts_grid_draws_the_icon_in_the_component(): void
    {
        $this->fillRow('gifts', ['img' => self::PNG, 'show_img' => self::PNG, 'name' => 'p709 gift']);

        $html = $this->row($this->page('/admin/gifts'), self::PNG);

        $this->assertMatchesRegularExpression('#<span class="pnl-pi" data-preview-src="[^"]*' . preg_quote(self::PNG, '#') . '"#', $html);
        $this->assertStringNotContainsString("class='img img-thumbnail'", $html);
    }
}
