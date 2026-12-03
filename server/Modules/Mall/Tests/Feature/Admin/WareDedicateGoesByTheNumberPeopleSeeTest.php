<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Admin\Actions\WareDedicateAction;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Tracker 125 / owner item 94 (ZG: "nothing I send from the dashboard works"): the panel's gift of an item (WareDedicateAction) goes to the person the typed
 * number names: his public uid, the special id he wears, or one he changed away from while he still holds it (letters allowed, up to 20). It never goes by the
 * internal users.id: a number that is another person's users.id names the holder of that number, or nobody, never that person. What reaches the bag is still
 * not worn (the owner has not decided that), and the notice tells the user it is in the bag.
 */
class WareDedicateGoesByTheNumberPeopleSeeTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Profile', 'SpecialId'];

    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();

        $id = DB::table('admin_users')->insertGetId(['email' => 'qarcp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QARCP', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()] + (\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        session()->flush();
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::findOrFail($id));

        // an install with the public number on: the number shown on a name is the uid, which differs from users.id
        $this->payloadParts = (new \ReflectionProperty(\App\Support\UserPayload::class, 'parts'))->getValue();
        \App\Support\UserPayload::register('uid', 'profile', fn ($userId) => (string) DB::table('users')->where('id', $userId)->value('uid'));
    }

    private ?array $payloadParts = null;

    protected function tearDown(): void
    {
        if ($this->payloadParts !== null) {
            (new \ReflectionProperty(\App\Support\UserPayload::class, 'parts'))->setValue(null, $this->payloadParts);
        }
        parent::tearDown();
    }

    private function user(array $extra = []): User
    {
        return User::findOrFail(DB::table('users')->insertGetId($extra + ['name' => 'QARCPUSER', 'uid' => (string) random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function ware(): Ware
    {
        return Ware::findOrFail(DB::table('wares')->insertGetId([
            'name' => 'QA-RCP-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function packsOf(User $user, Ware $ware)
    {
        return Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->get();
    }

    private function give(Ware $ware, array $typed): array
    {
        $request = Request::create('/admin/_handle_action_', 'POST', ['id' => $ware->id, 'days' => 5] + $typed);
        $this->app->instance('request', $request);

        return (new WareDedicateAction())->handle($request)->send()->getData(true);
    }

    private function holdNumber(User $user, string $value, bool $worn, int $endsAt): void
    {
        $id = DB::table('f_special_id__numbers')->insertGetId([
            'value' => $value, 'price' => 1, 'days' => 30, 'enable' => 1, 'for_sale' => 1, 'holder_user_id' => $user->id, 'source' => 'buy',
            'received_at' => now(), 'started_at' => time() - 86400, 'ends_at' => $endsAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('special_id_histories')->insert(['user_id' => $user->id, 'ware_id' => $id, 'status' => $worn ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
        if ($worn) {
            DB::table('user_special_ids')->where('user_id', $user->id)->delete();
            DB::table('user_special_ids')->insert(['user_id' => $user->id, 'ware_id' => $id, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_the_public_uid_reaches_the_user_the_bag_gets_it_unworn_and_the_answer_names_him(): void
    {
        $b = $this->user(['name' => 'Sara Receiver']);
        $ware = $this->ware();

        $answer = $this->give($ware, ['user_uid' => strtolower((string) $b->uid)]);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, json_encode($answer));
        $this->assertStringContainsString('Sara Receiver', json_encode($answer, JSON_UNESCAPED_UNICODE), 'the operator sees who got it');
        $pack = $this->packsOf($b, $ware)->sole();
        $this->assertSame(0, (int) $pack->is_used, 'not worn at the grant (the owner has not decided otherwise)');
    }

    public function test_the_special_id_he_wears_with_letters_reaches_the_holder(): void
    {
        $holder = $this->user();
        $value = 'RCP' . random_int(10000, 99999);
        $this->holdNumber($holder, $value, true, time() + 86400);
        $ware = $this->ware();

        $answer = $this->give($ware, ['user_uid' => $value]);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, json_encode($answer));
        $this->assertCount(1, $this->packsOf($holder, $ware));
    }

    public function test_the_special_id_he_changed_away_from_but_still_holds_reaches_him_too(): void
    {
        $holder = $this->user();
        $old = 'OLD' . random_int(10000, 99999);
        $this->holdNumber($holder, $old, false, time() + 86400);
        $this->holdNumber($holder, 'NEW' . random_int(10000, 99999), true, time() + 86400);
        $ware = $this->ware();

        $answer = $this->give($ware, ['user_uid' => $old]);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, json_encode($answer));
        $this->assertCount(1, $this->packsOf($holder, $ware));
    }

    public function test_a_number_that_is_another_persons_users_id_never_reaches_that_person(): void
    {
        $x = $this->user();                                  // has his own uid; his users.id is not a number anybody sees
        $ware = $this->ware();

        $answer = $this->give($ware, ['user_uid' => (string) $x->id]);

        $this->assertSame('error', $answer['toastr']['type'] ?? null, json_encode($answer));
        $this->assertCount(0, $this->packsOf($x, $ware), 'the internal id named a person who shows another number');

        // the old hand-built post with only a users.id is not a recipient either
        $answer = $this->give($ware, ['user_id' => (string) $x->id]);
        $this->assertSame('error', $answer['toastr']['type'] ?? null, json_encode($answer));
        $this->assertCount(0, $this->packsOf($x, $ware));
    }

    public function test_a_special_id_equal_to_another_persons_users_id_goes_to_the_holder_not_to_that_person(): void
    {
        $x = $this->user();
        $holder = $this->user();
        $this->holdNumber($holder, (string) $x->id, true, time() + 86400);
        $ware = $this->ware();

        $answer = $this->give($ware, ['user_uid' => (string) $x->id]);

        $this->assertSame('success', $answer['toastr']['type'] ?? null, json_encode($answer));
        $this->assertCount(1, $this->packsOf($holder, $ware), 'the holder of the number got it');
        $this->assertCount(0, $this->packsOf($x, $ware), 'the person whose users.id it is got nothing');
    }

    public function test_an_ended_number_names_nobody_and_a_posted_users_id_beside_a_typed_number_does_not_win(): void
    {
        $holder = $this->user();
        $other = $this->user();
        $ended = 'END' . random_int(10000, 99999);
        $this->holdNumber($holder, $ended, false, time() - 3600);
        $ware = $this->ware();

        $this->assertSame('error', $this->give($ware, ['user_uid' => $ended])['toastr']['type'] ?? null);
        $this->assertSame('error', $this->give($ware, ['user_uid' => 'NOP' . random_int(10000, 99999), 'user_id' => (string) $other->id])['toastr']['type'] ?? null);
        $this->assertCount(0, $this->packsOf($holder, $ware));
        $this->assertCount(0, $this->packsOf($other, $ware), 'a users.id posted beside an unknown number is not the recipient');
    }

    public function test_the_notice_says_the_item_is_in_the_bag_and_is_put_on_from_there(): void
    {
        foreach (['en' => 'bag', 'ar' => 'الحقيبة'] as $lang => $word) {
            $text = __('mall::api.wareVips', ['duration' => 5, 'name' => 'X'], $lang);
            $this->assertStringContainsString($word, $text, $lang);
        }
    }
}
