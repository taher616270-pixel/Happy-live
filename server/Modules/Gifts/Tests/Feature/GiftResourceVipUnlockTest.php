<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Gifts\Http\Resources\GiftResource;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\UserVip;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * #1290: a gift that asks for vip level N opens for a user whose ACTIVE vip (the vip centre) is N or above - the very condition the send
 * checks (GiftPayment::assertVipAllowed). What the user spent is not a vip level. The resource used to read the level of `$this->receiver`
 * - an attribute a gift never has - so every vip gift stayed locked. Real users_vips rows, the real FeatureCalls registration of the vip
 * feature (the refusal at the send is asked of the place that sends, with the feature that owns it).
 */
final class GiftResourceVipUnlockTest extends TestCase
{
    use DatabaseTransactions;

    private function user(?int $vipLevel = null, int $expire = 0, int $isUsed = 1): User
    {
        $user = User::factory()->create(['coin_balance' => 100000]);
        if ($vipLevel !== null) {
            UserVip::create(['user_id' => $user->id, 'vip_id' => 1, 'level' => $vipLevel, 'expire' => $expire, 'is_used' => $isUsed]);
        }

        return $user->fresh();
    }

    private function row(Gift $gift, ?User $viewer): array
    {
        $request = Request::create('/api/v1/gifts', 'GET');
        $request->setUserResolver(fn () => $viewer);

        return (new GiftResource($gift))->toArray($request);
    }

    private function giftNeeding(int $vip): Gift
    {
        return Gift::factory()->create(['name' => 'vipg' . $vip, 'price' => 10, 'type' => 1, 'vip_level' => $vip]);
    }

    public function test_an_active_vip_3_opens_a_vip_2_gift_and_a_vip_1_does_not(): void
    {
        $gift = $this->giftNeeding(2);

        $this->assertSame(1, $this->row($gift, $this->user(3))['is_on'], 'vip 3 >= 2');
        $this->assertSame(1, $this->row($gift, $this->user(2))['is_on'], 'the same level opens it');
        $this->assertSame(0, $this->row($gift, $this->user(1))['is_on'], 'vip 1 < 2');
        $this->assertSame(0, $this->row($gift, $this->user())['is_on'], 'no vip at all');
    }

    public function test_an_expired_or_unused_vip_does_not_open_it(): void
    {
        $gift = $this->giftNeeding(2);

        $this->assertSame(0, $this->row($gift, $this->user(5, expire: time() - 3600))['is_on'], 'expired');
        $this->assertSame(0, $this->row($gift, $this->user(5, isUsed: 0))['is_on'], 'bought but not the one in use');
        $this->assertSame(1, $this->row($gift, $this->user(5, expire: time() + 3600))['is_on'], 'still running');
    }

    public function test_spending_a_lot_without_a_vip_never_opens_a_vip_gift(): void
    {
        $gift = $this->giftNeeding(2);
        $spender = $this->user();
        $other = User::factory()->create();
        DB::table('gift_logs')->insert([
            'giftId' => $gift->id, 'giftName' => 'g', LedgerNames::OWNER_COLUMN => 1, 'giftNum' => 1, 'giftPrice' => 1000000, 'sender_id' => $spender->id,
            'receiver_id' => $other->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(0, $this->row($gift, $spender)['is_on'], 'the list agrees with the send, which refuses this sender (next test)');
    }

    public function test_a_gift_with_no_vip_requirement_is_open_to_everyone_and_the_number_is_sent_for_the_badge(): void
    {
        $free = $this->giftNeeding(0);
        $vip3 = $this->giftNeeding(3);

        $this->assertSame(1, $this->row($free, $this->user())['is_on']);
        $this->assertSame(1, $this->row($free, null)['is_on'], 'no signed-in user: only a gift with no requirement is open');
        $this->assertSame(0, $this->row($vip3, null)['is_on']);
        $this->assertSame(3, $this->row($vip3, $this->user(1))['vip_level'], 'the badge reads the required level');
    }

    public function test_the_viewer_vip_is_asked_once_per_level_per_request_and_follows_the_user(): void
    {
        $rich = $this->user(3);
        $poor = $this->user();
        $first = $this->giftNeeding(2);
        $second = $this->giftNeeding(2);
        $request = Request::create('/api/v1/gifts', 'GET');
        $request->setUserResolver(fn () => $rich);

        $this->assertSame(1, (new GiftResource($first))->toArray($request)['is_on']);
        $queries = 0;
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'users_vips')) {
                $queries++;
            }
        });
        $this->assertSame(1, (new GiftResource($second))->toArray($request)['is_on']);
        $this->assertSame(0, $queries, 'the second gift of the same level reads nothing more');

        $request->setUserResolver(fn () => $poor);
        $this->assertSame(0, (new GiftResource($first))->toArray($request)['is_on'], 'another user on the same request object is not served the cached answer');
    }

    public function test_without_the_vip_feature_a_vip_gift_stays_locked_and_a_free_one_stays_open(): void
    {
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $property->setAccessible(true);
        $all = $property->getValue();
        $without = $all;
        unset($without['vip.holds_level']);
        $property->setValue(null, $without);

        try {
            $viewer = $this->user(5);
            $this->assertSame(0, $this->row($this->giftNeeding(1), $viewer)['is_on']);
            $this->assertSame(1, $this->row($this->giftNeeding(0), $viewer)['is_on']);
        } finally {
            $property->setValue(null, $all);
        }
    }

}
