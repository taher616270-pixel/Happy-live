<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Invitation\Events\InvitationAccepted;
use Modules\Invitation\Services\InvitationRedeemer;
use Tests\TestCase;

/**
 * (1) A closed app_features.invite_code used to hide the invitation screens in the app only: the routes stayed callable
 * by anyone with the path. (2) The feature tells others a link was made through InvitationAccepted, after the commit.
 */
final class InvitationSwitchGuardAndAcceptedEventTest extends TestCase
{
    use DatabaseTransactions;

    private const ROUTES = [
        ['GET', '/api/explain-invitation'],
        ['GET', '/api/user-earn-from-invitation'],
        ['GET', '/api/add-code-invitation'],
        ['GET', '/api/invitations/summary'],
        ['POST', '/api/invitations/extract'],
    ];

    private function setSwitch(?int $status): void
    {
        DB::table('app_features')->where('slug', 'invite_code')->delete();
        if ($status !== null) {
            DB::table('app_features')->insert(['slug' => 'invite_code', 'name' => 'Invite Code Feature', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::forget('app_feature_status_invite_code');
    }

    public function test_a_closed_switch_makes_all_five_routes_a_url_nobody_serves(): void
    {
        $this->setSwitch(0);
        Sanctum::actingAs(User::factory()->create());

        foreach (self::ROUTES as [$method, $uri]) {
            // a closed feature is, for everyone, as if its code were not there: since the base's RouteMatched gate (FeatureSwitchServiceProvider)
            // its routes answer 404; the guard that answered 403 only speaks for a route no loaded feature owns
            $this->json($method, $uri)->assertStatus(404)->assertJson(['success' => false, 'data' => null]);
        }
    }

    public function test_an_open_switch_or_no_row_lets_the_routes_through(): void
    {
        Sanctum::actingAs(User::factory()->create());

        foreach ([1, null] as $status) {
            $this->setSwitch($status);
            foreach (self::ROUTES as [$method, $uri]) {
                $this->assertNotSame(403, $this->json($method, $uri)->getStatusCode(), "{$method} {$uri} switch=" . var_export($status, true));
            }
        }
    }

    private function twoUsers(): array
    {
        return [User::factory()->create(['is_logout' => 1, 'notification_id' => null]), User::factory()->create(['is_logout' => 1, 'notification_id' => null])];
    }

    public function test_redeem_fires_invitation_accepted_once_with_the_ids_and_the_code(): void
    {
        Event::fake([InvitationAccepted::class]);
        [$inviter, $invitee] = $this->twoUsers();

        app(InvitationRedeemer::class)->redeem($inviter->id, $invitee->id, 'CODE-' . $inviter->id);

        Event::assertDispatchedTimes(InvitationAccepted::class, 1);
        Event::assertDispatched(InvitationAccepted::class, fn ($e) => $e->inviterId === $inviter->id && $e->inviteeId === $invitee->id && $e->code === 'CODE-' . $inviter->id);
    }

    public function test_a_second_redeem_of_the_same_invitee_fires_nothing(): void
    {
        [$inviter, $invitee] = $this->twoUsers();
        app(InvitationRedeemer::class)->redeem($inviter->id, $invitee->id, 'A');

        Event::fake([InvitationAccepted::class]);
        try {
            app(InvitationRedeemer::class)->redeem($inviter->id, $invitee->id, 'A');
            $this->fail('already_invited expected');
        } catch (\Exception $e) {
            $this->assertSame('already_invited', $e->getMessage());
        }

        Event::assertNotDispatched(InvitationAccepted::class);
    }

    public function test_a_link_rolled_back_by_the_callers_transaction_fires_nothing(): void
    {
        Event::fake([InvitationAccepted::class]);
        [$inviter, $invitee] = $this->twoUsers();

        try {
            DB::transaction(function () use ($inviter, $invitee) {
                app(InvitationRedeemer::class)->redeem($inviter->id, $invitee->id, 'A');
                throw new \RuntimeException('caller fails after the redeem');
            });
        } catch (\RuntimeException) {
        }

        Event::assertNotDispatched(InvitationAccepted::class);
        $this->assertFalse(DB::table('user_code_invitations')->where('invited_id', $invitee->id)->exists());
    }

    public function test_a_failing_listener_does_not_undo_or_fail_the_redeem(): void
    {
        $reported = [];
        $handler = \Mockery::mock(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $handler->shouldReceive('report')->andReturnUsing(function (\Throwable $e) use (&$reported) {
            $reported[] = $e->getMessage();
        });
        $this->app->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, $handler);
        Event::listen(InvitationAccepted::class, fn () => throw new \RuntimeException('a third party listener broke'));
        [$inviter, $invitee] = $this->twoUsers();

        app(InvitationRedeemer::class)->redeem($inviter->id, $invitee->id, 'A');

        $this->assertTrue(DB::table('user_code_invitations')->where('invited_id', $invitee->id)->where('user_id', $inviter->id)->exists());
        $this->assertSame(['a third party listener broke'], $reported);
    }

    public function test_the_manifest_declares_the_event_the_class_carries(): void
    {
        $m = json_decode(file_get_contents(base_path('Modules/Invitation/feature.json')), true);
        $emit = $m['slots']['events']['emits'][0];

        $this->assertSame('invite_code.invitation_accepted', $emit['name']);
        $this->assertSame(['inviter_id', 'invitee_id', 'code'], array_keys($emit['payload_schema']));
        $this->assertSame(['inviterId', 'inviteeId', 'code'], array_map(fn ($p) => $p->getName(), (new \ReflectionClass(InvitationAccepted::class))->getProperties()));
    }
}
