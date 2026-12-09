<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Entities\Agency;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\AgencyApp\Observers\AgencyObserver;
use ReflectionClass;

/**
 * Ownership transfer used to be written five times: AgencyObserver::updated(),
 * the admin panel's locked transaction, and a weaker partial copy in each of
 * the BD, country and region saved() hooks (raw User::update plus a join row —
 * no milestone, no salary close) that ran *in addition to* the observer on
 * every save.
 *
 * The three partial copies are gone. Two implementations remain by design: the
 * observer, and the admin panel's, which opts out explicitly via
 * AgencyObserver::$skipOwnershipTransfer so the two never both run.
 */
class AgencyOwnershipHasOneSourceTest extends RegressionTestCase
{
    private const DELEGATING_PANELS = [
        // the country, region and BD portals are ONE class since #447 phase 2 / P7 (their shells declare no hook of their own)
        'Modules/AgencyApp/Http/Controllers/Admin/Screens/PortalAgenciesController.php',
    ];

    private function savedHook(string $relative): string
    {
        $source = file_get_contents(base_path($relative));
        $at = strpos($source, 'protected function addSavedLogic');
        $this->assertNotFalse($at, "{$relative} must still have addSavedLogic.");

        $body = substr($source, $at);
        $body = substr($body, 0, strpos($body, "\n    }") ?: 4000);

        // Strip comment lines: this asks what the hook DOES, and the comment
        // explaining the delegation naturally names the very calls the
        // assertions below search for.
        $code = [];
        foreach (preg_split('/\R/', $body) as $line) {
            if (! str_starts_with(ltrim($line), '//')) {
                $code[] = $line;
            }
        }

        return implode("\n", $code);
    }

    public function test_no_panel_writes_ownership_beside_the_observer(): void
    {
        foreach (self::DELEGATING_PANELS as $panel) {
            $hook = $this->savedHook($panel);

            foreach (['UsersJoinedAgency::create', 'changeUserAgency', "'is_host'", 'is_host =', "'type_user'"] as $marker) {
                $this->assertStringNotContainsString(
                    $marker,
                    $hook,
                    "{$panel} still does its own ownership bookkeeping ({$marker}); AgencyObserver already does it on every app_owner_id change."
                );
            }

            // The one thing that must stay: the observer knows nothing about the cache.
            $this->assertStringContainsString(
                "Cache::forget('agency_' . \$form->model()->id . '_v2')",
                $hook,
                "{$panel} must still drop agency_<id>, or the profile page keeps the previous owner."
            );
        }
    }

    public function test_the_admin_panel_is_the_one_documented_opt_out(): void
    {
        $admin = file_get_contents(base_path('Modules/AgencyApp/Http/Controllers/Admin/AgencyController.php'));

        $this->assertStringContainsString(
            'AgencyObserver::$skipOwnershipTransfer',
            $admin,
            'The admin panel does ownership work inside its own locked transaction, so it must tell the observer to stand down.'
        );

        $this->assertTrue(
            (new ReflectionClass(AgencyObserver::class))->hasProperty('skipOwnershipTransfer'),
            'The opt-out flag is the contract between the two remaining implementations.'
        );
    }

    public function test_an_agency_has_exactly_one_members_relation(): void
    {
        foreach ([Agency::class, ShippingAgency::class] as $model) {
            $this->assertTrue(method_exists($model, 'members'), "{$model}::members() is the one members relation.");

            foreach (['mempers', 'users'] as $alias) {
                $this->assertFalse(
                    method_exists($model, $alias),
                    "{$model}::{$alias}() was a byte-identical duplicate of members(); three names for one relation is how call sites drift."
                );
            }
        }
    }
}
