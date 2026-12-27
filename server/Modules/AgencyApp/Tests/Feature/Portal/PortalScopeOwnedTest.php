<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use Modules\AgencyApp\Entities\Agency;
use App\Support\Scope\PortalScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * #447 P7 (bd portal onto PortalScope): a BD is bounded by WHO OWNS the row (agencies.bd_id), not by a country - it works in any country (#338).
 * PortalScope::constrainOwned() / ownerAccountId() / pinnedOwnerId() say that, and must leave every other kind of scope exactly where constrain()
 * already put it. Fails closed: a scope that is not a BD's, or has no usable id, never means "no filter".
 */
class PortalScopeOwnedTest extends TestCase
{
    use DatabaseTransactions;

    private const A = 975101;
    private const B = 975102;

    /** @var array<string,array<string,mixed>>|null the panels the features registered, as the process had them (null: not taken) */
    private ?array $portals = null;

    protected function setUp(): void
    {
        parent::setUp();

        // the BD has no panel since bd 1.2.86 (11-12), so no feature registers an owner-scoped kind any more: the base's mechanism (a panel that says
        // `owner_scoped`) is what this test is about, so a panel of the type 'bd' that says it is registered here, and put back in tearDown
        $registry = new \ReflectionProperty(\App\Http\Middleware\AuthenticateWeb::class, 'registered');
        $this->portals = $registry->getValue();
        \App\Http\Middleware\AuthenticateWeb::registerPortal('qa_owned', ['segment' => 'qa-owned', 'login' => null, 'types' => ['bd'], 'kind' => 'bd', 'owner_scoped' => true, 'home' => null, 'message' => 'qa']);

        foreach (['admin_users', 'agencies', 'countries'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("needs {$table}");
            }
        }

        foreach ([self::A => 'A', self::B => 'B'] as $id => $tag) {
            DB::table('countries')->insert(['id' => $id, 'name' => 'QA-OWN-' . $tag, 'e_name' => 'QA-OWN-' . $tag, 'status' => 1, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        foreach ([
            [975201, 'bd', self::A, 'bd-one'], [975202, 'bd', self::B, 'bd-two'], [975203, 'country', self::A, 'country-a'], [975204, 'employee', null, 'platform'],
        ] as [$id, $type, $country, $tag]) {
            DB::table('admin_users')->insert([
                'id' => $id, 'email' => 'qa-own-' . $tag, 'password' => bcrypt('x'), 'name' => 'QA OWN ' . $tag, 'type' => $type,
                'country_id' => $country, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // BD one owns agencies in BOTH countries; BD two owns two; one agency has no BD (bd_id NULL: no BD's, whoever the scope is); the country manager's country holds agencies of both BDs
        foreach ([[975301, self::A, 975201], [975302, self::B, 975201], [975303, self::A, 975202], [975304, self::B, 975202], [975305, self::A, null]] as [$id, $country, $bd]) {
            DB::table('agencies')->insert([
                'id' => $id, 'name' => 'QA-OWN-AGENCY-' . $id, 'type' => 1, 'country_id' => $country, 'bd_id' => $bd, 'coins' => 0, 'phone' => '1000' . $id, 'phone_code' => '+20',
                'status' => 1, 'is_frozen' => 0, 'old_usd' => 0, 'target_usd' => 0, 'target_token_usd' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->portals !== null) {
            (new \ReflectionProperty(\App\Http\Middleware\AuthenticateWeb::class, 'registered'))->setValue(null, $this->portals);
        }
        parent::tearDown();
    }

    private function ids($query): array
    {
        return $query->whereIn('id', [975301, 975302, 975303, 975304, 975305])->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    public function test_a_bd_sees_the_agencies_it_owns_in_every_country(): void
    {
        $this->assertSame([975301, 975302], $this->ids(PortalScope::forAdmin(975201)->constrainOwned(Agency::query(), 'bd_id')));
        $this->assertSame([975303, 975304], $this->ids(PortalScope::forAdmin(975202)->constrainOwned(DB::table('agencies'), 'bd_id')));
    }

    public function test_the_signed_in_bd_is_pinned_the_same_way(): void
    {
        $this->actingAs(\App\Models\Admin::findOrFail(975201), 'admin');

        $this->assertSame(975201, PortalScope::current()->ownerAccountId());
        $this->assertSame([975301, 975302], $this->ids(PortalScope::current()->constrainOwned(Agency::query(), 'bd_id')));
        $this->assertSame(975201, PortalScope::current()->pinnedOwnerId());
    }

    public function test_every_other_scope_is_answered_by_constrain_unchanged(): void
    {
        foreach ([975203 => 'country manager', 975204 => 'platform'] as $id => $who) {
            $scope = PortalScope::forAdmin($id);

            $this->assertNull($scope->ownerAccountId(), $who);
            $this->assertSame(
                $this->ids($scope->constrain(Agency::query())),
                $this->ids($scope->constrainOwned(Agency::query(), 'bd_id')),
                "{$who}: constrainOwned() must be constrain() for a scope that is not a BD's"
            );
        }

        $this->assertNull(PortalScope::unrestricted()->ownerAccountId());
        $this->assertNull(PortalScope::forArea(self::A, 'country')->ownerAccountId());
    }

    public function test_a_scope_with_no_usable_id_reaches_nobody(): void
    {
        foreach ([null, 0, '0', '', 'junk', '5abc', 99999999] as $raw) {
            $scope = PortalScope::forAdmin($raw);

            $this->assertNull($scope->ownerAccountId(), var_export($raw, true));
            $this->assertSame([], $this->ids($scope->constrainOwned(Agency::query(), 'bd_id')), 'fail closed for ' . var_export($raw, true));
        }

        // a scope of a BD's kind with no account behind it (pinned to an area): it has no owner id, and no owner id is not "the rows nobody owns" (bd_id NULL)
        $pinned = PortalScope::forArea(self::A, 'bd');
        $this->assertNull($pinned->ownerAccountId());
        $this->assertSame([], $this->ids($pinned->constrainOwned(Agency::query(), 'bd_id')), 'fail closed for a BD scope with no owner');
    }

    public function test_an_or_among_the_callers_wheres_cannot_escape_the_owner(): void
    {
        $query = Agency::query()->where('country_id', self::A)->orWhere('country_id', self::B);

        $this->assertSame([975301, 975302], $this->ids(PortalScope::forAdmin(975201)->constrainOwned($query, 'bd_id')));
    }

    public function test_pinned_owner_bd_refuses_a_scope_that_is_not_a_bd(): void
    {
        foreach ([PortalScope::forAdmin(975203), PortalScope::forAdmin(975204), PortalScope::unrestricted(), PortalScope::forAdmin(0)] as $scope) {
            try {
                $scope->pinnedOwnerId();
                $this->fail('a write was pinned to an owner without a BD scope');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }
}
