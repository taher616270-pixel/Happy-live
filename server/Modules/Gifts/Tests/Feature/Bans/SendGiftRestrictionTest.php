<?php

namespace Modules\Gifts\Tests\Feature\Bans;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/** #123: a custom ban on sending gifts covers normal and lucky gifts, and nothing else. */
class SendGiftRestrictionTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
    }

    public static function giftRoutes(): array
    {
        return [
            'lucky combo'     => ['POST', '/api/gifts/v2/send-lucky-gift-combo'],
            'reel gift'       => ['POST', '/api/reals/1/gift'],
            'moment gift'     => ['POST', '/api/moment/1/gift'],
        ];
    }

    /**
     * "No sending gifts" is normal and lucky gifts only (owner decision): a
     * lucky box, a store item, a bag item or a VIP sent to someone is not a gift.
     */
    public static function paidItemTransfers(): array
    {
        return [
            'lucky box'   => ['POST', '/api/box/send'],
            'store item'  => ['POST', '/api/mall/send'],
            'bag item'    => ['POST', '/api/send_pack'],
            'vip to user' => ['POST', '/api/vips/send-to-user'],
        ];
    }

    /** @dataProvider giftRoutes */
    public function test_every_gift_route_is_guarded(string $method, string $uri): void
    {
        if ($uri === '/api/moment/1/gift') {
            // a moment's route has to work without the gifts feature (2026-11-05), so it carries the Moment feature's own guard, which asks the same ban
            $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($uri, $method));
            $this->assertContains('moment.gift_ban', array_diff($route->gatherMiddleware(), $route->excludedMiddleware()));
            $this->assertSame(\Modules\Moment\Http\Middleware\GiftSendBan::class, app('router')->getMiddleware()['moment.gift_ban'] ?? null);

            $asked = [];
            $enforce = \Mockery::mock(\App\Http\Middleware\EnforceBanRestriction::class);
            $enforce->shouldReceive('handle')->andReturnUsing(function ($request, $next, $restriction) use (&$asked) {
                $asked[] = $restriction;

                return response('banned', 377);
            });
            $this->assertTrue(\App\Support\BanRestrictions::is('send_gift'), 'the gifts feature registers the restriction');
            $answer = (new \Modules\Moment\Http\Middleware\GiftSendBan($enforce))->handle(\Illuminate\Http\Request::create($uri, $method), fn () => response('sent'));
            $this->assertSame(['send_gift'], $asked, 'the Moment guard asks the send_gift ban');
            $this->assertSame(377, $answer->getStatusCode());

            return;
        }

        $this->assertRouteCarriesRestriction($method, $uri, 'send_gift');
    }

    /** @dataProvider paidItemTransfers */
    public function test_a_gift_restricted_user_can_still_send_a_paid_item(string $method, string $uri): void
    {
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($uri, $method));
        $this->assertNotContains('banned:' . 'send_gift', array_diff($route->gatherMiddleware(), $route->excludedMiddleware()));

        foreach (['mall', 'vip'] as $feature) {
            DB::table('app_features')->where('slug', $feature)->update(['status' => 1]);
        }
        $recipient = $this->appUser();
        $data = ['user_id' => $recipient->id, 'to_user_id' => $recipient->id, 'id' => 1, 'ware_id' => 1, 'pack_id' => 1, 'vip_id' => 1, 'box_id' => 1, 'num' => 1];

        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['send_gift']]);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        app()->setLocale('en');
        $response = $this->json($method, $uri, $data);

        $this->assertNotSame(377, $response->getStatusCode(), "{$method} {$uri} refused a gift-restricted user: " . substr((string) $response->getContent(), 0, 200));
        $this->assertStringNotContainsString(\App\Support\BanRestrictions::label('send_gift'), (string) $response->getContent());
    }

    public function test_a_gift_from_a_restricted_user_is_refused_with_the_translated_message(): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['send_gift']]);

        app()->setLocale('en');
        $this->assertRefusedByRestriction($user, 'POST', '/api/gifts/send', ['gift_id' => 1, 'num' => 1]);
    }
}
