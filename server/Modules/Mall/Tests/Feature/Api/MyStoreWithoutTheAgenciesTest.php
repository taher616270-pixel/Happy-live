<?php

namespace Modules\Mall\Tests\Feature\Api;

use App\Models\User;
use App\Support\NullRelations\NullRelations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Http\Resources\MyStoreResource;
use Tests\TestCase;

/**
 * GET my-store answered 500 on a server that has the store and the wallet but not the agencies (and not the family): the resource read
 * `$user->totalUserSalary->sum(...)`, a relation only the agencies feature adds, so it was null there. On a server that lists the
 * relation's null twin (Config/null_relations.php of the agencies, read from disk) the bug hides, which is why the suite never saw it:
 * the test takes every relation the features add to User away, which is how that server is.
 */
class MyStoreWithoutTheAgenciesTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<class-string, array<string, \Closure>> the relations every model had when the test began */
    private array $resolvers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolvers = (new \ReflectionProperty(Model::class, 'relationResolvers'))->getValue();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(Model::class, 'relationResolvers'))->setValue(null, $this->resolvers);
        parent::tearDown();
    }

    /** The features that add relations to User are "not installed": Eloquent no longer knows one of them, and nothing stands in for it. */
    private function withoutTheFeatureRelations(): void
    {
        $names = array_keys(NullRelations::registry()[User::class] ?? []);
        $prop = new \ReflectionProperty(Model::class, 'relationResolvers');
        $all = $prop->getValue();
        foreach ($names as $name) {
            if (isset($all[User::class][$name])) {
                unset($all[User::class][$name]);
            }
        }
        $prop->setValue(null, $all);
        $this->assertFalse((new User)->isRelation('totalUserSalary'), 'precondition: the salary relation is really gone');
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'MS-noagency', 'uid' => (string) random_int(70000000, 79999999), 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    public function test_the_endpoint_answers_200_when_the_agencies_are_not_installed(): void
    {
        $this->withoutTheFeatureRelations();
        $user = $this->user();
        Sanctum::actingAs($user);

        $store = $this->getJson('api/my-store')->assertOk()->json('data.my_store');

        $this->assertSame($user->id, $store['id']);
        $this->assertSame('0', $store['pending_earning_usd']);
        $this->assertSame('0', $store['pending_dollar']);
        $this->assertEquals(0, $store['paid']);
        $this->assertArrayHasKey('diamonds', $store);
        $this->assertArrayHasKey('usd', $store);
    }

    public function test_with_the_agencies_the_salary_rows_are_still_summed(): void
    {
        $user = $this->user();
        User::resolveRelationUsing('totalUserSalary', fn (User $u) => $u->hasMany(User::class, 'id', 'id'));
        $this->assertTrue($user->isRelation('totalUserSalary'));
        $user->setRelation('totalUserSalary', collect([
            (object) ['pending_earning_usd' => 3.5, 'cut_amount' => 1],
            (object) ['pending_earning_usd' => 1.5, 'cut_amount' => 2],
        ]));

        $store = (new MyStoreResource($user))->toArray(request())['my_store'];

        $this->assertSame('5', $store['pending_earning_usd']);
        $this->assertEquals(3, $store['paid']);
    }
}
