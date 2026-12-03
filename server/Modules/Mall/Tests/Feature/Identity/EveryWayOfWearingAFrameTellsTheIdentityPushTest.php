<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature\Identity;

use App\Jobs\PushIdentityAttributesJob;
use App\Models\User;
use App\Support\IdentityAttributes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Modules\Mall\Repositories\PackRepository;
use Modules\Mall\Services\EloquentVipBag;
use Modules\Mall\Services\Wear\WearService;
use Modules\Mall\Services\Wear\WearSource;
use Tests\TestCase;

/**
 * What a user wears as a frame (and the colour of his name) is shown next to his name wherever his identity is pushed: putting it on, taking it off, its end (also the one
 * the schedule finds, which no user does), a delete of its row or of its product, a VIP that takes its items back, all schedule ONE push for that user.
 */
final class EveryWayOfWearingAFrameTellsTheIdentityPushTest extends TestCase
{
    use DatabaseTransactions;
    use IdentityLookSupport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sendingIsOn();
        Queue::fake();
    }

    private function assertOnePush(User $user, string $why): void
    {
        Queue::assertPushed(PushIdentityAttributesJob::class, 1);
        Queue::assertPushed(PushIdentityAttributesJob::class, fn ($job) => $job->userId === (int) $user->id);
        $this->assertTrue(true, $why);
    }

    private function reset(User ...$users): void
    {
        foreach ($users as $user) {
            Cache::forget(IdentityAttributes::pendingKey((int) $user->id));
        }
        Queue::fake();
    }

    public function test_wearing_and_taking_off_a_frame(): void
    {
        $user = $this->user();
        $pack = Pack::query()->find($this->packOf($user, $this->frameWare(), 4, 0));
        $this->reset($user);

        app(WearService::class)->wear($user, $pack, WearSource::Bag);
        $this->assertOnePush($user, 'wear');

        $this->reset($user);
        app(WearService::class)->unwear($user, $pack->refresh(), WearSource::Bag);
        $this->assertOnePush($user, 'unwear');
    }

    public function test_the_refresh_of_an_ended_frame_and_the_switch_of_the_coloured_name(): void
    {
        $user = $this->user();
        $this->packOf($user, $this->frameWare(), 4, 1, time() - 60);
        $this->reset($user);
        app(WearService::class)->refresh($user, 4);
        $this->assertOnePush($user, 'refresh');

        $other = $this->user();
        $switch = Pack::query()->find($this->packOf($other, $this->frameWare('', '', null, 18), 18, 1));
        $this->reset($other);
        app(WearService::class)->switchPrivilege($other, $switch, false);
        $this->assertOnePush($other, 'switching the coloured name');

        $third = $this->user();
        $icon = Pack::query()->find($this->packOf($third, $this->frameWare('', '', null, 14), 14, 1));
        $this->reset($third);
        app(WearService::class)->switchPrivilege($third, $icon, false);
        Queue::assertNothingPushed();
    }

    public function test_the_schedule_that_deletes_the_ended_packs_tells_the_ones_who_wore_a_frame(): void
    {
        $framed = $this->user();
        $this->packOf($framed, $this->frameWare(), 4, 1, time() - 60);
        $bubble = $this->user();
        $this->packOf($bubble, $this->frameWare('', '', null, 5), 5, 1, time() - 60);
        $notWorn = $this->user();
        $this->packOf($notWorn, $this->frameWare(), 4, 0, time() - 60);
        $stillOn = $this->user();
        $this->packOf($stillOn, $this->frameWare(), 4, 1, time() + 3600);
        $this->reset($framed, $bubble, $notWorn, $stillOn);

        $this->artisan('packs:delete-expired')->assertSuccessful();

        $this->assertOnePush($framed, 'the schedule');
        $this->assertSame(0, DB::table('packs')->whereIn('user_id', [$framed->id, $bubble->id, $notWorn->id])->whereNull('deleted_at')->count(), 'the ended packs are gone: the sweep ran');
    }

    public function test_a_write_through_the_model(): void
    {
        $user = $this->user();
        $ware = $this->frameWare();
        $this->reset($user);

        $pack = Pack::query()->create([
            'user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware, 'num' => 1, 'days' => 5, 'is_used' => 1, 'using' => 1,
            'expire' => time() + 86400, 'receive_type' => 'wares-dash-dedicate',
        ]);
        $this->assertOnePush($user, 'a worn frame given');

        $this->reset($user);
        $pack->update(['is_used' => 0]);
        $this->assertOnePush($user, 'taken off');

        $this->reset($user);
        $pack->update(['is_used' => 1]);
        $this->reset($user);
        $pack->delete();
        $this->assertOnePush($user, 'deleted while worn');
    }

    public function test_what_does_not_change_the_frame_pushes_nothing(): void
    {
        $user = $this->user();
        $bubble = Pack::query()->find($this->packOf($user, $this->frameWare('', '', null, 5), 5, 1));
        $frame = Pack::query()->find($this->packOf($user, $this->frameWare(), 4, 0));
        $this->reset($user);

        $bubble->update(['is_used' => 0]);
        $frame->update(['num' => 2]);
        $frame->delete();

        Queue::assertNothingPushed();
    }

    public function test_deleting_the_product_of_a_worn_frame(): void
    {
        $user = $this->user();
        $ware = $this->frameWare();
        $this->packOf($user, $ware, 4, 1);
        $this->reset($user);

        Ware::query()->find($ware)->delete();

        $this->assertOnePush($user, 'the product went');
    }

    public function test_a_vip_that_takes_its_items_back_or_hands_them_over(): void
    {
        $from = $this->user();
        $to = $this->user();
        $ware = $this->frameWare();
        $packId = $this->packOf($from, $ware, 4, 1);
        DB::table('packs')->where('id', $packId)->update(['vip_user_id' => 987001]);
        $this->reset($from, $to);

        app(EloquentVipBag::class)->moveItems(987001, (int) $to->id);

        Queue::assertPushed(PushIdentityAttributesJob::class, 2);
        Queue::assertPushed(PushIdentityAttributesJob::class, fn ($job) => $job->userId === (int) $from->id);
        Queue::assertPushed(PushIdentityAttributesJob::class, fn ($job) => $job->userId === (int) $to->id);

        $this->reset($from, $to);
        app(EloquentVipBag::class)->discardAll(987001);
        $this->assertOnePush($to, 'the items of the subscription were thrown away');
    }

    public function test_the_end_of_an_event_frame_the_user_wears_tells_the_push(): void
    {
        $winner = $this->user();
        $ware = $this->frameWare();
        $this->packOf($winner, $ware, 4, 1);
        DB::table('packs')->where('user_id', $winner->id)->update(['receive_type' => 'evt-qa']);
        $other = $this->user();
        $this->packOf($other, $ware, 4, 1);
        $this->reset($winner, $other);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->removeEventsWareFromUser($winner, $ware, 'evt-qa', 4);

        $this->assertOnePush($winner, 'the event ended');
        $this->assertSame(0, DB::table('packs')->where('user_id', $winner->id)->whereNull('deleted_at')->count(), 'the event pack is gone: the removal ran');
    }

    public function test_the_ended_pack_sweep_of_the_repository_is_the_one_the_schedule_runs(): void
    {
        $user = $this->user();
        $this->packOf($user, $this->frameWare(), 4, 1, time() - 5);
        $this->reset($user);

        app(PackRepository::class)->deleteExpirePack();

        $this->assertOnePush($user, 'the repository');
    }
}
