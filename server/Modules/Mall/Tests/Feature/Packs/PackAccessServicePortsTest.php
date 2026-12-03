<?php

namespace Modules\Mall\Tests\Feature\Packs;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Providers\MallServiceProvider;
use Modules\Mall\Services\Packs\PackAccessService;
use Tests\TestCase;

/**
 * The store's own questions about what a user wears (checkPack, pack_get, getUserDress): they answer through the parts of the
 * packs and the wares, and end empty when nobody answers. Moved verbatim from the agencies' ports test with the methods.
 */
class PackAccessServicePortsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        if (\Nwidart\Modules\Facades\Module::has('Mall') && \Nwidart\Modules\Facades\Module::isEnabled('Mall')) {
            MallServiceProvider::registerFeatureCalls();
        }
        MallServiceProvider::registerBagFeatureCalls();
        parent::tearDown();
    }

    public function test_pack_questions_are_the_stores_and_empty_without_it(): void
    {
        \App\Support\UserPayload::flush();
        $this->assertFalse(\App\Support\FeatureCalls::call('mall.has_in_pack', false, 5, 4));
        $this->assertFalse(PackAccessService::pack_get(4, 5));
        $this->assertFalse(PackAccessService::checkPack(5, 4)->exists(), 'the chain callers keep using still works and ends empty');
        $this->assertFalse(PackAccessService::checkPack(5, 4, 9)->where('is_used', 1)->exists());
        $this->assertSame('', PackAccessService::getUserDress(5, 9, 4));

        $seen = [];
        \App\Support\FeatureCalls::register('mall.has_in_pack', 'mall', function ($u, $type, $useStatus = false) use (&$seen) { $seen[] = [$u, $type, $useStatus]; return true; });
        \App\Support\UserPayload::register('pack_worn', 'mall', fn ($u, $resource, array $ctx) => $ctx['key'] === 4 && $u === 5);
        $this->assertTrue(\App\Support\FeatureCalls::call('mall.has_in_pack', false, 5, 4, true));
        $this->assertSame([[5, 4, true]], $seen);
        $this->assertTrue(PackAccessService::pack_get(4, 5));
        $this->assertFalse(PackAccessService::pack_get(4, 6));
    }

    public function test_the_dress_picture_needs_a_live_pack_and_comes_from_the_store(): void
    {
        \App\Support\UserPayload::flush();
        \App\Support\UserPayload::register('pack_query', 'mall', fn ($userId, $resource, array $ctx) => DB::table('packs')->where('user_id', $userId)->where('type', $ctx['type']));
        \App\Support\UserPayload::register('ware_field', 'mall', fn ($id, $resource, array $ctx) => "ware-{$id}-{$ctx['type']}-{$ctx['field']}");
        $user = User::factory()->create();
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => 9, 'num' => 1, 'days' => 5, 'is_read' => 1, 'is_used' => 1, 'using' => 1,
            'expire' => 0, 'receive_type' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame('ware-9-4-img2', PackAccessService::getUserDress($user->id, 9, 4, 'img2'));
        $this->assertSame('', PackAccessService::getUserDress(0, 9, 4, 'img2'), 'no pack for that user: no picture');
        $this->assertSame('', PackAccessService::getUserDress($user->id, 8, 4, 'img2'), 'a pack of another dress does not show this one');
        $this->assertSame('', PackAccessService::getUserDress($user->id, 0, 4), 'no dress: no picture');
    }
}
