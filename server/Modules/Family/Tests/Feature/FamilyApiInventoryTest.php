<?php

namespace Modules\Family\Tests\Feature;

use App\Models\Config;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyReport;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * One real request for every route of the family API, the paid create and its refusal, the report, and the calls to
 * other features answering nothing when those features are not there.
 */
class FamilyApiInventoryTest extends TestCase
{
    use BaseFactoryColumns;
    use AppliesPanelBans;
    use DatabaseTransactions;

    private User $owner;
    private User $member;
    private User $stranger;
    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        User::$withoutAppends = false;
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $this->owner = $this->appUser();
        $this->member = $this->appUser();
        $this->stranger = $this->appUser();
        $this->family = Family::query()->create(['name' => 'inv-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->owner->id, 'num' => 20, 'image' => '']);
        foreach ([[$this->owner, 2], [$this->member, 0]] as [$user, $type]) {
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => 1]);
            DB::table('users')->where('id', $user->id)->update(['family_id' => $this->family->id]);
        }
    }

    private function price(string $value): void
    {
        Config::query()->updateOrCreate(['name' => 'family_price'], ['value' => $value]);
        Cache::forget('family_price');
        Cache::forget('all_configs');
    }

    private function balance(User $user, int $coins): void
    {
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => $coins]);
    }

    public function test_a_paid_family_is_created_and_the_founder_is_in_it(): void
    {
        $this->price('250');
        $this->balance($this->stranger, 1000);
        Sanctum::actingAs($this->stranger->fresh());

        $this->postJson('/api/families/create', ['name' => 'paid-' . uniqid(), 'introduce' => 'a', 'notice' => 'b'])->assertSuccessful();

        $family = Family::query()->where('user_id', $this->stranger->id)->firstOrFail();
        $this->assertSame(750, (int) DB::table('users')->where('id', $this->stranger->id)->value('coin_balance'));
        $this->assertSame(2, (int) FamilyUser::query()->where('user_id', $this->stranger->id)->where('family_id', $family->id)->value('user_type'));
        $this->assertSame($family->id, (int) DB::table('users')->where('id', $this->stranger->id)->value('family_id'));
    }

    public function test_a_family_the_balance_cannot_pay_for_is_refused_and_nothing_moves(): void
    {
        $this->price('250');
        $this->balance($this->stranger, 100);
        Sanctum::actingAs($this->stranger->fresh());

        $response = $this->postJson('/api/families/create', ['name' => 'poor-' . uniqid(), 'introduce' => 'a', 'notice' => 'b']);

        $response->assertStatus(407);
        $this->assertSame(0, Family::query()->where('user_id', $this->stranger->id)->count());
        $this->assertSame(100, (int) DB::table('users')->where('id', $this->stranger->id)->value('coin_balance'));
    }

    public function test_every_read_route_answers(): void
    {
        Sanctum::actingAs($this->member->fresh());

        $this->getJson('/api/families/all')->assertOk();
        $this->getJson('/api/families/show/' . $this->family->id)->assertOk()->assertJsonPath('data.id', $this->family->id);
        $this->postJson('/api/families/ranking', ['time' => 'today'])->assertOk();
        $this->postJson('/api/families/getMembersList', ['family_id' => $this->family->id])->assertOk();
        $this->getJson('/api/search/users4?search=zz')->assertOk();
    }

    public function test_the_owner_edits_and_a_member_is_refused(): void
    {
        Sanctum::actingAs($this->member->fresh());
        $this->postJson('/api/families/edit/' . $this->family->id, ['name' => 'hijack'])->assertStatus(422);

        Sanctum::actingAs($this->owner->fresh());
        $this->postJson('/api/families/edit/' . $this->family->id, ['name' => 'renamed-' . $this->family->id])->assertSuccessful();
        $this->assertSame('renamed-' . $this->family->id, Family::query()->find($this->family->id)->name);
    }

    public function test_join_then_the_owner_accepts_and_changes_the_role_and_removes(): void
    {
        Sanctum::actingAs($this->stranger->fresh());
        $this->postJson('/api/families/join', ['family_id' => $this->family->id])->assertSuccessful();
        $row = FamilyUser::query()->where('user_id', $this->stranger->id)->firstOrFail();

        Sanctum::actingAs($this->owner->fresh());
        $this->postJson('/api/families/take_action', ['req_id' => $row->id, 'status' => 1])->assertSuccessful();
        $this->postJson('/api/families/change_user_type', ['family_id' => $this->family->id, 'user_id' => $this->stranger->id, 'type' => 1])->assertSuccessful();
        $this->assertSame(1, (int) FamilyUser::query()->where('user_id', $this->stranger->id)->value('user_type'));
        $this->postJson('/api/families/remove_user', ['family_id' => $this->family->id, 'user_id' => $this->stranger->id])->assertSuccessful();
        $this->assertSame(0, FamilyUser::query()->where('user_id', $this->stranger->id)->count());
    }

    public function test_the_owner_reads_the_join_requests(): void
    {
        Sanctum::actingAs($this->owner->fresh());

        $this->postJson('/api/families/req_list')->assertOk();
    }

    public function test_the_owner_deletes_the_family(): void
    {
        Sanctum::actingAs($this->owner->fresh());

        $this->getJson('/api/families/delete/' . $this->family->id)->assertSuccessful();

        $this->assertSame(0, Family::query()->whereKey($this->family->id)->count());
    }

    public function test_a_report_is_stored_once_per_reporter_and_the_family_own_people_are_refused(): void
    {
        Sanctum::actingAs($this->stranger->fresh());
        $this->postJson('/api/families/report', ['family_id' => $this->family->id, 'reason' => 'spam'])->assertStatus(201);
        $this->postJson('/api/families/report', ['family_id' => $this->family->id, 'reason' => 'fraud', 'details' => 'again'])->assertStatus(201);

        $this->assertSame(1, FamilyReport::query()->where('family_id', $this->family->id)->count());
        $this->assertSame('fraud', FamilyReport::query()->where('reporter_id', $this->stranger->id)->value('reason'));

        $this->postJson('/api/families/report', ['family_id' => $this->family->id, 'reason' => 'nonsense'])->assertStatus(422);
        $this->postJson('/api/families/report', ['family_id' => 999999999, 'reason' => 'spam'])->assertStatus(404);

        Sanctum::actingAs($this->member->fresh());
        $this->postJson('/api/families/report', ['family_id' => $this->family->id, 'reason' => 'spam'])->assertStatus(422);
        $this->assertSame(1, FamilyReport::query()->count());
    }

    public function test_the_calls_to_other_features_answer_nothing_when_those_features_are_absent(): void
    {
        // the test closes the features itself (on a server where every module is open they are registered): their calls are taken out of the
        // registry for this test and put back after, so "absent" is what is tested and not what the install happens to be
        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $before = $calls->getValue();
        $absent = ['mall.user_dress', 'mall.vip_icons_media', 'vip.card', 'milestones.grant', 'milestones.revoke', 'gifts.family_supporters'];
        $calls->setValue(null, array_diff_key($before, array_flip($absent)));
        try {
            foreach ($absent as $key) {
                $this->assertFalse(FeatureCalls::has($key), $key . ' is still registered: the feature is not closed');
            }
            Sanctum::actingAs($this->member->fresh());

            $members = $this->postJson('/api/families/getMembersList', ['family_id' => $this->family->id])->assertOk();

            $text = strtolower($members->getContent());
            foreach (['mall', 'vip', 'milestone', 'gift'] as $word) {
                $this->assertStringNotContainsString('"' . $word, $text, 'the answer names a feature that is not installed: ' . $word);
            }
        } finally {
            $calls->setValue(null, $before);
        }
    }

    public function test_no_migration_or_seeder_of_the_feature_puts_rows_in_its_tables(): void
    {
        $files = array_merge(
            glob(base_path('Modules/Family/Database/Migrations/*.php')) ?: [],
            glob(base_path('Modules/Family/Database/Seeders/*.php')) ?: [],
        );
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression("/table\('(families|family_user|family_levels|family_ranks|f_families__reports)'\)->(insert|insertOrIgnore|upsert)/", $code, basename($file));
        }
    }
}
