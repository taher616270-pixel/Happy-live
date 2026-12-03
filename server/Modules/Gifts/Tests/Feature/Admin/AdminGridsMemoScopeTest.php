<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use Modules\Gifts\Actions\MoveGiftCategory;
use App\Admin\Presenters\UserPresenter;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * backend issue #442: the lookups the grids now read once are held per REQUEST.
 * Under Octane one worker serves many requests, so a memo that outlived its request (a static,
 * a property on a long-lived object) would show a changed flag, badge or category list
 * until the worker restarts. These tests change the data between two requests and require the
 * second to see it - they fail if the memo is moved to a static.
 */
class AdminGridsMemoScopeTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::put('host_agency', 1);
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-442m-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 442 memo',
            'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    private function userWithBadges(string $tag): array
    {
        $countryId = $this->fillRow('countries', ['name' => 'C' . $tag, 'e_name' => 'C-EN' . $tag, 'status' => '1', 'flag' => "flags/{$tag}-before.png"]);
        $level = 9100 + random_int(1, 800);
        $this->fillRow('level_tiers', ['type' => 2, 'exp' => $level, 'level' => $level, 'img' => "levels/{$tag}-before-sender.png"]);
        $this->fillRow('level_tiers', ['type' => 1, 'exp' => $level, 'level' => $level, 'img' => "levels/{$tag}-before-receiver.png"]);
        $uid = $this->fillRow('users', ['country_id' => $countryId, 'sender_level' => $level, 'received_level' => $level]);

        return [$uid, $countryId, $level];
    }

    public function test_the_presenter_never_serves_a_flag_or_a_badge_from_a_previous_request(): void
    {
        [$uid, $countryId, $level] = $this->userWithBadges('p');

        // the levelImage path with NO relation loaded: User::find() carries none
        $this->app->instance('request', Request::create('/first'));
        $first = (new UserPresenter)->adminUserCard(User::find($uid));
        $this->assertStringContainsString('flags/p-before.png', $first);
        $this->assertStringContainsString('levels/p-before-sender.png', $first);
        $this->assertStringContainsString('levels/p-before-receiver.png', $first);

        DB::table('countries')->where('id', $countryId)->update(['flag' => 'flags/p-after.png']);
        DB::table('level_tiers')->where('level', $level)->where('type', 2)->update(['img' => 'levels/p-after-sender.png']);
        DB::table('level_tiers')->where('level', $level)->where('type', 1)->update(['img' => 'levels/p-after-receiver.png']);

        \Modules\Levels\Entities\LevelTier::flushLevelCaches();
        $this->app->instance('request', Request::create('/second'));
        $second = (new UserPresenter)->adminUserCard(User::find($uid));
        $this->assertStringContainsString('flags/p-after.png', $second, "the second request served the first request's country");
        $this->assertStringContainsString('levels/p-after-sender.png', $second);
        $this->assertStringContainsString('levels/p-after-receiver.png', $second);
    }

    public function test_a_relation_the_caller_already_loaded_wins_over_the_memo(): void
    {
        [$uid, $countryId, $level] = $this->userWithBadges('l');

        $this->app->instance('request', Request::create('/loaded'));
        // fill the memo first with the "before" values ...
        (new UserPresenter)->adminUserCard(User::find($uid));
        DB::table('countries')->where('id', $countryId)->update(['flag' => 'flags/l-loaded.png']);
        DB::table('level_tiers')->where('level', $level)->where('type', 2)->update(['img' => 'levels/l-loaded-sender.png']);
        DB::table('level_tiers')->where('level', $level)->where('type', 1)->update(['img' => 'levels/l-loaded-receiver.png']);

        // ... then a user whose relations were eager-loaded (fresh values) in the SAME request
        $user = User::with(['country', 'senderLevel', 'receiverLevel'])->find($uid);
        $html = (new UserPresenter)->adminUserCard($user);

        $this->assertStringContainsString('flags/l-loaded.png', $html);
        $this->assertStringContainsString('levels/l-loaded-sender.png', $html);
        $this->assertStringContainsString('levels/l-loaded-receiver.png', $html);
    }

    /** The options closure itself, called with two different Request objects (and several times within one). */
    public function test_the_move_category_options_closure_is_per_request(): void
    {
        $cat = $this->fillRow('gift_categories', ['title' => json_encode(['en' => 'Closure-before', 'ar' => 'Closure-before'])]);

        $options = $this->optionsClosure();

        $this->app->instance('request', Request::create('/one'));
        $this->assertSame('Closure-before', $options()[$cat]);

        DB::table('gift_categories')->where('id', $cat)->update(['title' => json_encode(['en' => 'Closure-after', 'ar' => 'Closure-after'])]);

        // same request: the memo answers (one read per page, not per row)
        $reads = 0;
        DB::listen(function () use (&$reads) {
            $reads++;
        });
        $this->assertSame('Closure-before', $options()[$cat]);
        $this->assertSame('Closure-before', $this->optionsClosure()()[$cat], 'a second row of the same request');
        $this->assertSame(0, $reads, 'rows of one request must not re-read the categories');

        // a new request: fresh
        $this->app->instance('request', Request::create('/two'));
        $this->assertSame('Closure-after', $options()[$cat]);
        $this->assertSame('Closure-after', $this->optionsClosure()()[$cat]);
    }

    private function optionsClosure(): \Closure
    {
        $action = new MoveGiftCategory();
        $action->form();

        $interactor = (new ReflectionProperty(\Encore\Admin\Actions\Action::class, 'interactor'))->getValue($action);
        $fields = (new ReflectionProperty($interactor, 'fields'))->getValue($interactor);
        $this->assertNotEmpty($fields, 'the action registered no field');
        $options = (new ReflectionProperty(\Encore\Admin\Form\Field\Select::class, 'options'))->getValue($fields[0]);
        $this->assertInstanceOf(\Closure::class, $options);

        return $options;
    }
}
