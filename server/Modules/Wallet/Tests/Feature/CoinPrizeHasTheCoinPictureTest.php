<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Helpers\Common;
use App\Rewards\Rewards;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Storage;
use Modules\Wallet\Services\Rewards\CoinsKind;
use Modules\Wallet\Support\CoinImageMirror;
use Tests\TestCase;

/**
 * Owner 11-19: the coin is ONE picture, the admin's (the wallet's settings mirror it to the coin path of the storage), else the one the wallet
 * ships. A prize of coins named no picture, so the charge-event page sent an empty image and the app drew a gift box; and a server where
 * nobody uploaded a coin would have answered the coin path with a 404. A prize, a report and a page name `CoinImageMirror::path()`.
 */
class CoinPrizeHasTheCoinPictureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->forget();
    }

    private function forget(): void
    {
        request()->attributes->remove('wallet.coin_image_path');
    }

    public function test_the_shipped_default_is_a_real_file_of_the_wallet(): void
    {
        $this->assertFileExists(base_path('Modules/Wallet/Resources/public/' . CoinImageMirror::DEFAULT_PATH));
    }

    public function test_on_a_server_with_no_admin_image_a_coin_prize_names_the_shipped_default_and_it_resolves_to_the_application(): void
    {
        Storage::fake(Common::webDisk());

        $labels = (new CoinsKind())->labels(['500', 70]);

        foreach ($labels as $target => $label) {
            $this->assertSame(CoinImageMirror::DEFAULT_PATH, $label['image'], "prize {$target}");
        }
        $this->assertSame(asset(CoinImageMirror::DEFAULT_PATH), getImagePath($labels['500']['image']), 'the default is served by the application, never by the (empty) media disk');
        $this->assertSame(asset(CoinImageMirror::DEFAULT_PATH), CoinImageMirror::url());
    }

    public function test_when_the_admin_uploaded_a_coin_every_prize_and_page_names_it(): void
    {
        Storage::fake(Common::webDisk());
        Storage::disk(Common::webDisk())->put(CoinImageMirror::COIN_PATH, 'bytes');

        $this->assertSame(CoinImageMirror::COIN_PATH, (new CoinsKind())->labels(['500'])['500']['image']);
        $this->assertSame(CoinImageMirror::COIN_PATH, CoinImageMirror::MIRRORS[CoinImageMirror::KEY][0], 'the path a prize names is the one the mirror writes');
        $this->assertSame(getImagePath(CoinImageMirror::COIN_PATH), CoinImageMirror::url());
    }

    public function test_every_page_that_labels_a_prize_through_rewards_gets_a_picture(): void
    {
        Storage::fake(Common::webDisk());

        $label = app(Rewards::class)->label('coins', 500);

        $this->assertNotNull($label);
        $this->assertSame(CoinImageMirror::DEFAULT_PATH, $label['image']);
    }

    public function test_the_answer_is_kept_for_the_request_and_follows_the_disk_after_it(): void
    {
        Storage::fake(Common::webDisk());
        $this->assertSame(CoinImageMirror::DEFAULT_PATH, CoinImageMirror::path());

        Storage::disk(Common::webDisk())->put(CoinImageMirror::COIN_PATH, 'bytes');
        $this->assertSame(CoinImageMirror::DEFAULT_PATH, CoinImageMirror::path(), 'asked again in the same request: the kept answer, no second disk read');
        $this->assertSame(CoinImageMirror::DEFAULT_PATH, request()->attributes->get('wallet.coin_image_path'));

        $this->forget();
        $this->assertSame(CoinImageMirror::COIN_PATH, CoinImageMirror::path(), 'the next request reads the disk again');
    }

    public function test_a_disk_that_throws_shows_the_shipped_default_not_an_error(): void
    {
        Storage::shouldReceive('disk')->andThrow(new \RuntimeException('disk unreachable'));

        $this->assertSame(CoinImageMirror::DEFAULT_PATH, CoinImageMirror::path());
        $this->assertSame(asset(CoinImageMirror::DEFAULT_PATH), CoinImageMirror::url());
    }

    public function test_a_feature_asks_the_wallet_by_the_call_importing_nothing(): void
    {
        Storage::fake(Common::webDisk());

        $this->assertSame(CoinImageMirror::url(), FeatureCalls::call('wallet.coin_image_url', null));
    }

    public function test_the_two_coin_icons_of_the_charge_report_come_from_the_one_address(): void
    {
        $source = (string) file_get_contents(base_path('Modules/Wallet/Admin/Concerns/ChargeReportTrait.php'));

        $this->assertSame(2, substr_count($source, 'CoinImageMirror::url()'));
        $this->assertStringNotContainsString("asset('images/coin", $source, 'no static coin file left in the report');
    }
}
