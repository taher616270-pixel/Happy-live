<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature\Identity;

use App\Models\User;
use App\Support\IdentityAttributes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Services\IdentityLookSource;
use Modules\Mall\Support\UserPackHelper;
use Tests\TestCase;

/**
 * fr / frt / ncolor of a user are what the user answers say today (the frame, its type, the colour of the name): the same helper reads, a user at a time, against the
 * source's one read for many.
 */
final class IdentityLookMatchesTheReadsTest extends TestCase
{
    use DatabaseTransactions;
    use IdentityLookSupport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sendingIsOn();
    }

    private function values(string $key, array $ids): array
    {
        return (new IdentityLookSource($key))->valuesFor($ids);
    }

    public function test_the_values_are_what_the_reads_of_each_user_answer(): void
    {
        $bare = $this->user();
        $framed = $this->user();
        $this->packOf($framed, $this->frameWare('qa/frame2.svga', 'svga'), 4, 1);
        $off = $this->user();
        $this->packOf($off, $this->frameWare('qa/other.svga', 'svga'), 4, 0);
        $over = $this->user();
        $this->packOf($over, $this->frameWare('qa/gone.svga', 'svga'), 4, 1, time() - 60);
        $emptySecond = $this->user();
        $this->packOf($emptySecond, $this->frameWare('', 'png', 'qa/plain.png'), 4, 1);
        $colored = $this->userWithColoredName('#ff0000');

        $ids = [$bare->id, $framed->id, $off->id, $over->id, $emptySecond->id, $colored->id];
        $fr = $this->values('fr', $ids);
        $frt = $this->values('frt', $ids);
        $nc = $this->values('ncolor', $ids);

        foreach ($ids as $id) {
            $fresh = User::query()->find($id);   // no relation loaded: the helper asks for its own
            $this->assertSame(UserPackHelper::getFrameImage($fresh) ?: '0', $fr[$id], "fr of {$id}");
            $this->assertSame(UserPackHelper::getFrameType($fresh) ?: '0', $frt[$id], "frt of {$id}");
            $this->assertSame(UserPackHelper::getColorName($fresh) ?: '0', $nc[$id], "ncolor of {$id}");
        }

        // and the values themselves, so two readers that are both wrong together do not pass
        $this->assertSame('qa/frame2.svga', $fr[$framed->id]);
        $this->assertSame('svga', $frt[$framed->id]);
        $this->assertSame('#ff0000', $nc[$colored->id]);
        foreach ([$bare, $off, $over] as $user) {
            $this->assertSame('0', $fr[$user->id], 'no frame on, or its time is over: "0"');
            $this->assertSame('0', $frt[$user->id]);
            $this->assertSame('0', $nc[$user->id], 'no VIP: "0"');
        }
        $this->assertSame('0', $fr[$emptySecond->id], 'the helper falls back to the first picture only when the second is NULL: an empty one is what it answers, and "0" is its "none"');
    }

    public function test_a_user_who_does_not_exist_is_unknown_not_zero(): void
    {
        $this->assertSame([], $this->values('fr', [987654321]));
        $this->assertSame([], $this->values('fr', []));
    }

    public function test_the_base_collects_the_three_keys_for_one_user(): void
    {
        $framed = $this->user();
        $this->packOf($framed, $this->frameWare('qa/frame2.svga', 'svga'), 4, 1);

        $snapshot = IdentityAttributes::snapshot((int) $framed->id);

        $this->assertSame('qa/frame2.svga', $snapshot['fr'] ?? null);
        $this->assertSame('svga', $snapshot['frt'] ?? null);
        $this->assertSame('0', $snapshot['ncolor'] ?? null);
    }

    public function test_a_file_over_128_bytes_leaves_only_its_own_key_out(): void
    {
        $user = $this->user();
        $this->packOf($user, $this->frameWare('qa/' . str_repeat('x', 130) . '.svga', 'svga'), 4, 1);

        $snapshot = IdentityAttributes::snapshot((int) $user->id);

        $this->assertArrayNotHasKey('fr', $snapshot);
        $this->assertSame('svga', $snapshot['frt'] ?? null);
        $this->assertSame('0', $snapshot['ncolor'] ?? null);
    }

    public function test_the_reads_cost_the_same_for_one_user_and_for_ten(): void
    {
        $groups = [];
        foreach ([1, 10, 20] as $size) {
            $groups[$size] = [];
            for ($i = 0; $i < $size; $i++) {
                $groups[$size][] = $u = $this->user();
                $this->packOf($u, $this->frameWare(), 4, 1);
            }
        }

        foreach (['fr', 'frt', 'ncolor'] as $key) {
            $this->values($key, [(int) $groups[1][0]->id]);   // the first read of a process loads what it keeps
            $counts = [];
            foreach ($groups as $size => $users) {
                \Modules\Vip\Services\PrivilegeGate::make()->forget();   // the answer of the gate is kept per user: every size starts without it
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->values($key, array_map(fn (User $u) => (int) $u->id, $users));
                $counts[$size] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }
            $this->assertCount(1, array_unique($counts), "queries of {$key} by number of users must not grow: " . json_encode($counts));
        }
    }
}
