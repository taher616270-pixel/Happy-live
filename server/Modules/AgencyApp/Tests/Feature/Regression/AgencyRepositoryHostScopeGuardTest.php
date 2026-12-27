<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Repositories\AgencyRepository;
use Modules\AgencyApp\Entities\Scopes\HostAgencyScope;
use ReflectionClass;
use ReflectionMethod;

/**
 * `agencies` holds two different businesses in one table: host agencies
 * (type = 1) and shipping agencies (type = 2). HostAgencyScope is the only
 * thing keeping them apart for Modules\AgencyApp\Entities\Agency, and AgencyRepository is
 * built on that model — so every reader in it is a host-agency reader by
 * construction.
 *
 * Five readers broke that by pairing withoutGlobalScope(HostAgencyScope) with
 * an OPTIONAL id filter (`when(isset($id))`). Called with an id they looked
 * correct; called without one they returned both agency types in a single
 * list. Four were deleted on 2026-09-05 (511585e) and the fifth,
 * getByAdditionalInfoPaginate, was found the same day with the same shape and
 * no caller. getByIds went with it: its id list bounded the result but it
 * still dropped the type filter, so a caller holding shipping ids got shipping
 * agencies back out of the host repository.
 *
 * All six were dead, and none of them had a legitimate future: the scoped
 * model is already the right reader for host agencies, and
 * ShippingAgencyRepository — which does NOT drop its scope — is already the
 * right reader for shipping agencies. So this guard pins deletion, not a
 * softened version of them.
 */
class AgencyRepositoryHostScopeGuardTest extends AgencyRegressionTestCase
{
    /**
     * The six readers, by the literal name each one was declared under.
     * A method that comes back under one of these names comes back with the
     * bug that got it deleted.
     */
    private const DELETED_READERS = [
        'getActiveAgency',
        'getAllActiveAgency',
        'agencies',
        'getChargeAgency',
        'getByAdditionalInfoPaginate',
        'getByIds',
    ];

    public function test_no_reader_drops_the_host_agency_scope(): void
    {
        $reflection = new ReflectionClass(AgencyRepository::class);
        $source     = file($reflection->getFileName());

        $offenders = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_PROTECTED | ReflectionMethod::IS_PRIVATE) as $method) {
            if ($method->getDeclaringClass()->getName() !== AgencyRepository::class) {
                continue;
            }

            $body = implode('', array_slice(
                $source,
                $method->getStartLine() - 1,
                $method->getEndLine() - $method->getStartLine() + 1
            ));

            if (str_contains($body, 'withoutGlobalScope')) {
                $offenders[] = $method->getName();
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'AgencyRepository reads Modules\AgencyApp\Entities\Agency, whose global scope is the only separator between host '
            . 'agencies (type=1) and shipping agencies (type=2). These methods drop it and therefore can return '
            . 'both types in one list: ' . implode(', ', $offenders) . '. Read the scoped model for host '
            . 'agencies and ShippingAgencyRepository for shipping ones.'
        );
    }

    public function test_the_deleted_readers_have_not_come_back(): void
    {
        foreach (self::DELETED_READERS as $name) {
            $this->assertFalse(
                method_exists(AgencyRepository::class, $name),
                "AgencyRepository::{$name}() was deleted for returning host and shipping agencies mixed together, "
                . 'and it has no caller. If a reader is genuinely needed, add one that keeps HostAgencyScope.'
            );
        }
    }

    /**
     * The invariant the deleted readers were breaking, proven end to end rather
     * than assumed from the scope class: a shipping agency is simply not
     * visible through the host repository.
     */
    public function test_the_repository_cannot_see_a_shipping_agency(): void
    {
        $hostId     = $this->insertAgency(['type' => 1]);
        $shippingId = $this->insertAgency(['type' => 2]);

        $repository = new AgencyRepository();

        $this->assertNotNull(
            $repository->getAgencyById($hostId),
            'the host agency fixture is not readable through AgencyRepository — the fixture, not the guard, is wrong'
        );

        $this->assertNull(
            $repository->getAgencyById($shippingId),
            'AgencyRepository returned a shipping agency (type=2). HostAgencyScope is no longer being applied.'
        );
    }

    /**
     * And the scope itself still filters on the column it claims to. A scope
     * that silently stopped constraining anything would let every assertion
     * above pass while the separation was gone.
     */
    public function test_the_scope_constrains_the_type_column(): void
    {
        $hostId     = $this->insertAgency(['type' => 1]);
        $shippingId = $this->insertAgency(['type' => 2]);

        $ids = \Modules\AgencyApp\Entities\Agency::query()
            ->whereIn('id', [$hostId, $shippingId])
            ->pluck('id')
            ->all();

        $this->assertSame([$hostId], $ids);

        $this->assertSame(
            [$shippingId],
            \Modules\AgencyApp\Entities\Agency::query()
                ->withoutGlobalScope(HostAgencyScope::class)
                ->whereIn('id', [$hostId, $shippingId])
                ->where('type', 2)
                ->pluck('id')
                ->all(),
            'dropping the scope must be what makes the shipping row visible — if it is visible either way the '
            . 'scope has stopped doing anything and every other assertion here is vacuous'
        );
    }
}
