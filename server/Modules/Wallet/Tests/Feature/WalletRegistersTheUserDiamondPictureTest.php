<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\DiamondIcon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\CoinImageMirror;
use Tests\TestCase;

/**
 * The wallet owns the user's diamond picture (setting `user_diamond_image`), so it registers the kind with the panel's DiamondIcon, and the
 * coin-balance list column draws the diamond through it instead of a stock icon.
 */
class WalletRegistersTheUserDiamondPictureTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_user_kind_is_registered_with_the_picture_setting_of_the_wallet(): void
    {
        $this->assertContains('user', DiamondIcon::kinds());

        $set = fn (?string $path) => $this->setPicture($path);
        $set(null);
        $this->assertNull(DiamondIcon::url('user'));
        $this->assertStringContainsString('fa-gem', DiamondIcon::html('user'), 'no picture yet: the stock icon');

        $set('uploads/diamond-user.png');
        $this->assertNotNull(DiamondIcon::url('user'));
        $this->assertStringContainsString('diamond-user.png', DiamondIcon::html('user'));
    }

    public function test_the_coin_balance_column_draws_the_diamond_through_the_component(): void
    {
        $source = (string) file_get_contents(base_path('Modules/Wallet/Admin/Support/CoinBalanceUserList.php'));

        $this->assertStringContainsString("DiamondIcon::html('user')", $source);
        $this->assertStringNotContainsString('fa-diamond', $source);
    }

    private function setPicture(?string $path): void
    {
        DB::table('settings')->where('key', CoinImageMirror::DIAMOND_KEY)->delete();
        if ($path !== null) {
            DB::table('settings')->insert(['key' => CoinImageMirror::DIAMOND_KEY, 'value' => $path, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
        request()->attributes->remove('diamond_icon.url.user.' . CoinImageMirror::DIAMOND_KEY);
    }
}
