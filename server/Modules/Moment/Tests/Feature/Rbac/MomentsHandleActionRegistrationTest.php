<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature\Rbac;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Modules\Moment\Providers\MomentServiceProvider;
use Tests\TestCase;

/**
 * wave5 W5-1 (MOMENTS): the panel's generic delete may remove a moment and a moment report only because the moments
 * feature registers them in HandleActionRegistry; the base list no longer names them. Values are the ones the base held.
 */
final class MomentsHandleActionRegistrationTest extends TestCase
{
    private const ENTRIES = [
        'Modules\Moment\Entities\Moment' => 'moment',
        'Modules\Moment\Entities\ReportMoment' => 'report-moment',
    ];

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        MomentServiceProvider::registerHandleActions();
        parent::tearDown();
    }

    public function test_the_provider_registers_the_entries_with_the_values_the_base_used_to_hold(): void
    {
        foreach (self::ENTRIES as $class => $permission) {
            $this->assertSame($permission, HandleActionPolicy::deletePermissions()[$class] ?? null, $class);
            $this->assertSame('moments', HandleActionRegistry::listedBy('deletePermissions', $class), $class);
        }
    }

    public function test_the_base_list_no_longer_names_them(): void
    {
        foreach (array_keys(self::ENTRIES) as $class) {
            $this->assertArrayNotHasKey($class, HandleActionPolicy::DELETE_PERMISSIONS, $class);
        }
    }

    public function test_without_the_feature_the_entries_are_not_in_the_assembled_lists(): void
    {
        HandleActionRegistry::flush(); // the moments provider did not boot

        foreach (array_keys(self::ENTRIES) as $class) {
            $this->assertArrayNotHasKey($class, HandleActionPolicy::deletePermissions(), $class);
        }
    }
}
