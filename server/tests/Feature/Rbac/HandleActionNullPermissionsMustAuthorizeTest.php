<?php

declare(strict_types=1);

namespace Tests\Feature\Rbac;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Models\Admin;
use Tests\Feature\Rbac\Fixtures\InheritsAuthorizeAction;
use Tests\Feature\Rbac\Fixtures\NullNoAuthorizeAction;
use Tests\Feature\Rbac\Fixtures\NullWithAuthorizeAction;
use Tests\TestCase;

/**
 * An action a feature registers with `'permissions' => null` is gated by nothing but its own authorize(): the vendor's passesAuthorization() answers
 * true for a class that has none, so any signed-in admin could run it. The policy refuses such an action whoever asks, a platform admin included,
 * when it is read (not when the provider boots, so a client's panel never fails to start for a feature's mistake).
 */
final class HandleActionNullPermissionsMustAuthorizeTest extends TestCase
{
    private const REASON = 'action registered without permissions must authorize itself';

    protected function setUp(): void
    {
        parent::setUp();
        HandleActionRegistry::flush();
        NullWithAuthorizeAction::$allow = false;
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    private function actor(bool $platform): Admin
    {
        $actor = new class extends Admin {
            public bool $platform = false;

            public function can($abilities, $arguments = []): bool
            {
                return false;
            }

            public function isPlatformAdmin(): bool
            {
                return $this->platform;
            }
        };
        $actor->platform = $platform;

        return $actor;
    }

    private function refusal(string $class, bool $platform): ?string
    {
        HandleActionRegistry::register('probe', ['actions' => [$class => ['models' => null, 'permissions' => null]]]);

        return HandleActionPolicy::refusal($this->actor($platform), $class, null, fn () => false);
    }

    public function test_an_action_registered_with_null_and_no_authorize_is_refused_even_for_a_platform_admin(): void
    {
        $this->assertSame(self::REASON, $this->refusal(NullNoAuthorizeAction::class, false));

        HandleActionRegistry::flush();
        $this->assertSame(self::REASON, $this->refusal(NullNoAuthorizeAction::class, true), 'platform admin too');
    }

    public function test_an_action_registered_with_null_and_its_own_authorize_is_left_to_it(): void
    {
        $this->assertNull($this->refusal(NullWithAuthorizeAction::class, false));

        $action = new NullWithAuthorizeAction();
        $this->assertFalse($action->passesAuthorization(null), 'authorize() says no: the vendor refuses');
        NullWithAuthorizeAction::$allow = true;
        $this->assertTrue($action->passesAuthorization(null), 'authorize() says yes: it runs');
    }

    public function test_authorize_taken_from_a_parent_of_the_app_counts(): void
    {
        $this->assertNull($this->refusal(InheritsAuthorizeAction::class, false));
    }

    public function test_an_action_with_a_permission_list_is_not_asked_to_have_authorize(): void
    {
        HandleActionRegistry::register('probe', ['actions' => [NullNoAuthorizeAction::class => ['models' => null, 'permissions' => ['edit-probe']]]]);

        $this->assertNull(HandleActionPolicy::refusal($this->actor(true), NullNoAuthorizeAction::class, null, fn () => false));
    }

    public function test_every_entry_the_panel_knows_with_no_permission_list_authorizes_itself(): void
    {
        HandleActionRegistry::flush();
        $this->refreshApplication();

        foreach (HandleActionPolicy::actions() as $class => $entry) {
            if ($entry['permissions'] !== null) {
                continue;
            }
            $this->assertTrue(class_exists($class), $class . ' does not exist');
            $this->assertTrue(method_exists($class, 'authorize'), $class . ' is listed with no permission and has no authorize()');
            $declaring = (new \ReflectionMethod($class, 'authorize'))->getDeclaringClass()->getName();
            $this->assertStringStartsNotWith('Encore\\', $declaring, $class . ' takes authorize() from the vendor');
        }
    }
}
