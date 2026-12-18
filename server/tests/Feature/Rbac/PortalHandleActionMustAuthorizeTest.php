<?php

declare(strict_types=1);

namespace Tests\Feature\Rbac;

use App\Admin\Controllers\PortalHandleController;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Rbac\Fixtures\NullNoAuthorizeAction;
use Tests\Feature\Rbac\Fixtures\NullWithAuthorizeAction;
use Tests\TestCase;

/**
 * A portal's own `_handle_action_` lists the actions its screens render, each on a model, and carries no permission slug at all: an action's own
 * authorize() is the only gate, and the vendor answers true for a class that has none. So a portal runs a listed action only when its class defines
 * authorize() itself (the same rule the panel applies to an action registered with no permissions). Scoping the row stays the action's job.
 */
final class PortalHandleActionMustAuthorizeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        NullWithAuthorizeAction::$allow = true;
    }

    private function portal(): PortalHandleController
    {
        return new class extends PortalHandleController {
            protected function allowedActions(): array
            {
                return [NullNoAuthorizeAction::class => null, NullWithAuthorizeAction::class => null];
            }
        };
    }

    private function postAction(string $actionClass)
    {
        return $this->portal()->handleAction(Request::create('/portal-x/_handle_action_', 'POST', ['_action' => str_replace('\\', '_', $actionClass)]));
    }

    public function test_a_listed_action_with_no_authorize_of_its_own_is_refused(): void
    {
        try {
            $this->postAction(NullNoAuthorizeAction::class);
            $this->fail('the portal ran an action that asks nobody');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_a_listed_action_with_its_own_authorize_runs_as_before(): void
    {
        $this->assertInstanceOf(JsonResponse::class, $this->postAction(NullWithAuthorizeAction::class));
    }

    public function test_the_actions_own_authorize_still_decides(): void
    {
        NullWithAuthorizeAction::$allow = false;

        $response = $this->postAction(NullWithAuthorizeAction::class);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertStringContainsString('error', (string) $response->getContent(), 'authorize() said no: the vendor answers with its refusal, not a success');
    }
}
