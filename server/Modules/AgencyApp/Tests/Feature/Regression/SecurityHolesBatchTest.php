<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regression guards for the 2026-08-31 unauthenticated/IDOR batch:
 *
 *  1. Modules/AgencyApp/Http/Controllers/Api/V2/AgencyAppController::cancel_request_createAgency
 *     used Agency::find($request->agency_id) with zero ownership check — any
 *     authenticated user could delete ANY other user's pending agency request
 *     just by guessing its id.
 *  2. Modules/Form/Http/Controllers/FormTemplateController::showReqs (GET
 *     /forms/{id}) had no auth at all — anyone could read another applicant's
 *     name/whatsapp/country/data by walking sequential ids.
 *  3. FormTemplateController::destroyReqs (DELETE /forms/{id}) accepted any
 *     valid Sanctum token, not just the request's own owner.
 */
class SecurityHolesBatchTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['form_templates', 'form_requests'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function tokenFor(User $user): string
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        return $token;
    }

    // ---- 1) cancel_request_createAgency IDOR --------------------------------

    public function test_user_cannot_cancel_another_users_agency_request(): void
    {
        $victim = $this->makeUser();
        $attacker = $this->makeUser();
        $agencyId = $this->insertAgency(['app_owner_id' => $victim->id, 'status' => 0]);

        $res = $this->withHeader('Authorization', 'Bearer ' . $this->tokenFor($attacker))
            ->postJson('/api/cancel-request-createAgency', ['agency_id' => $agencyId]);

        $res->assertStatus(422);
        $res->assertJsonPath('success', false);
        $this->assertDatabaseHas('agencies', ['id' => $agencyId]);
    }

    public function test_owner_can_cancel_their_own_agency_request(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'status' => 0]);

        $res = $this->withHeader('Authorization', 'Bearer ' . $this->tokenFor($owner))
            ->postJson('/api/cancel-request-createAgency', ['agency_id' => $agencyId]);

        $res->assertOk();
        $res->assertJsonPath('success', true);
        $this->assertSoftDeleted('agencies', ['id' => $agencyId]);
    }

    // ---- form_requests fixtures ----------------------------------------------

    private function makeFormRequestFor(User $owner): int
    {
        $templateId = DB::table('form_templates')->insertGetId([
            'title'      => json_encode(['en' => 'QA Form']),
            'form_type'  => 'qa-' . uniqid(),
            'created_by' => $owner->id,
            'is_active'  => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('form_requests')->insertGetId([
            'form_template_id'   => $templateId,
            'submitted_by'       => $owner->id,
            'name'               => 'QA Applicant',
            'whatsapp_number'    => '0100000000',
            'form_template_type' => 'qa-type',
            'data'               => json_encode(['x' => 1]),
            'status'             => 'pending',
            'created_at'         => now(),
            'updated_at'         => now(),
        ]);
    }

    // ---- 2) showReqs public leak ---------------------------------------------

    public function test_showReqs_denies_access_without_a_token(): void
    {
        $owner = $this->makeUser();
        $requestId = $this->makeFormRequestFor($owner);

        $res = $this->get('/forms/' . $requestId);

        $res->assertStatus(403);
    }

    public function test_showReqs_denies_access_for_another_users_token(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUser();
        $requestId = $this->makeFormRequestFor($owner);

        $res = $this->get('/forms/' . $requestId . '?token=' . $this->tokenFor($stranger));

        $res->assertStatus(403);
    }

    public function test_showReqs_allows_the_owner(): void
    {
        $owner = $this->makeUser();
        $requestId = $this->makeFormRequestFor($owner);

        $res = $this->get('/forms/' . $requestId . '?token=' . $this->tokenFor($owner));

        $res->assertStatus(200);
    }

    // ---- 3) destroyReqs IDOR delete -------------------------------------------

    public function test_destroyReqs_denies_deleting_another_users_request(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUser();
        $requestId = $this->makeFormRequestFor($owner);

        $res = $this->delete('/forms/' . $requestId, ['token' => $this->tokenFor($stranger)]);

        $res->assertStatus(403);
        $this->assertDatabaseHas('form_requests', ['id' => $requestId]);
    }

    public function test_destroyReqs_allows_the_owner(): void
    {
        $owner = $this->makeUser();
        $requestId = $this->makeFormRequestFor($owner);

        $res = $this->delete('/forms/' . $requestId, ['token' => $this->tokenFor($owner)]);

        $res->assertRedirect();
        $this->assertDatabaseMissing('form_requests', ['id' => $requestId]);
    }
}
