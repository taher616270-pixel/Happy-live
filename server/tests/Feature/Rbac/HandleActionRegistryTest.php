<?php

declare(strict_types=1);

namespace Tests\Feature\Rbac;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Models\Admin;
use Closure;
use Encore\Admin\Grid\Actions\Delete;
use Tests\TestCase;

/**
 * P1: a feature lists the actions, pickers and generic deletes of its screens through HandleActionRegistry, and the
 * executors decide on the merged lists. The security property is unchanged and pinned here: what nobody registered is
 * refused, a registered action still needs its screen's permission and its grid model, and a class cannot be claimed twice.
 */
final class HandleActionRegistryTest extends TestCase
{
    private const ACTION = 'Modules\\Probe\\Actions\\ProbeAction';
    private const MODEL = 'Modules\\Probe\\Entities\\Probe';

    protected function setUp(): void
    {
        parent::setUp();
        HandleActionRegistry::flush();
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    private function actor(array $can = [], bool $platform = false): Admin
    {
        $actor = new class extends Admin {
            public array $granted = [];
            public bool $platform = false;

            public function can($abilities, $arguments = []): bool
            {
                return in_array($abilities, $this->granted, true);
            }

            public function isPlatformAdmin(): bool
            {
                return $this->platform;
            }
        };
        $actor->granted = $can;
        $actor->platform = $platform;

        return $actor;
    }

    private function row(): Closure
    {
        return fn () => false;
    }

    private function register(?array $permissions = ['edit-probe']): void
    {
        HandleActionRegistry::register('probe', ['actions' => [self::ACTION => ['models' => [self::MODEL], 'permissions' => $permissions]]]);
    }

    public function test_an_action_nobody_registered_is_refused(): void
    {
        $this->assertSame('action is not rendered by any screen of this panel', HandleActionPolicy::refusal($this->actor(['edit-probe'], true), self::ACTION, self::MODEL, $this->row()));
    }

    public function test_a_registered_action_needs_its_screens_permission_and_its_grid_model(): void
    {
        $this->register();

        $this->assertNull(HandleActionPolicy::refusal($this->actor(['edit-probe']), self::ACTION, self::MODEL, $this->row()));
        $this->assertNotNull(HandleActionPolicy::refusal($this->actor(['edit-other']), self::ACTION, self::MODEL, $this->row()), 'no permission');
        $this->assertSame('action is not rendered on that model', HandleActionPolicy::refusal($this->actor(['edit-probe']), self::ACTION, 'App\\Models\\User', $this->row()));
        $this->assertNull(HandleActionPolicy::refusal($this->actor([], true), self::ACTION, self::MODEL, $this->row()), 'platform admin');
    }

    public function test_a_class_cannot_be_claimed_twice_nor_by_a_feature_and_the_base(): void
    {
        $this->register();

        try {
            HandleActionRegistry::register('other', ['actions' => [self::ACTION => ['models' => null, 'permissions' => null]]]);
            $this->fail('second feature claimed the same action');
        } catch (\LogicException $e) {
            $this->assertStringContainsString("by 'probe'", $e->getMessage());
        }
        $this->assertSame('probe', HandleActionRegistry::listedBy('actions', self::ACTION));

        $baseAction = array_key_first(HandleActionPolicy::ACTIONS);
        $this->expectException(\LogicException::class);
        HandleActionRegistry::register('late', ['actions' => [$baseAction => ['models' => null, 'permissions' => null]]]);
    }

    public function test_a_never_deletable_model_is_refused_the_generic_delete_even_for_a_platform_admin(): void
    {
        HandleActionRegistry::register('probe', ['neverDeletableModels' => [self::MODEL]]);

        $touched = false;
        $row = function () use (&$touched) {
            $touched = true;

            return false;
        };

        $this->assertSame(
            'this model holds money: it is settled, never deleted, by any admin',
            HandleActionPolicy::refusal($this->actor([], true), Delete::class, self::MODEL, $row),
        );
        $this->assertNotNull(HandleActionPolicy::refusal($this->actor(['*']), Delete::class, self::MODEL, $row), 'wildcard holder');
        $this->assertFalse($touched, 'refused before the row is even resolved');
        $this->assertSame([self::MODEL], HandleActionPolicy::neverDeletableModels());
        $this->assertSame('probe', HandleActionRegistry::listedBy('neverDeletableModels', self::MODEL));
    }

    public function test_a_model_not_registered_as_never_deletable_is_still_deleted_by_a_platform_admin(): void
    {
        HandleActionRegistry::register('probe', ['neverDeletableModels' => [self::MODEL]]);

        $this->assertNull(HandleActionPolicy::refusal($this->actor([], true), Delete::class, 'Modules\Probe\Entities\Other', $this->row()));
    }

    public function test_flush_empties_the_never_deletable_list(): void
    {
        HandleActionRegistry::register('probe', ['neverDeletableModels' => [self::MODEL]]);
        HandleActionRegistry::flush();

        $this->assertSame([], HandleActionRegistry::neverDeletableModels());
        $this->assertNull(HandleActionPolicy::refusal($this->actor([], true), Delete::class, self::MODEL, $this->row()));
    }

    public function test_the_never_deletable_lock_ignores_case_and_a_leading_backslash(): void
    {
        HandleActionRegistry::register('probe', ['neverDeletableModels' => [self::MODEL]]);

        foreach ([self::MODEL, strtolower(self::MODEL), '\\' .self::MODEL, strtoupper(self::MODEL), '\\' .strtolower(self::MODEL)] as $spelling) {
            $this->assertSame(
                'this model holds money: it is settled, never deleted, by any admin',
                HandleActionPolicy::refusal($this->actor([], true), Delete::class, $spelling, $this->row()),
                $spelling,
            );
        }
    }

    public function test_a_model_registered_with_a_leading_backslash_or_other_case_still_locks_the_plain_name(): void
    {
        HandleActionRegistry::register('probe', ['neverDeletableModels' => ['\\' .strtolower(self::MODEL)]]);

        $this->assertNotNull(HandleActionPolicy::refusal($this->actor([], true), Delete::class, self::MODEL, $this->row()));
    }
}
