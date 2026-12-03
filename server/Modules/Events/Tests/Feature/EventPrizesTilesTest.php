<?php

namespace Modules\Events\Tests\Feature;

use App\Rewards\Contracts\LocalizedRewardKind;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Modules\Events\Entities\Reward;
use Modules\Events\Support\EventPrizes;
use Tests\TestCase;

/**
 * The tiles an event page draws for its prizes (picture, name, days) are asked of each kind ONCE for all the prizes of that kind, so a page of
 * twelve prizes of two kinds is two reads, and an amount (coins) shows its amount and the coin.
 */
class EventPrizesTilesTest extends TestCase
{
    /** @var array<string, int> kind => how many times its labels were asked */
    public static array $asked = [];

    private function register(): void
    {
        self::$asked = [];
        $kinds = new RewardKinds();
        $kinds->register($this->kind('ware', false, true));
        $kinds->register($this->kind('coins', true, false));
        $this->app->instance(Rewards::class, new Rewards($kinds));
        $this->app->instance(\Modules\Rewards\Support\RewardKinds::class, $kinds);
    }

    private function kind(string $key, bool $amount, bool $days): LocalizedRewardKind
    {
        return new class($key, $amount, $days) implements LocalizedRewardKind {
            public function __construct(private string $key, private bool $amount, private bool $days)
            {
            }

            public function key(): string
            {
                return $this->key;
            }

            public function label(): string
            {
                return ucfirst($this->key);
            }

            public function available(): bool
            {
                return true;
            }

            public function offeredAt(string $surface): bool
            {
                return true;
            }

            public function isAmount(): bool
            {
                return $this->amount;
            }

            public function selectable(): ?array
            {
                return $this->days ? ['selectable' => 'x', 'field' => 'target1'] : null;
            }

            public function check(RewardSpec $spec): ?SkipReason
            {
                return null;
            }

            public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
            {
                return GrantOutcome::granted();
            }

            public function labels(array $targets): array
            {
                EventPrizesTilesTest::$asked[$this->key] = (EventPrizesTilesTest::$asked[$this->key] ?? 0) + 1;

                return $this->amount ? [] : collect($targets)->mapWithKeys(fn ($t) => [$t => ['name' => 'Frame ' . $t, 'image' => 'frames/' . $t . '.webp']])->all();
            }

            public function labelsIn(array $targets, ?string $lang): array
            {
                return $this->labels($targets);
            }
        };
    }

    private function prize(int $id, string $type, int|string $target, int $expire = 7): Reward
    {
        return (new Reward(['type' => $type, 'target' => $target, 'expire' => $expire, 'level' => 1]))->forceFill(['id' => $id]);
    }

    public function test_each_kind_is_asked_once_for_all_its_prizes(): void
    {
        $this->register();
        $prizes = [$this->prize(1, 'ware', 11), $this->prize(2, 'ware', 12), $this->prize(3, 'ware', 13), $this->prize(4, 'coins', 100000), $this->prize(5, 'coins', 5000)];

        $tiles = EventPrizes::tiles(Reward::SURFACE, $prizes, 'en');

        $this->assertSame(['ware' => 1, 'coins' => 1], self::$asked, 'one read per kind, not one per prize');
        $this->assertSame(['type' => 'ware', 'name' => 'Frame 12', 'image' => 'frames/12.webp', 'still' => 'frames/12.webp', 'media' => '', 'days' => 7], $tiles[2], 'a product: its picture, its name and the days the admin gave');
        $this->assertSame('100,000 Coins', $tiles[4]['name'], 'an amount: the number and the kind');
        $this->assertNull($tiles[4]['days'], 'an amount has no days');
    }

