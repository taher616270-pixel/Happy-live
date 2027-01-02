<?php

namespace Modules\Family\Tests\Feature;

use App\Models\Config;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use Modules\Family\Tests\Support\PlantsFamilyTemplates;
use Modules\Wallet\Enum\UserCoinLogType;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * An action is taken even when its message cannot be sent: with every send failing, creating a family, asking to join, accepting,
 * refusing, removing, making an admin and deleting the family each answer success and leave the action in the database. A family
 * is paid for once.
 */
class FamilyDecisionsGoThroughWhenTheMessageFailsTest extends TestCase
{
    use BaseFactoryColumns;
    use AppliesPanelBans;
    use DatabaseTransactions;
    use PlantsFamilyTemplates;

    private User $owner;
    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->plantFamilyTemplates();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        $this->owner = $this->appUser(['lan' => 'en']);
        $this->family = Family::query()->create(['name' => 'down-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->owner->id, 'num' => 20, 'image' => '']);
        $this->join($this->owner, 2, 1);
        $this->app->bind(Notifier::class, fn () => throw new \RuntimeException('the messages are down'));
        Sanctum::actingAs($this->owner->fresh());
    }

    private function join(User $user, int $type, int $status): FamilyUser
    {
        $row = FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => $status]);
        if ($status === 1) {
            DB::table('users')->where('id', $user->id)->update(['family_id' => $this->family->id]);
        }

        return $row;
    }

    public function test_an_accepted_request_is_accepted(): void
    {
        $asker = $this->appUser(['lan' => 'en']);
        $request = $this->join($asker, 0, 0);

        $this->postJson('/api/families/take_action', ['req_id' => $request->id, 'status' => 1])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(1, (int) FamilyUser::query()->whereKey($request->id)->value('status'));
        $this->assertSame($this->family->id, (int) DB::table('users')->where('id', $asker->id)->value('family_id'));
    }

    public function test_a_refused_request_is_refused(): void
    {
        $request = $this->join($this->appUser(['lan' => 'en']), 0, 0);

        $this->postJson('/api/families/take_action', ['req_id' => $request->id, 'status' => 2])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, FamilyUser::query()->whereKey($request->id)->count());
    }

    public function test_a_removed_member_is_removed(): void
    {
        $member = $this->appUser(['lan' => 'en']);
        $this->join($member, 0, 1);

        $this->postJson('/api/families/remove_user?' . http_build_query(['family_id' => $this->family->id, 'user_id' => $member->id]))
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, FamilyUser::query()->where('family_id', $this->family->id)->where('user_id', $member->id)->count());
        $this->assertNull(DB::table('users')->where('id', $member->id)->value('family_id'));
    }

    public function test_a_member_made_admin_is_an_admin(): void
    {
        $member = $this->appUser(['lan' => 'en']);
        $this->join($member, 0, 1);

        $this->postJson('/api/families/change_user_type?' . http_build_query(['family_id' => $this->family->id, 'user_id' => $member->id, 'type' => 1]))
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame(1, (int) FamilyUser::query()->where('family_id', $this->family->id)->where('user_id', $member->id)->value('user_type'));
    }

    public function test_a_deleted_family_is_deleted(): void
    {
        $this->join($this->appUser(['lan' => 'en']), 0, 1);

        $this->getJson('/api/families/delete/' . $this->family->id)->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, Family::query()->whereKey($this->family->id)->count());
    }

    public function test_a_created_family_is_paid_for_once_and_created(): void
    {
        Queue::fake();
        DB::table('app_features')->where('slug', 'families')->update(['status' => 1]);
        Cache::forget('app_feature_status_families');
        Config::query()->updateOrCreate(['name' => 'family_price'], ['value' => '250']);
        Cache::forget('family_price');
        Cache::forget('all_configs');
        $founder = $this->appUser(['lan' => 'en']);
        DB::table('users')->where('id', $founder->id)->update(['coin_balance' => 1000]);
        $balance = fn (): float => (float) DB::table('users')->where('id', $founder->id)->value('coin_balance');
        $paid = fn (): int => (int) DB::table('user_coin_logs')->where('user_id', $founder->id)->where('type', UserCoinLogType::FAMILY->value)->count();
        Sanctum::actingAs($founder->fresh());

        $id = $this->postJson('/api/families/create', ['name' => 'paid-' . uniqid(), 'introduce' => 'x', 'notice' => 'y'])
            ->assertOk()->assertJson(['success' => true])->json('data.id');

        $this->assertIsInt($id);
        $this->assertSame(1000.0 - $balance(), 250.0, 'the price is taken once');
        $this->assertSame(1, $paid());
        $this->assertSame([$id], Family::query()->where('user_id', $founder->id)->pluck('id')->all());

        Sanctum::actingAs($founder->fresh());
        $this->postJson('/api/families/create', ['name' => 'again-' . uniqid(), 'introduce' => 'x', 'notice' => 'y'])->assertJson(['success' => false]);

        $this->assertSame(750.0, $balance(), 'a second family is refused and costs nothing');
        $this->assertSame(1, $paid());
        $this->assertSame(1, Family::query()->where('user_id', $founder->id)->count());
    }

    public function test_a_join_request_is_sent(): void
    {
        $asker = $this->appUser(['lan' => 'en']);
        Sanctum::actingAs($asker->fresh());

        $this->postJson('/api/families/join', ['family_id' => $this->family->id])->assertOk()->assertJson(['success' => true]);

        $this->assertSame([0], FamilyUser::query()->where('family_id', $this->family->id)->where('user_id', $asker->id)->pluck('status')->map(fn ($s) => (int) $s)->all());
    }
}
