<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Helpers\Common;
use Modules\Mall\Support\UserPackHelper;
use App\helper\UserDataHelper;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Paid privileges must stop the moment their pack expires.
 *
 * Every privilege in this product is a `packs` row: `type` says which
 * privilege, `is_used` says the owner switched it on, `expire` is a unix
 * timestamp (0 = permanent). Roughly 120 call sites read that table through
 * four different helpers, and only ONE thing keeps all of them honest:
 *
 *     User::packs()  (app/Models/User.php)
 *         hasMany(Pack::class)->where(expire = 0 OR expire >= now)
 *
 * The expiry predicate lives on the relation itself, so `getLoadedPacks()`,
 * `eligiblePacks`, every `with('packs')` eager load and every
 * `whereHas('packs')` inherit it for free. Delete that one `where()` and every
 * expired privilege in the product switches back on at once - which is why this
 * file guards the relation directly, not the 120 call sites.
 *
 * The second gate is `Common::checkPack()` / `checkPackV2()` /
 * `checkPackPrev()` / `pack_get()`, which re-derive the same predicate for the
 * call sites that take a bare `$user_id` instead of a model.
 *
 * The in-memory readers (`getPackWithTypeV3`, `hasPackOfType`,
 * `UserPackHelper::getPacks`) filter `type` and `is_used` in PHP and NOT
 * `expire`: they are correct only because the collection they read was loaded
 * through `packs()`. `test_no_source_file_injects_an_unfiltered_packs_relation`
 * is what keeps that assumption true.
 */
class PackExpiryEnforcementTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    /** a privilege that is held right now: a behaviour only through a running VIP level (#1309 phase 3), any other type through its pack */
    private function grantActive(int $userId, int $type): void
    {
        if (in_array($type, \Modules\Mall\Enums\WareType::behaviourTypes(), true)) {
            $this->grantBehaviourByVip($userId, [$type]);
            // User::hasPackOfType still reads the pack for these types (its consumers move to the PrivilegeReader in B2): keep it agreeing
            $this->insertPack($userId, $type, time() + 3600);
        } else {
            $this->insertPack($userId, $type, time() + 3600);
        }
    }

    /** Pack types that gate a paid privilege behind an expiry date. */
    private const PRIVILEGE_TYPES = [13, 14, 18, 19, 20, 21, 22, 25, 28];

    private function insertPack(int $userId, int $type, ?int $expire, int $isUsed = 1): int
    {
        return DB::table('packs')->insertGetId([
            'user_id'    => $userId,
            'type'       => $type,
            'get_type'   => 4,
            'target_id'  => null,
            'num'        => 1,
            'use_num'    => 1,
            'expire'     => $expire,
            'is_used'    => $isUsed,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Every reader that answers "does this user hold privilege $type". All of
     * them must give the same answer.
     *
     * @return array<string, bool>
     */
    private function readAllGates(User $user, int $type): array
    {
        $fresh  = User::find($user->id);
        $loaded = User::with('packs')->find($user->id);

        return [
            'User::getPackWithType'   => (bool) $fresh->getPackWithType($type),
            'User::getPackWithTypeV2' => (bool) $fresh->getPackWithTypeV2($type),
            'User::getPackWithTypeV3' => (bool) $loaded->getPackWithTypeV3($type),
            'User::hasPackOfType'     => (bool) $loaded->hasPackOfType($type, true),
            'Common::hasInPack'       => (bool) \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, $type, true),
            'Common::hasInPackV2'     => (bool) \Modules\Mall\Services\Packs\PackAccessService::hasInPackV2($loaded->packs, $type, true),
            'Common::pack_get'        => (bool) \Modules\Mall\Services\Packs\PackAccessService::pack_get($type, $user->id),
            'Common::checkPackPrev'   => (bool) \Modules\Mall\Services\Packs\PackAccessService::checkPackPrev($user->id, $type),
            'Common::checkPack'       => (bool) \Modules\Mall\Services\Packs\PackAccessService::checkPack($user->id, $type)->where('is_used', 1)->exists(),
            'Common::checkUserPacks'  => \Modules\Mall\Services\Packs\PackAccessService::checkUserPacks($loaded->packs, $type)->isNotEmpty(),
            'UserPackHelper::hasPack' => UserPackHelper::hasPack($loaded, $type),
        ];
    }

    /**
     * THE load-bearing invariant. Everything else in this file is a corollary.
     */
    public function test_packs_relation_excludes_expired_rows(): void
    {
        $user = $this->makeUser();

        $this->insertPack($user->id, 20, time() - 1);
        $this->insertPack($user->id, 18, time() - 86400);

        $this->assertSame(
            2,
            DB::table('packs')->where('user_id', $user->id)->count(),
            'fixture did not land'
        );

        $fresh = User::find($user->id);

        $this->assertSame(0, $fresh->packs()->count(), 'User::packs() lost its expire predicate');
        $this->assertSame(0, $fresh->eligiblePacks()->count(), 'User::eligiblePacks() lost its expire predicate');
        $this->assertCount(0, $fresh->getLoadedPacks(), 'getLoadedPacks() no longer inherits the relation filter');

        $this->insertPack($user->id, 16, time() + 3600);
        $this->insertPack($user->id, 17, 0);

        $this->assertSame(
            2,
            User::find($user->id)->packs()->count(),
            'active and permanent packs must survive the filter'
        );
    }

    /**
     * Twelve paid privileges, eleven readers each, one expired pack: nothing
     * may report the privilege as still held.
     */
    public function test_expired_privilege_packs_grant_nothing(): void
    {
        foreach (self::PRIVILEGE_TYPES as $type) {
            $user = $this->makeUser();
            $this->insertPack($user->id, $type, time() - 3600);

            foreach ($this->readAllGates($user, $type) as $gate => $held) {
                $this->assertFalse($held, "{$gate} still grants expired privilege type {$type}");
            }
        }
    }

    /**
     * The mirror of the test above: without it, a reader that returned a
     * blanket false would pass the expiry assertions while cutting off every
     * paying user.
     */
    public function test_active_privilege_packs_are_granted(): void
    {
        foreach (self::PRIVILEGE_TYPES as $type) {
            $user = $this->makeUser();
            $this->grantActive($user->id, $type);

            foreach ($this->readAllGates($user, $type) as $gate => $held) {
                $this->assertTrue($held, "{$gate} denies an active privilege type {$type}");
            }
        }
    }

    /**
     * Pack 20 hides online status and last-seen. The suppression must lift the
     * moment the pack expires - on both presence() call shapes.
     */
    public function test_presence_suppression_expires_with_pack_20(): void
    {
        $expired = $this->makeUser(['online' => 1, 'last_seen_at' => now()]);
        $this->insertPack($expired->id, 20, time() - 3600);

        foreach ([false, true] as $respectPackExpiry) {
            $presence = UserDataHelper::presence(User::find($expired->id), $respectPackExpiry);

            $this->assertSame(1, $presence['online'], 'expired pack 20 still suppressed presence');
            $this->assertNotNull($presence['last_seen_at'], 'expired pack 20 still suppressed last_seen_at');
        }

        $active = $this->makeUser(['online' => 1, 'last_seen_at' => now()]);
        $this->grantActive($active->id, 20);

        foreach ([false, true] as $respectPackExpiry) {
            $presence = UserDataHelper::presence(User::find($active->id), $respectPackExpiry);

            $this->assertSame(0, $presence['online'], 'active pack 20 stopped hiding presence');
            $this->assertNull($presence['last_seen_at'], 'active pack 20 stopped hiding last_seen_at');
        }
    }

    /**
     * `presence($user, $respectPackExpiry)` picks the QUERY PATH, not an expiry
     * policy: false reads getLoadedPacks() (its own query, cached per model
     * instance), true reads the eager-loadable `eligiblePacks` relation. Both
     * carry the same expire predicate.
     *
     * Pinned because the parameter name reads like a safety switch, and "the
     * default is false, so V1 must be leaking expired packs" has already cost
     * one investigation. It is not a leak; the two branches agree.
     */
    public function test_presence_expiry_flag_selects_a_query_path_not_a_policy(): void
    {
        $states = [
            'expired'   => time() - 3600,
            'active'    => time() + 3600,
            'permanent' => 0,
        ];

        foreach ($states as $label => $expire) {
            $user = $this->makeUser(['online' => 1, 'last_seen_at' => now()]);
            $this->insertPack($user->id, 20, $expire);

            $this->assertSame(
                UserDataHelper::presence(User::find($user->id), false),
                UserDataHelper::presence(User::find($user->id), true),
                "presence() branches disagree for a {$label} pack 20"
            );

            // presence() short-circuits to the loaded `packs` collection when
            // it is there, which is the whole point of the read: it must give
            // the same answer as the querying path, on every expiry state.
            $this->assertSame(
                UserDataHelper::presence(User::find($user->id), false),
                UserDataHelper::presence(User::with('packs')->find($user->id)),
                "presence() disagrees with itself once `packs` is loaded, {$label} pack 20"
            );
        }
    }

    /**
     * The cost side of the same read: with `packs` loaded, presence() must
     * touch the database zero times. It used to spend one query per user
     * re-fetching rows the caller was already holding.
     */
    public function test_presence_costs_no_query_when_packs_is_loaded(): void
    {
        $user = $this->makeUser(['online' => 1, 'last_seen_at' => now()]);
        $this->grantActive($user->id, 20);

        $loaded = User::with('packs')->find($user->id);

        $hits = [];
        DB::listen(function ($q) use (&$hits) {
            if (stripos($q->sql, '`packs`') !== false) {
                $hits[] = $q->sql;
            }
        });
        $presence = UserDataHelper::presence($loaded);
        DB::getEventDispatcher()->forget('Illuminate\Database\Events\QueryExecuted');

        $this->assertSame(0, $presence['online'], 'sanity: an active pack 20 hides presence');
        $this->assertSame([], $hits, 'presence() queried `packs` although the relation was loaded');
    }

    /**
     * #760: the list side of the same read. Ten users whose packs the list already eager-loaded cost the `packs` table nothing,
     * whatever the privilege asked about is (type 20 hides presence, type 14 is a switch): the gate used to ignore the loaded
     * relation and spend one `packs` query per user per question. Each user holds a real active pack, so the answer is "yes" through
     * the loaded rows, not through a default.
     */
    public function test_a_list_of_ten_users_with_packs_loaded_costs_the_packs_table_no_query(): void
    {
        $ids = [];
        for ($i = 0; $i < 10; $i++) {
            $u = $this->makeUser(['online' => 1, 'last_seen_at' => now()]);
            $this->grantBehaviourByVip($u->id, [20, 14]);
            $ids[] = $u->id;
        }
        $users = User::with('packs')->whereIn('id', $ids)->get();

        $packQueries = 0;
        DB::listen(function ($q) use (&$packQueries) {
            if (stripos($q->sql, 'from `packs`') !== false) {
                $packQueries++;
            }
        });
        $hidden = 0;
        $never = 0;
        foreach ($users as $u) {
            $hidden += UserDataHelper::presence($u)['online'] === 0 ? 1 : 0;
            $never += $u->getPackWithTypeV3(14) ? 1 : 0;
        }
        DB::getEventDispatcher()->forget('Illuminate\Database\Events\QueryExecuted');

        $this->assertSame(10, $hidden, 'every user holds an active pack 20, so every one is hidden');
        $this->assertSame(10, $never, 'every user holds a never-expiring pack 14');
        $this->assertSame(0, $packQueries, "the loaded `packs` relation was ignored: {$packQueries} extra queries for 10 users");
    }

    /** #760: rows the caller hands over in `packs` are filtered by the gate itself (expired / deleted rows are not a privilege), proven with a relation that holds them */
    private function gateAnswerFromHandedRows(int $type, array $packRow): array
    {
        $user = $this->makeUser();
        $control = $this->makeUser();
        $this->grantActive($control->id, $type);
        $id = DB::table('packs')->insertGetId($packRow + [
            'user_id' => $user->id, 'type' => $type, 'get_type' => 4, 'target_id' => null, 'num' => 1, 'use_num' => 1, 'is_used' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $handed = User::find($user->id)->setRelation('packs', \Modules\Mall\Models\Pack::withTrashed()->where('id', $id)->get());
        $ctl = User::find($control->id)->setRelation('packs', \Modules\Mall\Models\Pack::withTrashed()->where('user_id', $control->id)->get());
        $this->assertCount(1, $handed->packs, 'sanity: the relation really holds the bad row');

        return [\Modules\Vip\Services\PrivilegeGate::make()->has($handed, $type), \Modules\Vip\Services\PrivilegeGate::make()->has($ctl, $type)];
    }

    public function test_an_expired_pack_in_a_loaded_relation_grants_nothing(): void
    {
        foreach ([14, 20] as $type) {
            [$expired, $active] = $this->gateAnswerFromHandedRows($type, ['expire' => time() - 3600]);
            $this->assertFalse($expired, "type {$type}: an expired pack in the loaded relation granted the privilege");
            $this->assertTrue($active, "type {$type}: control, a never-expiring pack is read from the loaded relation");
        }
    }

    public function test_a_deleted_pack_in_a_loaded_relation_grants_nothing(): void
    {
        foreach ([14, 20] as $type) {
            [$deleted, $active] = $this->gateAnswerFromHandedRows($type, ['expire' => 0, 'deleted_at' => now()]);
            $this->assertFalse($deleted, "type {$type}: a deleted pack in the loaded relation granted the privilege");
            $this->assertTrue($active, "type {$type}: control, a live pack is read from the loaded relation");
        }
    }

    /**
     * `getPackWithTypeV3()`, `hasPackOfType()` and `UserPackHelper::getPacks()`
     * read the loaded `packs` collection and filter only `type` + `is_used` in
     * PHP. They are safe only because the sole way Laravel fills that relation
     * is `packs()`, which carries the expire predicate.
     *
     * A `setRelation('packs', ...)` with a hand-built collection would hand
     * those readers expired rows and silently reopen every privilege at once.
     * Nothing does that today; this keeps it that way.
     */
    public function test_no_source_file_injects_an_unfiltered_packs_relation(): void
    {
        $offenders = [];

        foreach (['app', 'Modules', 'routes'] as $dir) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php' || str_contains(str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname()), '/Tests/')) {
                    continue;   // source files only: a test hands rows to a reader on purpose, to prove what it does with them
                }

                if (preg_match('/setRelation\(\s*[\x27"]packs[\x27"]/', file_get_contents($file->getPathname()))) {
                    $offenders[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname());
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'these files fill the `packs` relation with a collection that never passed through User::packs(), '
                . 'so getPackWithTypeV3() / hasPackOfType() / UserPackHelper would read expired packs as active: '
                . implode(', ', $offenders)
        );
    }
}
