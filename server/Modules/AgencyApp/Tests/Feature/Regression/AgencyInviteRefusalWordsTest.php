<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Services\Domain\AgencyHostInviteService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Gamal's review of 1.7.93 (P2): the invitations' failure filter (AgencyHostInviteController::inviteFailureMessage) is SafeRefusal::message
 * too, and had no test. A refusal of the invitation service shows its words: a ValidationException's first error (it showed "something went
 * wrong" before 1.7.93), a plain \Exception's message as before; anything else (a database or runtime error) stays the generic message.
 */
class AgencyInviteRefusalWordsTest extends RegressionTestCase
{
    private function invitationsAnswer(\Throwable $thrown)
    {
        $service = \Mockery::mock(AgencyHostInviteService::class);
        $service->shouldReceive('hostInvitation')->andThrow($thrown);
        $this->app->instance(AgencyHostInviteService::class, $service);

        $user = $this->makeUser(['is_bd' => 0, 'agency_id' => null]);
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/get-invite-agency');
    }

    public function test_a_validation_refusal_shows_its_first_error(): void
    {
        $response = $this->invitationsAnswer(ValidationException::withMessages(['user_id2' => ['QA the first words of the refusal'], 'other' => ['QA second']]));

        $response->assertStatus(407);
        $this->assertSame('QA the first words of the refusal', $response->json('message'));
    }

    /** one answer a test: the router keeps the controller (and the service it was made with) for the next request of the same test */
    public function test_a_plain_refusal_keeps_its_words(): void
    {
        $this->invitationsAnswer(new \Exception('QA plain refusal'))->assertStatus(407)->assertJsonPath('message', 'QA plain refusal');
    }

    public function test_an_internal_error_is_the_generic_message(): void
    {
        $internal = $this->invitationsAnswer(new \RuntimeException('SQLSTATE[42S02] QA internal'));

        $internal->assertStatus(407);
        $this->assertSame(__('api_responses.something_went_wrong'), $internal->json('message'));
    }
}
