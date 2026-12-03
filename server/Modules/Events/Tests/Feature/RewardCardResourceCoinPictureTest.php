<?php

namespace Modules\Events\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Http\Request;
use Modules\Events\Transformers\RewardCardResource;
use Tests\TestCase;

/**
 * The coin prize card of the app's API (the events' prizes and the host levels' rewards) shows the wallet's ONE coin picture, the one the admin
 * changed, never a file name typed in the resource.
 */
class RewardCardResourceCoinPictureTest extends TestCase
{
    private function card(): array
    {
        $row = (object) ['type' => 'coins', 'target' => 5000, 'expire' => 0];
        return (new RewardCardResource($row))->toArray(Request::create('/'));
    }

    public function test_a_coin_card_carries_the_picture_the_admin_set_in_the_wallet(): void
    {
        $answer = (object) ['url' => 'https://cdn.test/admin-coin-reward-card-1120.png'];
        FeatureCalls::register('wallet.coin_image_url', 'wallet', fn () => $answer->url);
        try {
            $card = $this->card();
            $this->assertSame('5000 /coins', $card['name']);
            $this->assertSame('https://cdn.test/admin-coin-reward-card-1120.png', $card['image']);

            $answer->url = 'https://cdn.test/admin-changed-it-again-1120.png';
            $this->assertSame('https://cdn.test/admin-changed-it-again-1120.png', $this->card()['image'], 'the admin changed it: the card follows');
        } finally {
            FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => \Modules\Wallet\Support\CoinImageMirror::url());
        }
    }

    public function test_with_no_wallet_the_card_draws_no_coin(): void
    {
        FeatureCalls::register('wallet.coin_image_url', 'wallet', fn () => '');
        try {
            $this->assertSame('', $this->card()['image']);
        } finally {
            FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => \Modules\Wallet\Support\CoinImageMirror::url());
        }
    }
}