    /** owner 2026-11-19: one coin picture for the whole app, the admin changes it; no event names a coin path of its own */
    public function test_a_coin_prize_with_no_picture_of_its_own_gets_the_wallets_coin_and_follows_the_admin(): void
    {
        $this->register();
        $wallet = 'https://cdn.test/admin-coin-1120.png';
        $answer = (object) ['url' => $wallet];
        \App\Support\FeatureCalls::register('wallet.coin_image_url', 'wallet', fn () => $answer->url);
        try {
            $prize = $this->prize(4, 'coins', 100000);
            $tiles = EventPrizes::tiles(Reward::SURFACE, [$prize], 'en');
            $this->assertSame($wallet, $tiles[4]['image']);
            $this->assertSame($wallet, $tiles[4]['still']);
            $this->assertSame($wallet, EventPrizes::image($prize));
            $this->assertSame($wallet, EventPrizes::coinPicture());

            $answer->url = $wallet = 'https://cdn.test/admin-changed-it-1120.png';
            $this->assertSame($wallet, EventPrizes::tiles(Reward::SURFACE, [$prize], 'en')[4]['image'], 'the admin changed the picture: the prize follows');
        } finally {
            \App\Support\FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => \Modules\Wallet\Support\CoinImageMirror::url());
        }
    }

    /** the real wallet answer: the shipped coin until the admin uploads one, then the admin's (the wallet mirrors the upload to the coin path) */
    public function test_the_event_coin_is_the_picture_the_admin_uploaded_in_the_wallet(): void
    {
        \Illuminate\Support\Facades\Storage::fake(\App\Helpers\Common::webDisk());
        request()->attributes->remove('wallet.coin_image_path');
        $this->assertSame(asset(\Modules\Wallet\Support\CoinImageMirror::DEFAULT_PATH), EventPrizes::coinPicture(), 'nobody uploaded a coin: the one the wallet ships');

        \Illuminate\Support\Facades\Storage::disk(\App\Helpers\Common::webDisk())->put(\Modules\Wallet\Support\CoinImageMirror::COIN_PATH, 'bytes');
        request()->attributes->remove('wallet.coin_image_path');
        $this->assertSame(getImagePath(\Modules\Wallet\Support\CoinImageMirror::COIN_PATH), EventPrizes::coinPicture(), 'the admin uploaded one: the events show it');
    }

    /** owner 2026-11-20: an event page draws a prize by its still picture: an <img> cannot draw an animation */
    public function test_the_animated_files_are_known_and_a_still_is_never_one(): void
    {
        foreach (['a/b.svga', 'a/b.SVGA', 'x.mp4', 'x.webm', 'x.mov', 'x.json', 'x.lottie', 'a/b.svga?v=3'] as $path) {
            $this->assertTrue(EventPrizes::isAnimated($path), $path);
        }
        foreach (['a/b.png', 'a/b.webp', 'a/b.jpg', 'a/b.gif', '', 'a/svga/b.png', 'a/mp4.png'] as $path) {
            $this->assertFalse(EventPrizes::isAnimated($path), $path);
        }
    }

    public function test_with_no_wallet_there_is_no_coin_to_draw_and_a_stored_path_or_an_address_is_read_as_is(): void
    {
        $this->register();
        \App\Support\FeatureCalls::register('wallet.coin_image_url', 'wallet', fn () => '');
        try {
            $this->assertSame('', EventPrizes::coinPicture());
            $this->assertSame('', EventPrizes::tiles(Reward::SURFACE, [$this->prize(4, 'coins', 5)], 'en')[4]['image']);
        } finally {
            \App\Support\FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => \Modules\Wallet\Support\CoinImageMirror::url());
        }
        $this->assertSame('', EventPrizes::url(null));
        $this->assertSame('https://x.test/a.png', EventPrizes::url('https://x.test/a.png'));
        $this->assertSame(getImagePath('frames/1.png'), EventPrizes::url('frames/1.png'));
    }

    public function test_a_prize_that_names_nothing_is_left_out_and_no_prize_is_no_work(): void
    {
        $this->register();

        $this->assertSame([], EventPrizes::tiles(Reward::SURFACE, [], 'en'));
        $this->assertSame([], self::$asked, 'no prize, no read');
        $this->assertSame([], EventPrizes::tiles(Reward::SURFACE, [$this->prize(9, 'gone_kind', 1)], 'en'), 'a kind nobody serves names nothing');
    }
}
